<?php
/**
 * glulando.de — Action Executor Service v1.1
 * v1.1: Landing Page Generator integration — erzeugt echte page_data im Builder-Format
 * v1.0: Führt erkannte Intents aus und liefert echte Ergebnisse
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ActionExecutorService
{
    private Database $db;
    private int $webappId;
    private int $userId;
    private CreditService $credits;

    public function __construct(int $webappId, int $userId)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
        $this->userId = $userId;
        $this->credits = new CreditService();
    }

    public function processResponse(string $aiResponse): ?array
    {
        $actionData = $this->extractActionTag($aiResponse);
        if (!$actionData) return null;

        $intent = $actionData['intent'];
        $params = $actionData['params'];

        // Landing Page: eigener Credit-Check im Service
        if ($intent === 'generate_landing_page') {
            return $this->executeLandingPage($params);
        }

        $cost = IntentService::getCreditCost($intent);
        $balance = $this->credits->getBalance($this->userId, $this->webappId);

        if ($balance < $cost) {
            return [
                'type'    => 'error',
                'intent'  => $intent,
                'message' => "Nicht genug Credits. Benötigt: {$cost}, Guthaben: {$balance}",
            ];
        }

        return $this->execute($intent, $params);
    }

    private function extractActionTag(string $text): ?array
    {
        if (preg_match('/\[ACTION:(\w+)\](.*?)\[\/ACTION\]/s', $text, $m)) {
            $intent = $m[1];
            $json = json_decode(trim($m[2]), true) ?: [];
            return ['intent' => $intent, 'params' => $json];
        }
        return null;
    }

    public static function stripActionTags(string $text): string
    {
        return trim(preg_replace('/\[ACTION:\w+\].*?\[\/ACTION\]/s', '', $text));
    }

    private function execute(string $intent, array $params): array
    {
        return match ($intent) {
            'generate_image'         => $this->executeImage($params),
            'generate_instagram'     => $this->executeSocialPost($params),
            'generate_email'         => $this->executeEmail($params),
            'generate_blog'          => $this->executeBlog($params),
            'generate_content_plan'  => $this->executeContentPlan($params),
            'generate_landing_page'  => $this->executeLandingPage($params),
            'generate_vsl'           => $this->executeVsl($params),
            'generate_webinar'       => $this->executeWebinar($params),
            'generate_course_outline'=> $this->executeCourse($params),
            default                  => ['type' => 'error', 'message' => "Unbekannte Aktion: {$intent}"],
        };
    }

    // ═══════════════════════════════════════
    // LANDING PAGE — via LandingPageGeneratorService
    // ═══════════════════════════════════════

    private function executeLandingPage(array $params): array
    {
        $pageType = $params['page_type'] ?? 'salespage';
        $validTypes = ['optin', 'salespage', 'vsl_page', 'thankyou', 'funnel'];
        if (!in_array($pageType, $validTypes)) $pageType = 'salespage';

        $context = [
            'product'  => $params['product'] ?? $params['topic'] ?? 'Produkt',
            'audience' => $params['audience'] ?? $params['target'] ?? '',
            'problem'  => $params['problem'] ?? '',
            'tone'     => $params['tone'] ?? 'professionell',
            'price'    => $params['price'] ?? '',
            'cta_text' => $params['cta_text'] ?? 'Jetzt starten',
            'title'    => $params['title'] ?? $params['product'] ?? $params['topic'] ?? 'Neue Seite',
        ];

        $style = $params['style'] ?? 'modern';

        try {
            $generator = new LandingPageGeneratorService();
            $result = $generator->generate(
                $this->webappId,
                $this->userId,
                $pageType,
                $context,
                $style
            );

            return [
                'type'     => 'landing_page',
                'intent'   => 'generate_landing_page',
                'credits'  => $result['credits_used'],
                'card'     => [
                    'type'  => 'landing',
                    'title' => '🌐 Landing Page erstellt!',
                    'url'   => $result['editor_url'],
                    'data'  => [
                        'page_id'   => $result['page_id'],
                        'slug'      => $result['slug'],
                        'page_type' => $result['page_type'],
                        'model'     => $result['model'],
                    ],
                ],
                'redirect' => $result['editor_url'],
            ];
        } catch (\RuntimeException $e) {
            return [
                'type'    => 'error',
                'intent'  => 'generate_landing_page',
                'message' => $e->getMessage(),
            ];
        }
    }

    // ═══════════════════════════════════════
    // ANDERE ACTIONS (unveraendert)
    // ═══════════════════════════════════════

    private function executeImage(array $params): array
    {
        $prompt = $params['prompt'] ?? $params['topic'] ?? 'Professional business image';
        $falKey = $this->getFalKey();
        if (!$falKey) return ['type' => 'error', 'message' => 'Bild-Generierung nicht verfügbar (kein fal.ai Key).'];

        $fal = new FalAiService($falKey);
        $result = $fal->generateImage($prompt, [
            'size'  => $params['size'] ?? 'landscape_16_9',
            'count' => 1,
        ]);

        if (!$result['success']) return ['type' => 'error', 'message' => 'Bild konnte nicht generiert werden.'];

        $images = $result['data']['images'] ?? [];
        $url = $images[0]['url'] ?? ($images[0] ?? null);
        $this->deductAndLog(1, 'image_generation', $prompt);

        return [
            'type'    => 'image',
            'intent'  => 'generate_image',
            'url'     => $url,
            'prompt'  => $prompt,
            'credits' => 1,
            'card'    => $this->buildActionCard('image', '🖼 Bild generiert', $url),
        ];
    }

    private function executeSocialPost(array $params): array
    {
        $topic = $params['topic'] ?? $params['niche'] ?? 'Online Business';
        $style = $params['style'] ?? 'motivational';
        $result = $this->callAiForAction(
            "Erstelle einen fertigen Instagram-Post zum Thema: {$topic}\nStil: {$style}\n\nAntworte als JSON: {\"caption\":\"...\",\"hashtags\":[\"...\"],\"call_to_action\":\"...\",\"image_prompt\":\"Beschreibung fuer Bild-Generierung\"}",
            'social_post'
        );

        if (!$result) return ['type' => 'error', 'message' => 'Post konnte nicht generiert werden.'];
        $this->deductAndLog(1, 'social_post', $topic);

        return [
            'type'    => 'social_post',
            'intent'  => 'generate_instagram',
            'data'    => $result,
            'credits' => 1,
            'card'    => $this->buildActionCard('social', '📸 Instagram Post erstellt', null, $result),
        ];
    }

    private function executeEmail(array $params): array
    {
        $topic = $params['topic'] ?? 'Marketing';
        $purpose = $params['purpose'] ?? 'promotion';
        $result = $this->callAiForAction(
            "Erstelle eine fertige Marketing-E-Mail zum Thema: {$topic}\nZweck: {$purpose}\n\nAntworte als JSON: {\"subject\":\"...\",\"preview_text\":\"...\",\"body\":\"...\",\"cta_text\":\"...\",\"ps_line\":\"...\"}",
            'email'
        );

        if (!$result) return ['type' => 'error', 'message' => 'E-Mail konnte nicht generiert werden.'];
        $this->deductAndLog(1, 'email_generation', $topic);

        return [
            'type'    => 'email',
            'intent'  => 'generate_email',
            'data'    => $result,
            'credits' => 1,
            'card'    => $this->buildActionCard('email', '📧 E-Mail erstellt', null, $result),
        ];
    }

    private function executeBlog(array $params): array
    {
        $topic = $params['topic'] ?? 'Business';
        $result = $this->callAiForAction(
            "Erstelle einen vollstaendigen Blog-Artikel zum Thema: {$topic}\n\nAntworte als JSON: {\"title\":\"...\",\"meta_description\":\"...\",\"sections\":[{\"heading\":\"...\",\"content\":\"...\"}],\"word_count\":800}",
            'blog'
        );

        if (!$result) return ['type' => 'error', 'message' => 'Blog konnte nicht generiert werden.'];
        $this->deductAndLog(2, 'blog_generation', $topic);

        return [
            'type'    => 'blog',
            'intent'  => 'generate_blog',
            'data'    => $result,
            'credits' => 2,
            'card'    => $this->buildActionCard('blog', '📝 Blog-Artikel erstellt', null, $result),
        ];
    }

    private function executeContentPlan(array $params): array
    {
        $niche = $params['niche'] ?? $params['topic'] ?? 'Online Business';
        $days = (int) ($params['days'] ?? 7);
        $result = $this->callAiForAction(
            "Erstelle einen Content-Plan fuer {$days} Tage in der Nische: {$niche}\n\nAntworte als JSON: {\"plan\":[{\"day\":1,\"platform\":\"instagram\",\"type\":\"reel\",\"topic\":\"...\",\"caption_idea\":\"...\",\"hashtags\":[\"...\"]}]}",
            'content_plan'
        );

        if (!$result) return ['type' => 'error', 'message' => 'Plan konnte nicht generiert werden.'];
        $this->deductAndLog(2, 'content_plan', $niche);

        return [
            'type'    => 'content_plan',
            'intent'  => 'generate_content_plan',
            'data'    => $result,
            'credits' => 2,
            'card'    => $this->buildActionCard('plan', '📅 Content-Plan erstellt', null, $result),
        ];
    }

    private function executeVsl(array $params): array
    {
        $topic = $params['topic'] ?? 'Produkt';
        $this->deductAndLog(2, 'vsl_generation', $topic);
        return ['type' => 'vsl', 'intent' => 'generate_vsl', 'credits' => 2, 'card' => $this->buildActionCard('vsl', '🎬 VSL wird erstellt...', null, $params)];
    }

    private function executeWebinar(array $params): array
    {
        $topic = $params['topic'] ?? 'Thema';
        $this->deductAndLog(2, 'webinar_generation', $topic);
        return ['type' => 'webinar', 'intent' => 'generate_webinar', 'credits' => 2, 'card' => $this->buildActionCard('webinar', '🎤 Webinar-Skript wird erstellt...', null, $params)];
    }

    private function executeCourse(array $params): array
    {
        $topic = $params['topic'] ?? 'Thema';
        $this->deductAndLog(1, 'course_outline', $topic);
        return ['type' => 'course', 'intent' => 'generate_course_outline', 'credits' => 1, 'card' => $this->buildActionCard('course', '📚 Kurs-Outline wird erstellt...', null, $params)];
    }

    // ═══════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════

    private function callAiForAction(string $prompt, string $type): ?array
    {
        $aiService = new AiService();
        $model = $aiService->resolveModel($this->webappId, 'coaching');
        try {
            $response = $aiService->chat(
                "Du bist ein Content-Generator. Antworte NUR mit validem JSON, keine Backticks.",
                [['role' => 'user', 'content' => $prompt]],
                $model, $this->webappId, 0.7
            );
            $text = $response['content'] ?? '';
            $clean = preg_replace('/^```(?:json)?\s*/m', '', $text);
            $clean = preg_replace('/\s*```$/m', '', trim($clean));
            $parsed = json_decode($clean, true);
            if (!$parsed && preg_match('/\{[\s\S]*\}/m', $clean, $m)) {
                $parsed = json_decode($m[0], true);
            }
            return $parsed;
        } catch (\Exception $e) {
            error_log("ActionExecutor AI error [{$type}]: " . $e->getMessage());
            return null;
        }
    }

    private function getFalKey(): ?string
    {
        $key = IntegrationKeyHelper::getKey('fal', $this->webappId);
        return ($key && strlen($key) > 10) ? $key : null;
    }

    private function deductAndLog(int $amount, string $feature, string $desc): void
    {
        $this->credits->deduct($this->userId, $this->webappId, 'chat_message', "Action: {$feature} — {$desc}");
        if ($amount > 1) {
            for ($i = 1; $i < $amount; $i++) {
                $this->credits->deduct($this->userId, $this->webappId, 'chat_message', "Action: {$feature} (extra)");
            }
        }
    }

    private function buildActionCard(string $type, string $title, ?string $url = null, ?array $data = null): array
    {
        return ['type' => $type, 'title' => $title, 'url' => $url, 'data' => $data];
    }
}
