<?php
/**
 * glulando.de — Member Detail Controller v3.4
 * v3.4: + webinars-Sektion: Webinar-Registrierungen inkl. watch_pct (Sehdauer),
 *       attended, room_opened_at. Match via user_id ODER Email, da Workshop-
 *       Registrierung oft VOR der Community-Registrierung erfolgt.
 * v3.3: consent_log-Query liefert jetzt auch ref_id + ref_label. Ohne diese
 *       Felder liess sich bei kurs-/objektbezogenen Consents (course_disclaimer,
 *       health_diary, health_nutrition) nicht nachweisen, WORAUF sich die
 *       Kenntnisnahme bezog. ref_label ist eine Momentaufnahme des Titels und
 *       bleibt gueltig, auch wenn der Kurs spaeter umbenannt/geloescht wird.
 * v3.2: + affiliate_sales (Lite: DS24-Käufe der Member über Admin-Affiliate-Links)
 * v3.1: + phone, gender, bio, avatar_url, utm_medium, utm_campaign, referred_by (Affiliate-Info)
 * v3:   + DSGVO-Dokumentation (Consents, Push, Login-IP), Login-As entfernt
 * v2:   + Gamification-Daten, registration_ip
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

    public function detail(array $params = []): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $webappId = $GLOBALS['webapp_id'];
        $id = (int) ($params['id'] ?? 0);

        $user = $this->db->queryOne(
            "SELECT id, email, phone, name, first_name, last_name, gender, bio, avatar_url,
                    access_level, status, onboarding_completed,
                    signup_source_type, signup_source_id,
                    signup_utm_source, signup_utm_medium, signup_utm_campaign,
                    referred_by_affiliate_id,
                    email_verified_at, tos_accepted_at, last_login_at, created_at, registration_ip
             FROM users WHERE id = ? AND tenant_id = ? AND role IN ('member','free')",
            [$id, $tenantId]
        );
        if (!$user) { Response::error('Mitglied nicht gefunden.', 404); return; }

        $referredBy = null;
        if (!empty($user->referred_by_affiliate_id)) {
            $aff = $this->db->queryOne(
                "SELECT a.id, a.promo_code, a.status, u.name, u.email
                 FROM affiliates a
                 LEFT JOIN users u ON u.id = a.user_id
                 WHERE a.id = ? LIMIT 1",
                [(int)$user->referred_by_affiliate_id]
            );
            if ($aff) {
                $referredBy = [
                    'affiliate_id' => (int)$aff->id,
                    'promo_code'   => $aff->promo_code,
                    'status'       => $aff->status,
                    'name'         => $aff->name,
                    'email'        => $aff->email,
                ];
            }
        }

        $credits = $this->db->queryOne(
            "SELECT balance, total_purchased, total_used FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$id, $webappId]
        );

        $activity = $this->db->queryOne(
            "SELECT
                (SELECT COUNT(*) FROM posts WHERE user_id = ? AND webapp_id = ?) as posts_count,
                (SELECT COUNT(*) FROM comments WHERE user_id = ?) as comments_count,
                (SELECT COUNT(*) FROM chat_messages WHERE user_id = ? AND webapp_id = ?) as chat_messages,
                (SELECT COUNT(*) FROM course_progress WHERE user_id = ? AND completed = 1) as courses_completed,
                (SELECT COUNT(DISTINCT course_id) FROM course_progress WHERE user_id = ?) as courses_enrolled",
            [$id, $webappId, $id, $id, $webappId, $id, $id]
        );

        $gamification = $this->db->queryOne(
            "SELECT xp_total, xp_this_week, level, level_name, streak_days, streak_best, badges_earned, last_activity_date
             FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
            [$id, $webappId]
        );

        $pointsBalance = $this->db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) as total
             FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
            [$id, $webappId]
        );

        $courses = $this->db->query(
            "SELECT c.title, cp.progress_percent, cp.completed, cp.updated_at
             FROM course_progress cp JOIN courses c ON c.id = cp.course_id
             WHERE cp.user_id = ? AND c.webapp_id = ? ORDER BY cp.updated_at DESC LIMIT 10",
            [$id, $webappId]
        );

        $purchases = $this->db->query(
            "SELECT c.title, ce.source, ce.status, ce.created_at
             FROM course_enrollments ce JOIN courses c ON c.id = ce.course_id
             WHERE ce.user_id = ? AND ce.webapp_id = ? ORDER BY ce.created_at DESC LIMIT 10",
            [$id, $webappId]
        );

        // v3.4: Webinar-Teilnahme (Workshop-Funnel). Match via user_id ODER Email,
        // da die Webinar-Registrierung meist VOR dem Community-Account erfolgt
        // und user_id in webinar_registrations dann NULL ist.
        $webinars = [];
        try {
            $webinars = $this->db->query(
                "SELECT w.title, w.duration_minutes, wr.attended, wr.watch_pct,
                        wr.room_opened_at, wr.registered_at
                 FROM webinar_registrations wr
                 JOIN webinars w ON w.id = wr.webinar_id
                 WHERE wr.webapp_id = ? AND (wr.user_id = ? OR wr.email = ?)
                 ORDER BY wr.registered_at DESC LIMIT 5",
                [$webappId, $id, $user->email]
            ) ?: [];
        } catch (\Throwable $e) { $webinars = []; }

        // v3.2: Affiliate-Sales (DS24-Käufe via Admin-Affiliate-Links) — Lite-Hauptfeature
        $affiliateSales = [];
        $affiliateSummary = ['count' => 0, 'total_sale' => 0.0, 'total_commission' => 0.0];
        $tableExists = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'affiliate_sales'"
        );
        if ($tableExists && (int)$tableExists->c > 0) {
            $affiliateSales = $this->db->query(
                "SELECT id, ds24_order_id, ds24_billing_type, product_id, product_name,
                        sale_amount, commission_amount, currency, status,
                        expert_id, post_id, created_at
                 FROM affiliate_sales
                 WHERE webapp_id = ? AND user_id = ?
                 ORDER BY created_at DESC LIMIT 25",
                [$webappId, $id]
            ) ?: [];
            $sum = $this->db->queryOne(
                "SELECT COUNT(*) AS c,
                        COALESCE(SUM(CASE WHEN status IN ('approved','paid') THEN sale_amount ELSE 0 END), 0) AS total_sale,
                        COALESCE(SUM(CASE WHEN status IN ('approved','paid') THEN commission_amount ELSE 0 END), 0) AS total_commission
                 FROM affiliate_sales
                 WHERE webapp_id = ? AND user_id = ?",
                [$webappId, $id]
            );
            if ($sum) {
                $affiliateSummary = [
                    'count' => (int)$sum->c,
                    'total_sale' => (float)$sum->total_sale,
                    'total_commission' => (float)$sum->total_commission,
                ];
            }
        }

        // v3.3: ref_id + ref_label ergaenzt — nur damit ist nachweisbar, worauf
        // sich ein objektbezogener Consent bezog (z.B. welcher Kurs).
        $consents = $this->db->query(
            "SELECT consent_type, ref_id, ref_label, version, action, ip_address, user_agent, created_at
             FROM consent_log WHERE user_id = ? ORDER BY created_at DESC",
            [$id]
        );

        $pushSub = $this->db->queryOne(
            "SELECT id, user_agent, created_at FROM push_subscriptions
             WHERE user_id = ? AND webapp_id = ? ORDER BY created_at DESC LIMIT 1",
            [$id, $webappId]
        );

        $loginInfo = [
            'registered_at'    => $user->created_at,
            'registration_ip'  => $user->registration_ip,
            'tos_accepted_at'  => $user->tos_accepted_at,
            'email_verified_at'=> $user->email_verified_at,
            'last_login_at'    => $user->last_login_at,
        ];

        Response::success([
            'member' => $user,
            'credits' => [
                'balance'         => (int) ($credits->balance ?? 0),
                'total_purchased' => (int) ($credits->total_purchased ?? 0),
                'total_used'      => (int) ($credits->total_used ?? 0),
            ],
            'activity'     => $activity,
            'gamification' => [
                'xp_total'     => (int) ($gamification->xp_total ?? 0),
                'xp_this_week' => (int) ($gamification->xp_this_week ?? 0),
                'level'        => (int) ($gamification->level ?? 1),
                'level_name'   => $gamification->level_name ?? 'Einsteiger',
                'streak_days'  => (int) ($gamification->streak_days ?? 0),
                'streak_best'  => (int) ($gamification->streak_best ?? 0),
                'badges'       => json_decode($gamification->badges_earned ?? '[]', true) ?: [],
                'points'       => (int) ($pointsBalance->total ?? 0),
            ],
            'courses'   => $courses ?: [],
            'purchases' => $purchases ?: [],
            'webinars'  => $webinars,
            'affiliate_sales' => $affiliateSales,
            'affiliate_summary' => $affiliateSummary,
            'acquisition' => [
                'source_type'  => $user->signup_source_type,
                'source_id'    => $user->signup_source_id,
                'utm_source'   => $user->signup_utm_source,
                'utm_medium'   => $user->signup_utm_medium,
                'utm_campaign' => $user->signup_utm_campaign,
                'referred_by'  => $referredBy,
            ],
            'dsgvo' => [
                'consents'   => $consents ?: [],
                'push'       => $pushSub ? ['subscribed_at' => $pushSub->created_at, 'user_agent' => $pushSub->user_agent] : null,
                'login'      => $loginInfo,
            ],
        ]);
    }
}
