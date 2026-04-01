<?php
/**
 * glulando.de — Reel Generator Controller v2.0
 * v2.0: 2-Schritt-Flow: Vorschau (1 Cr) → Video rendern (3-4 Cr)
 *
 * POST /api/v1/admin/generate/reel-preview  — Skript + 1 Vorschau-Bild (1 Cr)
 * POST /api/v1/admin/generate/reel          — Video rendern (akzeptiert bestehendes Skript)
 * POST /api/v1/admin/generate/reel-script   — Nur Skript ohne Bild (1 Cr)
 * GET  /api/v1/admin/reels                  — Liste
 * GET  /api/v1/admin/reels/{id}/download    — Download
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ReelGeneratorService;
use Glulando\Services\AiKeyResolver;

class ReelGeneratorController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /generate/reel-preview — Skript + 1 Vorschau-Bild (1 Credit) */
    public function preview(): void
    {
        $user = $this->auth(); $webapp = $this->getWebApp($user);
        $input = $this->input();
        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) { Response::error('Thema fehlt.', 422); return; }

        $this->checkCredits($webapp->id, 1);

        $svc = new ReelGeneratorService($webapp->id, (int)$user->sub);
        $result = $svc->generatePreview($input);

        if (!$result['success']) { Response::error($result['error'], 500); return; }

        $this->deductCredits($webapp->id, 1, 'reel_preview');

        Response::success([
            'script'        => $result['script'],
            'preview_image' => $result['preview_image'],
            'has_fal'       => $result['has_fal'],
            'credits_used'  => 1,
        ], 'Vorschau generiert!');
    }

    /** POST /generate/reel — Video rendern (akzeptiert vorhandenes Skript) */
    public function generate(): void
    {
        $user = $this->auth(); $webapp = $this->getWebApp($user);
        $input = $this->input();
        $this->checkCredits($webapp->id, 3);

        $svc = new ReelGeneratorService($webapp->id, (int)$user->sub);
        $result = $svc->generate($input);

        if (!$result['success']) {
            $this->logReel($webapp->id, $user->sub, $input, null, 'failed', $result['error']);
            Response::error($result['error'], 500); return;
        }

        $credits = !empty($result['has_ai_images']) ? 4 : 3;
        $this->deductCredits($webapp->id, $credits, 'reel_render');
        $reelId = $this->logReel($webapp->id, $user->sub, $input, $result, 'completed', null, $credits);

        Response::success([
            'reel_id' => $reelId, 'video_url' => $result['video_url'],
            'script' => $result['script'], 'format' => $result['format'],
            'duration' => $result['duration'], 'credits_used' => $credits,
            'has_ai_images' => !empty($result['has_ai_images']),
            'tts_provider' => $result['tts_provider'] ?? '',
        ], 'Reel generiert!');
    }

    /** POST /generate/reel-script — Nur Skript (1 Credit) */
    public function scriptOnly(): void
    {
        $user = $this->auth(); $webapp = $this->getWebApp($user);
        $input = $this->input();
        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) { Response::error('Thema fehlt.', 422); return; }

        $this->checkCredits($webapp->id, 1);
        $keys = AiKeyResolver::resolve($webapp->id);
        $format = $input['format'] ?? 'reel';
        $duration = (int)($input['duration'] ?? 30);
        $style = $input['style'] ?? 'educational';
        $slideCount = match(true) { $duration <= 15 => 3, $duration <= 30 => 5, default => 7 };
        $formatLabel = match($format) { 'story' => 'Instagram Story', 'short' => 'YouTube Short', default => 'Instagram Reel / TikTok' };

        $system = "Du bist ein Social-Media-Experte. Erstelle virale {$formatLabel}-Skripte. Antworte auf Deutsch. NUR valides JSON.";
        $prompt = "Erstelle ein {$formatLabel}-Skript: \"{$topic}\"\nDauer: ~{$duration}s, Stil: {$style}, genau {$slideCount} Slides.\n\nJSON: {\"hook\":\"...\",\"slides\":[{\"text\":\"...\",\"speaker_text\":\"...\"}],\"caption\":\"...\",\"hashtags\":[\"#...\"],\"cta\":\"...\"}";

        $result = $this->callAI($keys, $system, $prompt);
        if (!$result) { Response::error('KI-Generierung fehlgeschlagen.', 500); return; }

        $parsed = $this->parseJSON($result);
        if (!$parsed) { Response::error('JSON-Parsing fehlgeschlagen.', 500); return; }

        $this->deductCredits($webapp->id, 1, 'reel_script');
        Response::success(['script' => $parsed, 'credits_used' => 1], 'Skript generiert!');
    }

    /** GET /reels */
    public function list(): void
    {
        $user = $this->auth(); $webapp = $this->getWebApp($user);
        $reels = $this->db->query("SELECT id, format, status, video_url, credits_used, created_at, JSON_UNQUOTE(JSON_EXTRACT(input_data, '$.topic')) as topic FROM reel_generations WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 50", [$webapp->id]);
        Response::success(['reels' => $reels]);
    }

    /** GET /reels/{id}/download */
    public function download(array $params): void
    {
        $user = $this->auth(); $webapp = $this->getWebApp($user);
        $id = (int)($params['id'] ?? 0);
        $reel = $this->db->queryOne("SELECT video_file FROM reel_generations WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$reel || empty($reel->video_file) || !file_exists($reel->video_file)) { Response::error('Reel nicht gefunden.', 404); return; }
        header('Content-Type: video/mp4');
        header('Content-Disposition: attachment; filename="reel_' . $id . '.mp4"');
        header('Content-Length: ' . filesize($reel->video_file));
        readfile($reel->video_file); exit;
    }

    // ═══════════════════════════════════════════════════════════

    private function checkCredits(int $wid, int $min): void
    {
        $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        if (!$bal || (int)$bal->balance < $min) { Response::error("Nicht genug Credits. Ben\u00f6tigt: {$min}", 402); exit; }
    }

    private function logReel(int $wid, int $uid, array $input, ?array $result, string $status, ?string $error = null, int $credits = 0): int
    {
        return $this->db->insert("INSERT INTO reel_generations (webapp_id, user_id, format, input_data, result_data, video_url, video_file, status, credits_used, error_message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$wid, $uid, $input['format'] ?? 'reel', json_encode($input), $result ? json_encode($result['script'] ?? []) : null, $result['video_url'] ?? null, $result['video_file'] ?? null, $status, $credits, $error]);
    }

    private function deductCredits(int $wid, int $amount, string $key): void
    {
        try {
            $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
            if ($bal && (int)$bal->balance >= $amount) {
                $this->db->execute("UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?", [$amount, $wid]);
                $this->db->insert("INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())", [$wid, -$amount, $key, (int)$bal->balance - $amount]);
            }
        } catch (\Exception $e) {}
    }

    private function parseJSON(string $raw): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($raw)));
        $p = json_decode($clean, true);
        if (!$p && preg_match('/\{[\s\S]*\}/m', $clean, $m)) $p = json_decode($m[0], true);
        return $p;
    }

    private function callAI(object $keys, string $system, string $prompt): ?string
    {
        if (!empty($keys->gemini_api_key)) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$keys->gemini_api_key}";
            $r = $this->http($url, ['system_instruction' => ['parts' => [['text' => $system]]], 'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]], 'generationConfig' => ['temperature' => 0.8, 'maxOutputTokens' => 2048, 'responseMimeType' => 'application/json']]);
            if ($t = ($r['candidates'][0]['content']['parts'][0]['text'] ?? null)) return $t;
        }
        if (!empty($keys->openai_api_key)) {
            $r = $this->http('https://api.openai.com/v1/chat/completions', ['model' => 'gpt-4o-mini', 'max_tokens' => 2048, 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $prompt]], 'response_format' => ['type' => 'json_object']], ['Authorization: Bearer ' . $keys->openai_api_key]);
            return $r['choices'][0]['message']['content'] ?? null;
        }
        return null;
    }

    private function http(string $url, array $p, array $h = []): array
    {
        $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($p), CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $h), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
        $b = curl_exec($ch); curl_close($ch); return json_decode($b ?: '{}', true) ?: [];
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $u): object { $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]); if (!$w) { Response::error('Keine WebApp.', 404); exit; } return $w; }
    private function input(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
