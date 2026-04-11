<?php
/**
 * glulando.de — VSL Sync Render Controller v1.1
 * v1.1: FIX voice_id an Pipeline uebergeben
 * v1.0: Synchrones VSL-Rendering: TTS → Slides → FFmpeg → Bunny
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\VslVideoPipeline;

class VslSyncRenderController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function render(array $params = []): void
    {
        set_time_limit(600);
        ignore_user_abort(true);
        @ini_set('memory_limit', '512M');
        @ini_set('display_errors', '0');

        $user = $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $vslId = (int)($params['vslId'] ?? 0);

        if (!$vslId) {
            Response::error('Keine VSL-ID.', 422);
            return;
        }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $voiceProvider = $input['tts_provider'] ?? 'openai';
        $voiceId = $input['voice_id'] ?? '';

        $vsl = $this->db->queryOne(
            "SELECT id, title, script, headline, subheadline, background_color, text_color
             FROM vsls WHERE id = ? AND webapp_id = ?",
            [$vslId, $wid]
        );

        if (!$vsl) {
            Response::error('VSL nicht gefunden.', 404);
            return;
        }

        if (empty($vsl->script)) {
            Response::error('VSL hat kein Script.', 422);
            return;
        }

        $this->db->execute(
            "UPDATE vsls SET status = 'rendering', voice_provider = ? WHERE id = ?",
            [$voiceProvider, $vslId]
        );

        $duration = max(5, min(25, (int)(str_word_count($vsl->script) / 150)));
        $headline = $vsl->headline ?: $vsl->title;

        // v1.1: voice_id in opts fuer Pipeline
        $opts = [];
        if (!empty($voiceId)) {
            $opts['voice_id'] = $voiceId;
        }

        try {
            $pipeline = new VslVideoPipeline($wid);
            $result = $pipeline->execute(
                $vslId,
                $vsl->script,
                $headline,
                $vsl->title,
                $voiceProvider,
                $duration,
                $opts
            );

            $videoUrl = $result['video_url'] ?? '';
            $steps = $result['steps'] ?? [];
            $errors = $result['errors'] ?? [];
            $pipeLog = implode("\n", $pipeline->getLog());

            $newStatus = !empty($videoUrl) ? 'draft' : 'failed';
            $this->db->execute(
                "UPDATE vsls SET video_url = ?, status = ?, duration_minutes = ?, pipeline_log = ? WHERE id = ?",
                [$videoUrl, $newStatus, $duration, $pipeLog, $vslId]
            );

            if (empty($videoUrl) && !empty($errors)) {
                Response::error('Rendering fehlgeschlagen: ' . implode(', ', $errors), 500);
                return;
            }

            Response::success([
                'vsl_id'    => $vslId,
                'video_url' => $videoUrl,
                'has_video' => !empty($videoUrl),
                'duration'  => $duration,
                'steps'     => $steps,
                'errors'    => $errors,
            ], 'VSL-Video erfolgreich erstellt!');

        } catch (\Throwable $e) {
            $this->db->execute(
                "UPDATE vsls SET status = 'failed', pipeline_log = ? WHERE id = ?",
                ['Exception: ' . $e->getMessage(), $vslId]
            );
            Response::error('Rendering-Fehler: ' . $e->getMessage(), 500);
        }
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) {
            Response::error('Nicht autorisiert', 401);
            exit;
        }
        return $u;
    }
}
