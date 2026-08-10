<?php
/**
 * glulando.de — MemberAccessController v1.0 (10.08.2026)
 *
 * Login, Logout, Passwort-Reset und Consent-Gate des Mitgliederbereichs.
 * Ausgelagert aus PlatformMemberAreaController v1.15 (~900 Zeilen).
 * Logik unveraendert uebernommen; Sitzung/Cookies/Consent laufen jetzt ueber
 * Glulando\Helpers\MemberAreaSession.
 *
 * NEU: doConsent() leitet nach dem Zustimmen zurueck auf die urspruenglich
 * angeforderte Seite (z.B. den gerade gekauften Kurs) statt pauschal auf
 * /mitglied/kurse. Ziel kommt aus MemberAreaSession::takeNext() — nur Pfade
 * unter /mitglied/, damit kein Open Redirect entsteht.
 *
 * Aufruf weiterhin ueber PlatformMemberAreaController (Weiterleitungen),
 * damit public/index.php unveraendert bleibt.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Helpers\MemberAreaSession as S;
use Glulando\Services\MailService;

class MemberAccessController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── Login ─────────────────────────────────────────────────────

    public function loginPage(): void
    {
        if (S::currentUser()) { S::redirect('/mitglied/kurse'); return; }
        S::view('mitglied-login', ['error' => '']);
    }

    public function doLogin(): void
    {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $pass  = (string)($_POST['password'] ?? '');

        if ($email === '' || $pass === '') {
            S::view('mitglied-login', ['error' => 'Bitte E-Mail und Passwort eingeben.']);
            return;
        }

        $user = $this->db->queryOne(
            "SELECT * FROM users WHERE email = ? AND tenant_id = ? LIMIT 1",
            [$email, S::masterTenantId()]
        );

        if (!$user || empty($user->password) || !S::auth()->verifyPassword($pass, $user->password)) {
            S::view('mitglied-login', ['error' => 'Ung&uuml;ltige Anmeldedaten.']);
            return;
        }
        if ($user->email_verified_at === null) {
            S::view('mitglied-login', ['error' => 'Bitte best&auml;tige zuerst deine E-Mail-Adresse.']);
            return;
        }

        $this->db->execute("UPDATE users SET last_login_at = NOW() WHERE id = ?", [$user->id]);
        S::login($user);

        if (!S::hasConsent((int)$user->id)) { S::redirect('/mitglied/consent'); return; }
        S::redirect('/mitglied/kurse');
    }

    public function logout(): void
    {
        S::logout();
        S::redirect('/mitglied');
    }

    // ── Passwort vergessen / Reset ────────────────────────────────

    public function forgotPage(): void
    {
        S::view('mitglied-passwort-vergessen', ['error' => '', 'sent' => false]);
    }

    public function doForgot(): void
    {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            S::view('mitglied-passwort-vergessen', ['error' => 'Bitte gib eine g&uuml;ltige E-Mail-Adresse ein.', 'sent' => false]);
            return;
        }

        $neutral = 'Falls ein Konto mit dieser E-Mail existiert, haben wir dir einen Link zum Zur&uuml;cksetzen geschickt. Bitte pr&uuml;fe dein Postfach (auch Spam).';
        $tenantId = S::masterTenantId();

        $user = $this->db->queryOne(
            "SELECT id, email, name, first_name FROM users WHERE email = ? AND tenant_id = ? LIMIT 1",
            [$email, $tenantId]
        );
        if (!$user) {
            S::view('mitglied-passwort-vergessen', ['error' => '', 'sent' => true, 'sentMsg' => $neutral]);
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
            S::view('mitglied-passwort-vergessen', [
                'error' => 'Zu viele Anfragen. Bitte versuche es sp&auml;ter erneut.',
                'sent'  => false,
            ]);
            return;
        }

        $token     = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + (int)$rc['ttl']);

        $this->db->execute("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL", [(int)$user->id]);
        $this->db->insert(
            "INSERT INTO password_resets (user_id, tenant_id, token, expires_at) VALUES (?, ?, ?, ?)",
            [(int)$user->id, $tenantId, hash('sha256', $token), $expiresAt]
        );

        $resetUrl = 'https://glulando.de/mitglied/reset?token=' . $token . '&email=' . urlencode($email);
        $name = $user->first_name ?: ($user->name ?: 'Nutzer');

        try {
            $mail = new MailService();
            $sent = $mail->sendPasswordReset($email, $name, $resetUrl, S::MASTER_WEBAPP_ID);
            if (!$sent && $mail->isConfigured()) {
                $mail->send($email, $name, "Passwort zur\xC3\xBCcksetzen \xE2\x80\x94 glulando", $this->resetEmailHtml($name, $resetUrl));
            }
        } catch (\Throwable $e) {
            error_log('[MemberAccess doForgot] Mail failed: ' . $e->getMessage());
        }

        S::view('mitglied-passwort-vergessen', ['error' => '', 'sent' => true, 'sentMsg' => $neutral]);
    }

    public function resetPage(): void
    {
        $token = (string)($_GET['token'] ?? '');
        $email = strtolower(trim((string)($_GET['email'] ?? '')));

        if ($token === '' || $email === '') {
            S::view('mitglied-reset', ['error' => 'Ung&uuml;ltiger Link. Bitte fordere einen neuen an.', 'token' => '', 'email' => '', 'done' => false]);
            return;
        }
        S::view('mitglied-reset', ['error' => '', 'token' => $token, 'email' => $email, 'done' => false]);
    }

    public function doReset(): void
    {
        $token   = (string)($_POST['token'] ?? '');
        $email   = strtolower(trim((string)($_POST['email'] ?? '')));
        $pass    = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirmation'] ?? '');

        $render = function (string $err) use ($token, $email) {
            S::view('mitglied-reset', ['error' => $err, 'token' => $token, 'email' => $email, 'done' => false]);
        };

        if ($token === '' || $email === '') { $render('Ung&uuml;ltiger Link. Bitte fordere einen neuen an.'); return; }
        if (strlen($pass) < 8) { $render('Passwort muss mindestens 8 Zeichen lang sein.'); return; }
        if ($pass !== $confirm) { $render('Die Passw&ouml;rter stimmen nicht &uuml;berein.'); return; }

        $record = $this->db->queryOne(
            "SELECT pr.id, pr.user_id
             FROM password_resets pr
             JOIN users u ON u.id = pr.user_id
             WHERE pr.token = ? AND u.email = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()
             LIMIT 1",
            [hash('sha256', $token), $email]
        );
        if (!$record) { $render('Der Link ist ung&uuml;ltig oder abgelaufen. Bitte fordere einen neuen an.'); return; }

        $this->db->execute("UPDATE users SET password = ? WHERE id = ?", [S::auth()->hashPassword($pass), (int)$record->user_id]);
        $this->db->execute("UPDATE password_resets SET used_at = NOW() WHERE id = ?", [(int)$record->id]);
        try { S::auth()->revokeAllUserTokens((int)$record->user_id); }
        catch (\Throwable $e) { error_log('[MemberAccess doReset] revoke failed: ' . $e->getMessage()); }

        S::view('mitglied-reset', ['error' => '', 'token' => '', 'email' => '', 'done' => true]);
    }

    // ── Consent-Gate ──────────────────────────────────────────────

    public function consentPage(): void
    {
        $user = S::currentUser();
        if (!$user) { S::redirect('/mitglied'); return; }
        if (S::hasConsent((int)$user->sub)) { S::redirect($this->afterConsentTarget()); return; }

        S::view('mitglied-consent', ['error' => '', 'name' => $this->displayName((int)$user->sub)]);
    }

    public function doConsent(): void
    {
        $user = S::currentUser();
        if (!$user) { S::redirect('/mitglied'); return; }
        $uid = (int)$user->sub;

        if (S::hasConsent($uid)) { S::redirect($this->afterConsentTarget()); return; }

        if (empty($_POST['agb']) || empty($_POST['datenschutz']) || empty($_POST['ai'])) {
            S::view('mitglied-consent', [
                'error' => 'Bitte best&auml;tige alle drei Punkte, um fortzufahren.',
                'name'  => $this->displayName($uid),
            ]);
            return;
        }

        $tenantId = S::masterTenantId();
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP']
            ?? $_SERVER['HTTP_X_FORWARDED_FOR']
            ?? $_SERVER['REMOTE_ADDR']
            ?? null;
        if ($ip !== null) { $ip = substr(trim(explode(',', $ip)[0]), 0, 45); }
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 500) : null;

        foreach (S::CONSENTS as [$type, $version]) {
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
                error_log("[MemberAccess doConsent] consent_log ({$type}): " . $e->getMessage());
            }
        }

        try {
            $this->db->execute("UPDATE users SET tos_accepted_at = NOW() WHERE id = ? AND tos_accepted_at IS NULL", [$uid]);
        } catch (\Throwable $e) {
            error_log('[MemberAccess doConsent] tos_accepted_at: ' . $e->getMessage());
        }

        S::redirect($this->afterConsentTarget());
    }

    /** Gemerktes Ziel (gekaufter Kurs) oder Kursliste. */
    private function afterConsentTarget(): string
    {
        $next = S::takeNext();
        return $next !== '' ? $next : '/mitglied/kurse';
    }

    private function displayName(int $uid): string
    {
        $row = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ? LIMIT 1", [$uid]);
        return $row ? trim((string)($row->first_name ?: $row->name ?: '')) : '';
    }

    private function resetEmailHtml(string $userName, string $resetUrl): string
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
}
