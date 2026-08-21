<?php
/**
 * glulando.de — MemberOnboardingChecklistController v1.5 (21.08.2026)
 *
 * v1.5: + Task 'newsletter_optin' (E-Mail-Tipps aktivieren). Der Member
 *       bekam die Punkte ueber das Benachrichtigungs-Sheet, in der
 *       Checkliste tauchte der Schritt aber gar nicht auf — es sah aus, als
 *       waere nichts passiert. Jetzt steht er direkt neben dem Push-Task.
 *       Erledigt-Ableitung robust ueber consent_log (marketing_email,
 *       accepted), nicht nur ueber gamification_points: eine erteilte
 *       Einwilligung zaehlt auch dann, wenn die Punktevergabe mal
 *       fehlgeschlagen ist.
 *       Link 'newsletter' ist wie 'push' KEIN Router-Ziel — das Frontend
 *       oeffnet damit das Benachrichtigungs-Sheet (window.GlNotifySheet).
 * v1.4: + Task 'push_enabled' (Benachrichtigungen aktivieren). Der Soft-Ask-
 *       Banner ist einmalig und leicht zu uebersehen — in webapp_id=1 hatten
 *       nur 7 von 45 Membern ein Push-Abo. Erledigt-Ableitung ueber
 *       push_subscriptions. Link 'push' ist ein Sonderfall, den das Frontend
 *       ueber window.GlPushOptin() abfaengt.
 * v1.3: Label 'diary_use' auf "Nutze das Erfolgs-Tagebuch" umgestellt.
 * v1.2: (a) KI-Coach-Task ersetzt durch Tagebuch-Task 'diary_use'.
 *       (b) FIX 'community_post': aus der posts-Tabelle abgeleitet, weil die
 *       Punktevergabe erst ab 80 Zeichen greift (Anti-Farming).
 * v1.1: FIX ai_coach_chat-Link (entfaellt mit v1.2).
 *
 * "Erste Schritte"-Checkliste fuer neue Member. Tasks werden aus vorhandenen
 * Aktivitaeten abgeleitet (Punkte, Posts, Tagebuch, Avatar, Push, Consent).
 *
 * Routes (registriert in routes-gamification-earn.php, AuthMiddleware):
 *   GET  /api/v1/gamification/onboarding-checklist
 *   POST /api/v1/gamification/onboarding-tour-done
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\GamificationService;

class MemberOnboardingChecklistController
{
    /** action_key => [label, link, icon] — Reihenfolge = Anzeige-Reihenfolge */
    private const TASKS = [
        'onboarding_tour'   => ['Mach die Kurz-Tour',                 'tour',       "\u{1F9ED}"],
        'push_enabled'      => ['Benachrichtigungen aktivieren',      'push',       "\u{1F514}"],
        'newsletter_optin'  => ['E-Mail-Tipps aktivieren',            'newsletter', "\u{1F4E7}"],
        'profile_picture'   => ['Lade dein Profilbild hoch',          '/profile',   "\u{1F4F8}"],
        'diary_use'         => ['Nutze das Erfolgs-Tagebuch',         '/diary',     "\u{1F4D3}"],
        'community_comment' => ['Schreib deinen 1. Kommentar',        '/dashboard', "\u{1F4AC}"],
        'community_post'    => ['Erstelle deinen 1. Post',            '/dashboard', "\u{270D}\u{FE0F}"],
    ];

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET — Checklist-Status */
    public function status(array $params): void
    {
        [$user, $webapp] = $this->auth();

        // Nur Member/Free — Admins bekommen keine Checkliste
        if (!in_array($user->role ?? '', ['member', 'free'], true)) {
            Response::success(['tasks' => [], 'all_done' => true]);
            return;
        }

        $uid = (int)$user->sub;
        $wid = (int)$webapp->id;

        $keys = array_keys(self::TASKS);
        $ph = implode(',', array_fill(0, count($keys), '?'));

        // Erledigte Tasks: existierende Punkte-Eintraege pro action_key
        $doneRows = $this->db->query(
            "SELECT DISTINCT reference_type FROM gamification_points
             WHERE user_id = ? AND webapp_id = ? AND reference_type IN ($ph)",
            array_merge([$uid, $wid], $keys)
        );
        $done = array_map(fn($r) => $r->reference_type, $doneRows);

        // Profilbild zaehlt auch ohne Punkte-Eintrag als erledigt
        if (!in_array('profile_picture', $done, true)) {
            $u = $this->db->queryOne("SELECT avatar_url FROM users WHERE id = ?", [$uid]);
            if ($u && !empty($u->avatar_url)) $done[] = 'profile_picture';
        }

        // v1.4: Ein bestehendes Push-Abo zaehlt, auch ohne Punkte-Eintrag.
        if (!in_array('push_enabled', $done, true)) {
            try {
                $s = $this->db->queryOne(
                    "SELECT id FROM push_subscriptions
                     WHERE user_id = ? AND webapp_id = ? LIMIT 1",
                    [$uid, $wid]
                );
                if ($s) $done[] = 'push_enabled';
            } catch (\Throwable $ex) { /* ignore */ }
        }

        // v1.5: Erteilte Marketing-Einwilligung zaehlt, auch ohne Punkte.
        if (!in_array('newsletter_optin', $done, true)) {
            try {
                $c = $this->db->queryOne(
                    "SELECT action FROM consent_log
                      WHERE user_id = ? AND consent_type = 'marketing_email'
                      ORDER BY id DESC LIMIT 1",
                    [$uid]
                );
                if ($c && ($c->action ?? '') === 'accepted') $done[] = 'newsletter_optin';
            } catch (\Throwable $ex) { /* ignore */ }
        }

        // v1.2: Tagebuch-Nutzung robust ueber einen echten Eintrag ableiten.
        if (!in_array('diary_use', $done, true)) {
            try {
                $e = $this->db->queryOne(
                    "SELECT id FROM diary_entries WHERE user_id = ? AND webapp_id = ? LIMIT 1",
                    [$uid, $wid]
                );
                if ($e) $done[] = 'diary_use';
            } catch (\Throwable $ex) { /* ignore */ }
        }

        // v1.2: Erster Post robust ueber die posts-Tabelle ableiten.
        if (!in_array('community_post', $done, true)) {
            $p = $this->db->queryOne(
                "SELECT id FROM posts
                 WHERE user_id = ? AND webapp_id = ? AND fake_member_id IS NULL
                   AND is_ai_generated = 0 AND archived_at IS NULL
                 LIMIT 1",
                [$uid, $wid]
            );
            if ($p) $done[] = 'community_post';
        }

        // Punktwerte aus earn_rules (webapp-spezifisch, sonst global)
        $rules = $this->db->query(
            "SELECT action_key, points FROM gamification_earn_rules
             WHERE action_key IN ($ph) AND webapp_id IN (0, ?) AND status = 'active'
             ORDER BY webapp_id ASC",
            array_merge($keys, [$wid])
        );
        $pointsMap = [];
        foreach ($rules as $r) $pointsMap[$r->action_key] = (int)$r->points; // webapp ueberschreibt global

        $tasks = [];
        $allDone = true;
        foreach (self::TASKS as $key => [$label, $link, $icon]) {
            $isDone = in_array($key, $done, true);
            if (!$isDone) $allDone = false;
            $tasks[] = [
                'key'    => $key,
                'label'  => $label,
                'link'   => $link,
                'icon'   => $icon,
                'points' => $pointsMap[$key] ?? 0,
                'done'   => $isDone,
            ];
        }

        Response::success(['tasks' => $tasks, 'all_done' => $allDone]);
    }

    /** POST — Tour abgeschlossen -> einmalige Punkte via GamificationService */
    public function tourDone(array $params): void
    {
        [$user, $webapp] = $this->auth();

        if (!in_array($user->role ?? '', ['member', 'free'], true)) {
            Response::success(['awarded' => null]);
            return;
        }

        $awarded = null;
        try {
            $svc = new GamificationService();
            $awarded = $svc->award((int)$webapp->id, (int)$user->sub, 'onboarding_tour');
        } catch (\Throwable $e) {
            error_log('[OnboardingChecklist::tourDone] ' . $e->getMessage());
        }

        Response::success(['awarded' => $awarded]);
    }

    // ─── Helpers ────────────────────────────────────────────
    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w
             JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [(int)$user->sub]
        );
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }
}
