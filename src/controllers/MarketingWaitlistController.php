<?php
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;
use Glulando\Services\MailjetContactService;

/**
 * MarketingWaitlistController v1.2
 * v1.2: + Mailjet Liste 10583907 (Founders/Pre-Launch) + Push-Subscribe Endpoint
 * v1.1: MailService statt MailjetService (bestehende Klasse)
 *
 * - POST /api/v1/marketing/waitlist        → Founders-Liste (LTD-Slot)
 * - POST /api/v1/marketing/launch-notify   → Launch-Benachrichtigung
 * - POST /api/v1/marketing/push-subscribe  → Anonyme Push-Subscription (Pre-Launch)
 * - GET  /api/v1/marketing/confirm?t=...   → Double-Opt-in Bestätigung
 */
class MarketingWaitlistController
{
    private const MAX_PER_IP_PER_HOUR = 5;
    private const MAILJET_LIST_FOUNDERS = 10583907;

    public function joinWaitlist(array $params = []): void { $this->handle('founders'); }
    public function notifyLaunch(array $params = []): void { $this->handle('launch'); }

    private function handle(string $type): void
    {
        $body  = json_decode(file_get_contents('php://input'), true) ?: [];
        $email = trim((string)($body['email'] ?? ''));
        $name  = trim((string)($body['name'] ?? ''));
        $utm   = trim((string)($body['utm_source'] ?? ''));
        $ip    = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
        $ua    = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 240);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Bitte gib eine gültige E-Mail-Adresse ein.', 400); return;
        }
        if (mb_strlen($email) > 255) { Response::error('E-Mail zu lang.', 400); return; }
        if ($name !== '' && mb_strlen($name) > 120) $name = mb_substr($name, 0, 120);

        $db = Database::getInstance();

        // Rate-Limit per IP
        if ($ip) {
            $count = $db->queryOne(
                "SELECT COUNT(*) AS c FROM email_opt_ins WHERE ip_address = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
                [$ip]
            );
            if ($count && (int)$count->c >= self::MAX_PER_IP_PER_HOUR) {
                Response::error('Zu viele Anfragen. Bitte versuche es später erneut.', 429); return;
            }
        }

        // Founders-Liste DB
        if ($type === 'founders') {
            try {
                $db->execute(
                    "INSERT IGNORE INTO founders_waitlist (email, name, source, utm_source, ip, user_agent) VALUES (?, ?, ?, ?, ?, ?)",
                    [$email, $name ?: null, 'founders_page', $utm ?: null, $ip ?: null, $ua ?: null]
                );
            } catch (\Throwable $e) { error_log('founders_waitlist insert: ' . $e->getMessage()); }
        }

        // Email-Opt-in Token
        $token   = bin2hex(random_bytes(20));
        $optType = $type === 'founders' ? 'founders_waitlist' : 'launch_notify';

        try {
            $existing = $db->queryOne(
                "SELECT id, token FROM email_opt_ins WHERE email = ? AND opt_in_type = ? LIMIT 1",
                [$email, $optType]
            );
            if (!$existing) {
                $db->execute(
                    "INSERT INTO email_opt_ins (email, opt_in_type, token, confirmed, ip_address) VALUES (?, ?, ?, 0, ?)",
                    [$email, $optType, $token, $ip ?: null]
                );
            } else {
                $token = $existing->token ?: $token;
            }
        } catch (\Throwable $e) {
            error_log('email_opt_ins insert: ' . $e->getMessage());
            Response::error('Eintrag fehlgeschlagen. Bitte versuche es erneut.', 500); return;
        }

        // Mailjet-Liste 10583907 (Pre-Launch / Founders)
        try {
            (new MailjetContactService())->addToList(
                $email,
                $name ?: '',
                '',
                self::MAILJET_LIST_FOUNDERS,
                'addnoforce'
            );
        } catch (\Throwable $e) { error_log('Mailjet addToList: ' . $e->getMessage()); }

        // Confirmation-Mail (best effort)
        $this->sendConfirmation($email, $name, $type, $token);

        // Slot-Position für Founders
        $position = null;
        if ($type === 'founders') {
            $row = $db->queryOne("SELECT COUNT(*) AS c FROM founders_waitlist");
            $position = $row ? (int)$row->c : null;
        }

        Response::success([
            'message'  => $type === 'founders'
                ? 'Du bist auf der Founders-Liste — bitte bestätige deine E-Mail.'
                : 'Wir benachrichtigen dich beim Launch — bitte bestätige deine E-Mail.',
            'position' => $position,
        ]);
    }

    /**
     * Anonyme Push-Subscription für Pre-Launch (keine User-ID nötig).
     * Wird auf glulando.de & /founders genutzt — verknüpft Push mit Email (optional).
     */
    public function pushSubscribe(array $params = []): void
    {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $email    = trim((string)($body['email'] ?? ''));
        $endpoint = trim((string)($body['endpoint'] ?? ''));
        $keys     = $body['keys'] ?? [];
        $p256dh   = trim((string)($keys['p256dh'] ?? ''));
        $auth     = trim((string)($keys['auth'] ?? ''));
        $ua       = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 240);

        if ($endpoint === '' || $p256dh === '' || $auth === '') {
            Response::error('Push-Subscription unvollständig.', 400); return;
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email = '';
        }

        $db = Database::getInstance();
        try {
            $db->execute(
                "INSERT INTO founders_push_subs (email, endpoint, p256dh, auth, user_agent) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE email = COALESCE(VALUES(email), email), p256dh = VALUES(p256dh), auth = VALUES(auth), user_agent = VALUES(user_agent)",
                [$email ?: null, $endpoint, $p256dh, $auth, $ua ?: null]
            );
            Response::success(['subscribed' => true]);
        } catch (\Throwable $e) {
            error_log('founders_push_subs: ' . $e->getMessage());
            Response::error('Push-Subscription fehlgeschlagen.', 500);
        }
    }

    private function sendConfirmation(string $email, string $name, string $type, string $token): void
    {
        try {
            $confirmUrl = 'https://glulando.de/api/v1/marketing/confirm?t=' . urlencode($token);
            $subject = $type === 'founders'
                ? 'Willkommen auf der Glulando Founders-Liste'
                : 'Glulando — Launch-Benachrichtigung bestätigen';

            $intro = $type === 'founders'
                ? 'Du bist auf der Founders-Warteliste! Sichere dir am Launch-Tag (11. Juni 2026, 10:00 Uhr) den exklusiven Lifetime-Deal — limitiert auf 100 Slots. Bis dahin: Behind-the-Scenes-Updates und Coach-Insights.'
                : 'Wir benachrichtigen dich, sobald Glulando am 11. Juni 2026 live geht.';

            $hi = $name !== '' ? 'Hi ' . htmlspecialchars($name) . ',' : 'Hi,';
            $html = '<p style="font-size:15px;line-height:1.6;color:#475569;margin:0 0 16px">' . $hi . '</p>'
                  . '<p style="font-size:15px;line-height:1.6;color:#475569;margin:0 0 20px">' . htmlspecialchars($intro) . '</p>'
                  . '<p style="font-size:15px;line-height:1.6;color:#475569;margin:0 0 20px">Bitte bestätige deine E-Mail mit einem Klick:</p>'
                  . '<table role="presentation" cellspacing="0" cellpadding="0" style="margin:24px 0;"><tr><td style="background:#e8c97a;border-radius:8px;padding:14px 28px"><a href="' . $confirmUrl . '" style="color:#0f0f0f;text-decoration:none;font-weight:700;font-size:15px">E-Mail bestätigen →</a></td></tr></table>'
                  . '<p style="color:#94a3b8;font-size:12px;line-height:1.5;margin-top:24px">Falls du das nicht angefordert hast, ignoriere diese E-Mail einfach. Der Link ist 30 Tage gültig.</p>';

            (new MailService())->send($email, $name ?: $email, $subject, $html);
        } catch (\Throwable $e) {
            error_log('Marketing waitlist mail: ' . $e->getMessage());
        }
    }

    public function confirm(array $params = []): void
    {
        $token = trim((string)($_GET['t'] ?? ''));
        if ($token === '' || !preg_match('/^[a-f0-9]{20,80}$/', $token)) {
            $this->renderConfirmPage(false, 'Ungültiger Bestätigungslink.'); return;
        }
        $db = Database::getInstance();
        try {
            $row = $db->queryOne("SELECT id, opt_in_type FROM email_opt_ins WHERE token = ? LIMIT 1", [$token]);
            if (!$row) { $this->renderConfirmPage(false, 'Bestätigungslink nicht gefunden oder bereits genutzt.'); return; }
            $db->execute("UPDATE email_opt_ins SET confirmed = 1, confirmed_at = NOW() WHERE id = ?", [$row->id]);
            $this->renderConfirmPage(true, 'Deine E-Mail ist bestätigt. Wir melden uns am Launch-Tag — und vorher mit Behind-the-Scenes-Updates.');
        } catch (\Throwable $e) {
            error_log('confirm: ' . $e->getMessage());
            $this->renderConfirmPage(false, 'Bestätigung fehlgeschlagen.');
        }
    }

    private function renderConfirmPage(bool $ok, string $msg): void
    {
        header('Content-Type: text/html; charset=utf-8');
        $color  = $ok ? '#1a8c63' : '#c87a1a';
        $emoji  = $ok ? '✓' : '!';
        $title  = $ok ? 'Bestätigt!' : 'Hmm…';
        echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Bestätigung — Glulando</title><style>body{font-family:system-ui,-apple-system,sans-serif;background:#fafaf7;color:#0f0f0f;display:grid;place-items:center;min-height:100vh;margin:0;padding:24px}.box{max-width:480px;background:#fff;border:1px solid #ececea;border-radius:14px;padding:36px 28px;text-align:center;box-shadow:0 12px 40px -12px rgba(0,0,0,.08)}.ico{width:64px;height:64px;border-radius:50%;background:' . $color . ';color:#fff;display:grid;place-items:center;font-size:32px;font-weight:900;margin:0 auto 18px}h1{font-size:22px;margin:0 0 12px}p{color:#666;line-height:1.6;margin:0 0 24px}a{display:inline-block;background:#e8c97a;color:#0f0f0f;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:700}</style></head><body><div class="box"><div class="ico">' . $emoji . '</div><h1>' . $title . '</h1><p>' . htmlspecialchars($msg) . '</p><a href="/">Zur Startseite</a></div></body></html>';
    }
}
