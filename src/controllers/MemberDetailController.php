<?php
/**
 * glulando.de — Member Detail Controller
 * UPDATE 03.03.2026: Mitglied-Detailansicht mit Signup-Source, Consents, Credits, Activity
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MemberDetailController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/admin/members/{id}/detail
     * Vollstaendige Mitglied-Detailansicht fuer den Admin
     */
    public function detail(int $id): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $webappId = $GLOBALS['webapp_id'];

        // User-Basisdaten inkl. Signup-Source
        $user = $this->db->queryOne(
            "SELECT id, email, name, first_name, last_name, access_level, status,
                    signup_source_type, signup_source_id, signup_utm_source, signup_utm_medium, signup_utm_campaign,
                    email_verified_at, tos_accepted_at, last_login_at, created_at
             FROM users WHERE id = ? AND tenant_id = ? AND role IN ('member','free')",
            [$id, $tenantId]
        );
        if (!$user) { Response::error('Mitglied nicht gefunden.', 404); return; }

        // Signup-Source Name aufloesen
        $sourceName = null;
        if ($user->signup_source_id) {
            switch ($user->signup_source_type) {
                case 'webinar':
                    $src = $this->db->queryOne("SELECT title FROM webinars WHERE id = ?", [$user->signup_source_id]);
                    $sourceName = $src->title ?? null;
                    break;
                case 'vsl':
                    $src = $this->db->queryOne("SELECT title FROM vsls WHERE id = ?", [$user->signup_source_id]);
                    $sourceName = $src->title ?? null;
                    break;
                case 'landing_page':
                    $src = $this->db->queryOne("SELECT title FROM landing_pages WHERE id = ?", [$user->signup_source_id]);
                    $sourceName = $src->title ?? null;
                    break;
            }
        }

        // Credits
        $credits = $this->db->queryOne(
            "SELECT balance, total_purchased, total_used FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$id, $webappId]
        );

        // Consent-Log (rechtliche Nachweise)
        $consents = $this->db->query(
            "SELECT consent_type, version, action, ip_address, user_agent, created_at
             FROM consent_log WHERE user_id = ? ORDER BY created_at DESC",
            [$id]
        );

        // Email Opt-Ins
        $optIns = $this->db->query(
            "SELECT opt_in_type, confirmed, confirmed_at, ip_address, created_at
             FROM email_opt_ins WHERE email = ? AND webapp_id = ?",
            [$user->email, $webappId]
        );

        // Webinar-Registrierungen
        $webinarRegs = $this->db->query(
            "SELECT w.title, wr.registered_at, wr.attended
             FROM webinar_registrations wr
             JOIN webinars w ON w.id = wr.webinar_id
             WHERE wr.user_id = ? AND w.webapp_id = ?
             ORDER BY wr.registered_at DESC LIMIT 10",
            [$id, $webappId]
        );

        // Aktivitaets-Statistik
        $activity = $this->db->queryOne(
            "SELECT
                (SELECT COUNT(*) FROM posts WHERE user_id = ? AND webapp_id = ?) as posts_count,
                (SELECT COUNT(*) FROM comments WHERE user_id = ?) as comments_count,
                (SELECT COUNT(*) FROM chat_messages WHERE user_id = ? AND webapp_id = ?) as chat_messages,
                (SELECT COUNT(*) FROM course_progress WHERE user_id = ? AND completed = 1) as courses_completed,
                (SELECT COUNT(DISTINCT course_id) FROM course_progress WHERE user_id = ?) as courses_enrolled",
            [$id, $webappId, $id, $id, $webappId, $id, $id]
        );

        Response::success([
            'member' => $user,
            'signup_source' => [
                'type'     => $user->signup_source_type ?? 'direct',
                'name'     => $sourceName,
                'utm'      => [
                    'source'   => $user->signup_utm_source,
                    'medium'   => $user->signup_utm_medium,
                    'campaign' => $user->signup_utm_campaign,
                ],
            ],
            'credits' => [
                'balance'         => (int) ($credits->balance ?? 0),
                'total_purchased' => (int) ($credits->total_purchased ?? 0),
                'total_used'      => (int) ($credits->total_used ?? 0),
            ],
            'consents'    => $consents,
            'opt_ins'     => $optIns,
            'webinars'    => $webinarRegs,
            'activity'    => $activity,
        ]);
    }
}
