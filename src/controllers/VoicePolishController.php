<?php
/**
 * glulando.de — Voice Polish Controller v1.1
 * Korrigiert diktierten Text (Rechtschreibung/Grammatik/Zeichensetzung).
 * v1.1: Freigabe = Rolle superadmin ODER User-ID-Allowlist (Inhaber-Accounts).
 * NUR persoenliches Werkzeug — kein Credit-Verbrauch.
 * POST /api/v1/ai/voice-polish  Body: { "text": "..." }
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\AiKeyResolver;

class VoicePolishController
{
    private const MAX_CHARS = 3000;
    private const ALLOWED_USER_IDS = [1, 18];

    public function polish(): void
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert.', 401); return; }

        $uid  = (int)($u->sub ?? 0);
        $role = (string)($u->role ?? '');
        if ($role !== 'superadmin' && !in_array($uid, self::ALLOWED_USER_IDS, true)) {
            Response::error('Nicht verfuegbar.', 403); return;
        }

        $in   = json_decode(file_get_contents('php://input'), true) ?: [];
        $text = trim((string)($in['text'] ?? ''));
        if ($text === '') { Response::error('Kein Text uebergeben.', 422); return; }
        if (mb_strlen($text) > self::MAX_CHARS) $text = mb_substr($text, 0, self::MAX_CHARS);

        $wid  = (int)($GLOBALS['webapp_id'] ?? 1);
        $keys = AiKeyResolver::resolve($wid);
        $gem  = $keys->gemini_api_key ?? null;
        $oai  = $keys->openai_api_key ?? null;
        if (!$gem && !$oai) { Response::error('Kein KI-API-Key hinterlegt.', 422); return; }

        $prompt = "Du bist Korrektor fuer diktierte Texte.\n"
            . "Korrigiere Rechtschreibung, Grammatik, Zeichensetzung und Gross-/Kleinschreibung.\n"
            . "Behalte Inhalt, Tonfall, Wortwahl und Laenge bei. Nichts hinzufuegen, nichts weglassen.\n"
            . "Diktierte Satzzeichen (Punkt, Komma, Fragezeichen, neue Zeile) in echte Zeichen umwandeln.\n"
            . "Antworte NUR mit dem korrigierten Text — ohne Anfuehrungszeichen, ohne Erklaerung.\n\n"
            . "Text:\n" . $text;

        $out = null;
        if ($gem) $out = $this->callGemini($gem, $prompt);
        if ($out === null && $oai) $out = $this->callOpenAi($oai, $prompt);
        if ($out === null || $out === '') { Response::error('KI nicht erreichbar.', 502); return; }

        Response::success(['text' => $out, 'original' => $text]);
    }

    private function clean(string $t): string
    {
        $t = trim($t);
        if (preg_match('/```(?:\w+)?\s*([\s\S]*?)```/', $t, $m)) $t = trim($m[1]);
        if (mb_strlen($t) > 1) {
            $f = mb_substr($t, 0, 1);
            $l = mb_substr($t, -1);
            if (($f === '"' && $l === '"') || ($f === "\u{201E}" && $l === "\u{201C}")) {
                $t = trim(mb_substr($t, 1, mb_strlen($t) - 2));
            }
        }
        return $t;
    }

    private function callGemini(string $key, string $prompt): ?string
    {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$key}";
        $payload = [
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 1200],
        ];
        $resp = $this->post($url, ['Content-Type: application/json'], $payload);
        if ($resp === null) return null;
        $t = $this->clean((string)($resp['candidates'][0]['content']['parts'][0]['text'] ?? ''));
        return $t !== '' ? $t : null;
    }

    private function callOpenAi(string $key, string $prompt): ?string
    {
        $payload = [
            'model' => 'gpt-4o-mini',
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'temperature' => 0.2,
            'max_tokens' => 1200,
        ];
        $resp = $this->post(
            'https://api.openai.com/v1/chat/completions',
            ['Content-Type: application/json', 'Authorization: Bearer ' . $key],
            $payload
        );
        if ($resp === null) return null;
        $t = $this->clean((string)($resp['choices'][0]['message']['content'] ?? ''));
        return $t !== '' ? $t : null;
    }

    private function post(string $url, array $headers, array $payload): ?array
    {
        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 25,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => json_encode($payload),
            ]);
            $raw  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($raw === false || $code < 200 || $code >= 300) {
                error_log('[VoicePolish] HTTP ' . $code);
                return null;
            }
            $d = json_decode((string)$raw, true);
            return is_array($d) ? $d : null;
        } catch (\Throwable $e) {
            error_log('[VoicePolish] ' . $e->getMessage());
            return null;
        }
    }
}
