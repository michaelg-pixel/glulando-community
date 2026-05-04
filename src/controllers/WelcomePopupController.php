<?php
/**
 * WelcomePopupController v1.0
 *
 * Liefert das einmalige Welcome-Video, das beim ersten Login
 * eines neuen Admins als nicht-schliessbares Modal erscheint.
 *
 * Video wird im SuperAdmin unter /superadmin/tutorial-videos
 * mit page_key = 'welcome_popup' hinterlegt (Vimeo oder Bunny).
 *
 * Routes (siehe routes-admin-core.php):
 *   GET  /api/v1/admin/welcome-popup        -> { video|null, show: bool }
 *   POST /api/v1/admin/welcome-popup/seen   -> markiert users.welcome_seen = 1
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WelcomePopupController
{
    private const PAGE_KEY = 'welcome_popup';

    /**
     * Liefert das Welcome-Video, sofern:
     *   - der eingeloggte User Admin ist
     *   - users.welcome_seen = 0
     *   - ein aktives Video mit page_key = 'welcome_popup' existiert
     *
     * Sonst: { video: null, show: false } -> Frontend zeigt nichts.
     */
    public function get(): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert', 401); return; }
        if (($auth->role ?? '') !== 'admin') {
            Response::success(['video' => null, 'show' => false]);
            return;
        }

        $db = Database::getInstance();

        $user = $db->queryOne(
            "SELECT id, welcome_seen FROM users WHERE id = ?",
            [(int)$auth->sub]
        );
        if (!$user) {
            Response::success(['video' => null, 'show' => false]);
            return;
        }
        if ((int)$user->welcome_seen === 1) {
            Response::success(['video' => null, 'show' => false]);
            return;
        }

        $v = $db->queryOne(
            "SELECT id, video_type, video_url, video_id, title, description
             FROM superadmin_tutorial_videos
             WHERE page_key = ? AND is_active = 1
             LIMIT 1",
            [self::PAGE_KEY]
        );

        if (!$v) {
            // Kein Video konfiguriert -> Welcome direkt als gesehen markieren,
            // damit der Admin nicht bei jedem Page-Load erneut gepingt wird.
            $db->execute("UPDATE users SET welcome_seen = 1 WHERE id = ?", [(int)$auth->sub]);
            Response::success(['video' => null, 'show' => false]);
            return;
        }

        Response::success([
            'show'  => true,
            'video' => [
                'id'          => (int)$v->id,
                'video_type'  => $v->video_type,   // 'vimeo' | 'bunny'
                'video_url'   => $v->video_url,
                'video_id'    => $v->video_id,
                'title'       => $v->title,
                'description' => $v->description,
            ],
        ]);
    }

    /**
     * Setzt users.welcome_seen = 1. Idempotent.
     */
    public function markSeen(): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert', 401); return; }

        $db = Database::getInstance();
        $db->execute(
            "UPDATE users SET welcome_seen = 1 WHERE id = ?",
            [(int)$auth->sub]
        );

        Response::success(['marked' => true]);
    }
}
