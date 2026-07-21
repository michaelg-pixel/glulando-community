<?php
/**
 * glulando.de — MemberOnboardingChecklistController v1.1 (21.07.2026)
 *
 * v1.1: FIX ai_coach_chat-Link — war '/chat' (Route existiert im Member-SPA
 *       nicht mehr -> kaputte Seite). Jetzt 'coach': Frontend oeffnet den
 *       KI-Coach-Chat via WaContent.openCoach() direkt im Dashboard.
 *
 * "Erste Schritte"-Checkliste fuer neue Member. Tasks werden aus bereits
 * vorhandenen gamification_points-Eintraegen abgeleitet (kein eigener
 * Task-State noetig). Punkte-Vergabe laeuft ueber die bestehenden Hooks
 * (community_comment, community_post, ai_coach_chat, profile_picture).
 * Einzige aktive Vergabe hier: 'onboarding_tour' beim Tour-Abschluss
 * (earn_rule is_once=1 -> GamificationService verhindert Doppelvergabe).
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
        'onboarding_tour'   => ['Mach die Kurz-Tour',            'tour',       "\u{1F9ED}"],
        'profile_picture'   => ['Lade dein Profilbild hoch',     '/profile',   "\u{1F4F8}"],
        'ai_coach_chat'     => ['Stell dem KI-Coach eine Frage', 'coach',      "\u{1F916}"],
        'community_comment' => ['Schreib deinen 1. Kommentar',   '/dashboard', "\u{1F4AC}"],
        'community_post'    => ['Erstelle deinen 1. Post',       '/dashboard', "\u{270D}\u{FE0F}"],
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

        $keys = array_keys(self::TASKS);
        $ph = implode(',', array_fill(0, count($keys), '?'));

        // Erledigte Tasks: existierende Punkte-Eintraege pro action_key
        $doneRows = $this->db->query(
            "SELECT DISTINCT reference_type FROM gamification_points
             WHERE user_id = ? AND webapp_id = ? AND reference_type IN ($ph)",
            array_merge([(int)$user->sub, (int)$webapp->id], $keys)
        );
        $done = array_map(fn($r) => $r->reference_type, $doneRows);

        // Profilbild zaehlt auch ohne Punkte-Eintrag als erledigt
        if (!in_array('profile_picture', $done, true)) {
            $u = $this->db->queryOne("SELECT avatar_url FROM users WHERE id = ?", [(int)$user->sub]);
            if ($u && !empty($u->avatar_url)) $done[] = 'profile_picture';
        }

        // Punktwerte aus earn_rules (webapp-spezifisch, sonst global)
        $rules = $this->db->query(
            "SELECT action_key, points FROM gamification_earn_rules
             WHERE action_key IN ($ph) AND webapp_id IN (0, ?) AND status = 'active'
             ORDER BY webapp_id ASC",
            array_merge($keys, [(int)$webapp->id])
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
