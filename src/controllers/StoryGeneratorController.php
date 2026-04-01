<?php
/**
 * glulando.de — Story Generator Controller v1.0
 * Story-Slides als PNGs generieren + zu Reel konvertieren
 *
 * POST /api/v1/admin/generate/story-slides    — Story-Slides als PNGs (2 Cr)
 * POST /api/v1/admin/generate/story-to-reel   — Story-Slides → Reel MP4 (3 Cr)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\StoryGeneratorService;

class StoryGeneratorController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /generate/story-slides — PNGs generieren */
    public function generateSlides(): void
    {
        $user = $this->auth(); $webapp = $this->getWebApp($user);
        $input = $this->input();
        if (empty(trim($input['topic'] ?? ''))) { Response::error('Thema fehlt.', 422); return; }
        $this->checkCredits($webapp->id, 2);

        $svc = new StoryGeneratorService($webapp->id, (int)$user->sub);
        $result = $svc->generateSlides($input);

        if (!$result['success']) { Response::error($result['error'], 500); return; }

        // Credits: 2 ohne fal.ai, 3 mit KI-Bildern
        $credits = !empty($result['has_ai_images']) ? 3 : 2;
        $this->deductCredits($webapp->id, $credits, 'story_slides');

        // Log
        $this->db->insert(
            "INSERT INTO reel_generations (webapp_id, user_id, format, input_data, result_data, status, credits_used, created_at) VALUES (?, ?, 'story', ?, ?, 'completed', ?, NOW())",
            [$webapp->id, $user->sub, json_encode($input), json_encode($result['script'] ?? []), $credits]
        );

        Response::success([
            'slides'        => $result['slides'],
            'script'        => $result['script'],
            'slide_count'   => $result['slide_count'],
            'has_ai_images' => $result['has_ai_images'],
            'credits_used'  => $credits,
            'style_info'    => $result['style_info'] ?? [],
        ], 'Story-Slides generiert!');
    }

    /** POST /generate/story-to-reel — Slides → Video */
    public function toReel(): void
    {
        $user = $this->auth(); $webapp = $this->getWebApp($user);
        $input = $this->input();
        if (empty($input['slide_urls'])) { Response::error('Keine Slides.', 422); return; }
        $this->checkCredits($webapp->id, 3);

        $svc = new StoryGeneratorService($webapp->id, (int)$user->sub);
        $result = $svc->slidesToReel($input);

        if (!$result['success']) { Response::error($result['error'], 500); return; }

        $this->deductCredits($webapp->id, 3, 'story_to_reel');

        $reelId = $this->db->insert(
            "INSERT INTO reel_generations (webapp_id, user_id, format, input_data, result_data, video_url, video_file, status, credits_used, created_at) VALUES (?, ?, 'story_reel', ?, ?, ?, ?, 'completed', 3, NOW())",
            [$webapp->id, $user->sub, json_encode($input), json_encode($input['script'] ?? []), $result['video_url'], $result['video_file']]
        );

        Response::success([
            'reel_id'      => $reelId,
            'video_url'    => $result['video_url'],
            'duration'     => $result['duration'],
            'credits_used' => 3,
            'tts_provider' => $result['tts_provider'] ?? '',
        ], 'Story → Reel konvertiert!');
    }

    // ═══════════════════════════════════════════════════

    private function checkCredits(int $wid, int $min): void
    {
        $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        if (!$bal || (int)$bal->balance < $min) { Response::error("Nicht genug Credits ({$min}).", 402); exit; }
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

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $u): object { $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]); if (!$w) { Response::error('Keine WebApp.', 404); exit; } return $w; }
    private function input(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
