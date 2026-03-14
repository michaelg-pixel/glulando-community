<?php
/**
 * glulando.de — Content Generator Controller v2.3
 * v2.3: ★ Skills-Integration via SkillPromptHelper in alle Generatoren
 * v2.2: Webinar-Prompt generiert ALLE Felder
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FalAiService;
use Glulando\Services\BunnyService;
use Glulando\Services\AiKeyResolver;
use Glulando\Services\SkillPromptHelper;

class ContentGeneratorController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function generateWebinar(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $input = $this->getJsonInput();
        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) { Response::error('Thema ist erforderlich.', 422); }
        $duration = (int) ($input['duration_minutes'] ?? 30); $style = $input['style'] ?? 'educational'; $niche = $input['niche'] ?? ''; $language = $input['language'] ?? 'de';
        $durationSec = $duration * 60; $ctaAt = (int) round($durationSec * 0.7); $scarcityAt = (int) round($durationSec * 0.75);

        $systemPrompt = $this->buildSystemPrompt('webinar', $language, $webapp->id);
        $userPrompt = "Erstelle ein VOLLSTAENDIGES Webinar zum Thema: \"{$topic}\"
Dauer: ca. {$duration} Minuten ({$durationSec} Sekunden)
Stil: {$style}" . ($niche ? "\nNische/Zielgruppe: {$niche}" : "") . "

Generiere ALLE Felder komplett. CTA bei ca. Sekunde {$ctaAt}. Mindestens 10 Chat-Nachrichten ueber die gesamte Laufzeit.

Antworte NUR mit JSON:
{\"title\":\"...\",\"description\":\"...\",\"type\":\"evergreen\",\"duration_minutes\":{$duration},\"structure\":[{\"minute\":0,\"section\":\"...\",\"content\":\"...\",\"notes\":\"...\"}],\"cta_text\":\"...\",\"cta_button_text\":\"...\",\"cta_timestamp\":{$ctaAt},\"offer_title\":\"...\",\"offer_price\":\"...\",\"offer_timestamp\":{$ctaAt},\"fake_viewer_count\":120,\"fake_viewer_growth\":0.15,\"scarcity_text\":\"...\",\"scarcity_at_second\":{$scarcityAt},\"seats_total\":50,\"seats_display\":47,\"chat_messages\":[{\"show_at_second\":15,\"name\":\"Lisa M.\",\"message\":\"...\"}],\"exit_popup_text\":\"...\"}";

        $result = $this->callAI($webapp, $systemPrompt, $userPrompt);
        if (!$result['success']) { $this->logJob($webapp->id, $user->sub, 'webinar', $input, null, 'failed', $result['error']); Response::error('Fehler: ' . $result['error'], 500); }
        $parsed = $this->parseJsonResponse($result['content']); $credits = $duration <= 30 ? 2 : 3;
        $this->deductCredits($webapp->id, $credits, 'webinar_structure');
        $jobId = $this->logJob($webapp->id, $user->sub, 'webinar', $input, $parsed, 'completed', null, $credits, $result['provider'], $result['model']);
        Response::success(['job_id' => $jobId, 'content' => $parsed, 'credits_used' => $credits, 'provider' => $result['provider']], 'Webinar-Inhalt generiert.');
    }

    public function generateCourse(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $input = $this->getJsonInput();
        $topic = trim($input['topic'] ?? ''); if (empty($topic)) { Response::error('Thema ist erforderlich.', 422); }
        $chapters = max(3, min(15, (int) ($input['chapters'] ?? 5))); $level = $input['level'] ?? 'beginner'; $niche = $input['niche'] ?? ''; $language = $input['language'] ?? 'de';

        $systemPrompt = $this->buildSystemPrompt('course', $language, $webapp->id);
        $userPrompt = "Erstelle einen vollstaendigen Videokurs zum Thema: \"{$topic}\"
Anzahl Kapitel: {$chapters}, Level: {$level}" . ($niche ? "\nNische: {$niche}" : "") . "

Antworte NUR mit JSON:
{\"title\":\"...\",\"description\":\"...\",\"category\":\"...\",\"access_level\":\"member\",\"chapters\":[{\"title\":\"...\",\"description\":\"...\",\"duration_minutes\":10,\"script_outline\":\"...\",\"is_free_preview\":true}],\"learning_outcomes\":[\"...\"],\"target_audience\":\"...\"}";

        $result = $this->callAI($webapp, $systemPrompt, $userPrompt);
        if (!$result['success']) { $this->logJob($webapp->id, $user->sub, 'course', $input, null, 'failed', $result['error']); Response::error('Fehler: ' . $result['error'], 500); }
        $parsed = $this->parseJsonResponse($result['content']); $credits = 1;
        $this->deductCredits($webapp->id, $credits, 'course_structure');
        $jobId = $this->logJob($webapp->id, $user->sub, 'course', $input, $parsed, 'completed', null, $credits, $result['provider'], $result['model']);
        Response::success(['job_id' => $jobId, 'content' => $parsed, 'credits_used' => $credits, 'provider' => $result['provider']], 'Kurs-Inhalt generiert.');
    }

    public function generateVsl(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $input = $this->getJsonInput();
        $topic = trim($input['topic'] ?? ''); if (empty($topic)) { Response::error('Thema ist erforderlich.', 422); }
        $product = $input['product'] ?? $topic; $price = $input['price'] ?? ''; $niche = $input['niche'] ?? ''; $language = $input['language'] ?? 'de';

        $systemPrompt = $this->buildSystemPrompt('vsl', $language, $webapp->id);
        $userPrompt = "Erstelle einen conversion-optimierten VSL fuer: \"{$topic}\"" .
            ($product !== $topic ? "\nProdukt: {$product}" : "") . ($price ? "\nPreis: {$price}" : "") . ($niche ? "\nNische: {$niche}" : "") . "

Antworte NUR mit JSON:
{\"title\":\"...\",\"headline\":\"...\",\"subheadline\":\"...\",\"script\":{\"hook\":\"...\",\"problem\":\"...\",\"agitate\":\"...\",\"solution\":\"...\",\"proof\":\"...\",\"offer\":\"...\",\"close\":\"...\"},\"cta_text\":\"...\",\"cta_timestamp_seconds\":300,\"countdown_minutes\":15,\"exit_popup_text\":\"...\",\"background_color\":\"#0a0a0a\",\"text_color\":\"#ffffff\"}";

        $result = $this->callAI($webapp, $systemPrompt, $userPrompt);
        if (!$result['success']) { $this->logJob($webapp->id, $user->sub, 'vsl', $input, null, 'failed', $result['error']); Response::error('Fehler: ' . $result['error'], 500); }
        $parsed = $this->parseJsonResponse($result['content']); $credits = 1;
        $this->deductCredits($webapp->id, $credits, 'vsl_script');
        $jobId = $this->logJob($webapp->id, $user->sub, 'vsl', $input, $parsed, 'completed', null, $credits, $result['provider'], $result['model']);
        Response::success(['job_id' => $jobId, 'content' => $parsed, 'credits_used' => $credits, 'provider' => $result['provider']], 'VSL-Inhalt generiert.');
    }

    public function generateLanding(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $input = $this->getJsonInput();
        $topic = trim($input['topic'] ?? ''); if (empty($topic)) { Response::error('Thema ist erforderlich.', 422); }
        $pageType = $input['page_type'] ?? 'salespage'; $price = $input['price'] ?? ''; $niche = $input['niche'] ?? ''; $language = $input['language'] ?? 'de';
        $typeLabels = ['salespage' => 'Verkaufsseite', 'optin' => 'Opt-in Seite', 'thankyou' => 'Danke-Seite', 'vsl_page' => 'VSL Landing Page', 'funnel' => 'Funnel-Seite'];

        $systemPrompt = $this->buildSystemPrompt('landing', $language, $webapp->id);
        $userPrompt = "Erstelle eine " . ($typeLabels[$pageType] ?? 'Landing Page') . " fuer: \"{$topic}\"
Seitentyp: {$pageType}" . ($price ? "\nPreis: {$price}" : "") . ($niche ? "\nNische: {$niche}" : "") . "

Antworte NUR mit JSON:
{\"title\":\"...\",\"page_type\":\"{$pageType}\",\"headline\":\"...\",\"subheadline\":\"...\",\"body_html\":\"<p>...</p>\",\"cta_text\":\"...\",\"cta_color\":\"#FF6B00\",\"meta_title\":\"...\",\"meta_description\":\"...\",\"template\":\"modern\",\"primary_color\":\"#2563eb\",\"optin_enabled\":" . ($pageType === 'optin' ? 'true' : 'false') . ",\"optin_headline\":\"...\",\"optin_button_text\":\"...\"}";

        $result = $this->callAI($webapp, $systemPrompt, $userPrompt);
        if (!$result['success']) { $this->logJob($webapp->id, $user->sub, 'landing_page', $input, null, 'failed', $result['error']); Response::error('Fehler: ' . $result['error'], 500); }
        $parsed = $this->parseJsonResponse($result['content']);
        $credits = $pageType === 'salespage' || $pageType === 'funnel' ? 2 : 1;
        $this->deductCredits($webapp->id, $credits, $pageType === 'salespage' ? 'web_salespage' : 'web_optin');
        $jobId = $this->logJob($webapp->id, $user->sub, 'landing_page', $input, $parsed, 'completed', null, $credits, $result['provider'], $result['model']);
        Response::success(['job_id' => $jobId, 'content' => $parsed, 'credits_used' => $credits, 'provider' => $result['provider']], 'Landing Page generiert.');
    }

    public function generateEmails(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $input = $this->getJsonInput();
        $topic = trim($input['topic'] ?? ''); if (empty($topic)) { Response::error('Thema ist erforderlich.', 422); }
        $count = max(3, min(10, (int) ($input['email_count'] ?? 7))); $purpose = $input['purpose'] ?? 'nurture'; $product = $input['product'] ?? ''; $language = $input['language'] ?? 'de';

        $systemPrompt = $this->buildSystemPrompt('email', $language, $webapp->id);
        $userPrompt = "Erstelle eine Email-Sequenz ({$count} Emails) zum Thema: \"{$topic}\"
Zweck: {$purpose}" . ($product ? "\nProdukt: {$product}" : "") . "

Antworte NUR mit JSON:
{\"sequence_name\":\"...\",\"purpose\":\"{$purpose}\",\"emails\":[{\"day\":0,\"subject\":\"...\",\"preview_text\":\"...\",\"body_html\":\"<p>...</p>\",\"cta_text\":\"...\",\"goal\":\"...\"}],\"tips\":\"...\"}";

        $result = $this->callAI($webapp, $systemPrompt, $userPrompt);
        if (!$result['success']) { $this->logJob($webapp->id, $user->sub, 'email_sequence', $input, null, 'failed', $result['error']); Response::error('Fehler: ' . $result['error'], 500); }
        $parsed = $this->parseJsonResponse($result['content']);
        $credits = max(1, (int) ceil($count / 3));
        $this->deductCredits($webapp->id, $credits, 'email_sequence');
        $jobId = $this->logJob($webapp->id, $user->sub, 'email_sequence', $input, $parsed, 'completed', null, $credits, $result['provider'], $result['model']);
        Response::success(['job_id' => $jobId, 'content' => $parsed, 'credits_used' => $credits, 'provider' => $result['provider']], 'Email-Sequenz generiert.');
    }

    public function generateImage(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $input = $this->getJsonInput();
        $prompt = trim($input['prompt'] ?? ''); $purpose = $input['purpose'] ?? 'thumbnail'; $title = $input['title'] ?? '';
        if (empty($prompt) && empty($title)) { Response::error('Prompt oder Titel ist erforderlich.', 422); }
        $fal = $this->getFalService($webapp->id);
        if (!$fal) { Response::error('fal.ai API-Key nicht konfiguriert.', 422); }
        if (empty($prompt) && $title) {
            $result = match ($purpose) { 'thumbnail' => $fal->generateThumbnail($title), 'hero' => $fal->generateHeroImage($title), default => $fal->generateImage("Professional image for: {$title}", ['size' => $input['size'] ?? 'landscape_16_9']) };
        } else {
            $result = $fal->generateImage($prompt, ['model' => $input['model'] ?? 'fal-ai/flux/schnell', 'size' => $input['size'] ?? 'landscape_16_9', 'count' => min(4, (int) ($input['count'] ?? 1))]);
        }
        if (!$result['success']) { $this->logJob($webapp->id, $user->sub, 'image', $input, null, 'failed', $result['error']); Response::error('Fehler: ' . $result['error'], 500); }
        $images = $result['data']['images'] ?? []; $imageUrls = array_map(fn($img) => $img['url'] ?? $img, $images); $credits = 1;
        $this->deductCredits($webapp->id, $credits, 'image_generation');
        $jobId = $this->logJob($webapp->id, $user->sub, 'image', $input, ['images' => $imageUrls, 'purpose' => $purpose], 'completed', null, $credits, 'fal.ai', $input['model'] ?? 'flux/schnell');
        Response::success(['job_id' => $jobId, 'images' => $imageUrls, 'credits_used' => $credits, 'provider' => 'fal.ai'], 'Bild generiert.');
    }

    public function jobs(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $jobs = $this->db->query("SELECT id, content_type, status, credits_used, ai_provider, ai_model, created_at, completed_at, JSON_UNQUOTE(JSON_EXTRACT(result, '$.title')) as result_title FROM content_generation_jobs WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 50", [$webapp->id]);
        Response::success(['jobs' => $jobs, 'count' => count($jobs)]);
    }

    public function jobDetail(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $jobId = (int) ($params['id'] ?? 0);
        $job = $this->db->queryOne("SELECT * FROM content_generation_jobs WHERE id = ? AND webapp_id = ?", [$jobId, $webapp->id]);
        if (!$job) { Response::error('Job nicht gefunden.', 404); }
        Response::success(['job' => ['id' => $job->id, 'content_type' => $job->content_type, 'prompt' => $job->prompt, 'parameters' => json_decode($job->parameters, true), 'result' => json_decode($job->result, true), 'status' => $job->status, 'credits_used' => (int) $job->credits_used, 'ai_provider' => $job->ai_provider, 'ai_model' => $job->ai_model, 'error_message' => $job->error_message, 'created_at' => $job->created_at, 'completed_at' => $job->completed_at]]);
    }

    // ═══════════════════════════════════════════════════════════
    // AI CALL ENGINE
    // ═══════════════════════════════════════════════════════════

    private function callAI(object $webapp, string $systemPrompt, string $userPrompt): array
    {
        $keys = AiKeyResolver::resolve($webapp->id); $providers = $this->resolveProviders($keys);
        foreach ($providers as $provider) {
            $result = $this->callProvider($provider['name'], $provider['key'], $provider['model'], $systemPrompt, $userPrompt);
            if ($result['success']) return array_merge($result, ['provider' => $provider['name'], 'model' => $provider['model']]);
        }
        return ['success' => false, 'error' => 'Kein KI-Provider verfuegbar.'];
    }

    private function resolveProviders(object $keys): array
    {
        $providers = [];
        if (!empty($keys->fal_api_key)) $providers[] = ['name' => 'fal', 'key' => $keys->fal_api_key, 'model' => 'fal-ai/any-llm'];
        if (!empty($keys->gemini_api_key)) $providers[] = ['name' => 'gemini', 'key' => $keys->gemini_api_key, 'model' => 'gemini-2.0-flash'];
        if (!empty($keys->claude_api_key)) $providers[] = ['name' => 'claude', 'key' => $keys->claude_api_key, 'model' => 'claude-sonnet-4-5-20250929'];
        if (!empty($keys->openai_api_key)) $providers[] = ['name' => 'openai', 'key' => $keys->openai_api_key, 'model' => 'gpt-4o-mini'];
        return $providers;
    }

    private function callProvider(string $name, string $key, string $model, string $system, string $user): array
    {
        return match ($name) { 'fal' => $this->callFal($key, $system, $user), 'gemini' => $this->callGemini($key, $model, $system, $user), 'claude' => $this->callClaude($key, $model, $system, $user), 'openai' => $this->callOpenAI($key, $model, $system, $user), default => ['success' => false, 'error' => "Unbekannt: {$name}"] };
    }

    private function callFal(string $key, string $system, string $userMsg): array
    {
        $payload = ['model' => 'google/gemini-flash-2.0', 'prompt' => $userMsg, 'system_prompt' => $system];
        $response = $this->httpPost('https://fal.run/fal-ai/any-llm', $payload, ['Authorization: Key ' . $key]);
        if (!$response['success']) return $response; $data = json_decode($response['body'], true);
        $text = $data['output'] ?? null; return $text ? ['success' => true, 'content' => $text] : ['success' => false, 'error' => 'Keine Antwort von fal.ai'];
    }

    private function callGemini(string $key, string $model, string $system, string $userMsg): array
    {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}";
        $payload = ['system_instruction' => ['parts' => [['text' => $system]]], 'contents' => [['role' => 'user', 'parts' => [['text' => $userMsg]]]], 'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 4096, 'responseMimeType' => 'application/json']];
        $response = $this->httpPost($url, $payload); if (!$response['success']) return $response;
        $data = json_decode($response['body'], true); $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
        return $text ? ['success' => true, 'content' => $text] : ['success' => false, 'error' => 'Keine Antwort von Gemini'];
    }

    private function callClaude(string $key, string $model, string $system, string $userMsg): array
    {
        $payload = ['model' => $model, 'max_tokens' => 4096, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $userMsg]]];
        $response = $this->httpPost('https://api.anthropic.com/v1/messages', $payload, ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01']);
        if (!$response['success']) return $response; $data = json_decode($response['body'], true);
        $text = $data['content'][0]['text'] ?? null; return $text ? ['success' => true, 'content' => $text] : ['success' => false, 'error' => 'Keine Antwort von Claude'];
    }

    private function callOpenAI(string $key, string $model, string $system, string $userMsg): array
    {
        $payload = ['model' => $model, 'max_tokens' => 4096, 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $userMsg]], 'response_format' => ['type' => 'json_object']];
        $response = $this->httpPost('https://api.openai.com/v1/chat/completions', $payload, ['Authorization: Bearer ' . $key]);
        if (!$response['success']) return $response; $data = json_decode($response['body'], true);
        $text = $data['choices'][0]['message']['content'] ?? null; return $text ? ['success' => true, 'content' => $text] : ['success' => false, 'error' => 'Keine Antwort von OpenAI'];
    }

    // ═══════════════════════════════════════════════════════════
    // SYSTEM PROMPTS — ★ mit Skills
    // ═══════════════════════════════════════════════════════════

    private function buildSystemPrompt(string $type, string $lang = 'de', ?int $webappId = null): string
    {
        $langNote = $lang === 'de' ? 'Antworte auf Deutsch. Professionelle aber verstaendliche Sprache.' : 'Respond in English. Professional but accessible.';
        $base = "Du bist ein erfahrener Online-Marketing-Experte. {$langNote}\nWICHTIG: Antworte NUR mit validem JSON — kein Markdown, keine Backticks.";

        $specific = match ($type) {
            'webinar' => "\nWebinar-Inhalte im EverWebinar-Stil. Engagement, Storytelling, klare CTAs. Realistische Chat-Nachrichten.",
            'course' => "\nStrukturierte Video-Kurse mit klaren Lernzielen. Erste Lektion als Gratis-Vorschau.",
            'vsl' => "\nVideo Sales Letters nach AIDA/PAS-Framework. Starker Hook, emotionale Problemdarstellung.",
            'landing' => "\nLanding Pages die konvertieren. Starke Headlines, benefit-orientiert, emotionale Trigger.",
            'email' => "\nEmail-Sequenzen die oeffnen und konvertieren. Kurze Betreffzeilen, Story-basiert, eine CTA pro Email.",
            default => '',
        };

        // ★ Skills-Leitplanken injizieren
        $wizardType = match ($type) { 'email' => 'email', 'webinar' => 'webinar', 'vsl' => 'vsl', 'course' => 'course', 'landing' => 'landing', default => $type };
        $skillCtx = $webappId ? SkillPromptHelper::forWizard($webappId, $wizardType) : '';

        return $base . $specific . ($skillCtx ? "\n{$skillCtx}" : '');
    }

    private function getFalService(int $webappId): ?FalAiService
    {
        $keys = AiKeyResolver::resolve($webappId); $falKey = $keys->fal_api_key ?? null;
        if (!$falKey || strlen($falKey) < 10) return null; return new FalAiService($falKey);
    }

    private function parseJsonResponse(string $content): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($content)));
        $parsed = json_decode($clean, true);
        if (json_last_error() !== JSON_ERROR_NONE && preg_match('/\{[\s\S]*\}/m', $clean, $m)) $parsed = json_decode($m[0], true);
        return $parsed;
    }

    private function httpPost(string $url, array $payload, array $extraHeaders = []): array
    {
        $headers = array_merge(['Content-Type: application/json'], $extraHeaders);
        $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_SSL_VERIFYPEER => true]);
        $body = curl_exec($ch); $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE); $error = curl_error($ch); curl_close($ch);
        if ($error) return ['success' => false, 'error' => "cURL: {$error}"];
        if ($httpCode >= 400) { $errData = json_decode($body, true); $errMsg = $errData['detail'] ?? $errData['error']['message'] ?? $errData['error'] ?? $errData['message'] ?? "HTTP {$httpCode}"; return ['success' => false, 'error' => "API ({$httpCode}): {$errMsg}"]; }
        return ['success' => true, 'body' => $body];
    }

    private function deductCredits(int $webappId, int $amount, string $featureKey): void
    {
        try { $balance = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
            if ($balance && (int) $balance->balance >= $amount) { $this->db->execute("UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?", [$amount, $webappId]); $this->db->insert("INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())", [$webappId, -$amount, $featureKey, (int) $balance->balance - $amount]); }
        } catch (\Exception $e) {}
    }

    private function logJob(int $webappId, int $userId, string $type, array $input, ?array $result, string $status, ?string $error = null, int $credits = 0, ?string $provider = null, ?string $model = null): int
    {
        return $this->db->insert("INSERT INTO content_generation_jobs (webapp_id, user_id, content_type, prompt, parameters, result, status, credits_used, ai_provider, ai_model, error_message, started_at, completed_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), " . ($status === 'completed' ? "NOW()" : "NULL") . ", NOW())",
            [$webappId, $userId, $type, $input['topic'] ?? $input['prompt'] ?? json_encode($input), json_encode($input), $result ? json_encode($result) : null, $status, $credits, $provider, $model, $error]);
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $user): object { $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
