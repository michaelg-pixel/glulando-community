<?php
/**
 * glulando.de — MemberWelcomePopupController v1.1 (13.06.2026)
 *
 * v1.1: + Tenant-Beschraenkung. Das Begruessungsvideo erscheint AUSSCHLIESSLICH
 *       in der Plattform-Community (tenant_id = 1, community.glulando.de) —
 *       NICHT in den White-Label-Communities der Admin-Kunden. superadmin_
 *       tutorial_videos ist plattformweit; ohne diese Sperre wuerde Michaels
 *       persoenliches Video jedem Member jeder Subdomain gezeigt.
 *
 * Einmaliges Begruessungs-Video-Popup beim ersten Login eines MEMBERS
 * (nicht Admin — Admins haben den Videokurs im Dashboard). Strikt getrennt
 * vom Admin-WelcomePopupController:
 *   - eigener page_key 'welcome_member'
 *   - eigene Flag-Spalte users.member_welcome_seen
 *   - nur fuer role IN ('member','free')
 *   - nur fuer tenant_id = 1 (Plattform-Community)
 *
 * Video pflegbar im SuperAdmin unter /superadmin/tutorial-videos
 * (page_key = 'welcome_member', Bunny/Vimeo).
 *
 * Routes (member-geschuetzt):
 *   GET  /api/v1/member/welcome-popup        -> { video|null, show: bool }
 *   POST /api/v1/member/welcome-popup/seen   -> setzt member_welcome_seen = 1
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MemberWelcomePopupController
{
    private const PAGE_KEY = 'welcome_member';

    // Nur in dieser Community erscheint das Begruessungsvideo (Plattform =
    // community.glulando.de). Andere Tenants (White-Label-Kunden) NIE.
    private const PLATFORM_TENANT_ID = 1;

    /**
     * Liefert das Member-Begruessungsvideo, sofern:
     *   - der eingeloggte User ein Member ist (member|free)
     *   - der Member zur Plattform-Community gehoert (tenant_id = 1)
     *   - users.member_welcome_seen = 0
     *   - ein aktives Video mit page_key='welcome_member' existiert
     * Sonst: { video: null, show: false }.
     */
    public function get(): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert', 401); return; }

        // Nur Member/Free — Admins/Superadmins bekommen das Popup NIE.
        if (!in_array($auth->role ?? '', ['member', 'free'], true)) {
            Response::success(['video' => null, 'show' => false]);
            return;
        }

        $db = Database::getInstance();

        $user = $db->queryOne(
            "SELECT id, member_welcome_seen, tenant_id FROM users WHERE id = ?",
            [(int)$auth->sub]
        );
        if (!$user) {
            Response::success(['video' => null, 'show' => false]);
            return;
        }

        // v1.1: Nur in der Plattform-Community (community.glulando.de) zeigen.
        // Member anderer Tenants (White-Label-Kunden) bekommen das Popup NIE —
        // und ihre member_welcome_seen-Flag bleibt unberuehrt (kein Auto-Set).
        if ((int)$user->tenant_id !== self::PLATFORM_TENANT_ID) {
            Response::success(['video' => null, 'show' => false]);
            return;
        }

        if ((int)$user->member_welcome_seen === 1) {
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
            // Kein Video konfiguriert -> direkt als gesehen markieren, damit der
            // Member nicht bei jedem Page-Load erneut gepingt wird.
            $db->execute("UPDATE users SET member_welcome_seen = 1 WHERE id = ?", [(int)$auth->sub]);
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

    /** Setzt users.member_welcome_seen = 1. Idempotent. */
    public function markSeen(): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert', 401); return; }

        $db = Database::getInstance();
        $db->execute(
            "UPDATE users SET member_welcome_seen = 1 WHERE id = ?",
            [(int)$auth->sub]
        );

        Response::success(['marked' => true]);
    }
}
