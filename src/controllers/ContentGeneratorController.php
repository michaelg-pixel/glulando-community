<?php
/**
 * glulando.de — Content Generator Controller
 * KI-Content-Generator: Generiert strukturierte Inhalte für Webinare, Kurse, VSLs, Landing Pages
 * 
 * Endpunkte:
 * POST /api/v1/admin/generate/webinar     → Webinar-Skript + Struktur
 * POST /api/v1/admin/generate/course      → Kurs-Outline + Kapitel-Skripte
 * POST /api/v1/admin/generate/vsl         → VSL-Skript + Headline + CTA
 * POST /api/v1/admin/generate/landing     → Landing Page Texte (Headline, Body, CTA)
 * POST /api/v1/admin/generate/emails      → Email-Sequenz (5-10 Emails)
 * GET  /api/v1/admin/generate/jobs        → Generierungs-History
 * GET  /api/v1/admin/generate/jobs/{id}   → Job-Detail
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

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
        $style = $input['style'] ?? 'educational'; // educational, sales, hybrid
        $niche = $input['niche'] ?? '';
        $language = $input['language'] ?? 'de';

        $systemPrompt = $this->buildSystemPrompt('webinar', $language);
        $userPrompt = "Erstelle ein vollständiges Webinar zum Thema: \"{$topic}\"

Dauer: ca. {$duration} Minuten
Stil: {$style}
" . ($niche ? "Nische/Zielgruppe: {$niche}\n" : "") . "

Antworte NUR mit einem JSON-Objekt (ohne Markdown-Backticks) mit folgender Struktur:
{
  \"title\": \"Webinar-Titel (catchy, neugierig machend)\",
  \"description\": \"Kurze Beschreibung (2-3 Sätze, macht Lust auf mehr)\",
  \"type\": \"evergreen\",
  \"duration_minutes\": {$duration},
  \"structure\": [
    {\"minute\": 0, \"section\": \"Begrüßung\", \"content\": \"Was hier passiert...\", \"notes\": \"Tipp für Präsentator\"},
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
        $level = $input['level'] ?? 'beginner'; // beginner, intermediate, advanced
        $niche = $input['niche'] ?? '';
        $language = $input['language'] ?? 'de';

        $systemPrompt = $this->buildSystemPrompt('course', $language);
        $userPrompt = "Erstelle einen vollständigen Videokurs zum Thema: \"{$topic}\"

Anzahl Kapitel: {$chapters}
Level: {$level}
" . ($niche ? "Nische/Zielgruppe: {$niche}\n" : "") . "

Antworte NUR mit einem JSON-Objekt (ohne Markdown-Backticks):
{
  \"title\": \"Kurs-Titel\",
  \"description\": \"Kursbeschreibung (3-4 Sätze)\",
  \"category\": \"Kategorie (z.B. Marketing, Fitness, Business)\",
  \"access_level\": \"member\",
  \"chapters\": [
    {
      \"title\": \"Kapitel 1: Einführung\",
      \"description\": \"Was der Zuschauer lernt\",
      \"duration_minutes\": 10,
      \"script_outline\": \"Stichpunkte für das Skript\",
      \"is_free_preview\": true
    }
  ],
  \"learning_outcomes\": [\"Outcome 1\", \"Outcome 2\"],
  \"target_audience\": \"Für wen ist der Kurs\"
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

        Response::success([
            'job_id' => $jobId,
            'content' => $parsed,
            'credits_used' => $credits,
        ], 'Kurs-Inhalt generiert.');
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
        $userPrompt = "Erstelle einen conversion-optimierten VSL (Video Sales Letter) für: \"{$topic}\"

" . ($product !== $topic ? "Produkt: {$product}\n" : "") .
($price ? "Preis: {$price}\n" : "") .
($niche ? "Nische/Zielgruppe: {$niche}\n" : "") . "

Antworte NUR mit einem JSON-Objekt (ohne Markdown-Backticks):
{
  \"title\": \"Interner Titel\",
  \"headline\": \"Headline über dem Video (Aufmerksamkeit!)\",
  \"subheadline\": \"Sub-Headline (Neugier wecken)\",
  \"script\": {
    \"hook\": \"Erste 30 Sekunden — Aufmerksamkeit\",
    \"problem\": \"Problem beschreiben (1-2 Minuten)\",
    \"agitate\": \"Problem verstärken (30 Sekunden)\",
    \"solution\": \"Lösung präsentieren (2-3 Minuten)\",
    \"proof\": \"Beweise, Testimonials, Ergebnisse (1-2 Minuten)\",
    \"offer\": \"Angebot präsentieren (1 Minute)\",
    \"close\": \"Abschluss + Dringlichkeit (30 Sekunden)\"
  },
  \"cta_text\": \"Jetzt sichern\",
  \"cta_timestamp_seconds\": 300,
  \"countdown_minutes\": 15,
  \"exit_popup_text\": \"Warte! Sonder-Angebot nur noch heute...\",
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

        Response::success([
            'job_id' => $jobId,
            'content' => $parsed,
            'credits_used' => $credits,
        ], 'VSL-Inhalt generiert.');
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
        $product = $input['product'] ?? $topic;
        $price = $input['price'] ?? '';
        $niche = $input['niche'] ?? '';
        $language = $input['language'] ?? 'de';

        $typeLabels = [
            'salespage' => 'Verkaufsseite (Salespage)',
            'optin' => 'Opt-in / Lead Magnet Seite',
            'thankyou' => 'Danke-Seite',
            'vsl_page' => 'VSL Landing Page',
            'funnel' => 'Funnel-Seite',
        ];
        $typeLabel = $typeLabels[$pageType] ?? 'Landing Page';

        $systemPrompt = $this->buildSystemPrompt('landing', $language);
        $userPrompt = "Erstelle eine professionelle {$typeLabel} für: \"{$topic}\"

Seitentyp: {$pageType}
" . ($product !== $topic ? "Produkt: {$product}\n" : "") .
($price ? "Preis: {$price}\n" : "") .
($niche ? "Nische/Zielgruppe: {$niche}\n" : "") . "

Antworte NUR mit einem JSON-Objekt (ohne Markdown-Backticks):
{
  \"title\": \"Interner Seitentitel\",
  \"page_type\": \"{$pageType}\",
  \"headline\": \"Power-Headline (max 10 Worte)\",
  \"subheadline\": \"Ergänzende Sub-Headline\",
  \"body_html\": \"<p>Seiteninhalt als HTML...</p>\",
  \"cta_text\": \"Button-Text\",
  \"cta_color\": \"#FF6B00\",
  \"meta_title\": \"SEO Titel (max 60 Zeichen)\",
  \"meta_description\": \"SEO Beschreibung (max 160 Zeichen)\",
  \"template\": \"modern\",
  \"primary_color\": \"#2563eb\",
  \"optin_enabled\": " . ($pageType === 'optin' ? 'true' : 'false') . ",
  \"optin_headline\": \"Jetzt kostenlos sichern\",
  \"optin_button_text\": \"Ja, ich will das!\"
}";

        $result = $this->callAI($webapp, $systemPrompt, $userPrompt);

        if (!$result['success']) {
            $this->logJob($webapp->id, $user->sub, 'landing_page', $input, null, 'failed', $result['error']);
            Response::error('Generierung fehlgeschlagen: ' . $result['error'], 500);
        }

        $parsed = $this->parseJsonResponse($result['content']);
        $creditKey = $pageType === 'salespage' ? 'web_salespage' : 'web_optin';
        $credits = $pageType === 'salespage' || $pageType === 'funnel' ? 2 : 1;
        $this->deductCredits($webapp->id, $credits, $creditKey);

        $jobId = $this->logJob($webapp->id, $user->sub, 'landing_page', $input, $parsed, 'completed', null, $credits, $result['provider'], $result['model']);

        Response::success([
            'job_id' => $jobId,
            'content' => $parsed,
            'credits_used' => $credits,
        ], 'Landing Page generiert.');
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
        $purpose = $input['purpose'] ?? 'nurture'; // nurture, launch, onboarding, re-engage
        $product = $input['product'] ?? '';
        $language = $input['language'] ?? 'de';

        $systemPrompt = $this->buildSystemPrompt('email', $language);
        $userPrompt = "Erstelle eine Email-Sequenz ({$count} Emails) zum Thema: \"{$topic}\"

Zweck: {$purpose}
" . ($product ? "Produkt: {$product}\n" : "") . "

Antworte NUR mit einem JSON-Objekt (ohne Markdown-Backticks):
{
  \"sequence_name\": \"Name der Sequenz\",
  \"purpose\": \"{$purpose}\",
  \"emails\": [
    {
      \"day\": 0,
      \"subject\": \"Betreffzeile\",
      \"preview_text\": \"Vorschau-Text\",
      \"body_html\": \"<p>Email-Inhalt als HTML...</p>\",
      \"cta_text\": \"Button-Text\",
      \"cta_url_placeholder\": \"{{link}}\",
      \"goal\": \"Was diese Email erreichen soll\"
    }
  ],
  \"tips\": \"Zusätzliche Tipps für die Sequenz\"
}";

        $result = $this->callAI($webapp, $systemPrompt, $userPrompt);

        if (!$result['success']) {
            $this->logJob($webapp->id, $user->sub, 'email_sequence', $input, null, 'failed', $result['error']);
            Response::error('Generierung fehlgeschlagen: ' . $result['error'], 500);
        }

        $parsed = $this->parseJsonResponse($result['content']);
        $credits = max(1, (int) ceil($count / 3));
        $this->deductCredits($webapp->id, $credits, 'email_sequence');

        $jobId = $this->logJob($webapp->id, $user->sub, 'email_sequence', $input, $parsed, 'completed', null, $credits, $result['provider'], $result['model']);

        Response::success([
            'job_id' => $jobId,
            'content' => $parsed,
            'credits_used' => $credits,
        ], 'Email-Sequenz generiert.');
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
                'id' => $job->id,
                'content_type' => $job->content_type,
                'prompt' => $job->prompt,
                'parameters' => json_decode($job->parameters, true),
                'result' => json_decode($job->result, true),
                'status' => $job->status,
                'credits_used' => (int) $job->credits_used,
                'ai_provider' => $job->ai_provider,
                'ai_model' => $job->ai_model,
                'error_message' => $job->error_message,
                'created_at' => $job->created_at,
                'completed_at' => $job->completed_at,
            ],
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // AI CALL ENGINE
    // ═══════════════════════════════════════════════════════════

    private function callAI(object $webapp, string $systemPrompt, string $userPrompt): array
    {
        // API-Keys der WebApp laden
        $keys = $this->db->queryOne(
            "SELECT gemini_api_key, claude_api_key, openai_api_key,
                    default_ai_provider, default_ai_model
             FROM webapp_settings WHERE webapp_id = ?",
            [$webapp->id]
        );

        if (!$keys) {
            // Fallback: Platform-Keys
            $keys = $this->db->queryOne(
                "SELECT `value` as gemini_api_key FROM platform_settings WHERE `key` = 'gemini_api_key'"
            );
        }

        // Provider-Reihenfolge: Gemini (günstig) → Claude → OpenAI
        $providers = $this->resolveProviders($keys);

        foreach ($providers as $provider) {
            $result = $this->callProvider($provider['name'], $provider['key'], $provider['model'], $systemPrompt, $userPrompt);
            if ($result['success']) {
                return array_merge($result, ['provider' => $provider['name'], 'model' => $provider['model']]);
            }
        }

        return ['success' => false, 'error' => 'Kein KI-Provider verfügbar. Bitte API-Keys konfigurieren.'];
    }

    private function resolveProviders(?object $keys): array
    {
        $providers = [];

        // Gemini (Kostengünstig, Standard)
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
        switch ($name) {
            case 'gemini':
                return $this->callGemini($key, $model, $system, $user);
            case 'claude':
                return $this->callClaude($key, $model, $system, $user);
            case 'openai':
                return $this->callOpenAI($key, $model, $system, $user);
            default:
                return ['success' => false, 'error' => "Unbekannter Provider: {$name}"];
        }
    }

    private function callGemini(string $key, string $model, string $system, string $userMsg): array
    {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}";

        $payload = [
            'system_instruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $userMsg]]]],
            'generationConfig' => [
                'temperature' => 0.7,
                'maxOutputTokens' => 4096,
                'responseMimeType' => 'application/json',
            ],
        ];

        $response = $this->httpPost($url, $payload);
        if (!$response['success']) return $response;

        $data = json_decode($response['body'], true);
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;

        if (!$text) return ['success' => false, 'error' => 'Keine Antwort von Gemini'];
        return ['success' => true, 'content' => $text];
    }

    private function callClaude(string $key, string $model, string $system, string $userMsg): array
    {
        $url = 'https://api.anthropic.com/v1/messages';

        $payload = [
            'model' => $model,
            'max_tokens' => 4096,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $userMsg]],
        ];

        $headers = [
            'x-api-key: ' . $key,
            'anthropic-version: 2023-06-01',
            'Content-Type: application/json',
        ];

        $response = $this->httpPost($url, $payload, $headers);
        if (!$response['success']) return $response;

        $data = json_decode($response['body'], true);
        $text = $data['content'][0]['text'] ?? null;

        if (!$text) return ['success' => false, 'error' => 'Keine Antwort von Claude'];
        return ['success' => true, 'content' => $text];
    }

    private function callOpenAI(string $key, string $model, string $system, string $userMsg): array
    {
        $url = 'https://api.openai.com/v1/chat/completions';

        $payload = [
            'model' => $model,
            'max_tokens' => 4096,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $userMsg],
            ],
            'response_format' => ['type' => 'json_object'],
        ];

        $headers = [
            'Authorization: Bearer ' . $key,
            'Content-Type: application/json',
        ];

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
            ? 'Antworte auf Deutsch. Verwende professionelle aber verständliche Sprache.'
            : 'Respond in English. Use professional but accessible language.';

        $base = "Du bist ein erfahrener Online-Marketing-Experte und Content-Ersteller. {$langNote}
Deine Aufgabe: Erstelle hochwertige, conversion-optimierte Inhalte.
WICHTIG: Antworte NUR mit validem JSON — kein Markdown, keine Backticks, kein zusätzlicher Text.";

        $specific = match ($type) {
            'webinar' => "\nDu erstellst Webinar-Inhalte im EverWebinar-Stil. Fokus auf Engagement, Storytelling und klare CTAs. Chat-Nachrichten sollen realistisch wirken (deutsche Vornamen + Nachnamen-Initial).",
            'course' => "\nDu erstellst strukturierte Video-Kurse. Jedes Kapitel hat klare Lernziele. Erste Lektion ist immer als Gratis-Vorschau markiert. Praxisnahe Beispiele sind Pflicht.",
            'vsl' => "\nDu erstellst Video Sales Letters nach dem bewährten AIDA/PAS-Framework. Starker Hook, emotionale Problemdarstellung, klare Lösung, Social Proof, urgenter Abschluss.",
            'landing' => "\nDu erstellst Landing Pages die konvertieren. Starke Headlines (max 10 Worte), benefit-orientiert, emotionale Trigger. Body als sauberes HTML mit Absätzen, Bullet Points, Testimonials.",
            'email' => "\nDu erstellst Email-Sequenzen die öffnen und konvertieren. Betreffzeilen: kurz, neugierig, persönlich. Emails: Story-basiert, eine CTA pro Email, P.S.-Zeile in jeder Email.",
            default => '',
        };

        return $base . $specific;
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

    private function parseJsonResponse(string $content): ?array
    {
        // Markdown-Backticks entfernen falls vorhanden
        $clean = preg_replace('/^```(?:json)?\s*/m', '', $content);
        $clean = preg_replace('/\s*```$/m', '', $clean);
        $clean = trim($clean);

        $parsed = json_decode($clean, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            // Zweiter Versuch: nur den JSON-Block extrahieren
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
            CURLOPT_TIMEOUT => 60,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return ['success' => false, 'error' => "cURL Fehler: {$error}"];
        }
        if ($httpCode >= 400) {
            $errData = json_decode($body, true);
            $errMsg = $errData['error']['message'] ?? $errData['error'] ?? "HTTP {$httpCode}";
            return ['success' => false, 'error' => "API Fehler ({$httpCode}): {$errMsg}"];
        }

        return ['success' => true, 'body' => $body];
    }

    private function deductCredits(int $webappId, int $amount, string $featureKey): void
    {
        // Credits abziehen (soft — fehler ignorieren wenn kein Credit-System aktiv)
        try {
            $balance = $this->db->queryOne(
                "SELECT balance FROM webapp_credits WHERE webapp_id = ?",
                [$webappId]
            );

            if ($balance && (int) $balance->balance >= $amount) {
                $this->db->execute(
                    "UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?",
                    [$amount, $webappId]
                );
                $this->db->insert(
                    "INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at)
                     VALUES (?, ?, 'debit', ?, ?, NOW())",
                    [$webappId, -$amount, $featureKey,
                     (int) $balance->balance - $amount]
                );
            }
        } catch (\Exception $e) {
            // Credits-System noch nicht voll aktiv — ignorieren
        }
    }

    private function logJob(int $webappId, int $userId, string $type, array $input, ?array $result, string $status, ?string $error = null, int $credits = 0, ?string $provider = null, ?string $model = null): int
    {
        return $this->db->insert(
            "INSERT INTO content_generation_jobs
             (webapp_id, user_id, content_type, prompt, parameters, result, status, credits_used, ai_provider, ai_model, error_message, started_at, completed_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), " . ($status === 'completed' ? "NOW()" : "NULL") . ", NOW())",
            [
                $webappId, $userId, $type,
                $input['topic'] ?? json_encode($input),
                json_encode($input),
                $result ? json_encode($result) : null,
                $status, $credits, $provider, $model, $error,
            ]
        );
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
