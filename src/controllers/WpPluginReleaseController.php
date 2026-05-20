<?php
/**
 * glulando.de — WpPluginReleaseController v1.0 (20.05.2026)
 *
 * SuperAdmin-Endpoint: POST /wp-plugins/{id}/release
 * Body: { version: "1.2.0", changelog: "..." }
 *
 * Triggert:
 *   - DB-Update von current_version/changelog/version_released_at
 *   - Push-Notification an alle aktiven Lizenz-Inhaber
 *   - Auto-Feed-Post im Plugin-Q&A-Space
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\WpPluginReleaseService;

class WpPluginReleaseController
{
    public function release(array $params): void
    {
        // Auth: SuperAdmin
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user || ($user->role ?? null) !== 'superadmin') {
            Response::error('SuperAdmin erforderlich', 403);
            return;
        }

        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Plugin-ID fehlt', 400); return; }

        $data = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
        $version   = trim((string)($data['version'] ?? ''));
        $changelog = trim((string)($data['changelog'] ?? ''));

        if ($version === '') {
            Response::error('Version ist erforderlich', 400);
            return;
        }

        @set_time_limit(60);

        $svc = new WpPluginReleaseService();
        $result = $svc->release($id, $version, $changelog);

        if (!($result['success'] ?? false)) {
            Response::error($result['error'] ?? 'Release fehlgeschlagen', 400);
            return;
        }

        Response::success([
            'message'    => 'Release ausgef\u{00fc}hrt',
            'version'    => $result['version'],
            'push_sent'  => $result['push']['sent']  ?? 0,
            'push_total' => $result['push']['total'] ?? 0,
            'post_id'    => $result['post']['post_id'] ?? null,
        ]);
    }
}
