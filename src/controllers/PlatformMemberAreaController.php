<?php
/**
 * glulando.de — PlatformMemberAreaController v2.0 (10.08.2026)
 *
 * Tenant-loser Mitgliederbereich (/mitglied) — Kursliste, Kurs-Uebersicht,
 * Player, Mini-Verkaufsseite, Gratis-Freischaltung, Fortschritt.
 *
 * v2.0 10.08.2026: AUFTEILUNG. Die Datei war auf ~900 Zeilen gewachsen und
 *       hielt Login, Passwort-Reset, Consent, To-Dos und Kurse in einer
 *       Klasse. Ausgelagert (Logik 1:1 uebernommen):
 *         - Glulando\Helpers\MemberAreaSession   Cookies/JWT/Consent/Redirect
 *         - Glulando\Services\MemberCourseStructure  Module/Drip/Fortschritt
 *         - Glulando\Controllers\MemberAccessController  Login/Reset/Consent
 *         - Glulando\Controllers\MemberTodoController    To-Do-Board
 *       Alle bisherigen oeffentlichen Methoden bleiben als Weiterleitungen
 *       erhalten -> public/index.php bleibt UNVERAENDERT (kein Risiko an der
 *       Dispatch-Kette).
 *       Zwei Fixes kommen mit:
 *       1) requireConsent() merkt sich das angeforderte Ziel; nach dem
 *          Zustimmen landet der Kaeufer im GEKAUFTEN Kurs statt pauschal in
 *          der Kursliste (MemberAccessController::doConsent).
 *       2) Der Login akzeptiert jetzt auch ?token= (JWT). Damit funktioniert
 *          die DS24-Danke-Seite fuer Mitglieder-Kurse, die laut
 *          CourseThankYouController v2.9 auf
 *          /mitglied/kurs/{slug}/lernen?token=... zeigt — bisher las der
 *          Bereich ausschliesslich Cookies (Kaeufer landete auf /mitglied).
 *          Siehe MemberAreaSession::currentUser().
 *
 * v1.15 21.07.2026: Consent-Gate fuer /mitglied-Kaeufer.
 * v1.14: Lektion-Buttons (CTA-Links) aus course_videos.buttons.
 * v1.13: todoCreate() idempotent fuer lektion-verknuepfte To-Dos.
 * v1.12: Notizen pro To-Do. v1.11: GRATIS-Kurse. v1.10: Fortsetzen-Kurs.
 * v1.9: To-Do-Board. v1.8: courseOverview. v1.7: audience-Filter.
 * v1.6: Passwort-vergessen. v1.5: Login-Nachweis. v1.4: courseInfo.
 * v1.3: Refresh. v1.2: markLesson. v1.0: Initial.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Helpers\MemberAreaSession as S;
use Glulando\Services\MemberCourseStructure;

class PlatformMemberAreaController
{
    private const MASTER_WEBAPP_ID = S::MASTER_WEBAPP_ID;
    private const AUDIENCE         = S::AUDIENCE;

    private Database $db;
    private MemberCourseStructure $struct;

    public function __construct()
    {
        $this->db     = Database::getInstance();
        $this->struct = new MemberCourseStructure();
    }

    // ══════════════════════════════════════════════════════════════
    // Weiterleitungen (Signaturen unveraendert fuer public/index.php)
    // ══════════════════════════════════════════════════════════════

    public function loginPage(): void    { (new MemberAccessController())->loginPage(); }
    public function doLogin(): void      { (new MemberAccessController())->doLogin(); }
    public function logout(): void       { (new MemberAccessController())->logout(); }
    public function forgotPage(): void   { (new MemberAccessController())->forgotPage(); }
    public function doForgot(): void     { (new MemberAccessController())->doForgot(); }
    public function resetPage(): void    { (new MemberAccessController())->resetPage(); }
    public function doReset(): void      { (new MemberAccessController())->doReset(); }
    public function consentPage(): void  { (new MemberAccessController())->consentPage(); }
    public function doConsent(): void    { (new MemberAccessController())->doConsent(); }

    public function todoBoard(): void          { (new MemberTodoController())->board(); }
    public function todoCreate(): void         { (new MemberTodoController())->create(); }
    public function todoUpdate(int $id): void  { (new MemberTodoController())->update($id); }
    public function todoDelete(int $id): void  { (new MemberTodoController())->delete($id); }

    // ══════════════════════════════════════════════════════════════
    // Kurse
    // ══════════════════════════════════════════════════════════════

    public function courseList(): void
    {
        $user = S::currentUser();
        if (!$user) { S::redirect('/mitglied'); return; }
        if ($this->requireConsent($user)) return;
        $uid = (int)$user->sub;

        $courses = $this->db->query(
            "SELECT c.id, c.title, c.slug, c.description, c.thumbnail_url,
                    (SELECT COUNT(*) FROM course_videos WHERE course_id = c.id) AS lesson_count,
                    e.enrolled_at
             FROM course_enrollments e
             JOIN courses c ON c.id = e.course_id
             WHERE e.user_id = ? AND e.status = 'active'
               AND c.webapp_id = ? AND c.audience = ?
             ORDER BY e.enrolled_at DESC",
            [$uid, self::MASTER_WEBAPP_ID, self::AUDIENCE]
        );
        foreach ($courses as $c) {
            $c->progress_pct = $this->struct->progressPct((int)$c->id, $uid);
        }

        $continue = null;
        if (!empty($courses)) {
            $pick = null;
            foreach ($courses as $c) {
                if ((int)$c->progress_pct > 0 && (int)$c->progress_pct < 100) { $pick = $c; break; }
            }
            if (!$pick) { $pick = $courses[0]; }

            $enr = $this->db->queryOne(
                "SELECT enrolled_at FROM course_enrollments
                 WHERE course_id = ? AND user_id = ? AND status = 'active' LIMIT 1",
                [(int)$pick->id, $uid]
            );
            if ($enr) {
                [$mods, ] = $this->struct->load((int)$pick->id, $uid, strtotime((string)$enr->enrolled_at));
                $nl = $this->struct->nextLesson($mods);
                $continue = (object)[
                    'course'   => $pick,
                    'lesson'   => $nl,
                    'next_url' => '/mitglied/kurs/' . rawurlencode((string)$pick->slug)
                                  . ($nl ? '/lernen/' . (int)$nl->id : ''),
                ];
            }
        }

        $moreCourses = $this->db->query(
            "SELECT c.id, c.title, c.slug, c.sales_headline, c.thumbnail_url,
                    c.price, c.digistore_product_id,
                    COALESCE(c.points_unlock_cost, 0) AS points_unlock_cost,
                    (SELECT COUNT(*) FROM course_videos WHERE course_id = c.id) AS lesson_count
             FROM courses c
             WHERE c.webapp_id = ? AND c.audience = ? AND c.status = 'published'
               AND COALESCE(c.points_unlock_cost, 0) = 0
               AND (
                 (c.digistore_product_id IS NOT NULL AND c.digistore_product_id != '')
                 OR (COALESCE(c.price, 0) = 0
                     AND (c.digistore_product_id IS NULL OR c.digistore_product_id = ''))
               )
               AND NOT EXISTS (
                 SELECT 1 FROM course_enrollments e
                 WHERE e.course_id = c.id AND e.user_id = ? AND e.status = 'active'
               )
             ORDER BY c.sort_order ASC, c.created_at DESC",
            [self::MASTER_WEBAPP_ID, self::AUDIENCE, $uid]
        );
        foreach ($moreCourses as $m) {
            $hasDs24 = trim((string)($m->digistore_product_id ?? '')) !== '';
            $m->is_free = (!$hasDs24 && (float)($m->price ?? 0) <= 0);
        }

        S::view('mitglied-kurse', [
            'user'        => $user,
            'courses'     => $courses,
            'moreCourses' => $moreCourses,
            'continue'    => $continue,
            'coach'       => $this->struct->coach(),
        ]);
    }

    public function courseOverview(string $slug): void
    {
        $user = S::currentUser();
        if (!$user) { S::redirect('/mitglied'); return; }
        if ($this->requireConsent($user)) return;
        $uid = (int)$user->sub;
        $slug = trim($slug);

        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, thumbnail_url
             FROM courses WHERE webapp_id = ? AND audience = ? AND slug = ? AND status = 'published'",
            [self::MASTER_WEBAPP_ID, self::AUDIENCE, $slug]
        );
        if (!$course) { $this->notFound(); return; }

        $enrollment = $this->db->queryOne(
            "SELECT id, enrolled_at FROM course_enrollments
             WHERE course_id = ? AND user_id = ? AND status = 'active'",
            [$course->id, $uid]
        );
        if (!$enrollment) { S::redirect('/mitglied/kurs/' . rawurlencode($slug) . '/info'); return; }

        [$modules, $lessonsFlat] = $this->struct->load((int)$course->id, $uid, strtotime((string)$enrollment->enrolled_at));
        $this->struct->decorateModules($modules);

        $doneLessons = 0;
        foreach ($lessonsFlat as $l) { if ($l->completed) $doneLessons++; }

        S::view('mitglied-kurs-uebersicht', [
            'user'          => $user,
            'course'        => $course,
            'modules'       => $modules,
            'coach'         => $this->struct->coach(),
            'progress_pct'  => $this->struct->progressPct((int)$course->id, $uid),
            'total_lessons' => count($lessonsFlat),
            'done_lessons'  => $doneLessons,
            'next_lesson'   => $this->struct->nextLesson($modules),
        ]);
    }

    public function coursePlayer(string $slug, ?int $startLessonId = null): void
    {
        $user = S::currentUser();
        if (!$user) { S::redirect('/mitglied'); return; }
        if ($this->requireConsent($user)) return;
        $uid = (int)$user->sub;
        $slug = trim($slug);

        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, thumbnail_url
             FROM courses WHERE webapp_id = ? AND audience = ? AND slug = ? AND status = 'published'",
            [self::MASTER_WEBAPP_ID, self::AUDIENCE, $slug]
        );
        if (!$course) { $this->notFound(); return; }

        $enrollment = $this->db->queryOne(
            "SELECT id, enrolled_at FROM course_enrollments
             WHERE course_id = ? AND user_id = ? AND status = 'active'",
            [$course->id, $uid]
        );
        if (!$enrollment) { S::redirect('/mitglied/kurs/' . rawurlencode($slug) . '/info'); return; }

        [$modules, ] = $this->struct->load((int)$course->id, $uid, strtotime((string)$enrollment->enrolled_at));

        S::view('mitglied-kurs', [
            'user'            => $user,
            'course'          => $course,
            'modules'         => $modules,
            'coach'           => $this->struct->coach(),
            'progress_pct'    => $this->struct->progressPct((int)$course->id, $uid),
            'start_lesson_id' => $startLessonId,
        ]);
    }

    public function courseInfo(string $slug): void
    {
        $user = S::currentUser();
        if (!$user) { S::redirect('/mitglied'); return; }
        if ($this->requireConsent($user)) return;
        $uid = (int)$user->sub;
        $slug = trim($slug);

        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, sales_headline, sales_bullets,
                    thumbnail_url, price, digistore_product_id,
                    COALESCE(points_unlock_cost,0) AS points_unlock_cost
             FROM courses WHERE webapp_id = ? AND audience = ? AND slug = ? AND status = 'published'",
            [self::MASTER_WEBAPP_ID, self::AUDIENCE, $slug]
        );
        if (!$course) { $this->notFound(); return; }

        $owned = $this->db->queryOne(
            "SELECT id FROM course_enrollments
             WHERE course_id = ? AND user_id = ? AND status = 'active' LIMIT 1",
            [$course->id, $uid]
        );
        if ($owned) { S::redirect('/mitglied/kurs/' . rawurlencode($slug)); return; }

        $hasDs24 = trim((string)($course->digistore_product_id ?? '')) !== '';
        $price   = (float)($course->price ?? 0);
        $points  = (int)($course->points_unlock_cost ?? 0);

        if (!$hasDs24 && $price <= 0 && $points <= 0) { $this->enrollFreeCourse($slug); return; }
        if (!$hasDs24) { S::redirect('/mitglied/kurse'); return; }

        $lessonCount = $this->db->queryOne("SELECT COUNT(*) AS n FROM course_videos WHERE course_id = ?", [$course->id]);

        $bullets = [];
        if (!empty($course->sales_bullets)) {
            $decoded = json_decode((string)$course->sales_bullets, true);
            if (is_array($decoded)) $bullets = array_values(array_filter(array_map('strval', $decoded)));
        }

        S::view('mitglied-kurs-info', [
            'user'         => $user,
            'course'       => $course,
            'lesson_count' => (int)($lessonCount->n ?? 0),
            'bullets'      => $bullets,
            'checkout_url' => 'https://www.digistore24.com/product/' . rawurlencode((string)$course->digistore_product_id),
        ]);
    }

    public function enrollFreeCourse(string $slug): void
    {
        $user = S::currentUser();
        if (!$user) { S::redirect('/mitglied'); return; }
        $uid = (int)$user->sub;
        $slug = trim($slug);

        $course = $this->db->queryOne(
            "SELECT id, price, digistore_product_id, COALESCE(points_unlock_cost,0) AS points_unlock_cost
             FROM courses
             WHERE webapp_id = ? AND audience = ? AND slug = ? AND status = 'published' LIMIT 1",
            [self::MASTER_WEBAPP_ID, self::AUDIENCE, $slug]
        );
        if (!$course) { S::redirect('/mitglied/kurse'); return; }

        $hasDs24 = trim((string)($course->digistore_product_id ?? '')) !== '';
        if ((float)($course->price ?? 0) > 0 || $hasDs24 || (int)($course->points_unlock_cost ?? 0) > 0) {
            S::redirect('/mitglied/kurs/' . rawurlencode($slug) . '/info');
            return;
        }

        $existing = $this->db->queryOne(
            "SELECT id, status FROM course_enrollments WHERE user_id = ? AND course_id = ? LIMIT 1",
            [$uid, (int)$course->id]
        );
        if ($existing) {
            if ((string)$existing->status !== 'active') {
                $this->db->execute("UPDATE course_enrollments SET status = 'active' WHERE id = ?", [(int)$existing->id]);
            }
        } else {
            $this->db->execute(
                "INSERT INTO course_enrollments
                    (user_id, course_id, webapp_id, source, status, enrolled_at, created_at)
                 VALUES (?, ?, ?, 'free', 'active', NOW(), NOW())",
                [$uid, (int)$course->id, self::MASTER_WEBAPP_ID]
            );
        }

        S::redirect('/mitglied/kurs/' . rawurlencode($slug));
    }

    public function markLesson(int $lessonId): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $user = S::currentUser();
        if (!$user) { http_response_code(401); echo json_encode(['ok' => false, 'error' => 'auth']); return; }
        $uid = (int)$user->sub;
        if ($lessonId <= 0) { http_response_code(400); echo json_encode(['ok' => false, 'error' => 'bad_id']); return; }

        $lesson = $this->db->queryOne(
            "SELECT v.id, v.course_id
             FROM course_videos v
             JOIN courses c ON c.id = v.course_id
             WHERE v.id = ? AND c.webapp_id = ? AND c.audience = ?
               AND EXISTS (
                 SELECT 1 FROM course_enrollments e
                 WHERE e.course_id = v.course_id AND e.user_id = ? AND e.status = 'active'
               ) LIMIT 1",
            [$lessonId, self::MASTER_WEBAPP_ID, self::AUDIENCE, $uid]
        );
        if (!$lesson) { http_response_code(403); echo json_encode(['ok' => false, 'error' => 'no_access']); return; }

        $courseId   = (int)$lesson->course_id;
        $videoIdStr = (string)$lessonId;

        $raw  = file_get_contents('php://input');
        $body = $raw ? (json_decode($raw, true) ?: []) : [];
        $completed = array_key_exists('completed', $body)
            ? (int)!!$body['completed']
            : (array_key_exists('completed', $_POST) ? (int)!!$_POST['completed'] : 1);

        $existing = $this->db->queryOne(
            "SELECT id FROM course_progress WHERE user_id = ? AND course_id = ? AND video_id = ?",
            [$uid, $courseId, $videoIdStr]
        );

        if ($completed === 1) {
            if ($existing) {
                $this->db->execute(
                    "UPDATE course_progress SET completed = 1, completed_at = NOW(), progress_percent = 100 WHERE id = ?",
                    [(int)$existing->id]
                );
            } else {
                $this->db->execute(
                    "INSERT INTO course_progress (user_id, course_id, video_id, completed, completed_at, progress_percent)
                     VALUES (?, ?, ?, 1, NOW(), 100)",
                    [$uid, $courseId, $videoIdStr]
                );
            }
        } elseif ($existing) {
            $this->db->execute("DELETE FROM course_progress WHERE id = ?", [(int)$existing->id]);
        }

        echo json_encode([
            'ok'           => true,
            'completed'    => $completed === 1,
            'progress_pct' => $this->struct->progressPct($courseId, $uid),
        ]);
    }

    // ══════════════════════════════════════════════════════════════
    // Intern
    // ══════════════════════════════════════════════════════════════

    /**
     * Gate: fehlt eine Pflicht-Einwilligung -> /mitglied/consent. Das
     * angeforderte Ziel wird gemerkt, damit der Kaeufer danach im gekauften
     * Kurs landet. Rueckgabe true = umgeleitet (Aufrufer muss return).
     */
    private function requireConsent(object $user): bool
    {
        if (S::hasConsent((int)$user->sub)) return false;
        S::rememberNext((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
        S::redirect('/mitglied/consent');
        return true;
    }

    private function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo "<!DOCTYPE html><html lang='de'><head><meta charset='UTF-8'>"
           . "<meta name='viewport' content='width=device-width,initial-scale=1'>"
           . "<title>Nicht gefunden</title></head><body style='font-family:sans-serif;"
           . "text-align:center;padding:60px 20px;color:#1e293b'>"
           . "<h1 style='font-size:22px'>Kurs nicht gefunden</h1>"
           . "<p style='color:#64748b'><a href='/mitglied/kurse' style='color:#4f46e5'>"
           . "&larr; Zu deinen Kursen</a></p></body></html>";
    }
}
