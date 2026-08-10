<?php
/**
 * glulando.de — MemberMagicLoginController v1.0 (10.08.2026)
 *
 * Magic-Link-Login fuer den tenant-losen Mitgliederbereich (/mitglied).
 *
 * Hintergrund: Nach einem DS24-Kurskauf verschickte CoursePaymentService ein
 * temporaeres Klartext-Passwort. Der Kaeufer musste es abtippen — schlechte UX,
 * schlechter Datenschutz, haeufigster Support-Fall. Der Kauf erzeugt ohnehin
 * bereits ein course_access_token (7 Tage), das bisher nur im Community-Flow
 * genutzt wurde. Dieser Controller loest dasselbe Token fuer /mitglied ein:
 *   GET /kurs/zugang?token=...  -> Cookies setzen -> /mitglied/kurs/{slug}
 *
 * Bewusst KEIN used_at-Setzen: Der Link soll die vollen 7 Tage funktionieren
 * (Kaeufer oeffnen die Kauf-Mail mehrfach). Danach fuehrt /mitglied ueber
 * "Passwort vergessen" weiter. Identisches Verhalten wie CourseThankYouController
 * v2.8, der verbrauchte Tokens ebenfalls noch aufloest.
 *
 * Cookies exakt wie PlatformMemberAreaController (gl_member / gl_member_refresh),
 * sonst greift der dortige currentUser()-Check nicht.
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;

class MemberMagicLoginController
{
    private const COOKIE      = 'gl_member';
    private const RCOOKIE     = 'gl_member_refresh';
    private const REFRESH_TTL = 604800; // 7 Tage — identisch zum Mitgliederbereich

    private Database $db;
    private Auth $auth;

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->auth = new Auth();
    }

    /** GET /kurs/zugang?token=... */
    public function login(array $params = []): void
    {
        $token = trim((string)($_GET['token'] ?? ''));
        if ($token === '' || !preg_match('/^[a-f0-9]{32,128}$/i', $token)) {
            $this->redirect('/mitglied?magic=invalid');
            return;
        }

        $row = $this->db->queryOne(
            "SELECT t.user_id, t.course_id, t.expires_at, c.slug, c.audience
               FROM course_access_tokens t
               LEFT JOIN courses c ON c.id = t.course_id
              WHERE t.token = ? LIMIT 1",
            [$token]
        );
        if (!$row) {
            $this->redirect('/mitglied?magic=invalid');
            return;
        }
        if (strtotime((string)$row->expires_at) < time()) {
            $this->redirect('/mitglied?magic=expired');
            return;
        }

        $user = $this->db->queryOne("SELECT * FROM users WHERE id = ? LIMIT 1", [(int)$row->user_id]);
        if (!$user || (string)($user->status ?? '') !== 'active') {
            $this->redirect('/mitglied?magic=invalid');
            return;
        }

        // Ein bezahlter Kauf belegt die echte E-Mail -> Verify nachziehen,
        // sonst sperrt der spaetere Passwort-Login den Kaeufer aus.
        try {
            $this->db->execute(
                "UPDATE users SET last_login_at = NOW(),
                        email_verified_at = COALESCE(email_verified_at, NOW())
                  WHERE id = ?",
                [(int)$user->id]
            );
        } catch (\Throwable $e) {
            error_log('[MemberMagic] last_login/verify: ' . $e->getMessage());
        }

        try {
            $access  = $this->auth->createAccessToken($user);
            $refresh = $this->auth->createRefreshTokenWithTtl((int)$user->id, self::REFRESH_TTL);
        } catch (\Throwable $e) {
            error_log('[MemberMagic] Token-Erzeugung fehlgeschlagen u#' . $user->id . ': ' . $e->getMessage());
            $this->redirect('/mitglied?magic=error');
            return;
        }

        $this->setCookie(self::COOKIE, $access, 3600);
        $this->setCookie(self::RCOOKIE, $refresh, self::REFRESH_TTL);
        $this->logLogin($user);

        $slug     = trim((string)($row->slug ?? ''));
        $isMember = (string)($row->audience ?? '') === 'mitglied';
        $target   = ($slug !== '' && $isMember)
            ? '/mitglied/kurs/' . rawurlencode($slug)
            : '/mitglied/kurse';

        error_log("[MemberMagic] Login u#{$user->id} -> {$target}");
        $this->redirect($target);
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
            // Login-Protokoll ist Beiwerk — darf den Zugang nie blockieren.
        }
    }

    private function setCookie(string $name, string $value, int $ttl): void
    {
        setcookie($name, $value, [
            'expires'  => time() + $ttl,
            'path'     => '/',
            'domain'   => '.glulando.de',
            'secure'   => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function redirect(string $to): void
    {
        header('Location: https://glulando.de' . $to, true, 302);
        exit;
    }
}
