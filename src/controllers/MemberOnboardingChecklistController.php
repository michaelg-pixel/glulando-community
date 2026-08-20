<?php
/**
 * glulando.de — MemberOnboardingChecklistController v1.4 (20.08.2026)
 *
 * v1.4: + Task 'push_enabled' (Benachrichtigungen aktivieren, +15 P).
 *       Grund: der Soft-Ask-Banner ist einmalig und leicht zu uebersehen —
 *       in webapp_id=1 hatten nur 7 von 45 Membern ein Push-Abo. Die
 *       Checkliste ist der dauerhafte Einstiegspunkt. Der Task steht bewusst
 *       an Position 2: Push wirkt auf alle spaeteren Schritte zurueck.
 *       Erledigt-Ableitung robust ueber push_subscriptions (nicht nur ueber
 *       gamification_points) — ein Abo ohne Punktevergabe zaehlt trotzdem.
 *       Link 'push' ist ein Sonderfall (kein Router-Ziel), den das Frontend
 *       ueber window.GlPushOptin() abfaengt.
 * v1.3: Label 'diary_use' von "Benutze das Abnehm-Tagebuch" auf
 *       "Nutze das Erfolgs-Tagebuch" umgestellt. Die Nische ist nicht mehr
 *       Abnehmen, das Tagebuch heisst im Frontend Erfolgs-/Momentum-Tagebuch.
 *       Die Punktebestaetigung (gamification_earn_rules.label) wurde parallel
 *       in der DB angepasst — webapp_id=0 ist die Vorlage fuer neue Tenants.
 * v1.2: (a) KI-Coach-Task ersetzt durch Tagebuch-Task 'diary_use'
 *       (+50 P). Erledigt-Ableitung erfolgt robust ueber einen echten
 *       diary_entries-Eintrag (nicht nur ueber gamification_points) — so ist
 *       der Task auch dann abgehakt, wenn die Punktevergabe mal fehlschlaegt.
 *       (b) FIX 'community_post': Task wird jetzt aus einem echten Post in der
 *       posts-Tabelle abgeleitet (nicht aus gamification_points). Grund:
 *       MemberActivityHooks vergibt community_post-Punkte erst ab 80 Zeichen
 *       (Anti-Farming) — kurze erste Posts liessen den Task nie "done" werden.
 * v1.1: FIX ai_coach_chat-Link (entfaellt mit v1.2).
 *
 * "Erste Schritte"-Checkliste fuer neue Member. Tasks werden aus vorhandenen
 * Aktivitaeten abgeleitet (Punkte, Posts, Tagebuch-Eintraege, Avatar, Push).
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
        // Ein Member, der schon vor Einfuehrung dieses Tasks aktiviert hat,
        // soll den Haken sofort sehen und nicht erneut aufgefordert werden.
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

        // v1.2: Tagebuch-Nutzung robust ueber einen echten Eintrag ableiten
        // (unabhaengig von der Punktevergabe). Tabelle fehlt -> fail-silent.
        if (!in_array('diary_use', $done, true)) {
            try {
                $e = $this->db->queryOne(
                    "SELECT id FROM diary_entries WHERE user_id = ? AND webapp_id = ? LIMIT 1",
                    [$uid, $wid]
                );
                if ($e) $done[] = 'diary_use';
            } catch (\Throwable $ex) { /* ignore */ }
        }

        // v1.2: Erster Post robust ueber die posts-Tabelle ableiten. Die
        // Punktevergabe (community_post) greift erst ab 80 Zeichen (Anti-
        // Farming) — der Task soll aber schon beim ersten echten Post haken.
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
