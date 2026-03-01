<?php
/**
 * glulando.de — Content Generator Controller v2
 * KI-Content-Generator: fal.ai (primaer) + Gemini + Claude + OpenAI
 * 
 * TEXT-Generierung:
 * POST /api/v1/admin/generate/webinar     → Webinar-Skript + Struktur
 * POST /api/v1/admin/generate/course      → Kurs-Outline + Kapitel-Skripte
 * POST /api/v1/admin/generate/vsl         → VSL-Skript + Headline + CTA
 * POST /api/v1/admin/generate/landing     → Landing Page Texte
 * POST /api/v1/admin/generate/emails      → Email-Sequenz
 * 
 * BILD-Generierung (fal.ai):
 * POST /api/v1/admin/generate/image       → Thumbnail, Hero-Bild
 * 
 * VIDEO-Upload (Bunny.net):
 * POST /api/v1/admin/generate/upload-video → Video zu Bunny hochladen
 * GET  /api/v1/admin/generate/video-status/{id} → Bunny Video-Status
 * 
 * HISTORY:
 * GET  /api/v1/admin/generate/jobs        → Generierungs-History
 * GET  /api/v1/admin/generate/jobs/{id}   → Job-Detail
 * 
 * Provider-Reihenfolge Text: fal.ai → Gemini → Claude → OpenAI
 * Provider Bild: fal.ai (Flux)
 * Provider Video-Hosting: Bunny.net Stream
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FalAiService;
use Glulando\Services\BunnyService;

class ContentGeneratorController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // WEBINAR GENERATOR
    // ═══════════════════════════════════════════════════════════

    public function generateWebinar(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) { Response::error('Thema ist erforderlich.', 422); }

        $duration = (int) ($input['duration_minutes'] ?? 30);
        $style = $input['style'] ?? 'educational';
        $niche = $input['niche'] ?? '';
        $language = $input['language'] ?? 'de';

        $systemPrompt = $this->buildSystemPrompt('webinar', $language);
        $userPrompt = "Erstelle ein vollstaendiges Webinar zum Thema: \"{$topic}\"

Dauer: ca. {$duration} Minuten
Stil: {$style}
" . ($niche ? "Nische/Zielgruppe: {$niche}\n" : "") . "

Antworte NUR mit einem JSON-Objekt (ohne Markdown-Backticks) mit folgender Struktur:
{
  \"title\": \"Webinar-Titel (catchy, neugierig machend)\",
  \"description\": \"Kurze Beschreibung (2-3 Saetze, macht Lust auf mehr)\",
  \"type\": \"evergreen\",
  \"duration_minutes\": {$duration},
  \"structure\": [
    {\"minute\": 0, \"section\": \"Begruessung\", \"content\": \"Was hier passiert...\", \"notes\": \"Tipp\"},
    {\"minute\": 5, \"section\": \"Problem\", \"content\": \"...\", \"notes\": \"...\"}
  ],
  \"cta_text\": \"Handlungsaufforderung\",
  \"cta_button_text\": \"Button-Text\",
  \"cta_timestamp\": Sekunde_wann_CTA_erscheint,
  \"offer_title\": \"Angebots-Titel\",
  \"offer_price\": \"z.B. 297\",
  \"chat_messages\": [
    {\"minute\": 2, \"name\": \"Lisa M.\", \"message\": \"Genau mein Thema!\"},
    {\"minute\": 5, \"name\": \"Thomas K.\", \"message\": \"Mega spannend\"}
  ],
  \"exit_popup_text\": \"Warte! Bevor du gehst...\"
}";

        $result = $this->callAI($webapp, $systemPrompt, $userPrompt);

        if (!$result['success']) {
            $this->logJob($webapp->id, $user->sub, 'webinar', $input, null, 'failed', $result['error']);
            Response::error('Generierung fehlgeschlagen: ' . $result['error'], 500);
        }

        $parsed = $this->parseJsonResponse($result['content']);
        $credits = $duration <= 30 ? 2 : 3;
        $this->deductCredits($webapp->id, $credits, 'webinar_structure');

        $jobId = $this->logJob($webapp->id, $user->sub, 'webinar', $input, $parsed, 'completed', null, $credits, $result['provider'], $result['model']);

        Response::success([
            'job_id' => $jobId,
            'content' => $parsed,
            'credits_used' => $credits,
            'provider' => $result['provider'],
        ], 'Webinar-Inhalt generiert.');
    }

    // ═══════════════════════════════════════════════════════════
    // KURS GENERATOR
    // ═══════════════════════════════════════════════════════════

    public function generateCourse(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) { Response::error('Thema ist erforderlich.', 422); }

        $chapters = max(3, min(15, (int) ($input['chapters'] ?? 5)));
        $level = $input['level'] ?? 'beginner';
        $niche = $input['niche'] ?? '';
        $language = $input['language'] ?? 'de';

        $systemPrompt = $this->buildSystemPrompt('course', $language);
        $userPrompt = "Erstelle einen vollstaendigen Videokurs zum Thema: \"{$topic}\"

Anzahl Kapitel: {$chapters}
Level: {$level}
" . ($niche ? "Nische/Zielgruppe: {$niche}\n" : "") . "

Antworte NUR mit einem JSON-Objekt (ohne Markdown-Backticks):
{
  \"title\": \"Kurs-Titel\",
  \"description\": \"Kursbeschreibung (3-4 Saetze)\",
  \"category\": \"Kategorie\",
  \"access_level\": \"member\",
  \"chapters\": [
    {\"title\": \"Kapitel 1: Einfuehrung\", \"description\": \"Was der Zuschauer lernt\", \"duration_minutes\": 10, \"script_outline\": \"Stichpunkte\", \"is_free_preview\": true}
  ],
  \"learning_outcomes\": [\"Outcome 1\", \"Outcome 2\"],
  \"target_audience\": \"Fuer wen ist der Kurs\"
}";

        $result = $this->callAI($webapp, $systemPrompt, $userPrompt);

        if (!$result['success']) {
            $this->logJob($webapp->id, $user->sub, 'course', $input, null, 'failed', $result['error']);
            Response::error('Generierung fehlgeschlagen: ' . $result['error'], 500);
        }

        $parsed = $this->parseJsonResponse($result['content']);
        $credits = 1;
        $this->deductCredits($webapp->id, $credits, 'course_structure');
        $jobId = $this->logJob($webapp->id, $user->sub, 'course', $input, $parsed, 'completed', null, $credits, $result['provider'], $result['model']);

        Response::success(['job_id' => $jobId, 'content' => $parsed, 'credits_used' => $credits, 'provider' => $result['provider']], 'Kurs-Inhalt generiert.');
    }

    // ═══════════════════════════════════════════════════════════
    // VSL GENERATOR
    // ═══════════════════════════════════════════════════════════

    public function generateVsl(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) { Response::error('Thema/Produkt ist erforderlich.', 422); }

        $product = $input['product'] ?? $topic;
        $price = $input['price'] ?? '';
        $niche = $input['niche'] ?? '';
        $language = $input['language'] ?? 'de';

        $systemPrompt = $this->buildSystemPrompt('vsl', $language);
        $userPrompt = "Erstelle einen conversion-optimierten VSL fuer: \"{$topic}\"
" . ($product !== $topic ? "Produkt: {$product}\n" : "") .
($price ? "Preis: {$price}\n" : "") .
($niche ? "Nische/Zielgruppe: {$niche}\n" : "") . "
Antworte NUR mit einem JSON-Objekt (ohne Markdown-Backticks):
{
  \"title\": \"Interner Titel\",
  \"headline\": \"Headline ueber dem Video\",
  \"subheadline\": \"Sub-Headline\",
  \"script\": {\"hook\": \"...\", \"problem\": \"...\", \"agitate\": \"...\", \"solution\": \"...\", \"proof\": \"...\", \"offer\": \"...\", \"close\": \"...\"},
  \"cta_text\": \"Jetzt sichern\",
  \"cta_timestamp_seconds\": 300,
  \"countdown_minutes\": 15,
  \"exit_popup_text\": \"Warte! Sonder-Angebot...\",
  \"background_color\": \"#0a0a0a\",
  \"text_color\": \"#ffffff\"
}";

        $result = $this->callAI($webapp, $systemPrompt, $userPrompt);

        if (!$result['success']) {
            $this->logJob($webapp->id, $user->sub, 'vsl', $input, null, 'failed', $result['error']);
            Response::error('Generierung fehlgeschlagen: ' . $result['error'], 500);
        }

        $parsed = $this->parseJsonResponse($result['content']);
        $credits = 1;
        $this->deductCredits($webapp->id, $credits, 'vsl_script');
        $jobId = $this->logJob($webapp->id, $user->sub, 'vsl', $input, $parsed, 'completed', null, $credits, $result['provider'], $result['model']);

        Response::success(['job_id' => $jobId, 'content' => $parsed, 'credits_used' => $credits, 'provider' => $result['provider']], 'VSL-Inhalt generiert.');
    }

    // ═══════════════════════════════════════════════════════════
    // LANDING PAGE GENERATOR
    // ═══════════════════════════════════════════════════════════

    public function generateLanding(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) { Response::error('Thema ist erforderlich.', 422); }

        $pageType = $input['page_type'] ?? 'salespage';
        $price = $input['price'] ?? '';
        $niche = $input['niche'] ?? '';
        $language = $input['language'] ?? 'de';

        $typeLabels = ['salespage' => 'Verkaufsseite', 'optin' => 'Opt-in Seite', 'thankyou' => 'Danke-Seite', 'vsl_page' => 'VSL Landing Page', 'funnel' => 'Funnel-Seite'];

        $systemPrompt = $this->buildSystemPrompt('landing', $language);
        $userPrompt = "Erstelle eine professionelle " . ($typeLabels[$pageType] ?? 'Landing Page') . " fuer: \"{$topic}\"
Seitentyp: {$pageType}
" . ($price ? "Preis: {$price}\n" : "") . ($niche ? "Nische: {$niche}\n" : "") . "
Antworte NUR mit JSON:
{\"title\":\"...\",\"page_type\":\"{$pageType}\",\"headline\":\"...\",\"subheadline\":\"...\",\"body_html\":\"<p>...</p>\",\"cta_text\":\"...\",\"cta_color\":\"#FF6B00\",\"meta_title\":\"...\",\"meta_description\":\"...\",\"template\":\"modern\",\"primary_color\":\"#2563eb\",\"optin_enabled\":" . ($pageType === 'optin' ? 'true' : 'false') . ",\"optin_headline\":\"...\",\"optin_button_text\":\"...\"}";

        $result = $this->callAI($webapp, $systemPrompt, $userPrompt);

        if (!$result['success']) {
            $this->logJob($webapp->id, $user->sub, 'landing_page', $input, null, 'failed', $result['error']);
            Response::error('Generierung fehlgeschlagen: ' . $result['error'], 500);
        }

        $parsed = $this->parseJsonResponse($result['content']);
        $credits = $pageType === 'salespage' || $pageType === 'funnel' ? 2 : 1;
        $this->deductCredits($webapp->id, $credits, $pageType === 'salespage' ? 'web_salespage' : 'web_optin');
        $jobId = $this->logJob($webapp->id, $user->sub, 'landing_page', $input, $parsed, 'completed', null, $credits, $result['provider'], $result['model']);

        Response::success(['job_id' => $jobId, 'content' => $parsed, 'credits_used' => $credits, 'provider' => $result['provider']], 'Landing Page generiert.');
    }

    // ═══════════════════════════════════════════════════════════
    // EMAIL SEQUENCE GENERATOR
    // ═══════════════════════════════════════════════════════════

    public function generateEmails(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) { Response::error('Thema ist erforderlich.', 422); }

        $count = max(3, min(10, (int) ($input['email_count'] ?? 7)));
        $purpose = $input['purpose'] ?? 'nurture';
        $product = $input['product'] ?? '';
        $language = $input['language'] ?? 'de';

        $systemPrompt = $this->buildSystemPrompt('email', $language);
        $userPrompt = "Erstelle eine Email-Sequenz ({$count} Emails) zum Thema: \"{$topic}\"
Zweck: {$purpose}" . ($product ? "\nProdukt: {$product}" : "") . "
Antworte NUR mit JSON:
{\"sequence_name\":\"...\",\"purpose\":\"{$purpose}\",\"emails\":[{\"day\":0,\"subject\":\"...\",\"preview_text\":\"...\",\"body_html\":\"<p>...</p>\",\"cta_text\":\"...\",\"goal\":\"...\"}],\"tips\":\"...\"}";

        $result = $this->callAI($webapp, $systemPrompt, $userPrompt);

        if (!$result['success']) {
            $this->logJob($webapp->id, $user->sub, 'email_sequence', $input, null, 'failed', $result['error']);
            Response::error('Generierung fehlgeschlagen: ' . $result['error'], 500);
        }

        $parsed = $this->parseJsonResponse($result['content']);
        $credits = max(1, (int) ceil($count / 3));
        $this->deductCredits($webapp->id, $credits, 'email_sequence');
        $jobId = $this->logJob($webapp->id, $user->sub, 'email_sequence', $input, $parsed, 'completed', null, $credits, $result['provider'], $result['model']);

        Response::success(['job_id' => $jobId, 'content' => $parsed, 'credits_used' => $credits, 'provider' => $result['provider']], 'Email-Sequenz generiert.');
    }

    // ═══════════════════════════════════════════════════════════
    // BILD-GENERIERUNG (fal.ai Flux)
    // ═══════════════════════════════════════════════════════════

    public function generateImage(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $prompt = trim($input['prompt'] ?? '');
        $purpose = $input['purpose'] ?? 'thumbnail'; // thumbnail, hero, social, custom
        $title = $input['title'] ?? '';

        if (empty($prompt) && empty($title)) {
            Response::error('Prompt oder Titel ist erforderlich.', 422);
        }

        $fal = $this->getFalService($webapp->id);
        if (!$fal) {
            Response::error('fal.ai API-Key nicht konfiguriert. Bitte unter Einstellungen > API-Keys eintragen.', 422);
        }

        // Auto-Prompt wenn nur Titel gegeben
        if (empty($prompt) && $title) {
            switch ($purpose) {
                case 'thumbnail':
                    $result = $fal->generateThumbnail($title);
                    break;
                case 'hero':
                    $result = $fal->generateHeroImage($title);
                    break;
                default:
                    $result = $fal->generateImage("Professional image for: {$title}", [
                        'size' => $input['size'] ?? 'landscape_16_9',
                    ]);
            }
        } else {
            $result = $fal->generateImage($prompt, [
                'model' => $input['model'] ?? 'fal-ai/flux/schnell',
                'size' => $input['size'] ?? 'landscape_16_9',
                'count' => min(4, (int) ($input['count'] ?? 1)),
            ]);
        }

        if (!$result['success']) {
            $this->logJob($webapp->id, $user->sub, 'image', $input, null, 'failed', $result['error']);
            Response::error('Bild-Generierung fehlgeschlagen: ' . $result['error'], 500);
        }

        // Bild-URLs extrahieren
        $images = $result['data']['images'] ?? [];
        $imageUrls = array_map(fn($img) => $img['url'] ?? $img, $images);

        $credits = 1;
        $this->deductCredits($webapp->id, $credits, 'image_generation');

        $jobId = $this->logJob($webapp->id, $user->sub, 'image', $input, ['images' => $imageUrls, 'purpose' => $purpose], 'completed', null, $credits, 'fal.ai', $input['model'] ?? 'flux/schnell');

        Response::success([
            'job_id' => $jobId,
            'images' => $imageUrls,
            'purpose' => $purpose,
            'credits_used' => $credits,
            'provider' => 'fal.ai',
        ], 'Bild generiert.');
    }

    // ═══════════════════════════════════════════════════════════
    // VIDEO UPLOAD (Bunny.net)
    // ═══════════════════════════════════════════════════════════

    public function uploadVideo(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $videoUrl = trim($input['video_url'] ?? '');
        $title = trim($input['title'] ?? 'Untitled Video');
        $collection = $input['collection'] ?? '';

        if (empty($videoUrl)) {
            Response::error('Video-URL ist erforderlich.', 422);
        }

        $bunny = BunnyService::fromWebApp($webapp->id);
        if (!$bunny) {
            Response::error('Bunny.net nicht konfiguriert. Bitte API-Key und Library-ID unter Einstellungen eintragen.', 422);
        }

        $result = $bunny->uploadFromUrl($videoUrl, $title, $collection);

        if (!$result['success']) {
            Response::error('Video-Upload fehlgeschlagen: ' . ($result['error'] ?? 'Unbekannter Fehler'), 500);
        }

        Response::success([
            'video_id' => $result['video_id'],
            'title' => $result['title'],
            'status' => $result['status'],
            'embed_url' => $result['embed_url'],
            'stream_url' => $result['stream_url'],
            'thumbnail_url' => $result['thumbnail_url'],
        ], 'Video wird verarbeitet.');
    }

    public function videoStatus(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $videoId = $params['id'] ?? '';

        if (empty($videoId)) { Response::error('Video-ID erforderlich.', 422); }

        $bunny = BunnyService::fromWebApp($webapp->id);
        if (!$bunny) { Response::error('Bunny.net nicht konfiguriert.', 422); }

        $result = $bunny->getVideoStatus($videoId);
        if (!$result['success']) {
            Response::error('Status-Abfrage fehlgeschlagen: ' . ($result['error'] ?? ''), 500);
        }

        Response::success($result);
    }

    // ═══════════════════════════════════════════════════════════
    // JOBS HISTORY
    // ═══════════════════════════════════════════════════════════

    public function jobs(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $jobs = $this->db->query(
            "SELECT id, content_type, status, credits_used, ai_provider, ai_model,
                    created_at, completed_at,
                    JSON_UNQUOTE(JSON_EXTRACT(result, '$.title')) as result_title
             FROM content_generation_jobs
             WHERE webapp_id = ?
             ORDER BY created_at DESC LIMIT 50",
            [$webapp->id]
        );

        Response::success(['jobs' => $jobs, 'count' => count($jobs)]);
    }

    public function jobDetail(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $jobId = (int) ($params['id'] ?? 0);

        $job = $this->db->queryOne(
            "SELECT * FROM content_generation_jobs WHERE id = ? AND webapp_id = ?",
            [$jobId, $webapp->id]
        );

        if (!$job) { Response::error('Job nicht gefunden.', 404); }

        Response::success([
            'job' => [
                'id' => $job->id, 'content_type' => $job->content_type,
                'prompt' => $job->prompt, 'parameters' => json_decode($job->parameters, true),
                'result' => json_decode($job->result, true), 'status' => $job->status,
                'credits_used' => (int) $job->credits_used, 'ai_provider' => $job->ai_provider,
                'ai_model' => $job->ai_model, 'error_message' => $job->error_message,
                'created_at' => $job->created_at, 'completed_at' => $job->completed_at,
            ],
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // AI CALL ENGINE — fal.ai FIRST
    // ═══════════════════════════════════════════════════════════

    private function callAI(object $webapp, string $systemPrompt, string $userPrompt): array
    {
        $keys = $this->loadApiKeys($webapp->id);
        $providers = $this->resolveProviders($keys);

        foreach ($providers as $provider) {
            $result = $this->callProvider($provider['name'], $provider['key'], $provider['model'], $systemPrompt, $userPrompt);
            if ($result['success']) {
                return array_merge($result, ['provider' => $provider['name'], 'model' => $provider['model']]);
            }
        }

        return ['success' => false, 'error' => 'Kein KI-Provider verfuegbar. Bitte API-Keys konfigurieren (fal.ai, Gemini, Claude oder OpenAI).'];
    }

    private function loadApiKeys(int $webappId): ?object
    {
        // Primaer: webapp_api_configs
        $keys = $this->db->queryOne(
            "SELECT fal_api_key, gemini_api_key, claude_api_key, openai_api_key,
                    bunny_api_key, bunny_library_id, bunny_cdn_url
             FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );

        if ($keys) return $keys;

        // Fallback: webapp_settings (alte Tabelle)
        $keys = $this->db->queryOne(
            "SELECT gemini_api_key, claude_api_key, openai_api_key
             FROM webapp_settings WHERE webapp_id = ?",
            [$webappId]
        );

        if ($keys) return $keys;

        // Fallback: Platform-Level Keys zusammenbauen
        $platform = $this->db->query(
            "SELECT `key`, `value` FROM platform_settings WHERE `key` IN ('fal_api_key', 'gemini_api_key', 'claude_api_key', 'openai_api_key')"
        );
        $obj = new \stdClass();
        foreach ($platform as $p) { $obj->{$p->key} = $p->value; }
        return $obj;
    }

    private function resolveProviders(?object $keys): array
    {
        $providers = [];

        // ★ fal.ai FIRST (AnyLLM Endpoint — guenstig, schnell)
        $falKey = $keys->fal_api_key ?? null;
        if ($falKey && strlen($falKey) > 10) {
            $providers[] = ['name' => 'fal', 'key' => $falKey, 'model' => 'fal-ai/any-llm'];
        }

        // Gemini (direkt, guenstig)
        $geminiKey = $keys->gemini_api_key ?? null;
        if ($geminiKey && strlen($geminiKey) > 10) {
            $providers[] = ['name' => 'gemini', 'key' => $geminiKey, 'model' => 'gemini-2.0-flash'];
        }

        // Claude
        $claudeKey = $keys->claude_api_key ?? null;
        if ($claudeKey && strlen($claudeKey) > 10) {
            $providers[] = ['name' => 'claude', 'key' => $claudeKey, 'model' => 'claude-sonnet-4-5-20250929'];
        }

        // OpenAI
        $openaiKey = $keys->openai_api_key ?? null;
        if ($openaiKey && strlen($openaiKey) > 10) {
            $providers[] = ['name' => 'openai', 'key' => $openaiKey, 'model' => 'gpt-4o-mini'];
        }

        return $providers;
    }

    private function callProvider(string $name, string $key, string $model, string $system, string $user): array
    {
        return match ($name) {
            'fal' => $this->callFal($key, $system, $user),
            'gemini' => $this->callGemini($key, $model, $system, $user),
            'claude' => $this->callClaude($key, $model, $system, $user),
            'openai' => $this->callOpenAI($key, $model, $system, $user),
            default => ['success' => false, 'error' => "Unbekannter Provider: {$name}"],
        };
    }

    // ─── fal.ai AnyLLM ─────────────────────────────────────

    private function callFal(string $key, string $system, string $userMsg): array
    {
        $url = 'https://fal.run/fal-ai/any-llm';

        $payload = [
            'model' => 'google/gemini-flash-2.0',
            'prompt' => $userMsg,
            'system_prompt' => $system,
        ];

        $headers = [
            'Authorization: Key ' . $key,
            'Content-Type: application/json',
        ];

        $response = $this->httpPost($url, $payload, $headers);
        if (!$response['success']) return $response;

        $data = json_decode($response['body'], true);
        $text = $data['output'] ?? null;

        if (!$text) return ['success' => false, 'error' => 'Keine Antwort von fal.ai'];
        return ['success' => true, 'content' => $text];
    }

    // ─── Gemini ─────────────────────────────────────────────

    private function callGemini(string $key, string $model, string $system, string $userMsg): array
    {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}";

        $payload = [
            'system_instruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $userMsg]]]],
            'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 4096, 'responseMimeType' => 'application/json'],
        ];

        $response = $this->httpPost($url, $payload);
        if (!$response['success']) return $response;

        $data = json_decode($response['body'], true);
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;

        if (!$text) return ['success' => false, 'error' => 'Keine Antwort von Gemini'];
        return ['success' => true, 'content' => $text];
    }

    // ─── Claude ─────────────────────────────────────────────

    private function callClaude(string $key, string $model, string $system, string $userMsg): array
    {
        $url = 'https://api.anthropic.com/v1/messages';

        $payload = ['model' => $model, 'max_tokens' => 4096, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $userMsg]]];
        $headers = ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'Content-Type: application/json'];

        $response = $this->httpPost($url, $payload, $headers);
        if (!$response['success']) return $response;

        $data = json_decode($response['body'], true);
        $text = $data['content'][0]['text'] ?? null;

        if (!$text) return ['success' => false, 'error' => 'Keine Antwort von Claude'];
        return ['success' => true, 'content' => $text];
    }

    // ─── OpenAI ─────────────────────────────────────────────

    private function callOpenAI(string $key, string $model, string $system, string $userMsg): array
    {
        $url = 'https://api.openai.com/v1/chat/completions';

        $payload = ['model' => $model, 'max_tokens' => 4096, 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $userMsg]], 'response_format' => ['type' => 'json_object']];
        $headers = ['Authorization: Bearer ' . $key, 'Content-Type: application/json'];

        $response = $this->httpPost($url, $payload, $headers);
        if (!$response['success']) return $response;

        $data = json_decode($response['body'], true);
        $text = $data['choices'][0]['message']['content'] ?? null;

        if (!$text) return ['success' => false, 'error' => 'Keine Antwort von OpenAI'];
        return ['success' => true, 'content' => $text];
    }

    // ═══════════════════════════════════════════════════════════
    // SYSTEM PROMPTS
    // ═══════════════════════════════════════════════════════════

    private function buildSystemPrompt(string $type, string $lang = 'de'): string
    {
        $langNote = $lang === 'de'
            ? 'Antworte auf Deutsch. Verwende professionelle aber verstaendliche Sprache.'
            : 'Respond in English. Use professional but accessible language.';

        $base = "Du bist ein erfahrener Online-Marketing-Experte und Content-Ersteller. {$langNote}
Deine Aufgabe: Erstelle hochwertige, conversion-optimierte Inhalte.
WICHTIG: Antworte NUR mit validem JSON — kein Markdown, keine Backticks, kein zusaetzlicher Text.";

        $specific = match ($type) {
            'webinar' => "\nDu erstellst Webinar-Inhalte im EverWebinar-Stil. Fokus auf Engagement, Storytelling und klare CTAs. Chat-Nachrichten sollen realistisch wirken (deutsche Vornamen + Nachnamen-Initial).",
            'course' => "\nDu erstellst strukturierte Video-Kurse. Jedes Kapitel hat klare Lernziele. Erste Lektion ist immer als Gratis-Vorschau markiert. Praxisnahe Beispiele sind Pflicht.",
            'vsl' => "\nDu erstellst Video Sales Letters nach dem bewaehrten AIDA/PAS-Framework. Starker Hook, emotionale Problemdarstellung, klare Loesung, Social Proof, urgenter Abschluss.",
            'landing' => "\nDu erstellst Landing Pages die konvertieren. Starke Headlines (max 10 Worte), benefit-orientiert, emotionale Trigger. Body als sauberes HTML.",
            'email' => "\nDu erstellst Email-Sequenzen die oeffnen und konvertieren. Betreffzeilen: kurz, neugierig, persoenlich. Emails: Story-basiert, eine CTA pro Email, P.S.-Zeile.",
            default => '',
        };

        return $base . $specific;
    }

    // ═══════════════════════════════════════════════════════════
    // SERVICE FACTORIES
    // ═══════════════════════════════════════════════════════════

    private function getFalService(int $webappId): ?FalAiService
    {
        $keys = $this->loadApiKeys($webappId);
        $falKey = $keys->fal_api_key ?? null;

        if (!$falKey || strlen($falKey) < 10) {
            // Fallback: Platform-Key
            $platform = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'fal_api_key'");
            $falKey = $platform->value ?? null;
        }

        if (!$falKey || strlen($falKey) < 10) return null;

        return new FalAiService($falKey);
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

    private function parseJsonResponse(string $content): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', $content);
        $clean = preg_replace('/\s*```$/m', '', $clean);
        $clean = trim($clean);

        $parsed = json_decode($clean, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            if (preg_match('/\{[\s\S]*\}/m', $clean, $matches)) {
                $parsed = json_decode($matches[0], true);
            }
        }
        return $parsed;
    }

    private function httpPost(string $url, array $payload, array $extraHeaders = []): array
    {
        $headers = array_merge(['Content-Type: application/json'], $extraHeaders);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) return ['success' => false, 'error' => "cURL: {$error}"];
        if ($httpCode >= 400) {
            $errData = json_decode($body, true);
            $errMsg = $errData['detail'] ?? $errData['error']['message'] ?? $errData['error'] ?? $errData['message'] ?? "HTTP {$httpCode}";
            return ['success' => false, 'error' => "API ({$httpCode}): {$errMsg}"];
        }

        return ['success' => true, 'body' => $body];
    }

    private function deductCredits(int $webappId, int $amount, string $featureKey): void
    {
        try {
            $balance = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
            if ($balance && (int) $balance->balance >= $amount) {
                $this->db->execute("UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?", [$amount, $webappId]);
                $this->db->insert("INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())",
                    [$webappId, -$amount, $featureKey, (int) $balance->balance - $amount]);
            }
        } catch (\Exception $e) { /* Credit-System noch nicht aktiv */ }
    }

    private function logJob(int $webappId, int $userId, string $type, array $input, ?array $result, string $status, ?string $error = null, int $credits = 0, ?string $provider = null, ?string $model = null): int
    {
        return $this->db->insert(
            "INSERT INTO content_generation_jobs (webapp_id, user_id, content_type, prompt, parameters, result, status, credits_used, ai_provider, ai_model, error_message, started_at, completed_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), " . ($status === 'completed' ? "NOW()" : "NULL") . ", NOW())",
            [$webappId, $userId, $type, $input['topic'] ?? $input['prompt'] ?? json_encode($input), json_encode($input), $result ? json_encode($result) : null, $status, $credits, $provider, $model, $error]
        );
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $user): object { $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine aktive WebApp gefunden.', 404); exit; } return $w; }
    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
