<?php
/**
 * glulando.de — BuilderVisionAiController v1.1 (03.07.2026)
 *
 * Screenshot einer Landingpage hochladen -> KI baut die Seite 1:1
 * als Block-JSON nach (Layout, Texte, Farben, Reihenfolge).
 *
 *   POST /api/v1/admin/builder/ai/generate-from-image
 *        {image: "data:image/jpeg;base64,...", hint?: "..."}
 *        -> {title, blocks}
 *
 * v1.1: OwnAiKeyGuard — Nachbau nur mit EIGENEM Vision-KI-Key des Tenants.
 *       Kein stiller Platform-Key-Verbrauch; sonst Hinweis (402).
 *
 * Vision-Provider-Chain (eigene Calls, da AiService::chat nur Text kann):
 *   OpenAI gpt-4o-mini -> Claude Haiku -> Gemini 2.5 Flash.
 * Keys via AiKeyResolver (tenant-scoped). Additiv, keine bestehende
 * Datei veraendert ausser Route-Registrierung.
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\AiKeyResolver;
use Glulando\Services\OwnAiKeyGuard;

class BuilderVisionAiController
{
    private const MAX_B64 = 8000000; // ~6 MB Bild

    private const BLOCK_SPEC = <<<'SPEC'
Verfuegbare Block-Typen und ihre props:
- design: {bg: "light|gradient|dark|warm|cool", animate: true|false} (max 1x, IMMER als ERSTER Block — waehle das bg-Preset, das dem Seitenhintergrund im Screenshot am naechsten kommt)
- hero: {headline, subheadline, cta_text, cta_url, image_prompt} (image_prompt NUR wenn der Hero im Screenshot ein Hintergrundbild hat — dann deutsche Bildbeschreibung)
- text: {content}
- bullets: {items: ["...", ...]}
- image: {prompt, alt} (prompt = deutsche Beschreibung des Bildes im Screenshot — KEINE URL erfinden)
- video: {src} (src leer lassen "" — Video-URLs sind im Screenshot nicht erkennbar)
- cta: {headline, text, url, note}
- countdown: {label, until: "JJJJ-MM-TT HH:MM"}
- testimonial: {quote, author}
- pricing: {old_price, price, note, cta_text, cta_url}
- faq: {items: [{q, a}, ...]}
- optin: {headline, button}
- divider: {}
SPEC;

    private function jsonInput(): array
    {
        $d = json_decode(file_get_contents('php://input') ?: '[]', true);
        return is_array($d) ? $d : [];
    }

    private function parseJson(string $text)
    {
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text));
        $d = json_decode($text, true);
        if ($d !== null) return $d;
        $s = strcspn($text, '{[');
        $e = max(strrpos($text, '}') ?: 0, strrpos($text, ']') ?: 0);
        if ($e > $s) $d = json_decode(substr($text, $s, $e - $s + 1), true);
        return $d;
    }

    private function validBlocks($blocks): bool
    {
        if (!is_array($blocks) || count($blocks) === 0 || count($blocks) > 40) return false;
        foreach ($blocks as $b) {
            if (!is_array($b) || empty($b['type']) || !is_string($b['type'])) return false;
            if (isset($b['props']) && !is_array($b['props'])) return false;
        }
        return true;
    }

    // ------------------------------------------------ GENERATE FROM IMAGE
    public function generateFromImage(): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Keine Community', 400); return; }
        // v1.1: Nur mit EIGENEM KI-Key — kein stiller Platform-Key-Verbrauch.
        if (!OwnAiKeyGuard::has($wid)) { OwnAiKeyGuard::deny(); return; }

        $in   = $this->jsonInput();
        $img  = trim((string)($in['image'] ?? ''));
        $hint = mb_substr(trim((string)($in['hint'] ?? '')), 0, 500);

        if (!preg_match('#^data:image/(png|jpe?g|webp);base64,([A-Za-z0-9+/=\r\n]+)$#', $img, $m)) {
            Response::error('Bild fehlt oder ungueltiges Format (PNG/JPG/WebP)', 422); return;
        }
        $mime = 'image/' . ($m[1] === 'jpg' ? 'jpeg' : $m[1]);
        $b64  = preg_replace('/\s+/', '', $m[2]);
        if (strlen($b64) > self::MAX_B64) {
            Response::error('Bild zu gross (max ~6 MB)', 422); return;
        }

        $system = "Du bist ein Experte fuer Landingpage-Analyse. Der Nutzer zeigt dir einen Screenshot "
            . "einer Landingpage. Baue diese Seite so EXAKT wie moeglich (1:1) als Block-JSON nach:\n"
            . "- Uebernimm ALLE sichtbaren Texte woertlich (Headlines, Bullets, Buttons, Preise, FAQs).\n"
            . "- Reihenfolge der Bloecke = Reihenfolge im Screenshot (von oben nach unten).\n"
            . "- design-Block: waehle das bg-Preset, das dem Seitenhintergrund am naechsten kommt "
            . "(dunkler Hintergrund -> dark).\n"
            . "- Fuer Bilder im Screenshot: image-Block mit praeziser deutscher Bildbeschreibung als prompt.\n"
            . "- Fuer Videos/Player im Screenshot: video-Block mit src:\"\".\n"
            . "- Erfinde NICHTS dazu, lasse NICHTS weg.\n\n"
            . self::BLOCK_SPEC
            . ($hint !== '' ? "\n\nZusatzhinweis des Nutzers: " . $hint : '')
            . "\n\nAntworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown:\n"
            . '{"title":"Seitentitel","blocks":[{"type":"design","props":{...}}, ...]}';

        $keys = AiKeyResolver::resolve($wid);
        $text = ''; $lastErr = 'Kein Vision-faehiger KI-Key konfiguriert (OpenAI, Claude oder Gemini noetig)';

        $chain = [];
        if (!empty($keys->openai_api_key)) $chain[] = ['openai', $keys->openai_api_key];
        if (!empty($keys->claude_api_key)) $chain[] = ['claude', $keys->claude_api_key];
        if (!empty($keys->gemini_api_key)) $chain[] = ['gemini', $keys->gemini_api_key];

        foreach ($chain as [$prov, $key]) {
            try {
                $text = $this->callVision($prov, $key, $system, $mime, $b64);
                if ($text !== '') break;
            } catch (\Throwable $e) {
                $lastErr = $e->getMessage();
                error_log("[BuilderVisionAi] {$prov} failed: {$lastErr}");
            }
        }

        if ($text === '') { Response::error('KI nicht verfuegbar: ' . $lastErr, 502); return; }

        $data   = $this->parseJson($text);
        $blocks = $data['blocks'] ?? null;
        if (!$this->validBlocks($blocks)) {
            Response::error('KI-Antwort ungueltig — bitte erneut versuchen', 502); return;
        }

        Response::success([
            'title'  => mb_substr(trim((string)($data['title'] ?? 'Nachgebaute Seite')), 0, 255),
            'blocks' => $blocks,
        ]);
    }

    /** Vision-Call pro Provider (Bild + System-Prompt -> Text). */
    private function callVision(string $prov, string $key, string $system, string $mime, string $b64): string
    {
        if ($prov === 'openai') {
            $payload = [
                'model' => 'gpt-4o-mini', 'max_tokens' => 4000, 'temperature' => 0.2,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => [
                        ['type' => 'text', 'text' => 'Baue diese Seite 1:1 nach.'],
                        ['type' => 'image_url', 'image_url' => ['url' => "data:{$mime};base64,{$b64}"]],
                    ]],
                ],
            ];
            $d = $this->post('https://api.openai.com/v1/chat/completions', $payload,
                ['Authorization: Bearer ' . $key, 'Content-Type: application/json']);
            $t = $d['choices'][0]['message']['content'] ?? '';
            if ($t === '') throw new \RuntimeException('OpenAI: ' . ($d['error']['message'] ?? 'Keine Antwort'));
            return $t;
        }

        if ($prov === 'claude') {
            $payload = [
                'model' => 'claude-haiku-4-5-20251001', 'max_tokens' => 4000,
                'system' => $system, 'temperature' => 0.2,
                'messages' => [['role' => 'user', 'content' => [
                    ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $b64]],
                    ['type' => 'text', 'text' => 'Baue diese Seite 1:1 nach.'],
                ]]],
            ];
            $d = $this->post('https://api.anthropic.com/v1/messages', $payload,
                ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'Content-Type: application/json']);
            $t = '';
            foreach (($d['content'] ?? []) as $blk) {
                if (($blk['type'] ?? '') === 'text') $t .= $blk['text'];
            }
            if ($t === '') throw new \RuntimeException('Claude: ' . ($d['error']['message'] ?? 'Keine Antwort'));
            return $t;
        }

        // gemini
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [
                ['inline_data' => ['mime_type' => $mime, 'data' => $b64]],
                ['text' => 'Baue diese Seite 1:1 nach.'],
            ]]],
            'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 4000,
                'thinkingConfig' => ['thinkingBudget' => 0]],
        ];
        $d = $this->post('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . $key,
            $payload, ['Content-Type: application/json']);
        $t = $d['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if ($t === '') throw new \RuntimeException('Gemini: ' . ($d['error']['message'] ?? 'Keine Antwort'));
        return $t;
    }

    private function post(string $url, array $payload, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false) throw new \RuntimeException('cURL: ' . $err);
        $d = json_decode($body, true);
        return is_array($d) ? $d : [];
    }
}
