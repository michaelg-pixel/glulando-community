<?php
/**
 * glulando.de — PlatformMemberAreaController v1.3 (2026-05-30)
 *
 * Tenant-loser Mitgliederbereich auf der Hauptdomain glulando.de fuer
 * DS24-Marktplatz-Kaeufer, die KEINE Community wollen. Konsumiert die
 * bestehenden Kurse aus `courses` (webapp_id=1) + native Module/Lektionen.
 *
 * v1.3: + Refresh-Mechanismus. Access-Cookie (gl_member) lebt 1h. Zusaetzlich
 *       Refresh-Token (refresh_tokens-Tabelle) im Cookie gl_member_refresh
 *       (7 Tage). currentUser() stellt bei abgelaufenem Access-Token via
 *       gueltigem Refresh-Token transparent einen neuen aus (Token-Rotation:
 *       alter Refresh wird revoked). logout() revoked Refresh + loescht beide
 *       Cookies.
 * v1.2: + markLesson() — Fortschritt speichern via Cookie-JWT.
 * v1.1: Bug-Check — email_verified_at-Check vereinfacht; exit nach redirect().
 * v1.0: Initial
 *
 * Routen (host-fest glulando.de, SSR — Dispatch in index.php):
 *   GET  /mitglied                       -> Login-Seite
 *   POST /mitglied/login                 -> Login verarbeiten (Cookie-JWT)
 *   GET  /mitglied/logout                -> Logout
 *   GET  /mitglied/kurse                 -> gekaufte Kurse des Users
 *   GET  /mitglied/kurs/{slug}           -> Lektions-Player
 *   POST /mitglied/lektion/{id}/complete -> Fortschritt speichern (JSON)
 *
 * Auth: System ist JWT (HS256). SSR schickt keinen Bearer-Header wie die SPA,
 * darum wird der Access-JWT zusaetzlich als httpOnly-Cookie `gl_member`
 * (path=/, domain=.glulando.de) gesetzt und hier validiert. Refresh ueber
 * gl_member_refresh (refresh_tokens-Tabelle). Kontext fest auf Master-Webapp.
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;

class PlatformMemberAreaController
{
    private Database $db;
    private Auth $auth;
    private const MASTER_WEBAPP_ID = 1;
    private const COOKIE  = 'gl_member';
    private const RCOOKIE = 'gl_member_refresh';
    private const REFRESH_TTL = 604800; // 7 Tage

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->auth = new Auth();
    }

    // ── Routing-Einstieg ───────────────────────────────────────────
    public function loginPage(): void
    {
        // Bereits eingeloggt -> direkt zur Kursliste
        if ($this->currentUser()) { $this->redirect('/mitglied/kurse'); return; }
        $this->view('mitglied-login', ['error' => '']);
    }

    public function doLogin(): void
    {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $pass  = (string)($_POST['password'] ?? '');

        if ($email === '' || $pass === '') {
            $this->view('mitglied-login', ['error' => 'Bitte E-Mail und Passwort eingeben.']);
            return;
        }

        $tenantId = $this->masterTenantId();
        $user = $this->db->queryOne(
            "SELECT * FROM users WHERE email = ? AND tenant_id = ? LIMIT 1",
            [$email, $tenantId]
        );

        if (!$user || empty($user->password) || !$this->auth->verifyPassword($pass, $user->password)) {
            $this->view('mitglied-login', ['error' => 'Ung&uuml;ltige Anmeldedaten.']);
            return;
        }
        // email_verified_at NULL = noch nicht bestaetigt
        if ($user->email_verified_at === null) {
            $this->view('mitglied-login', ['error' => 'Bitte best&auml;tige zuerst deine E-Mail-Adresse.']);
            return;
        }

        $this->db->execute("UPDATE users SET last_login_at = NOW() WHERE id = ?", [$user->id]);

        $this->setCookie($this->auth->createAccessToken($user));
        $refresh = $this->auth->createRefreshTokenWithTtl((int)$user->id, self::REFRESH_TTL);
        $this->setRefreshCookie($refresh);
        $this->redirect('/mitglied/kurse');
    }

    public function logout(): void
    {
        $rt = $_COOKIE[self::RCOOKIE] ?? '';
        if ($rt !== '') { try { $this->auth->revokeRefreshToken($rt); } catch (\Throwable $e) {} }
        $this->clearCookie();
        $this->clearRefreshCookie();
        $this->redirect('/mitglied');
    }

    public function courseList(): void
    {
        $user = $this->currentUser();
        if (!$user) { $this->redirect('/mitglied'); return; }
        $uid = (int)$user->sub;

        $courses = $this->db->query(
            "SELECT c.id, c.title, c.slug, c.description, c.thumbnail_url,
                    (SELECT COUNT(*) FROM course_videos WHERE course_id = c.id) AS lesson_count,
                    e.enrolled_at
             FROM course_enrollments e
             JOIN courses c ON c.id = e.course_id
             WHERE e.user_id = ? AND e.status = 'active' AND c.webapp_id = ?
             ORDER BY e.enrolled_at DESC",
            [$uid, self::MASTER_WEBAPP_ID]
        );

        foreach ($courses as $c) {
            $c->progress_pct = $this->calcProgress((int)$c->id, $uid);
        }

        $this->view('mitglied-kurse', [
            'user'    => $user,
            'courses' => $courses,
        ]);
    }

    public function coursePlayer(string $slug): void
    {
        $user = $this->currentUser();
        if (!$user) { $this->redirect('/mitglied'); return; }
        $uid = (int)$user->sub;
        $slug = trim($slug);

        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, thumbnail_url
             FROM courses WHERE webapp_id = ? AND slug = ? AND status = 'published'",
            [self::MASTER_WEBAPP_ID, $slug]
        );
        if (!$course) { $this->notFound(); return; }

        $enrollment = $this->db->queryOne(
            "SELECT id, enrolled_at FROM course_enrollments
             WHERE course_id = ? AND user_id = ? AND status = 'active'",
            [$course->id, $uid]
        );
        if (!$enrollment) {
            // Kein Zugriff -> zurueck zur Liste (Kauf laeuft ueber DS24, nicht hier)
            $this->redirect('/mitglied/kurse');
            return;
        }

        $modules = $this->db->query(
            "SELECT id, title, description, sort_order, drip_type, drip_days, fixed_unlock_date
             FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$course->id]
        );

        // COLLATE-Fix wie in MemberCourseController: video_id ist utf8mb4_general_ci
        $lessons = $this->db->query(
            "SELECT v.id, v.module_id, v.title, v.description, v.video_url,
                    v.thumbnail_url, v.sort_order, v.is_free_preview, v.drip_days,
                    v.duration_seconds,
                    (SELECT 1 FROM course_progress
                     WHERE video_id = CAST(v.id AS CHAR) COLLATE utf8mb4_general_ci
                       AND user_id = ? AND course_id = ? AND completed = 1 LIMIT 1) AS completed
             FROM course_videos v
             WHERE v.course_id = ? ORDER BY v.sort_order ASC, v.id ASC",
            [$uid, $course->id, $course->id]
        );

        $enrolledAt = strtotime((string)$enrollment->enrolled_at);
        $now = time();
        $prevUnlock = $enrolledAt;
        foreach ($modules as $m) {
            $unlockAt = $this->moduleUnlock($m, $enrolledAt, $prevUnlock);
            $m->unlocked  = $unlockAt <= $now;
            $m->unlock_at = $unlockAt > $now ? date('c', $unlockAt) : null;
            $m->lessons   = [];
            $prevUnlock = $unlockAt;
            foreach ($lessons as $l) {
                if ((int)$l->module_id !== (int)$m->id) continue;
                $lUnlock = $unlockAt + ((int)$l->drip_days * 86400);
                $l->unlocked  = $m->unlocked && $lUnlock <= $now;
                $l->unlock_at = $lUnlock > $now ? date('c', $lUnlock) : null;
                $l->completed = !empty($l->completed);
                $m->lessons[] = $l;
            }
        }

        $this->view('mitglied-kurs', [
            'user'         => $user,
            'course'       => $course,
            'modules'      => $modules,
            'progress_pct' => $this->calcProgress((int)$course->id, $uid),
        ]);
    }

    /**
     * v1.2: Fortschritt speichern. POST /mitglied/lektion/{id}/complete
     * Body (JSON oder Form): completed = 1|0 (default 1). Antwort: JSON.
     * Auth via Cookie-JWT. Zugriff nur wenn User aktiv im Kurs der Lektion
     * enrolled ist (webapp_id=1).
     */
    public function markLesson(int $lessonId): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $user = $this->currentUser();
        if (!$user) { http_response_code(401); echo json_encode(['ok' => false, 'error' => 'auth']); return; }
        $uid = (int)$user->sub;
        if ($lessonId <= 0) { http_response_code(400); echo json_encode(['ok' => false, 'error' => 'bad_id']); return; }

        // Lektion + zugehoeriger Kurs (auf Master-Webapp) + aktives Enrollment pruefen
        $lesson = $this->db->queryOne(
            "SELECT v.id, v.course_id
             FROM course_videos v
             JOIN courses c ON c.id = v.course_id
             WHERE v.id = ? AND c.webapp_id = ?
               AND EXISTS (
                 SELECT 1 FROM course_enrollments e
                 WHERE e.course_id = v.course_id AND e.user_id = ? AND e.status = 'active'
               ) LIMIT 1",
            [$lessonId, self::MASTER_WEBAPP_ID, $uid]
        );
        if (!$lesson) { http_response_code(403); echo json_encode(['ok' => false, 'error' => 'no_access']); return; }

        $courseId  = (int)$lesson->course_id;
        $videoIdStr = (string)$lessonId;

        // completed-Flag aus Body lesen (JSON oder Form), default 1
        $raw = file_get_contents('php://input');
        $body = $raw ? (json_decode($raw, true) ?: []) : [];
        $completed = array_key_exists('completed', $body)
            ? (int)!!$body['completed']
            : (array_key_exists('completed', $_POST) ? (int)!!$_POST['completed'] : 1);

        $existing = $this->db->queryOne(
            "SELECT id FROM course_progress
             WHERE user_id = ? AND course_id = ? AND video_id = ?",
            [$uid, $courseId, $videoIdStr]
        );

        if ($completed === 1) {
            if ($existing) {
                $this->db->execute(
                    "UPDATE course_progress
                     SET completed = 1, completed_at = NOW(), progress_percent = 100
                     WHERE id = ?",
                    [(int)$existing->id]
                );
            } else {
                $this->db->execute(
                    "INSERT INTO course_progress
                        (user_id, course_id, video_id, completed, completed_at, progress_percent)
                     VALUES (?, ?, ?, 1, NOW(), 100)",
                    [$uid, $courseId, $videoIdStr]
                );
            }
        } else {
            if ($existing) {
                $this->db->execute(
                    "DELETE FROM course_progress WHERE id = ?",
                    [(int)$existing->id]
                );
            }
        }

        echo json_encode([
            'ok'           => true,
            'completed'    => $completed === 1,
            'progress_pct' => $this->calcProgress($courseId, $uid),
        ]);
    }

    // ── Helpers ────────────────────────────────────────────────────

    /**
     * v1.3: Liefert den eingeloggten User (JWT-Payload, ->sub/->tid/->role).
     * Reihenfolge: gueltiger Access-Cookie -> direkt. Sonst gueltiger Refresh-
     * Cookie -> neuen Access-Token ausstellen + Token-Rotation. Sonst null.
     */
    private function currentUser(): ?object
    {
        $token = $_COOKIE[self::COOKIE] ?? '';
        if ($token !== '') {
            $payload = $this->auth->validateAccessToken($token);
            if ($payload && !empty($payload->sub)) return $payload;
        }
        return $this->tryRefresh();
    }

    /**
     * v1.3: Access-Token via gueltigem Refresh-Cookie erneuern (Rotation).
     * Cookies werden vor jeglichem Body-Output gesetzt (currentUser() laeuft
     * am Anfang jeder Methode), daher headers-safe.
     */
    private function tryRefresh(): ?object
    {
        $rt = $_COOKIE[self::RCOOKIE] ?? '';
        if ($rt === '') return null;

        $rec = $this->auth->validateRefreshToken($rt);
        if (!$rec) { $this->clearRefreshCookie(); return null; }

        $user = $this->auth->getUserById((int)$rec->user_id);
        if (!$user) { $this->auth->revokeRefreshToken($rt); $this->clearRefreshCookie(); return null; }

        // Sicherheit: nur Master-Tenant-User zulassen
        if ((int)$user->tenant_id !== $this->masterTenantId()) {
            $this->auth->revokeRefreshToken($rt); $this->clearRefreshCookie(); return null;
        }

        // Token-Rotation: alten revoken, neuen ausstellen
        $this->auth->revokeRefreshToken($rt);
        $newRefresh = $this->auth->createRefreshTokenWithTtl((int)$user->id, self::REFRESH_TTL);
        $this->setRefreshCookie($newRefresh);

        $access = $this->auth->createAccessToken($user);
        $this->setCookie($access);

        return $this->auth->validateAccessToken($access);
    }

    private function masterTenantId(): int
    {
        $row = $this->db->queryOne(
            "SELECT tenant_id FROM webapps WHERE id = ?",
            [self::MASTER_WEBAPP_ID]
        );
        return (int)($row->tenant_id ?? 1);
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

    private function moduleUnlock(object $m, int $enrolledAt, int $prevUnlock): int
    {
        $days = (int)($m->drip_days ?? 0);
        switch ($m->drip_type ?? 'immediate') {
            case 'days_after_enrollment': return $enrolledAt + $days * 86400;
            case 'days_after_previous':   return $prevUnlock + $days * 86400;
            case 'fixed_date':
                $fixed = $m->fixed_unlock_date ?? null;
                if ($fixed) { $ts = strtotime((string)$fixed); if ($ts !== false) return $ts; }
                return $enrolledAt;
            default: return $enrolledAt;
        }
    }

    private function setCookie(string $jwt): void
    {
        setcookie(self::COOKIE, $jwt, [
            'expires'  => time() + 3600,
            'path'     => '/',
            'domain'   => '.glulando.de',
            'secure'   => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function clearCookie(): void
    {
        setcookie(self::COOKIE, '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'domain'   => '.glulando.de',
            'secure'   => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function setRefreshCookie(string $token): void
    {
        setcookie(self::RCOOKIE, $token, [
            'expires'  => time() + self::REFRESH_TTL,
            'path'     => '/',
            'domain'   => '.glulando.de',
            'secure'   => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function clearRefreshCookie(): void
    {
        setcookie(self::RCOOKIE, '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'domain'   => '.glulando.de',
            'secure'   => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function view(string $name, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');
        require __DIR__ . '/../../public/views/' . $name . '.php';
    }

    private function redirect(string $to): void
    {
        header('Location: https://glulando.de' . $to, true, 302);
        exit;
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
