<?php
/**
 * glulando.de — Member VSL Controller v1.0
 * Member-seitige VSL-Uebersicht + Job-Status-Polling
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MemberVslController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/my-vsls — Alle VSLs des Members
     */
    public function index(array $params = []): void
    {
        $user = $this->getAuthUser();
        $wid = $this->getWebappId($user);

        $vsls = $this->db->query(
            "SELECT id, title, audience, style, headline, video_url, voice_provider, duration_minutes, status, created_at 
             FROM vsls WHERE webapp_id = ? AND user_id = ? ORDER BY created_at DESC LIMIT 50",
            [$wid, $user->sub]
        );

        $items = array_map(fn($v) => [
            'id'              => (int)$v->id,
            'title'           => $v->title,
            'audience'        => $v->audience,
            'style'           => $v->style,
            'headline'        => $v->headline,
            'video_url'       => $v->video_url,
            'voice_provider'  => $v->voice_provider,
            'duration_minutes'=> (int)$v->duration_minutes,
            'status'          => $v->status,
            'has_video'       => !empty($v->video_url),
            'created_at'      => $v->created_at,
        ], $vsls);

        Response::success(['vsls' => $items, 'count' => count($items)]);
    }

    /**
     * GET /api/v1/my-vsls/{id} — Einzelnes VSL mit Skript
     */
    public function show(string $id = ''): void
    {
        $user = $this->getAuthUser();
        $wid = $this->getWebappId($user);

        $vsl = $this->db->queryOne(
            "SELECT * FROM vsls WHERE id = ? AND webapp_id = ? AND user_id = ?",
            [(int)$id, $wid, $user->sub]
        );

        if (!$vsl) {
            Response::error('VSL nicht gefunden.', 404);
            return;
        }

        Response::success([
            'id'               => (int)$vsl->id,
            'title'            => $vsl->title,
            'audience'         => $vsl->audience,
            'style'            => $vsl->style,
            'headline'         => $vsl->headline,
            'subheadline'      => $vsl->subheadline,
            'script'           => $vsl->script,
            'video_url'        => $vsl->video_url,
            'voice_provider'   => $vsl->voice_provider,
            'duration_minutes' => (int)$vsl->duration_minutes,
            'cta_text'         => $vsl->cta_text,
            'cta_url'          => $vsl->cta_url,
            'background_color' => $vsl->background_color,
            'text_color'       => $vsl->text_color,
            'status'           => $vsl->status,
            'has_video'        => !empty($vsl->video_url),
            'created_at'       => $vsl->created_at,
        ]);
    }

    /**
     * GET /api/v1/my-vsls/{id}/status — Leichtgewichtiges Status-Polling
     * Frontend pollt alle 5s bis status != 'pending' && != 'rendering'
     */
    public function status(string $id = ''): void
    {
        $user = $this->getAuthUser();
        $wid = $this->getWebappId($user);

        $vsl = $this->db->queryOne(
            "SELECT v.id, v.status, v.video_url, v.title,
                    j.status AS job_status, j.error_message, j.attempts, j.max_attempts
             FROM vsls v
             LEFT JOIN async_jobs j ON j.job_type = 'vsl_render' 
                 AND JSON_EXTRACT(j.payload, '$.vsl_id') = v.id
                 AND j.webapp_id = v.webapp_id
             WHERE v.id = ? AND v.webapp_id = ? AND v.user_id = ?
             ORDER BY j.created_at DESC LIMIT 1",
            [(int)$id, $wid, $user->sub]
        );

        if (!$vsl) {
            Response::error('VSL nicht gefunden.', 404);
            return;
        }

        $isProcessing = in_array($vsl->status, ['pending', 'rendering']);
        $jobFailed = $vsl->job_status === 'failed';

        Response::success([
            'id'           => (int)$vsl->id,
            'title'        => $vsl->title,
            'status'       => $vsl->status,
            'video_url'    => $vsl->video_url,
            'has_video'    => !empty($vsl->video_url),
            'is_processing'=> $isProcessing,
            'job_status'   => $vsl->job_status,
            'job_error'    => $jobFailed ? $vsl->error_message : null,
            'retry_possible'=> $jobFailed && ((int)($vsl->attempts ?? 0) < (int)($vsl->max_attempts ?? 3)),
        ]);
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function getWebappId(object $user): int
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp.', 404); exit; }
        return (int)$webapp->id;
    }
}
