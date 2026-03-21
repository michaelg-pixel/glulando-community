<?php
/**
 * glulando.de — Bubble Chat Controller v2.4
 * v2.4: + OnboardingPromptHelper (7-Tage Onboarding-Kontext im Prompt)
 * v2.3: + ProductRecommendation
 * v2.2: + SessionContext
 * v2.1: + AgentLearningService
 * v2.0: + Mood-Detection, Churn-Alert
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\RagService;
use Glulando\Services\MemberContextService;
use Glulando\Services\CoachMemoryService;
use Glulando\Services\MoodDetectorService;
use Glulando\Services\AgentLearningService;
use Glulando\Services\SessionContextService;
use Glulando\Services\ProductRecommendationService;
use Glulando\Services\OnboardingPromptHelper;
use Glulando\Services\PushService;

class BubbleChatController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
    }

    public function message(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $msg = trim($input['message'] ?? '');
        if (empty($msg) || mb_strlen($msg) > 5000) {
            Response::error('Nachricht erforderlich (max 5000 Zeichen).', 422); return;
        }

        $cost = $this->credits->getCost('chat_message');
        $balance = $this->credits->getBalance($user->sub, $wid);
        if ($cost > 0 && $balance < $cost) {
            Response::error('Nicht genug Credits.', 402, ['required' => $cost, 'balance' => $balance]); return;
        }

        $mood = MoodDetectorService::detect($msg);
        $coach = $this->loadCoachConfig($wid);

        $recommendation = null;
        try {
            $recSvc = new ProductRecommendationService();
            $history = $this->ai->getChatHistory($wid, $user->sub, 'coach', 10);
            $recentCtx = $msg . ' ' . implode(' ', array_map(fn($h) => $h['content'], array_slice($history, -4)));
            $recommendation = $recSvc->getBestMatch($wid, $user->sub, $recentCtx);
        } catch (\Exception $e) {}

        $systemPrompt = $this->buildBubblePrompt($coach, $user->sub, $wid, $mood, $recommendation);

        $ragUsed = false;
        try {
            $rag = new RagService();
            $chunks = $rag->retrieve($wid, $msg);
            if (!empty($chunks)) { $systemPrompt .= "\n\n" . $rag->buildContextBlock($chunks); $ragUsed = true; }
        } catch (\Exception $e) {}

        $context = $input['context'] ?? [];
        if (!empty($context['page_content'])) {
            $systemPrompt .= "\n\nAKTUELLE SEITE ({$context['type'] ?? 'unbekannt'}):\n" . mb_substr(strip_tags($context['page_content']), 0, 3000);
        }

        $fullHistory = $this->ai->getChatHistory($wid, $user->sub, 'coach', 20);
        $messagesForAi = array_merge($fullHistory, [['role' => 'user', 'content' => $msg]]);

        try {
            $result = $this->ai->chat($systemPrompt, $messagesForAi, $this->ai->resolveModel($wid, 'coaching'), $wid, 0.7);
        } catch (\RuntimeException $e) {
            Response::error('KI-Fehler: ' . $e->getMessage(), 502); return;
        }

        $newBalance = $cost > 0 ? $this->credits->deduct($user->sub, $wid, 'chat_message', 'Bubble: ' . mb_substr($msg, 0, 50)) : $balance;
        $this->ai->saveMessage($wid, $user->sub, 'coach', 'user', $msg);
        $this->ai->saveMessage($wid, $user->sub, 'coach', 'assistant', $result['content'], $result['tokens_used'], $result['model']);

        $responseText = $result['content'];
        try { $responseText = (new CoachMemoryService())->extractAndSaveFromResponse($user->sub, $wid, $responseText); } catch (\Exception $e) {}
        if ($recommendation) { try { (new ProductRecommendationService())->trackRecommendationShown($wid, $user->sub, $recommendation['id'], $recommendation['relevance']); } catch (\Exception $e) {} }
        try { ProductRecommendationService::logEvent($wid, 'question_answered', $user->sub, null, 0, $cost); } catch (\Exception $e) {}

        try {
            $session = new SessionContextService();
            $session->saveLastAction($user->sub, $wid, $context['page'] ?? '/', 'bubble_chat');
            if ($this->isDeferSignal($msg)) { $task = $this->extractDeferredTask($msg); if ($task) $session->deferTask($user->sub, $wid, $task, 24); }
        } catch (\Exception $e) {}

        try { $learner = new AgentLearningService(); $topic = $this->extractTopic($msg); if ($topic) $learner->learnTopicPopularity($wid, $topic); $learner->learnMemberEngagement($wid, $user->sub, 'bubble_chat'); } catch (\Exception $e) {}
        if (MoodDetectorService::shouldAlertAdmin($mood['mood'], $mood['score'])) { $this->sendChurnAlert($wid, $user->sub, $msg); }

        Response::success([
            'message' => $responseText, 'model' => $result['model'], 'tokens' => $result['tokens_used'],
            'rag_used' => $ragUsed, 'mood' => $mood['mood'], 'coach_name' => $coach['name'],
            'credits' => ['used' => $cost, 'balance' => $newBalance],
        ]);
    }

    private function loadCoachConfig(int $wid): array
    {
        $w = $this->db->queryOne("SELECT name, bubble_coach_name, coaching_style FROM webapps WHERE id = ?", [$wid]);
        $name = 'KI-Coach'; $style = 'motivierend';
        if ($w) { $name = $w->bubble_coach_name ?: $w->name ?: 'KI-Coach'; $style = $w->coaching_style ?: 'motivierend'; }
        $settings = $this->ai->getWebappAiSettings($wid);
        return [
            'name' => $name, 'style' => $style,
            'persona' => ($settings && !empty($settings->agent_persona)) ? $settings->agent_persona : '',
            'base_prompt' => ($settings && !empty($settings->base_prompt)) ? $settings->base_prompt : '',
        ];
    }

    private function buildBubblePrompt(array $coach, int $userId, int $wid, array $mood, ?array $recommendation = null): string
    {
        $name = $coach['name'];
        $styleInstr = match($coach['style']) {
            'sachlich'=>'Sachlich, klar.','provokant'=>'Direkt, herausfordernd.','empathisch'=>'Zuhoeren, Verstaendnis.',
            'direkt'=>'Zum Punkt, klare Anweisungen.',default=>'Motivierend, kleine Siege feiern.',
        };

        $parts = [];
        $parts[] = "Du bist {$name} — persoenlicher Coach. Sprich als {$name}. Deutsch, du/dein.\nStil: {$styleInstr}";
        if (!empty($coach['persona'])) $parts[] = "PERSOENLICHKEIT:\n" . $coach['persona'];
        if (!empty($coach['base_prompt'])) $parts[] = $coach['base_prompt'];
        if (!empty($mood['prompt_hint'])) $parts[] = $mood['prompt_hint'];

        // Onboarding-Kontext (wenn Member in 7-Tage-Sequenz)
        try { $ob = OnboardingPromptHelper::getPromptBlock($userId, $wid); if ($ob) $parts[] = $ob; } catch (\Exception $e) {}

        try { $lb = (new AgentLearningService())->getPromptBlock($wid); if ($lb) $parts[] = $lb; } catch (\Exception $e) {}
        try { $sb = (new SessionContextService())->getPromptBlock($userId, $wid); if ($sb) $parts[] = $sb; } catch (\Exception $e) {}
        try { $mb = (new MemberContextService())->getContextBlock($userId, $wid); if ($mb) $parts[] = $mb; } catch (\Exception $e) {}

        if ($recommendation && !in_array($mood['mood'], ['churn', 'frustration'])) {
            $parts[] = (new ProductRecommendationService())->getRecommendationPromptBlock($recommendation);
        }

        $un = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$userId]);
        $parts[] = "Sprichst mit: " . ($un->first_name ?? $un->name ?? 'User') . ". Mit Namen ansprechen.";
        $parts[] = "Credits: " . $this->credits->getBalance($userId, $wid);
        $parts[] = "BUBBLE-REGELN:\n- Kurz (100-250 Woerter), Chat-Format.\n- Konkrete naechste Schritte.\n- Lektionen mit Titel empfehlen.\n- Ehrlich wenn du es nicht weisst.\n- Credits nur erwaehnen wenn gefragt oder <5.";

        return implode("\n\n---\n\n", $parts);
    }

    private function isDeferSignal(string $msg): bool
    {
        $lower = mb_strtolower($msg);
        foreach (['spaeter','morgen','naechste woche','mach ich noch','hab gerade keine zeit','nicht jetzt','ein andermal','gleich','irgendwann'] as $s) { if (mb_strpos($lower, $s) !== false) return true; }
        return false;
    }

    private function extractDeferredTask(string $msg): ?string
    {
        $clean = preg_replace('/\b(spaeter|morgen|naechste woche|mach ich noch|gleich|irgendwann)\b/i', '', $msg);
        $clean = trim(preg_replace('/\s+/', ' ', $clean));
        return mb_strlen($clean) > 5 ? mb_substr($clean, 0, 200) : null;
    }

    private function extractTopic(string $msg): ?string
    {
        $lower = mb_strtolower($msg);
        $topics = ['ernaehrung'=>['ernaehrung','essen','kalorien','protein','abnehmen'],'training'=>['training','workout','sport','fitness'],'mindset'=>['mindset','motivation','angst','zweifel'],'business'=>['business','umsatz','kunden','marketing','funnel'],'technik'=>['technik','tool','software','website']];
        foreach ($topics as $topic => $kws) { foreach ($kws as $kw) { if (mb_strpos($lower, $kw) !== false) return $topic; } }
        return null;
    }

    private function sendChurnAlert(int $wid, int $userId, string $msg): void
    {
        try {
            $member = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$userId]);
            $mn = $member->first_name ?? $member->name ?? 'Unbekannt';
            $admins = $this->db->query("SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 3", [$wid]);
            foreach ($admins as $a) { $this->db->insert("INSERT INTO notifications (webapp_id, user_id, type, title, message, created_at) VALUES (?, ?, 'churn_alert', ?, ?, NOW())", [$wid, $a->id, "Churn: {$mn}", mb_substr($msg, 0, 120)]); }
        } catch (\Exception $e) {}
    }
}
