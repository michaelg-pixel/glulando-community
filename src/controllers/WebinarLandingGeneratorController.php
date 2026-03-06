<?php
/**
 * WebinarLandingGeneratorController — KI-Prompt fuer Webinar Landing Pages
 * POST /api/v1/admin/generate/webinar-landing
 * Nutzt AiKeyResolver fuer verschluesselte Keys aus webapp_api_integrations
 * v1.1 — 2026-03-06
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiKeyResolver;

class WebinarLandingGeneratorController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function generate(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) { Response::error('Thema ist erforderlich.', 422); }

        $niche = $input['niche'] ?? '';
        $hostName = $input['host_name'] ?? '';

        $systemPrompt = "Du bist ein erfahrener Conversion-Copywriter und Webinar-Marketing-Experte.
Antworte auf Deutsch. Verwende professionelle, vertrauenserweckende Sprache — KEINE Emojis.
Erstelle eine vollstaendige Webinar-Landing-Page mit allen Elementen.
WICHTIG: Antworte NUR mit validem JSON — kein Markdown, keine Backticks, kein Text drumherum.
Testimonials sollen realistisch klingen (deutsche Namen, spezifische Ergebnisse, verschiedene Staedte).
Trust-Elemente sollen Vertrauen und Sicherheit vermitteln (DSGVO, keine Kosten, kein Spam).
Benefits nummeriert mit konkretem Mehrwert — was lernt der Teilnehmer KONKRET.
Danke-Seite soll die Vorfreude steigern und zum Bestaetigungs-Klick motivieren.";

        $hostLine = $hostName ? "Gastgeber: {$hostName}\n" : '';
        $nicheLine = $niche ? "Zielgruppe: {$niche}\n" : '';

        $userPrompt = "Erstelle eine komplette, conversion-optimierte Webinar-Landing-Page zum Thema: \"{$topic}\"
{$nicheLine}{$hostLine}
Antworte NUR mit diesem JSON-Objekt:
{
  \"headline\": \"Starke Headline ohne Emojis (max 12 Worte, Neugier weckend)\",
  \"subheadline\": \"Erklaerung in 1-2 Saetzen was der Teilnehmer lernt und warum es relevant ist\",
  \"cta_button\": \"Button-Text (aktiv, dringend)\",
  \"brand_name\": \"Markenname fuer die Navigation\",
  \"benefits_headline\": \"Ueberschrift fuer den Benefits-Bereich\",
  \"benefits\": [
    {\"title\": \"Benefit-Titel 1\", \"text\": \"Konkreter Nutzen in 1-2 Saetzen\"},
    {\"title\": \"Benefit-Titel 2\", \"text\": \"...\"},
    {\"title\": \"Benefit-Titel 3\", \"text\": \"...\"},
    {\"title\": \"Benefit-Titel 4\", \"text\": \"...\"},
    {\"title\": \"Benefit-Titel 5\", \"text\": \"...\"},
    {\"title\": \"Benefit-Titel 6\", \"text\": \"...\"}
  ],
  \"proof_stats\": [
    {\"value\": \"Zahl\", \"label\": \"Beschreibung\"},
    {\"value\": \"Zahl\", \"label\": \"...\"},
    {\"value\": \"Zahl\", \"label\": \"...\"}
  ],
  \"testimonials\": [
    {\"name\": \"Vorname N.\", \"role\": \"Beruf, Stadt\", \"text\": \"Authentisches Zitat mit konkretem Ergebnis (2-3 Saetze)\"},
    {\"name\": \"...\", \"role\": \"...\", \"text\": \"...\"},
    {\"name\": \"...\", \"role\": \"...\", \"text\": \"...\"}
  ],
  \"host_name\": \"" . ($hostName ?: 'Gastgeber-Name') . "\",
  \"host_title\": \"Titel/Expertise des Gastgebers\",
  \"host_bio\": \"Kurze Bio (2-3 Saetze, Erfahrung und Ergebnisse)\",
  \"host_credentials\": [\"Credential 1\", \"Credential 2\", \"Credential 3\"],
  \"trust_1\": \"Trust-Element 1\",
  \"trust_2\": \"Trust-Element 2\",
  \"trust_3\": \"Trust-Element 3\",
  \"thank_you_headline\": \"Danke-Seite Headline\",
  \"thank_you_text\": \"Danke-Seite Text\"
}";

        // Resolve keys from all sources
        $keys = AiKeyResolver::resolve($webapp->id);
        $providers = $this->buildProviders($keys);

        if (empty($providers)) {
            Response::error('Kein KI-Provider verfuegbar. Bitte API-Keys konfigurieren (Gemini, OpenAI oder Claude unter Einstellungen > Integrationen).', 500);
        }

        $result = null;
        $usedProvider = null;
        foreach ($providers as $p) {
            $result = $this->callProvider($p['name'], $p['key'], $p['model'], $systemPrompt, $userPrompt);
            if ($result['success']) { $usedProvider = $p['name']; break; }
        }

        if (!$result || !$result['success']) {
            Response::error('Generierung fehlgeschlagen: ' . ($result['error'] ?? 'Alle Provider gescheitert.'), 500);
        }

        $parsed = $this->parseJson($result['content']);

        Response::success([
            'content' => $parsed,
            'credits_used' => 2,
            'provider' => $usedProvider,
        ], 'Webinar-Landing-Page generiert.');
    }

    private function buildProviders(object $keys): array
    {
        $providers = [];
        if (!empty($keys->gemini_api_key)) {
            $providers[] = ['name' => 'gemini', 'key' => $keys->gemini_api_key, 'model' => 'gemini-2.0-flash'];
        }
        if (!empty($keys->openai_api_key)) {
            $providers[] = ['name' => 'openai', 'key' => $keys->openai_api_key, 'model' => 'gpt-4o-mini'];
        }
        if (!empty($keys->claude_api_key)) {
            $providers[] = ['name' => 'claude', 'key' => $keys->claude_api_key, 'model' => 'claude-sonnet-4-5-20250929'];
        }
        if (!empty($keys->fal_api_key)) {
            $providers[] = ['name' => 'fal', 'key' => $keys->fal_api_key, 'model' => 'fal-ai/any-llm'];
        }
        return $providers;
    }

    private function callProvider(string $name, string $key, string $model, string $system, string $user): array
    {
        return match ($name) {
            'gemini' => $this->callGemini($key, $model, $system, $user),
            'openai' => $this->callOpenAI($key, $model, $system, $user),
            'claude' => $this->callClaude($key, $model, $system, $user),
            'fal'    => $this->callFal($key, $system, $user),
            default  => ['success' => false, 'error' => 'Unknown provider'],
        };
    }

    private function callGemini(string $key, string $model, string $system, string $userMsg): array
    {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}";
        $payload = [
            'system_instruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $userMsg]]]],
            'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 4096, 'responseMimeType' => 'application/json'],
        ];
        $res = $this->http($url, $payload);
        if (!$res['success']) return $res;
        $data = json_decode($res['body'], true);
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
        return $text ? ['success' => true, 'content' => $text] : ['success' => false, 'error' => 'Keine Antwort von Gemini'];
    }

    private function callOpenAI(string $key, string $model, string $system, string $userMsg): array
    {
        $payload = ['model' => $model, 'max_tokens' => 4096, 'response_format' => ['type' => 'json_object'],
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $userMsg]]];
        $res = $this->http('https://api.openai.com/v1/chat/completions', $payload, ["Authorization: Bearer {$key}"]);
        if (!$res['success']) return $res;
        $data = json_decode($res['body'], true);
        $text = $data['choices'][0]['message']['content'] ?? null;
        return $text ? ['success' => true, 'content' => $text] : ['success' => false, 'error' => 'Keine Antwort von OpenAI'];
    }

    private function callClaude(string $key, string $model, string $system, string $userMsg): array
    {
        $payload = ['model' => $model, 'max_tokens' => 4096, 'system' => $system,
            'messages' => [['role' => 'user', 'content' => $userMsg]]];
        $res = $this->http('https://api.anthropic.com/v1/messages', $payload,
            ["x-api-key: {$key}", "anthropic-version: 2023-06-01"]);
        if (!$res['success']) return $res;
        $data = json_decode($res['body'], true);
        $text = $data['content'][0]['text'] ?? null;
        return $text ? ['success' => true, 'content' => $text] : ['success' => false, 'error' => 'Keine Antwort von Claude'];
    }

    private function callFal(string $key, string $system, string $userMsg): array
    {
        $payload = ['model' => 'google/gemini-flash-2.0', 'prompt' => $userMsg, 'system_prompt' => $system];
        $res = $this->http('https://fal.run/fal-ai/any-llm', $payload, ["Authorization: Key {$key}"]);
        if (!$res['success']) return $res;
        $data = json_decode($res['body'], true);
        $text = $data['output'] ?? null;
        return $text ? ['success' => true, 'content' => $text] : ['success' => false, 'error' => 'Keine Antwort von fal.ai'];
    }

    private function http(string $url, array $payload, array $extra = []): array
    {
        $headers = array_merge(['Content-Type: application/json'], $extra);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_SSL_VERIFYPEER => true]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err) return ['success' => false, 'error' => "cURL: {$err}"];
        if ($code >= 400) {
            $d = json_decode($body, true);
            $msg = $d['detail'] ?? $d['error']['message'] ?? $d['error'] ?? "HTTP {$code}";
            return ['success' => false, 'error' => "API ({$code}): {$msg}"];
        }
        return ['success' => true, 'body' => $body];
    }

    private function parseJson(string $content): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', $content);
        $clean = preg_replace('/\s*```$/m', '', trim($clean));
        $parsed = json_decode($clean, true);
        if (json_last_error() !== JSON_ERROR_NONE && preg_match('/\{[\s\S]*\}/m', $clean, $m)) {
            $parsed = json_decode($m[0], true);
        }
        return $parsed;
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $user): object { $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
