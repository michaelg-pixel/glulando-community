<?php
/**
 * glulando.de — Member Course Controller v2.9
 * v2.9 15.08.2026: + PREVIEW-SCOPE (Anfuettern). course_enrollments.scope
 *       unterscheidet 'full' (Standard, unveraendertes Verhalten) und
 *       'preview'. Ein preview-Enrollment entsteht ausschliesslich ueber das
 *       Referral-Willkommensgeschenk vom Typ preview_{courseId}
 *       (ReferralGiftGrantService v1.1). Der Geworbene sieht dann im Player
 *       das KOMPLETTE Curriculum, kann aber nur die als "Kostenlose Vorschau"
 *       markierten Lektionen (course_videos.is_free_preview = 1) abspielen.
 *       Alle uebrigen Lektionen bleiben SICHTBAR, aber gesperrt
 *       (unlocked=false, locked_reason='purchase') — genau diese Sichtbarkeit
 *       erzeugt den Kaufimpuls; ein Ausblenden waere wirkungslos.
 *       Leak-Schutz: bei gesperrten Lektionen werden video_url, Resource-
 *       Verweis und CTA-Buttons aus der Antwort entfernt — der Player kann
 *       die Videoquelle also nicht aus dem JSON auslesen.
 *       getPlayer() liefert zusaetzlich access_scope, damit das Frontend
 *       einen Kauf-CTA anzeigen kann. Admin-Vorschau bleibt immer 'full'.
 *       Bestehende Enrollments sind per DB-Default 'full' -> kein
 *       Verhaltenswechsel fuer irgendeinen bisherigen Nutzer.
 * v2.8: + HARD-GATE fuer Kurse, die an einem aktiven DS24-Mapping haengen
 *       (digistore_product_mappings.course_ids, siehe CourseVisibilityGate).
 *       Solche Kurse sind Produktbestandteil eines Coachings und duerfen fuer
 *       Nicht-Teilnehmerinnen gar nicht existieren. Bisher blockierte nur
 *       getPlayer() die NUTZUNG (403) — Kurskachel und Sales-View blieben fuer
 *       alle Mitglieder sichtbar, inklusive Titel, Beschreibung und
 *       Vorschau-Lektionen. Jetzt:
 *         listCourses() -> Kurs wird ohne Enrollment ausgeblendet
 *         getCourse()   -> 404 statt Verkaufsseite
 *         getPlayer()   -> 404 statt 403
 *       Admins duerfen weiterhin zur Vorschau durch. Aufbau exakt analog zum
 *       bestehenden Plugin-Gate (v1.6/v1.7), kein neues Muster.
 * v2.7: + lessons je Modul in getCourse(). Die Sales-View listete bisher NUR
 *       Modulnamen — die Lektionen darunter fehlten komplett, und die als
 *       "Kostenlose Vorschau" markierten Lektionen waren dort nicht als solche
 *       erkennbar. getCourse() haengt jetzt an jedes Modul ein lessons-Array
 *       [{id,title,duration_seconds,is_free_preview,video_url}] an. video_url
 *       wird NUR bei is_free_preview=1 ausgeliefert — bezahlte Lektionen geben
 *       ausschliesslich den Titel preis (kein Leak der Video-Quelle an
 *       Nicht-Kaeufer). Additiv, fail-safe (Fehler -> lessons=[]).
 * v2.6: listCourses() liefert bei Bundles jetzt thumbnail_url mit, damit die
 *       Bundle-Karten im Mitgliederbereich dasselbe Auto-Cover zeigen wie im
 *       Admin. Reine Lese-Erweiterung.
 * v2.5: linkedToolForCourse() liefert das zugeordnete Tool jetzt AUCH, wenn der
 *       Member es (noch) nicht besitzt — mit owned=false + is_paid + price_eur,
 *       damit der Kursplayer einen Kauf-CTA (Orderbump-Upsell) anzeigen kann.
 * v2.4: + getPlayer() liefert das dem Kurs zugeordnete Tool mit.
 * v2.3 27.06.2026: + previews (ALLE Vorschau-Lektionen) in getCourse().
 * v2.2 27.06.2026: + buttons (CTA-Buttons pro Lektion) im Player.
 * v2.1 27.06.2026: AUDIENCE-FIX (nur audience='community').
 * v2.0 16.06.2026: CROSS-COMMUNITY-KURS-FIX (resolveCourseWid).
 * v1.9 16.06.2026: MULTI-COMMUNITY FIX (wid() mit ?webapp_id=).
 * v1.8 15.06.2026: + points_unlock_cost.
 * v1.7 12.06.2026: + Direktzugriff-Guard fuer plugin-gebundene Kurse.
 * v1.6: + Plugin-gebundene Kurse aus der oeffentlichen Kursliste ausblenden.
 * v1.5: + resource_id/resource_name im Player.
 * v1.4: Admin/Owner-Vorschau ohne Enrollment.
 * v1.3: BUGFIX Collation-Mismatch (video_id utf8mb4_general_ci).
 * v1.2: + fixed_unlock_date Support fuer drip_type='fixed_date'.
 * v1.1: BUGFIX video_id Schema + MemberActivityHooks::onVideoCompleted.
 * v1.0: Initial
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CourseVisibilityGate;
use Glulando\Services\MemberActivityHooks;

class MemberCourseController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function listCourses(array $params): void
    {
        $wid = $this->wid();
        $uid = $this->uid();

        // v1.6: Plugin-gebundene Kurse nur fuer Lizenzinhaber sichtbar.
        // v2.1: NUR audience='community'.
        // v2.9: scope des Enrollments mitliefern (Kachel kann "Einblick" zeigen).
        $courses = $this->db->query(
            "SELECT c.id, c.title, c.slug, c.description, c.sales_headline,
                    c.thumbnail_url, c.price, c.points_unlock_cost, c.digistore_product_id,
                    c.ds24_thankyou_url, c.created_at,
                    (SELECT COUNT(*) FROM course_modules WHERE course_id = c.id) AS module_count,
                    (SELECT COUNT(*) FROM course_videos WHERE course_id = c.id) AS lesson_count,
                    (SELECT id FROM course_enrollments
                     WHERE course_id = c.id AND user_id = ? AND status = 'active' LIMIT 1) AS enrollment_id,
                    (SELECT scope FROM course_enrollments
                     WHERE course_id = c.id AND user_id = ? AND status = 'active' LIMIT 1) AS enrollment_scope
             FROM courses c
             WHERE c.webapp_id = ? AND c.status = 'published' AND c.audience = 'community'
               AND (
                     c.id NOT IN (
                         SELECT linked_course_id FROM wp_plugins
                         WHERE linked_course_id IS NOT NULL
                     )
                     OR c.id IN (
                         SELECT p.linked_course_id
                         FROM wp_plugins p
                         JOIN wp_plugin_licenses l ON l.plugin_id = p.id
                         WHERE p.linked_course_id IS NOT NULL
                           AND l.user_id = ?
                           AND l.status = 'active'
                           AND (l.expires_at IS NULL OR l.expires_at >= NOW())
                     )
                   )
             ORDER BY c.sort_order ASC, c.created_at DESC",
            [$uid, $uid, $wid, $uid]
        );

        $isAdmin = $this->isAdmin();
        $gatedIds = CourseVisibilityGate::gatedCourseIds();

        $visible = [];
        foreach ($courses as $c) {
            $c->has_access = !empty($c->enrollment_id) || $isAdmin;
            if (!$c->has_access && in_array((int)$c->id, $gatedIds, true)) {
                continue; // gegateter Kurs ohne Enrollment -> gar nicht ausliefern
            }
            // v2.9: 'preview' nur wenn wirklich ein preview-Enrollment vorliegt.
            $c->access_scope = (!empty($c->enrollment_id) && (string)$c->enrollment_scope === 'preview')
                ? 'preview' : 'full';
            unset($c->enrollment_scope);
            $c->progress_pct = !empty($c->enrollment_id) ? $this->calcProgress((int)$c->id, $uid) : 0;
            $visible[] = $c;
        }

        $bundles = $this->db->query(
            "SELECT id, name AS title, slug, description, thumbnail_url, courses,
                    bundle_price AS price, digistore_product_id, ds24_thankyou_url
             FROM course_bundles WHERE webapp_id = ? AND active = 1
             ORDER BY created_at DESC",
            [$wid]
        );

        Response::success(['courses' => $visible, 'bundles' => $bundles]);
    }

    public function getCourse(array $params): void
    {
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));
        $wid  = $this->resolveCourseWid($slug, $uid);

        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, sales_headline, sales_bullets,
                    thumbnail_url, price, points_unlock_cost, digistore_product_id,
                    ds24_thankyou_url, created_at
             FROM courses WHERE webapp_id = ? AND slug = ? AND status = 'published'
               AND audience = 'community'",
            [$wid, $slug]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $enrollment = $this->db->queryOne(
            "SELECT id, enrolled_at, scope FROM course_enrollments
             WHERE course_id = ? AND user_id = ? AND status = 'active'",
            [$course->id, $uid]
        );

        if (!$enrollment && !$this->isAdmin()
            && ($this->isPluginGatedWithoutAccess((int)$course->id, $uid)
                || CourseVisibilityGate::isGated((int)$course->id))) {
            Response::error('Kurs nicht gefunden', 404);
            return;
        }

        $course->has_access = $enrollment !== null || $this->isAdmin();
        // v2.9: Ein preview-Enrollment ist KEIN Vollzugang — die Sales-View
        // soll weiterhin den Kauf-Weg zeigen.
        $course->access_scope = ($enrollment && (string)$enrollment->scope === 'preview') ? 'preview' : 'full';

        $course->points_unlock_cost = (int)($course->points_unlock_cost ?? 0);
        $course->user_points = $course->points_unlock_cost > 0 ? $this->userBalance($wid, $uid) : 0;

        $modules = $this->db->query(
            "SELECT id, title, sort_order,
                    (SELECT COUNT(*) FROM course_videos WHERE module_id = m.id) AS lesson_count
             FROM course_modules m WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$course->id]
        );

        $this->attachLessons($modules, (int)$course->id);

        $previews = $this->db->query(
            "SELECT v.id, v.title, v.video_url, v.thumbnail_url, v.duration_seconds,
                    m.title AS module_title
             FROM course_videos v
             JOIN course_modules m ON m.id = v.module_id
             WHERE v.course_id = ? AND v.is_free_preview = 1
               AND v.video_url IS NOT NULL AND v.video_url <> ''
             ORDER BY m.sort_order ASC, v.sort_order ASC, v.id ASC",
            [$course->id]
        );

        $preview = $previews[0] ?? null;

        Response::success([
            'course'   => $course,
            'modules'  => $modules,
            'preview'  => $preview,
            'previews' => $previews ?: [],
        ]);
    }

    /**
     * v2.7: Haengt an jedes Modul ein lessons-Array an (Curriculum der
     * Sales-View). video_url NUR fuer is_free_preview=1.
     */
    private function attachLessons(array $modules, int $courseId): void
    {
        foreach ($modules as $m) { $m->lessons = []; }
        if ($courseId <= 0 || !$modules) return;

        try {
            $rows = $this->db->query(
                "SELECT id, module_id, title, duration_seconds, is_free_preview, video_url
                   FROM course_videos
                  WHERE course_id = ?
                  ORDER BY sort_order ASC, id ASC",
                [$courseId]
            );
            if (!$rows) return;

            $byModule = [];
            foreach ($rows as $r) {
                $isFree = (int)($r->is_free_preview ?? 0) === 1;
                $url    = (string)($r->video_url ?? '');
                $byModule[(int)$r->module_id][] = [
                    'id'               => (int)$r->id,
                    'title'            => (string)$r->title,
                    'duration_seconds' => (int)($r->duration_seconds ?? 0),
                    'is_free_preview'  => $isFree ? 1 : 0,
                    'video_url'        => ($isFree && $url !== '') ? $url : null,
                ];
            }

            foreach ($modules as $m) {
                $mid = (int)$m->id;
                $m->lessons = $byModule[$mid] ?? [];
            }
        } catch (\Throwable $e) {
            error_log('[MemberCourse] attachLessons-Fehler Kurs#' . $courseId . ': ' . $e->getMessage());
            foreach ($modules as $m) { $m->lessons = []; }
        }
    }

    public function getPlayer(array $params): void
    {
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));
        $wid  = $this->resolveCourseWid($slug, $uid);

        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, thumbnail_url, price, digistore_product_id
             FROM courses WHERE webapp_id = ? AND slug = ? AND status = 'published'
               AND audience = 'community'",
            [$wid, $slug]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        // v2.9: scope mitlesen.
        $enrollment = $this->db->queryOne(
            "SELECT id, enrolled_at, scope FROM course_enrollments
             WHERE course_id = ? AND user_id = ? AND status = 'active'",
            [$course->id, $uid]
        );

        $isAdminPreview = false;
        if (!$enrollment) {
            if ($this->isAdmin()) {
                $isAdminPreview = true;
            } elseif ($this->isPluginGatedWithoutAccess((int)$course->id, $uid)
                   || CourseVisibilityGate::isGated((int)$course->id)) {
                Response::error('Kurs nicht gefunden', 404);
                return;
            } else {
                Response::error('Kein Zugriff. Bitte erst kaufen.', 403);
                return;
            }
        }

        // v2.9: Admin-Vorschau ist immer voll. Sonst entscheidet das Enrollment.
        $isPreviewScope = !$isAdminPreview
            && $enrollment && (string)$enrollment->scope === 'preview';

        $modules = $this->db->query(
            "SELECT id, title, description, sort_order, drip_type, drip_days, fixed_unlock_date
             FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$course->id]
        );

        $lessons = $this->db->query(
            "SELECT v.id, v.module_id, v.title, v.description, v.video_url,
                    v.thumbnail_url, v.sort_order, v.is_free_preview, v.drip_days,
                    v.duration_seconds, v.resource_id, v.resource_name, v.buttons,
                    (SELECT 1 FROM course_progress
                     WHERE video_id = CAST(v.id AS CHAR) COLLATE utf8mb4_general_ci
                       AND user_id = ? AND course_id = ? AND completed = 1 LIMIT 1) AS completed
             FROM course_videos v
             WHERE v.course_id = ? ORDER BY v.sort_order ASC, v.id ASC",
            [$uid, $course->id, $course->id]
        );

        foreach ($lessons as $l) {
            if (isset($l->buttons) && is_string($l->buttons) && $l->buttons !== '') {
                $dec = json_decode($l->buttons, true);
                $l->buttons = is_array($dec) ? $dec : [];
            } else {
                $l->buttons = [];
            }
        }

        $enrolledAt = $isAdminPreview
            ? (time() - 315360000) // ~10 Jahre
            : strtotime((string)$enrollment->enrolled_at);
        $now = time();

        $lockedCount = 0;
        $prevModuleUnlockedAt = $enrolledAt;
        foreach ($modules as $m) {
            $unlockAt = $isAdminPreview ? $enrolledAt : $this->moduleUnlockTimestamp($m, $enrolledAt, $prevModuleUnlockedAt);
            $m->unlocked  = $unlockAt <= $now;
            $m->unlock_at = $unlockAt > $now ? date('c', $unlockAt) : null;
            $m->lessons   = [];
            $prevModuleUnlockedAt = $unlockAt;

            foreach ($lessons as $l) {
                if ((int)$l->module_id !== (int)$m->id) continue;
                $lessonUnlock = $isAdminPreview ? $unlockAt : ($unlockAt + ((int)$l->drip_days * 86400));
                $l->unlocked  = $m->unlocked && $lessonUnlock <= $now;
                $l->unlock_at = $lessonUnlock > $now ? date('c', $lessonUnlock) : null;
                $l->completed = !empty($l->completed);
                $l->locked_reason = $l->unlocked ? null : 'drip';

                // v2.9: Preview-Scope — alles ausser den freigegebenen
                // Vorschau-Lektionen bleibt SICHTBAR, aber gesperrt.
                if ($isPreviewScope && (int)($l->is_free_preview ?? 0) !== 1) {
                    $l->unlocked      = false;
                    $l->locked_reason = 'purchase';
                    // Leak-Schutz: keine Videoquelle, kein Download, kein CTA.
                    $l->video_url     = null;
                    $l->resource_id   = null;
                    $l->resource_name = null;
                    $l->buttons       = [];
                    $lockedCount++;
                }

                $m->lessons[] = $l;
            }

            // Im Preview-Scope darf ein Modul nie "zu" wirken, sonst waere das
            // Curriculum unsichtbar — die Sperre sitzt auf Lektionsebene.
            if ($isPreviewScope) { $m->unlocked = true; $m->unlock_at = null; }
        }

        $progressPct = $isAdminPreview ? 0 : $this->calcProgress((int)$course->id, $uid);

        $tool = $this->linkedToolForCourse((int)$course->id, $wid, $uid, $isAdminPreview);

        Response::success([
            'course'         => $course,
            'modules'        => $modules,
            'enrolled_at'    => $isAdminPreview ? null : $enrollment->enrolled_at,
            'progress_pct'   => $progressPct,
            'admin_preview'  => $isAdminPreview,
            'tool'           => $tool,
            // v2.9: Frontend kann bei 'preview' einen Kauf-CTA zeigen.
            'access_scope'   => $isPreviewScope ? 'preview' : 'full',
            'locked_lessons' => $lockedCount,
        ]);
    }

    public function myProgress(array $params): void
    {
        $uid = $this->uid();
        $wid = $this->wid();

        $rows = $this->db->query(
            "SELECT c.id, c.title, c.slug, c.thumbnail_url,
                    (SELECT COUNT(*) FROM course_videos WHERE course_id = c.id) AS total,
                    (SELECT COUNT(*) FROM course_progress
                     WHERE user_id = ? AND course_id = c.id AND completed = 1) AS done
             FROM course_enrollments e
             JOIN courses c ON c.id = e.course_id
             WHERE e.user_id = ? AND e.status = 'active' AND c.webapp_id = ?
             ORDER BY e.enrolled_at DESC",
            [$uid, $uid, $wid]
        );

        foreach ($rows as $r) {
            $r->progress_pct = (int)$r->total > 0 ? (int)round((int)$r->done / (int)$r->total * 100) : 0;
        }

        Response::success(['progress' => $rows]);
    }

    public function markComplete(array $params): void
    {
        $uid = $this->uid();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);

        // v2.9: Im Preview-Scope darf nur eine freigegebene Vorschau-Lektion
        // als erledigt markiert werden — sonst liesse sich ueber diesen Weg
        // Fortschritt (und damit Punkte) auf gesperrten Inhalten erzeugen.
        $lesson = $this->db->queryOne(
            "SELECT v.id, v.course_id, v.is_free_preview, e.scope
               FROM course_videos v
               JOIN course_enrollments e
                 ON e.course_id = v.course_id AND e.user_id = ? AND e.status = 'active'
              WHERE v.id = ?",
            [$uid, $id]
        );
        if (!$lesson) { Response::error('Kein Zugriff auf Lektion', 403); return; }
        if ((string)$lesson->scope === 'preview' && (int)($lesson->is_free_preview ?? 0) !== 1) {
            Response::error('Diese Lektion ist noch gesperrt.', 403);
            return;
        }

        $videoIdStr = (string)$id;
        $courseId = (int)$lesson->course_id;

        $existing = $this->db->queryOne(
            "SELECT id, completed FROM course_progress
             WHERE user_id = ? AND course_id = ? AND video_id = ?",
            [$uid, $courseId, $videoIdStr]
        );

        $wasAlreadyComplete = $existing && (int)$existing->completed === 1;

        if ($existing) {
            if (!$wasAlreadyComplete) {
                $this->db->execute(
                    "UPDATE course_progress
                     SET completed = 1, completed_at = NOW(), progress_percent = 100
                     WHERE id = ?",
                    [(int)$existing->id]
                );
            }
        } else {
            $this->db->execute(
                "INSERT INTO course_progress
                    (user_id, course_id, video_id, completed, completed_at, progress_percent)
                 VALUES (?, ?, ?, 1, NOW(), 100)",
                [$uid, $courseId, $videoIdStr]
            );
        }

        if (!$wasAlreadyComplete) {
            try {
                MemberActivityHooks::onVideoCompleted($uid, $wid, $courseId);
            } catch (\Throwable $e) {
                error_log('[MemberCourse] Hook-Fehler: ' . $e->getMessage());
            }
        }

        $pct = $this->calcProgress($courseId, $uid);
        Response::success(['progress_pct' => $pct], 'Lektion abgeschlossen');
    }

    public function markIncomplete(array $params): void
    {
        $uid = $this->uid();
        $id  = (int)($params['id'] ?? 0);

        $lesson = $this->db->queryOne("SELECT course_id FROM course_videos WHERE id = ?", [$id]);
        if (!$lesson) { Response::success(null, 'Bereits offen'); return; }

        $this->db->execute(
            "DELETE FROM course_progress
             WHERE user_id = ? AND course_id = ? AND video_id = ?",
            [$uid, (int)$lesson->course_id, (string)$id]
        );
        Response::success(null, 'Zurueckgesetzt');
    }

    // ───────────────────────────────────────────────────────────────
    // Helpers
    // ───────────────────────────────────────────────────────────────

    /**
     * v2.5: Das dem Kurs zugeordnete Tool (generated_tools.linked_course_id)
     * fuer die Player-Anzeige aufloesen. Fail-safe -> null.
     */
    private function linkedToolForCourse(int $courseId, int $wid, int $uid, bool $isAdminPreview): ?array
    {
        if ($courseId <= 0) return null;
        try {
            $tool = $this->db->queryOne(
                "SELECT id, title, is_paid, price_eur FROM generated_tools
                  WHERE linked_course_id = ? AND webapp_id = ? AND status = 'active'
                  ORDER BY id DESC LIMIT 1",
                [$courseId, $wid]
            );
            if (!$tool) return null;

            $toolId  = (int)$tool->id;
            $isPaid  = !empty($tool->is_paid);
            $price   = isset($tool->price_eur) ? (float)$tool->price_eur : null;

            $owned = !$isPaid || $isAdminPreview || $this->isAdmin();
            if (!$owned) {
                $p = $this->db->queryOne(
                    "SELECT id FROM tool_purchases
                      WHERE tool_id = ? AND user_id = ? AND status = 'active' LIMIT 1",
                    [$toolId, $uid]
                );
                $owned = $p !== null;
            }

            $url = $owned
                ? '/tool/' . $toolId . '?k=' . ToolSalesController::accessToken($toolId)
                : null;

            return [
                'id'        => $toolId,
                'title'     => (string)$tool->title,
                'owned'     => $owned,
                'is_paid'   => $isPaid,
                'price_eur' => $price,
                'url'       => $url,
            ];
        } catch (\Throwable $e) {
            error_log('[MemberCourse] linkedToolForCourse-Fehler Kurs#' . $courseId . ': ' . $e->getMessage());
            return null;
        }
    }

    /**
     * v2.0: webapp_id fuer einen Kurs-Slug aufloesen (aktive Webapp zuerst,
     * sonst andere eigene Communities). Fail-safe: aktive Webapp.
     */
    private function resolveCourseWid(string $slug, int $uid): int
    {
        $active = $this->wid();
        $slug = trim($slug);
        if ($slug === '' || $uid <= 0) return $active;

        try {
            $here = $this->db->queryOne(
                "SELECT 1 AS ok FROM courses
                  WHERE webapp_id = ? AND slug = ? AND status = 'published'
                    AND audience = 'community' LIMIT 1",
                [$active, $slug]
            );
            if ($here) return $active;

            if ($this->isAdmin()) {
                $row = $this->db->queryOne(
                    "SELECT webapp_id FROM courses
                      WHERE slug = ? AND status = 'published' AND audience = 'community'
                      ORDER BY (webapp_id = ?) DESC, id DESC LIMIT 1",
                    [$slug, $active]
                );
                return $row ? (int)$row->webapp_id : $active;
            }

            $row = $this->db->queryOne(
                "SELECT c.webapp_id
                   FROM courses c
                   JOIN user_community_memberships ucm
                     ON ucm.webapp_id = c.webapp_id AND ucm.user_id = ?
                  WHERE c.slug = ? AND c.status = 'published' AND c.audience = 'community'
                  ORDER BY ucm.joined_at DESC, c.id DESC
                  LIMIT 1",
                [$uid, $slug]
            );
            return $row ? (int)$row->webapp_id : $active;
        } catch (\Throwable $e) {
            error_log('[MemberCourse] resolveCourseWid-Fehler Slug "' . $slug . '": ' . $e->getMessage());
            return $active;
        }
    }

    /** v1.8: Live-Punktestand des Members. Fail-safe -> 0. */
    private function userBalance(int $wid, int $uid): int
    {
        try {
            $row = $this->db->queryOne(
                "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) AS total
                 FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
            return (int)($row->total ?? 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * v1.7: Plugin-gebundener Kurs ohne aktive Lizenz?
     * Fail-safe: bei Fehler false (kein Gate).
     */
    private function isPluginGatedWithoutAccess(int $courseId, int $uid): bool
    {
        if ($courseId <= 0) return false;
        try {
            $linked = $this->db->queryOne(
                "SELECT 1 AS gated FROM wp_plugins
                  WHERE linked_course_id = ? LIMIT 1",
                [$courseId]
            );
            if (!$linked) return false;

            $hasLicense = $this->db->queryOne(
                "SELECT 1 AS ok
                   FROM wp_plugins p
                   JOIN wp_plugin_licenses l ON l.plugin_id = p.id
                  WHERE p.linked_course_id = ?
                    AND l.user_id = ?
                    AND l.status = 'active'
                    AND (l.expires_at IS NULL OR l.expires_at >= NOW())
                  LIMIT 1",
                [$courseId, $uid]
            );
            return $hasLicense === null;
        } catch (\Throwable $e) {
            error_log('[MemberCourse] Plugin-Gate-Check-Fehler Kurs#' . $courseId . ': ' . $e->getMessage());
            return false;
        }
    }

    private function calcProgress(int $courseId, int $uid): int
    {
        $total = $this->db->queryOne("SELECT COUNT(*) AS n FROM course_videos WHERE course_id = ?", [$courseId]);
        $totalN = (int)($total->n ?? 0);
        if ($totalN === 0) return 0;
        $done = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM course_progress
             WHERE user_id = ? AND course_id = ? AND completed = 1",
            [$uid, $courseId]
        );
        return (int)round((int)($done->n ?? 0) / $totalN * 100);
    }

    /** v1.2: fixed_date nutzt fixed_unlock_date-Spalte. Fallback: enrolledAt. */
    private function moduleUnlockTimestamp(object $m, int $enrolledAt, int $prevModuleUnlockedAt): int
    {
        $days = (int)($m->drip_days ?? 0);
        switch ($m->drip_type ?? 'immediate') {
            case 'days_after_enrollment':
                return $enrolledAt + $days * 86400;
            case 'days_after_previous':
                return $prevModuleUnlockedAt + $days * 86400;
            case 'fixed_date':
                $fixed = $m->fixed_unlock_date ?? null;
                if ($fixed) {
                    $ts = strtotime((string)$fixed);
                    if ($ts !== false) return $ts;
                }
                return $enrolledAt;
            case 'immediate':
            default:
                return $enrolledAt;
        }
    }

    /** v1.9: Aktive Webapp/Community fuer Kurse (?webapp_id= membership-gated). */
    private function wid(): int
    {
        $default = (int)($GLOBALS['webapp_id'] ?? 0);

        $requested = (int)($_GET['webapp_id'] ?? 0);
        if ($requested > 0 && $requested !== $default && $this->userMayAccessWebapp($requested)) {
            return $requested;
        }

        if ($default <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $default;
    }

    /** v1.9: Membership-Check. Fail-safe -> false. */
    private function userMayAccessWebapp(int $webappId): bool
    {
        if ($webappId <= 0) return false;
        if ($this->isAdmin()) return true;
        try {
            $u = $GLOBALS['auth_user'] ?? null;
            $uid = (int)($u->id ?? $u->sub ?? (is_array($u) ? ($u['id'] ?? $u['sub'] ?? 0) : 0));
            if ($uid <= 0) return false;
            $row = $this->db->queryOne(
                "SELECT 1 AS ok FROM user_community_memberships
                  WHERE user_id = ? AND webapp_id = ? LIMIT 1",
                [$uid, $webappId]
            );
            return $row !== null;
        } catch (\Throwable $e) {
            error_log('[MemberCourse] Membership-Check-Fehler Webapp#' . $webappId . ': ' . $e->getMessage());
            return false;
        }
    }

    private function uid(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $id = $u->id ?? $u->sub ?? (is_array($u) ? ($u['id'] ?? $u['sub'] ?? 0) : 0);
        $id = (int)$id;
        if ($id <= 0) { Response::error('Auth fehlt', 401); exit; }
        return $id;
    }

    /** v1.4: Admin/Superadmin? */
    private function isAdmin(): bool
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) return false;
        $role = $u->role ?? (is_array($u) ? ($u['role'] ?? '') : '');
        return in_array((string)$role, ['admin', 'superadmin'], true);
    }
}
