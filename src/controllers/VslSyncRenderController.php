<?php
/**
 * glulando.de — VSL Sync Render Controller v1.0
 * Synchrones VSL-Rendering: TTS → Slides → FFmpeg → Bunny
 * Ersetzt async Job-Queue fuer PPTX-VSL-Rendering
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

    /**
     * POST /api/v1/admin/pptx-course/start-vsl-render/{vslId}
     * Synchrones Rendering — blockiert bis fertig (max 5 Min)
     */
    public function render(array $params = []): void
    {
        set_time_limit(600);
        ignore_user_abort(true);
        @ini_set('memory_limit', '512M');
        @ini_set('display_errors', '0');

        $user = $this->getAuthUser();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $vslId = (int)($params['vslId'] ?? 0);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $voiceProvider = $input['tts_provider'] ?? 'openai';
        $voiceId = $input['voice_id'] ?? 'alloy';

        // VSL laden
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

        // Status auf rendering setzen
        $this->db->execute(
            "UPDATE vsls SET status = 'rendering', voice_provider = ? WHERE id = ?",
            [$voiceProvider, $vslId]
        );

        $duration = max(5, min(25, (int)(str_word_count($vsl->script) / 150)));
        $headline = $vsl->headline ?: $vsl->title;

        // Pipeline ausfuehren
        $pipeline = new VslVideoPipeline($wid);
        $result = $pipeline->execute(
            $vslId,
            $vsl->script,
            $headline,
            $vsl->title,
            $voiceProvider,
            $duration,
            []
        );

        $videoUrl = $result['video_url'] ?? '';
        $steps = $result['steps'] ?? [];
        $errors = $result['errors'] ?? [];
        $pipeLog = implode("\n", $pipeline->getLog());

        // VSL aktualisieren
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
