<?php
/**
 * glulando.de — PlatformMemberAreaController v1.15 (2026-07-21)
 *
 * v1.15: + Einmaliges Consent-Gate fuer /mitglied-Kaeufer. DS24-Kaeufer eines
 *       Mitglieder-Kurses (audience='mitglied') durchlaufen KEIN /join-Consent-
 *       Gate (nur Community-Kaeufer tun das via MemberDigistoreController::
 *       logJoinConsents), bekommen aber Zugangsdaten -> es fehlte der Nachweis
 *       fuer AGB, Datenschutz und EU-AI-Act-KI-Hinweis. hasConsent() prueft, ob
 *       im consent_log 'accepted'-Eintraege fuer tos + datenschutz +
 *       ai_disclosure existieren; fehlt einer, leitet requireConsent() auf
 *       /mitglied/consent. doConsent() schreibt die 3 Einwilligungen rechts-
 *       sicher (Version + IP + UA) ins consent_log und setzt users.tos_accepted_at
 *       als schnellen Cache. Gate wird in courseList/courseOverview/coursePlayer/
 *       courseInfo/todoBoard eingehaengt. Versionen identisch zu logJoinConsents
 *       (tos 3.0, datenschutz 3.0, ai_disclosure 1.0) -> ein Community-Kaeufer
 *       sieht das Gate nie doppelt.
 * v1.14: + Lektion-Buttons (CTA-Links). loadStructure() laedt course_videos.buttons
 *       (JSON) mit und dekodiert sie pro Lektion zu $l->buttons [{label,url}].
 *       Fehlertolerant. Vorher wurde der im Admin hinterlegte Link nicht an
 *       den Player uebergeben -> erschien nicht.
 * v1.13: todoCreate() idempotent fuer lektion-verknuepfte To-Dos.
 * v1.12: Notizen pro To-Do (member_todos.note).
 * v1.11: GRATIS-Kurse + enrollFreeCourse().
 * v1.10: courseList() Fortsetzen-Kurs + Coach.
 * v1.9: To-Do-Board (Kanban).
 * v1.8: courseOverview().
 * v1.7: audience='mitglied'-Filter.
 * v1.6: Passwort-vergessen-Flow.
 * v1.5: Login-Nachweis.
 * v1.4: Weitere Kurse + courseInfo().
 * v1.3: Refresh-Mechanismus.
 * v1.2: markLesson().
 * v1.1: Bug-Check.
 * v1.0: Initial
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Services\MailService;

class PlatformMemberAreaController
{
    private Database $db;
    private Auth $auth;
    private const MASTER_WEBAPP_ID = 1;
    private const AUDIENCE = 'mitglied';
    private const COOKIE  = 'gl_member';
    private const RCOOKIE = 'gl_member_refresh';
    private const REFRESH_TTL = 604800;

    // v1.15: Consent-Typen + Versionen — IDENTISCH zu MemberDigistoreController::
    // logJoinConsents(), damit ein Community-Kaeufer (der dort bereits akzeptiert
    // hat) das /mitglied-Gate nie erneut sieht.
    private const CONSENTS = [
        ['tos', '3.0'],
        ['datenschutz', '3.0'],
        ['ai_disclosure', '1.0'],
    ];

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->auth = new Auth();
    }

    public function loginPage(): void
    {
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
        if ($user->email_verified_at === null) {
            $this->view('mitglied-login', ['error' => 'Bitte best&auml;tige zuerst deine E-Mail-Adresse.']);
            return;
        }

        $this->db->execute("UPDATE users SET last_login_at = NOW() WHERE id = ?", [$user->id]);
        $this->logLogin($user);

        $this->setCookie($this->auth->createAccessToken($user));
        $refresh = $this->auth->createRefreshTokenWithTtl((int)$user->id, self::REFRESH_TTL);
        $this->setRefreshCookie($refresh);
        // v1.15: Fehlt eine Pflicht-Einwilligung -> zuerst ins Consent-Gate.
        if (!$this->hasConsent((int)$user->id)) { $this->redirect('/mitglied/consent'); return; }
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

    public function forgotPage(): void
    {
        $this->view('mitglied-passwort-vergessen', ['error' => '', 'sent' => false]);
    }

    public function doForgot(): void
    {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->view('mitglied-passwort-vergessen', ['error' => 'Bitte gib eine g&uuml;ltige E-Mail-Adresse ein.', 'sent' => false]);
            return;
        }

        $neutral = 'Falls ein Konto mit dieser E-Mail existiert, haben wir dir einen Link zum Zur&uuml;cksetzen geschickt. Bitte pr&uuml;fe dein Postfach (auch Spam).';

        $tenantId = $this->masterTenantId();
        $user = $this->db->queryOne(
            "SELECT id, email, name, first_name FROM users WHERE email = ? AND tenant_id = ? LIMIT 1",
            [$email, $tenantId]
        );
        if (!$user) {
            $this->view('mitglied-passwort-vergessen', ['error' => '', 'sent' => true, 'sentMsg' => $neutral]);
            return;
        }

        $config = require __DIR__ . '/../config/auth.php';
        $rc = $config['password_reset'] ?? ['ttl' => 3600, 'rate_limit' => 3, 'rate_window' => 3600];

        $recent = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM password_resets
             WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)",
            [(int)$user->id, (int)$rc['rate_window']]
        );
        if ($recent && (int)$recent->cnt >= (int)$rc['rate_limit']) {
            $this->view('mitglied-passwort-vergessen', [
                'error' => 'Zu viele Anfragen. Bitte versuche es sp&auml;ter erneut.',
                'sent'  => false,
            ]);
            return;
        }

        $token       = bin2hex(random_bytes(32));
        $hashedToken = hash('sha256', $token);
        $expiresAt   = date('Y-m-d H:i:s', time() + (int)$rc['ttl']);

        $this->db->execute("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL", [(int)$user->id]);
        $this->db->insert(
            "INSERT INTO password_resets (user_id, tenant_id, token, expires_at) VALUES (?, ?, ?, ?)",
            [(int)$user->id, $tenantId, $hashedToken, $expiresAt]
        );

        $resetUrl = 'https://glulando.de/mitglied/reset?token=' . $token . '&email=' . urlencode($email);
        $name = $user->first_name ?: ($user->name ?: 'Nutzer');

        try {
            $mail = new MailService();
            $sent = $mail->sendPasswordReset($email, $name, $resetUrl, self::MASTER_WEBAPP_ID);
            if (!$sent && $mail->isConfigured()) {
                $mail->send($email, $name, "Passwort zur\xC3\xBCcksetzen \xE2\x80\x94 glulando", $this->buildResetEmailHtml($name, $resetUrl));
            }
        } catch (\Throwable $e) {
            error_log('[Mitglied doForgot] Mail failed: ' . $e->getMessage());
        }

        $this->view('mitglied-passwort-vergessen', ['error' => '', 'sent' => true, 'sentMsg' => $neutral]);
    }

    public function resetPage(): void
    {
        $token = (string)($_GET['token'] ?? '');
        $email = strtolower(trim((string)($_GET['email'] ?? '')));

        if ($token === '' || $email === '') {
            $this->view('mitglied-reset', ['error' => 'Ung&uuml;ltiger Link. Bitte fordere einen neuen an.', 'token' => '', 'email' => '', 'done' => false]);
            return;
        }
        $this->view('mitglied-reset', ['error' => '', 'token' => $token, 'email' => $email, 'done' => false]);
    }

    public function doReset(): void
    {
        $token   = (string)($_POST['token'] ?? '');
        $email   = strtolower(trim((string)($_POST['email'] ?? '')));
        $pass    = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirmation'] ?? '');

        $render = function (string $err) use ($token, $email) {
            $this->view('mitglied-reset', ['error' => $err, 'token' => $token, 'email' => $email, 'done' => false]);
        };

        if ($token === '' || $email === '') { $render('Ung&uuml;ltiger Link. Bitte fordere einen neuen an.'); return; }
        if (strlen($pass) < 8) { $render('Passwort muss mindestens 8 Zeichen lang sein.'); return; }
        if ($pass !== $confirm) { $render('Die Passw&ouml;rter stimmen nicht &uuml;berein.'); return; }

        $hashedToken = hash('sha256', $token);
        $record = $this->db->queryOne(
            "SELECT pr.id, pr.user_id
             FROM password_resets pr
             JOIN users u ON u.id = pr.user_id
             WHERE pr.token = ? AND u.email = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()
             LIMIT 1",
            [$hashedToken, $email]
        );
        if (!$record) { $render('Der Link ist ung&uuml;ltig oder abgelaufen. Bitte fordere einen neuen an.'); return; }

        $this->db->execute("UPDATE users SET password = ? WHERE id = ?", [$this->auth->hashPassword($pass), (int)$record->user_id]);
        $this->db->execute("UPDATE password_resets SET used_at = NOW() WHERE id = ?", [(int)$record->id]);
        try { $this->auth->revokeAllUserTokens((int)$record->user_id); } catch (\Throwable $e) { error_log('[Mitglied doReset] revoke failed: ' . $e->getMessage()); }

        $this->view('mitglied-reset', ['error' => '', 'token' => '', 'email' => '', 'done' => true]);
    }

    // ──────────────────────────────────────────────────────────────
    // v1.15: Consent-Gate
    // ──────────────────────────────────────────────────────────────

    /**
     * Prueft, ob der User alle Pflicht-Einwilligungen (tos, datenschutz,
     * ai_disclosure) in der jeweils aktuellen Version bereits 'accepted' hat.
     * Schneller Cache: users.tos_accepted_at != NULL -> als bestaetigt werten
     * (wird von doConsent() gesetzt). Fehlertolerant -> bei DB-Problem true,
     * um den Kaeufer nicht auszusperren.
     */
    private function hasConsent(int $uid): bool
    {
        if ($uid <= 0) return true;
        try {
            $u = $this->db->queryOne("SELECT tos_accepted_at FROM users WHERE id = ? LIMIT 1", [$uid]);
            if ($u && $u->tos_accepted_at !== null) return true;

            foreach (self::CONSENTS as [$type, $version]) {
                $row = $this->db->queryOne(
                    "SELECT id FROM consent_log
                     WHERE user_id = ? AND consent_type = ? AND version = ? AND action = 'accepted'
                     LIMIT 1",
                    [$uid, $type, $version]
                );
                if (!$row) return false;
            }
            return true;
        } catch (\Throwable $e) {
            error_log('[Mitglied hasConsent] ' . $e->getMessage());
            return true;
        }
    }

    /**
     * Gate-Helper fuer geschuetzte Seiten: leitet auf /mitglied/consent, wenn
     * eine Pflicht-Einwilligung fehlt. Gibt true zurueck, wenn umgeleitet wurde
     * (Aufrufer muss dann return).
     */
    private function requireConsent(object $user): bool
    {
        if (!$this->hasConsent((int)$user->sub)) { $this->redirect('/mitglied/consent'); return true; }
        return false;
    }

    public function consentPage(): void
    {
        $user = $this->currentUser();
        if (!$user) { $this->redirect('/mitglied'); return; }
        if ($this->hasConsent((int)$user->sub)) { $this->redirect('/mitglied/kurse'); return; }

        $name = '';
        $row = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ? LIMIT 1", [(int)$user->sub]);
        if ($row) { $name = trim((string)($row->first_name ?: $row->name ?: '')); }

        $this->view('mitglied-consent', ['error' => '', 'name' => $name]);
    }

    public function doConsent(): void
    {
        $user = $this->currentUser();
        if (!$user) { $this->redirect('/mitglied'); return; }
        $uid = (int)$user->sub;

        if ($this->hasConsent($uid)) { $this->redirect('/mitglied/kurse'); return; }

        $agb = !empty($_POST['agb']);
        $ds  = !empty($_POST['datenschutz']);
        $ai  = !empty($_POST['ai']);

        if (!$agb || !$ds || !$ai) {
            $name = '';
            $row = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ? LIMIT 1", [$uid]);
            if ($row) { $name = trim((string)($row->first_name ?: $row->name ?: '')); }
            $this->view('mitglied-consent', [
                'error' => 'Bitte best&auml;tige alle drei Punkte, um fortzufahren.',
                'name'  => $name,
            ]);
            return;
        }

        $tenantId = $this->masterTenantId();
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP']
            ?? $_SERVER['HTTP_X_FORWARDED_FOR']
            ?? $_SERVER['REMOTE_ADDR']
            ?? null;
        if ($ip !== null) { $ip = substr(trim(explode(',', $ip)[0]), 0, 45); }
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 500) : null;

        foreach (self::CONSENTS as [$type, $version]) {
            try {
                $exists = $this->db->queryOne(
                    "SELECT id FROM consent_log
                     WHERE user_id = ? AND consent_type = ? AND version = ? AND action = 'accepted' LIMIT 1",
                    [$uid, $type, $version]
                );
                if ($exists) continue;
                $this->db->insert(
                    "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent, created_at)
                     VALUES (?, ?, ?, ?, 'accepted', ?, ?, NOW())",
                    [$uid, $tenantId, $type, $version, $ip, $ua]
                );
            } catch (\Throwable $e) {
                error_log("[Mitglied doConsent] consent_log ({$type}): " . $e->getMessage());
            }
        }

        try {
            $this->db->execute("UPDATE users SET tos_accepted_at = NOW() WHERE id = ? AND tos_accepted_at IS NULL", [$uid]);
        } catch (\Throwable $e) {
            error_log('[Mitglied doConsent] tos_accepted_at: ' . $e->getMessage());
        }

        $this->redirect('/mitglied/kurse');
    }

    public function courseList(): void
    {
        $user = $this->currentUser();
        if (!$user) { $this->redirect('/mitglied'); return; }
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
            $c->progress_pct = $this->calcProgress((int)$c->id, $uid);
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
                [$mods, ] = $this->loadStructure((int)$pick->id, $uid, strtotime((string)$enr->enrolled_at));
                $nl = $this->nextLesson($mods);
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

        $this->view('mitglied-kurse', [
            'user'        => $user,
            'courses'     => $courses,
            'moreCourses' => $moreCourses,
            'continue'    => $continue,
            'coach'       => $this->coachData(),
        ]);
    }

    public function enrollFreeCourse(string $slug): void
    {
        $user = $this->currentUser();
        if (!$user) { $this->redirect('/mitglied'); return; }
        $uid = (int)$user->sub;
        $slug = trim($slug);

        $course = $this->db->queryOne(
            "SELECT id, price, digistore_product_id, COALESCE(points_unlock_cost,0) AS points_unlock_cost
             FROM courses
             WHERE webapp_id = ? AND audience = ? AND slug = ? AND status = 'published' LIMIT 1",
            [self::MASTER_WEBAPP_ID, self::AUDIENCE, $slug]
        );
        if (!$course) { $this->redirect('/mitglied/kurse'); return; }

        $hasDs24 = trim((string)($course->digistore_product_id ?? '')) !== '';
        $price   = (float)($course->price ?? 0);
        $points  = (int)($course->points_unlock_cost ?? 0);

        if ($price > 0 || $hasDs24 || $points > 0) {
            $this->redirect('/mitglied/kurs/' . rawurlencode($slug) . '/info');
            return;
        }

        $existing = $this->db->queryOne(
            "SELECT id, status FROM course_enrollments
             WHERE user_id = ? AND course_id = ? LIMIT 1",
            [$uid, (int)$course->id]
        );
        if ($existing) {
            if ((string)$existing->status !== 'active') {
                $this->db->execute(
                    "UPDATE course_enrollments SET status = 'active' WHERE id = ?",
                    [(int)$existing->id]
                );
            }
        } else {
            $this->db->execute(
                "INSERT INTO course_enrollments
                    (user_id, course_id, webapp_id, source, status, enrolled_at, created_at)
                 VALUES (?, ?, ?, 'free', 'active', NOW(), NOW())",
                [$uid, (int)$course->id, self::MASTER_WEBAPP_ID]
            );
        }

        $this->redirect('/mitglied/kurs/' . rawurlencode($slug));
    }

    public function courseOverview(string $slug): void
    {
        $user = $this->currentUser();
        if (!$user) { $this->redirect('/mitglied'); return; }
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
        if (!$enrollment) {
            $this->redirect('/mitglied/kurs/' . rawurlencode($slug) . '/info');
            return;
        }

        [$modules, $lessonsFlat] = $this->loadStructure((int)$course->id, $uid, strtotime((string)$enrollment->enrolled_at));

        foreach ($modules as $m) {
            $total = count($m->lessons);
            $done  = 0; $dur = 0;
            foreach ($m->lessons as $l) {
                if ($l->completed) $done++;
                $dur += (int)($l->duration_seconds ?? 0);
            }
            $m->lesson_total    = $total;
            $m->lesson_done     = $done;
            $m->duration_min    = (int)round($dur / 60);
            $m->progress_pct    = $total > 0 ? (int)round($done / $total * 100) : 0;
        }

        $totalLessons = count($lessonsFlat);
        $doneLessons  = 0;
        foreach ($lessonsFlat as $l) { if ($l->completed) $doneLessons++; }

        $next = $this->nextLesson($modules);

        $this->view('mitglied-kurs-uebersicht', [
            'user'          => $user,
            'course'        => $course,
            'modules'       => $modules,
            'coach'         => $this->coachData(),
            'progress_pct'  => $this->calcProgress((int)$course->id, $uid),
            'total_lessons' => $totalLessons,
            'done_lessons'  => $doneLessons,
            'next_lesson'   => $next,
        ]);
    }

    public function coursePlayer(string $slug, ?int $startLessonId = null): void
    {
        $user = $this->currentUser();
        if (!$user) { $this->redirect('/mitglied'); return; }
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
        if (!$enrollment) {
            $this->redirect('/mitglied/kurs/' . rawurlencode($slug) . '/info');
            return;
        }

        [$modules, ] = $this->loadStructure((int)$course->id, $uid, strtotime((string)$enrollment->enrolled_at));

        $this->view('mitglied-kurs', [
            'user'            => $user,
            'course'          => $course,
            'modules'         => $modules,
            'coach'           => $this->coachData(),
            'progress_pct'    => $this->calcProgress((int)$course->id, $uid),
            'start_lesson_id' => $startLessonId,
        ]);
    }

    private function loadStructure(int $courseId, int $uid, int $enrolledAt): array
    {
        $modules = $this->db->query(
            "SELECT id, title, description, sort_order, drip_type, drip_days, fixed_unlock_date
             FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$courseId]
        );

        $lessons = $this->db->query(
            "SELECT v.id, v.module_id, v.title, v.description, v.video_url,
                    v.thumbnail_url, v.sort_order, v.is_free_preview, v.drip_days,
                    v.duration_seconds, v.buttons,
                    (SELECT 1 FROM course_progress
                     WHERE video_id = CAST(v.id AS CHAR) COLLATE utf8mb4_general_ci
                       AND user_id = ? AND course_id = ? AND completed = 1 LIMIT 1) AS completed
             FROM course_videos v
             WHERE v.course_id = ? ORDER BY v.sort_order ASC, v.id ASC",
            [$uid, $courseId, $courseId]
        );

        // v1.14: buttons (JSON) pro Lektion zu Array dekodieren. Nur Eintraege
        // mit url. Fehlertolerant -> leeres Array.
        foreach ($lessons as $l) {
            $btns = [];
            if (!empty($l->buttons)) {
                $dec = is_string($l->buttons) ? json_decode($l->buttons, true) : (array)$l->buttons;
                if (is_array($dec)) {
                    foreach ($dec as $b) {
                        if (!is_array($b)) continue;
                        $url = trim((string)($b['url'] ?? ''));
                        $label = trim((string)($b['label'] ?? ''));
                        if ($url !== '') $btns[] = ['url' => $url, 'label' => ($label !== '' ? $label : 'Mehr erfahren')];
                    }
                }
            }
            $l->buttons = $btns;
        }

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
        return [$modules, $lessons];
    }

    private function nextLesson(array $modules): ?object
    {
        foreach ($modules as $m) {
            foreach ($m->lessons as $l) {
                if ($l->unlocked && !$l->completed) {
                    $l->module_title = $m->title;
                    return $l;
                }
            }
        }
        foreach ($modules as $m) {
            foreach ($m->lessons as $l) {
                if ($l->unlocked) { $l->module_title = $m->title; return $l; }
            }
        }
        return null;
    }

    private function coachData(): object
    {
        $row = $this->db->queryOne(
            "SELECT coach_display_name, coach_headline, coach_bio, coach_avatar_url,
                    coach_profile_visible, primary_color, name
             FROM webapps WHERE id = ?",
            [self::MASTER_WEBAPP_ID]
        );
        return (object)[
            'name'     => $row->coach_display_name ?? 'Dein Coach',
            'headline' => $row->coach_headline ?? '',
            'bio'      => $row->coach_bio ?? '',
            'avatar'   => $row->coach_avatar_url ?? '',
            'visible'  => (int)($row->coach_profile_visible ?? 1) === 1,
            'color'    => $row->primary_color ?: '#4f46e5',
        ];
    }

    public function courseInfo(string $slug): void
    {
        $user = $this->currentUser();
        if (!$user) { $this->redirect('/mitglied'); return; }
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
        if ($owned) { $this->redirect('/mitglied/kurs/' . rawurlencode($slug)); return; }

        $hasDs24 = trim((string)($course->digistore_product_id ?? '')) !== '';
        $price   = (float)($course->price ?? 0);
        $points  = (int)($course->points_unlock_cost ?? 0);

        if (!$hasDs24 && $price <= 0 && $points <= 0) {
            $this->enrollFreeCourse($slug);
            return;
        }

        if (!$hasDs24) { $this->redirect('/mitglied/kurse'); return; }

        $lessonCount = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM course_videos WHERE course_id = ?",
            [$course->id]
        );

        $bullets = [];
        if (!empty($course->sales_bullets)) {
            $decoded = json_decode((string)$course->sales_bullets, true);
            if (is_array($decoded)) {
                $bullets = array_values(array_filter(array_map('strval', $decoded)));
            }
        }

        $checkoutUrl = 'https://www.digistore24.com/product/' . rawurlencode((string)$course->digistore_product_id);

        $this->view('mitglied-kurs-info', [
            'user'         => $user,
            'course'       => $course,
            'lesson_count' => (int)($lessonCount->n ?? 0),
            'bullets'      => $bullets,
            'checkout_url' => $checkoutUrl,
        ]);
    }

    public function todoBoard(): void
    {
        $user = $this->currentUser();
        if (!$user) { $this->redirect('/mitglied'); return; }
        if ($this->requireConsent($user)) return;
        $uid = (int)$user->sub;

        $todos = $this->db->query(
            "SELECT id, title, note, status, course_id, lesson_id, course_slug, course_title, sort_order
             FROM member_todos
             WHERE user_id = ? AND webapp_id = ?
             ORDER BY sort_order ASC, id ASC",
            [$uid, self::MASTER_WEBAPP_ID]
        );

        $cols = ['offen' => [], 'in_arbeit' => [], 'erledigt' => []];
        foreach ($todos as $t) {
            $key = isset($cols[$t->status]) ? $t->status : 'offen';
            $cols[$key][] = $t;
        }

        $this->view('mitglied-todos', [
            'user'  => $user,
            'cols'  => $cols,
            'coach' => $this->coachData(),
        ]);
    }

    public function todoCreate(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = $this->currentUser();
        if (!$user) { http_response_code(401); echo json_encode(['ok' => false]); return; }
        $uid = (int)$user->sub;

        $body  = $this->jsonBody();
        $title = trim((string)($body['title'] ?? ''));
        if ($title === '') { http_response_code(400); echo json_encode(['ok' => false, 'error' => 'empty']); return; }
        $title = mb_substr($title, 0, 300);

        $note = array_key_exists('note', $body) ? trim((string)$body['note']) : '';
        $note = $note !== '' ? mb_substr($note, 0, 5000) : null;

        $courseId = isset($body['course_id']) ? (int)$body['course_id'] : 0;
        $courseSlug = null; $courseTitle = null; $lessonId = null;
        if ($courseId > 0) {
            $c = $this->db->queryOne(
                "SELECT c.id, c.slug, c.title FROM courses c
                 WHERE c.id = ? AND c.webapp_id = ? AND c.audience = ?
                   AND EXISTS (SELECT 1 FROM course_enrollments e
                     WHERE e.course_id = c.id AND e.user_id = ? AND e.status = 'active') LIMIT 1",
                [$courseId, self::MASTER_WEBAPP_ID, self::AUDIENCE, $uid]
            );
            if ($c) {
                $courseSlug = $c->slug; $courseTitle = $c->title;
                $lessonId = isset($body['lesson_id']) ? (int)$body['lesson_id'] : null;
            } else {
                $courseId = 0;
            }
        }

        if ($lessonId !== null && $lessonId > 0) {
            $dup = $this->db->queryOne(
                "SELECT id, title, note, status, course_slug, course_title, lesson_id
                 FROM member_todos
                 WHERE user_id = ? AND webapp_id = ? AND lesson_id = ? LIMIT 1",
                [$uid, self::MASTER_WEBAPP_ID, $lessonId]
            );
            if ($dup) {
                echo json_encode([
                    'ok' => true, 'existing' => true,
                    'todo' => [
                        'id' => (int)$dup->id, 'title' => $dup->title, 'note' => $dup->note,
                        'status' => $dup->status, 'course_slug' => $dup->course_slug,
                        'course_title' => $dup->course_title, 'lesson_id' => (int)$dup->lesson_id,
                    ],
                ]);
                return;
            }
        }

        $maxOrder = $this->db->queryOne(
            "SELECT COALESCE(MAX(sort_order), 0) AS m FROM member_todos WHERE user_id = ? AND status = 'offen'",
            [$uid]
        );
        $order = (int)($maxOrder->m ?? 0) + 1;

        $newId = $this->db->insert(
            "INSERT INTO member_todos
                (user_id, webapp_id, title, note, status, course_id, lesson_id, course_slug, course_title, sort_order)
             VALUES (?, ?, ?, ?, 'offen', ?, ?, ?, ?, ?)",
            [$uid, self::MASTER_WEBAPP_ID, $title, $note, ($courseId > 0 ? $courseId : null), $lessonId, $courseSlug, $courseTitle, $order]
        );

        echo json_encode([
            'ok' => true, 'existing' => false,
            'todo' => [
                'id' => (int)$newId, 'title' => $title, 'note' => $note, 'status' => 'offen',
                'course_slug' => $courseSlug, 'course_title' => $courseTitle,
                'lesson_id' => ($lessonId !== null ? (int)$lessonId : null),
            ],
        ]);
    }

    public function todoUpdate(int $id): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = $this->currentUser();
        if (!$user) { http_response_code(401); echo json_encode(['ok' => false]); return; }
        $uid = (int)$user->sub;
        if ($id <= 0) { http_response_code(400); echo json_encode(['ok' => false]); return; }

        $owned = $this->db->queryOne(
            "SELECT id FROM member_todos WHERE id = ? AND user_id = ? LIMIT 1",
            [$id, $uid]
        );
        if (!$owned) { http_response_code(403); echo json_encode(['ok' => false]); return; }

        $body = $this->jsonBody();

        if (array_key_exists('status', $body)) {
            $st = (string)$body['status'];
            if (!in_array($st, ['offen', 'in_arbeit', 'erledigt'], true)) {
                http_response_code(400); echo json_encode(['ok' => false, 'error' => 'bad_status']); return;
            }
            $order = isset($body['sort_order']) ? (int)$body['sort_order'] : 0;
            $this->db->execute(
                "UPDATE member_todos SET status = ?, sort_order = ? WHERE id = ? AND user_id = ?",
                [$st, $order, $id, $uid]
            );
        }

        if (array_key_exists('title', $body)) {
            $title = trim((string)$body['title']);
            if ($title !== '') {
                $this->db->execute(
                    "UPDATE member_todos SET title = ? WHERE id = ? AND user_id = ?",
                    [mb_substr($title, 0, 300), $id, $uid]
                );
            }
        }

        if (array_key_exists('note', $body)) {
            $note = trim((string)$body['note']);
            $note = $note !== '' ? mb_substr($note, 0, 5000) : null;
            $this->db->execute(
                "UPDATE member_todos SET note = ? WHERE id = ? AND user_id = ?",
                [$note, $id, $uid]
            );
        }

        echo json_encode(['ok' => true]);
    }

    public function todoDelete(int $id): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = $this->currentUser();
        if (!$user) { http_response_code(401); echo json_encode(['ok' => false]); return; }
        $uid = (int)$user->sub;
        if ($id <= 0) { http_response_code(400); echo json_encode(['ok' => false]); return; }

        $this->db->execute("DELETE FROM member_todos WHERE id = ? AND user_id = ?", [$id, $uid]);
        echo json_encode(['ok' => true]);
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        $data = $raw ? json_decode($raw, true) : null;
        if (is_array($data)) return $data;
        return $_POST ?: [];
    }

    public function markLesson(int $lessonId): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $user = $this->currentUser();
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

        $courseId  = (int)$lesson->course_id;
        $videoIdStr = (string)$lessonId;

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
                $this->db->execute("DELETE FROM course_progress WHERE id = ?", [(int)$existing->id]);
            }
        }

        echo json_encode([
            'ok'           => true,
            'completed'    => $completed === 1,
            'progress_pct' => $this->calcProgress($courseId, $uid),
        ]);
    }

    private function logLogin(object $user): void
    {
        try {
            $ip = $_SERVER['HTTP_CF_CONNECTING_IP']
                ?? $_SERVER['HTTP_X_FORWARDED_FOR']
                ?? $_SERVER['REMOTE_ADDR']
                ?? null;
            if ($ip !== null) { $ip = substr(trim(explode(',', $ip)[0]), 0, 45); }
            $ua = isset($_SERVER['HTTP_USER_AGENT'])
                ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255)
                : null;

            $this->db->execute(
                "INSERT INTO member_login_log (user_id, email, ip_address, user_agent)
                 VALUES (?, ?, ?, ?)",
                [(int)$user->id, (string)$user->email, $ip, $ua]
            );
        } catch (\Throwable $e) {
        }
    }

    private function currentUser(): ?object
    {
        $token = $_COOKIE[self::COOKIE] ?? '';
        if ($token !== '') {
            $payload = $this->auth->validateAccessToken($token);
            if ($payload && !empty($payload->sub)) return $payload;
        }
        return $this->tryRefresh();
    }

    private function tryRefresh(): ?object
    {
        $rt = $_COOKIE[self::RCOOKIE] ?? '';
        if ($rt === '') return null;

        $rec = $this->auth->validateRefreshToken($rt);
        if (!$rec) { $this->clearRefreshCookie(); return null; }

        $user = $this->auth->getUserById((int)$rec->user_id);
        if (!$user) { $this->auth->revokeRefreshToken($rt); $this->clearRefreshCookie(); return null; }

        if ((int)$user->tenant_id !== $this->masterTenantId()) {
            $this->auth->revokeRefreshToken($rt); $this->clearRefreshCookie(); return null;
        }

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

    private function buildResetEmailHtml(string $userName, string $resetUrl): string
    {
        return "<!DOCTYPE html><html><head><meta charset='utf-8'></head>"
             . "<body style='margin:0;padding:0;background-color:#fafaf7;font-family:-apple-system,BlinkMacSystemFont,\"Segoe UI\",sans-serif;'>"
             . "<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background-color:#fafaf7;padding:32px 16px;'><tr><td align='center'>"
             . "<table role='presentation' width='560' cellspacing='0' cellpadding='0' style='background-color:#ffffff;border-radius:12px;overflow:hidden;'>"
             . "<tr><td style='background-color:#4f46e5;padding:20px 24px;'><span style='color:#ffffff;font-size:20px;font-weight:800;'>glulando</span></td></tr>"
             . "<tr><td style='padding:32px 24px;'>"
             . "<h1 style='margin:0 0 16px;font-size:22px;color:#15151a;'>Passwort zur\xC3\xBCcksetzen</h1>"
             . "<div style='font-size:15px;line-height:1.6;color:#475569;'><p>Hallo {$userName},</p>"
             . "<p>du hast eine Anfrage zum Zur\xC3\xBCcksetzen deines Passworts f\xC3\xBCr deinen Mitgliederbereich gestellt. Klicke auf den Button, um ein neues Passwort zu w\xC3\xA4hlen.</p></div>"
             . "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px auto;'><tr><td style='background-color:#4f46e5;border-radius:8px;padding:14px 28px;'>"
             . "<a href='{$resetUrl}' style='color:#ffffff;text-decoration:none;font-weight:700;font-size:16px;'>Neues Passwort w\xC3\xA4hlen</a></td></tr></table>"
             . "<div style='font-size:13px;line-height:1.5;color:#94a3b8;'><p>Dieser Link ist <strong>1 Stunde</strong> g\xC3\xBCltig. Falls du das nicht warst, kannst du diese E-Mail ignorieren.</p>"
             . "<p style='word-break:break-all;'>URL: {$resetUrl}</p></div></td></tr></table></td></tr></table></body></html>";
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
