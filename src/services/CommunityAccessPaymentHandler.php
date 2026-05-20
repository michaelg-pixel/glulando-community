<?php
/**
 * glulando.de — Community Access Payment Handler v1.2
 *
 * v1.2 20.05.2026: + cancelFromDs24Subscription() — bei Monatsabo-Kündigung
 *       (DS24 Event subscription_cancelled) wird NICHT sofort gesperrt,
 *       sondern users.paid_access_until = next_payment_at gesetzt.
 *       Der tägliche Cron sperrt erst nach Ablauf der bezahlten Periode.
 *       activateFromDs24 räumt paid_access_until bei Reaktivierung (Re-Pay).
 * v1.1 16.05.2026: Fix INSERT — signup_source_id aus INSERT-Liste entfernt.
 *
 * Pay-First-Community-Aktivierung/Kündigung aus DS24-IPN.
 * Lookup: webapp_access_settings.member_digistore_product_id (member_paid_enabled=1)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CommunityAccessPaymentHandler
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function activateFromDs24(array $data): bool
    {
        $productId = trim((string)($data['product_id'] ?? ''));
        $email     = strtolower(trim((string)($data['email'] ?? '')));
        if ($productId === '' || $email === '') return false;

        $row = $this->resolveWebapp($productId);
        if (!$row) return false;

        $firstName = trim((string)($data['address_first_name'] ?? ''));
        $lastName  = trim((string)($data['address_last_name']  ?? ''));
        $orderId   = (string)($data['order_id'] ?? '');

        $webappId  = (int)$row->id;
        $tenantId  = (int)$row->tenant_id;

        $user = $this->db->queryOne(
            "SELECT id, email, name, status FROM users WHERE email = ? AND tenant_id = ?",
            [$email, $tenantId]
        );

        $tempPassword = null;
        $isNew = false;

        if (!$user) {
            $isNew = true;
            $tempPassword = $this->generatePassword();
            $fullName = trim("{$firstName} {$lastName}") ?: 'Neues Mitglied';

            $userId = $this->db->insert(
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, email_verified_at, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'member', 'member', 'active', 'digistore24', NOW(), NOW())",
                [$tenantId, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName]
            );
            $user = (object)['id' => $userId, 'email' => $email, 'name' => $fullName];

            try { DigistoreTrackingService::confirmDelivery($orderId, $webappId); }
            catch (\Throwable $e) { error_log("[CommunityAccess] Delivery-Confirm Fehler: " . $e->getMessage()); }
        } else {
            // v1.2: Reaktivierung räumt paid_access_until + setzt status=active
            if (($user->status ?? '') !== 'active') {
                $this->db->execute(
                    "UPDATE users SET status = 'active', paid_access_until = NULL WHERE id = ?",
                    [$user->id]
                );
            } else {
                // User noch aktiv (z.B. Re-Pay vor Ablauf der gekündigten Periode) — Frist löschen
                $this->db->execute("UPDATE users SET paid_access_until = NULL WHERE id = ?", [$user->id]);
            }
        }

        $this->sendWelcomeMail($user, $row, $tempPassword, $isNew);

        error_log("[CommunityAccess] User {$user->id} -> Webapp {$webappId} (Order {$orderId})" . ($isNew ? ' [NEW]' : ' [REACTIVATED]'));
        return true;
    }

    /**
     * v1.2: Monatsabo-Kündigung — Zugang läuft bis Periodenende.
     * Setzt users.paid_access_until auf das nächste geplante Abbuchungsdatum.
     * Der tägliche Cron (UserAccessExpiryRunner) sperrt erst nach Ablauf.
     */
    public function cancelFromDs24Subscription(array $data): bool
    {
        $productId = trim((string)($data['product_id'] ?? ''));
        $email     = strtolower(trim((string)($data['email'] ?? '')));
        if ($productId === '' || $email === '') return false;

        $row = $this->resolveWebapp($productId);
        if (!$row) return false;

        $tenantId = (int)$row->tenant_id;
        $user = $this->db->queryOne(
            "SELECT id, email, name FROM users WHERE email = ? AND tenant_id = ?",
            [$email, $tenantId]
        );
        if (!$user) return true;

        // DS24 liefert üblicherweise next_payment_at (Y-m-d) oder pay_date_next.
        // Fallback: +30 Tage ab jetzt.
        $accessUntil = $this->parseAccessUntil($data);

        $this->db->execute(
            "UPDATE users SET paid_access_until = ? WHERE id = ?",
            [$accessUntil, $user->id]
        );

        $this->sendCancellationMail($user, $row, $accessUntil);

        error_log("[CommunityAccess] SUB CANCEL User {$user->id} → Zugang bis {$accessUntil} (Webapp {$row->id})");
        return true;
    }

    public function cancelFromDs24Refund(array $data): bool
    {
        $productId = trim((string)($data['product_id'] ?? ''));
        $email     = strtolower(trim((string)($data['email'] ?? '')));
        if ($productId === '' || $email === '') return false;

        $row = $this->resolveWebapp($productId);
        if (!$row) return false;

        $tenantId = (int)$row->tenant_id;
        $user = $this->db->queryOne(
            "SELECT id, email, name FROM users WHERE email = ? AND tenant_id = ?",
            [$email, $tenantId]
        );
        if (!$user) return true;

        // Refund = sofortige Sperre (kein Zugang bis Periodenende)
        $this->db->execute(
            "UPDATE users SET status = 'suspended', paid_access_until = NULL WHERE id = ?",
            [$user->id]
        );
        $this->sendRefundMail($user, $row);

        error_log("[CommunityAccess] REFUND User {$user->id} suspended (Webapp {$row->id})");
        return true;
    }

    private function parseAccessUntil(array $data): string
    {
        $candidates = ['next_payment_at', 'pay_date_next', 'next_renewal_at', 'rebill_date'];
        foreach ($candidates as $key) {
            $val = trim((string)($data[$key] ?? ''));
            if ($val === '') continue;
            $ts = strtotime($val);
            if ($ts && $ts > time()) {
                return date('Y-m-d H:i:s', $ts);
            }
        }
        return date('Y-m-d H:i:s', strtotime('+30 days'));
    }

    private function resolveWebapp(string $productId): ?object
    {
        return $this->db->queryOne(
            "SELECT w.id, w.tenant_id, w.subdomain, w.name
             FROM webapp_access_settings was
             JOIN webapps w ON w.id = was.webapp_id
             WHERE was.member_paid_enabled = 1
               AND was.member_digistore_product_id = ?
             LIMIT 1",
            [$productId]
        );
    }

    private function sendWelcomeMail(object $user, object $webapp, ?string $tempPassword, bool $isNew): void
    {
        $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
        $name = $webapp->name ?: 'Community';
        $userName = (string)($user->name ?? '');
        $subject = $isNew ? "Willkommen bei {$name}!" : "Dein Zugang zu {$name} wurde reaktiviert";
        $bodyTxt = $isNew && $tempPassword
            ? "Hallo {$userName},\n\nwillkommen in der Community \"{$name}\"!\n\nDein Zugang ist ab sofort aktiv.\n\nLogin: https://{$host}/login\nE-Mail: {$user->email}\nPasswort: {$tempPassword}\n\nBitte aendere dein Passwort nach dem ersten Login.\n\n{$name}"
            : "Hallo {$userName},\n\ndein Zugang zur Community \"{$name}\" wurde reaktiviert.\n\nLogin: https://{$host}/login\n\n{$name}";
        $bodyHtml = nl2br(htmlspecialchars($bodyTxt, ENT_QUOTES, 'UTF-8'));
        try {
            (new MailService())->send((string)$user->email, $userName, $subject, $bodyHtml, $bodyTxt);
        } catch (\Throwable $e) {
            error_log("[CommunityAccess] Welcome-Mail Fehler: " . $e->getMessage());
        }
    }

    private function sendCancellationMail(object $user, object $webapp, string $accessUntil): void
    {
        $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
        $name = $webapp->name ?: 'Community';
        $userName = (string)($user->name ?? '');
        $untilFmt = date('d.m.Y', strtotime($accessUntil));
        $subject = "K\u{00fc}ndigung best\u{00e4}tigt — Zugang zu {$name} bis {$untilFmt}";
        $bodyTxt = "Hallo {$userName},\n\n"
            . "wir haben deine K\u{00fc}ndigung erhalten.\n\n"
            . "Dein Zugang zu \"{$name}\" bleibt noch bis zum {$untilFmt} aktiv. "
            . "Danach wird er automatisch deaktiviert. Es erfolgt keine weitere Abbuchung.\n\n"
            . "Login: https://{$host}/login\n\n"
            . "Falls du es dir anders \u{00fc}berlegst, kannst du jederzeit erneut beitreten.\n\n"
            . "{$name}";
        $bodyHtml = nl2br(htmlspecialchars($bodyTxt, ENT_QUOTES, 'UTF-8'));
        try {
            (new MailService())->send((string)$user->email, $userName, $subject, $bodyHtml, $bodyTxt);
        } catch (\Throwable $e) {
            error_log("[CommunityAccess] Cancel-Mail Fehler: " . $e->getMessage());
        }
    }

    private function sendRefundMail(object $user, object $webapp): void
    {
        $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
        $name = $webapp->name ?: 'Community';
        $userName = (string)($user->name ?? '');
        $subject = "Dein Zugang zu {$name} wurde beendet";
        $bodyTxt = "Hallo {$userName},\n\n"
              . "wir haben deine R\u{00fc}ckerstattungs-Anfrage zu deiner Mitgliedschaft \"{$name}\" verarbeitet.\n\n"
              . "Dein Zugang wurde deaktiviert. Schade, dass es nicht gepasst hat.\n\n"
              . "Falls du dich sp\u{00e4}ter anders entscheidest, kannst du jederzeit erneut beitreten:\n"
              . "https://{$host}/join\n\n"
              . "Dein Konto bleibt erhalten — bei einem erneuten Kauf wird der Zugang automatisch reaktiviert.\n\n"
              . "Viele Gr\u{00fc}sse,\n{$name}";
        $bodyHtml = nl2br(htmlspecialchars($bodyTxt, ENT_QUOTES, 'UTF-8'));
        try {
            (new MailService())->send((string)$user->email, $userName, $subject, $bodyHtml, $bodyTxt);
        } catch (\Throwable $e) {
            error_log("[CommunityAccess] Refund-Mail Fehler: " . $e->getMessage());
        }
    }

    private function generatePassword(): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $pw = '';
        for ($i = 0; $i < 10; $i++) $pw .= $chars[random_int(0, strlen($chars) - 1)];
        return $pw;
    }
}
