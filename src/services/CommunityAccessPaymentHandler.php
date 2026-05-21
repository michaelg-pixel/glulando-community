<?php
/**
 * glulando.de — Community Access Payment Handler v1.5
 *
 * v1.5 21.05.2026: Plattform-Produkt-VORRANG. activateFromDs24() bricht jetzt
 *       SOFORT ab (return false), wenn die Produkt-ID gleichzeitig ein
 *       Plattform-/Plan-/Founders-/Addon-Produkt ist (platform_features oder
 *       platform_settings). Damit greift bei einer Produkt-ID-Kollision der
 *       korrekte Plattform-Pfad in BillingController statt versehentlich einen
 *       Cross-Tenant-Doppel-Account anzulegen. Siehe isPlatformProduct().
 * v1.4 21.05.2026: FIX — activateFromDs24() legte NIE einen
 *       user_community_memberships-Eintrag an -> gekaufte Community erschien
 *       nicht im Dashboard ("kein Zugang"). Jetzt via ensureCommunityMembership().
 *       + Cross-Community-Support: custom=cjoin_{uid} verknuepft den BESTEHENDEN
 *       (eingeloggten) Account statt einen Doppel-Account anzulegen.
 * v1.3 20.05.2026: Fix parseAccessUntil — Fallback +1 Tag statt +30 Tage,
 *       um nicht versehentlich zusätzliche bezahlte Zeit zu schenken,
 *       wenn DS24 next_payment_at fehlt oder in der Vergangenheit liegt.
 * v1.2 20.05.2026: + cancelFromDs24Subscription() — bei Monatsabo-Kündigung
 *       wird users.paid_access_until = next_payment_at gesetzt.
 * v1.1 16.05.2026: Fix INSERT — signup_source_id raus.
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

        // v1.5: Plattform-Produkt-VORRANG. Ist die Produkt-ID gleichzeitig ein
        // Plattform-/Plan-/Founders-/Addon-Produkt, darf hier KEIN Community-Join
        // (und schon gar kein Cross-Tenant-Doppel-Account) entstehen. Wir geben
        // false zurueck, sodass BillingController den korrekten Plattform-Pfad
        // (Founders/Platform-Feature/Addon/Plan) nimmt.
        if ($this->isPlatformProduct($productId)) {
            error_log("[CommunityAccess] Produkt {$productId} ist Plattform-/Plan-Produkt -> Community-Join uebersprungen (Plattform-Pfad hat Vorrang)");
            return false;
        }

        $row = $this->resolveWebapp($productId);
        if (!$row) return false;

        $firstName = trim((string)($data['address_first_name'] ?? ''));
        $lastName  = trim((string)($data['address_last_name']  ?? ''));
        $orderId   = (string)($data['order_id'] ?? '');

        $webappId  = (int)$row->id;
        $tenantId  = (int)$row->tenant_id;

        // v1.4: Cross-Community — eingeloggter Member kauft (custom=cjoin_{uid}).
        // Bestehenden Account verknuepfen statt Doppel-Account anlegen.
        // Versendet bewusst KEINE Zugangsdaten-Mail (User hat bereits ein Konto).
        $custom = (string)($data['custom'] ?? '');
        if (str_starts_with($custom, 'cjoin_')) {
            $cjoinUid = (int)substr($custom, 6);
            if ($cjoinUid > 0) {
                $ex = $this->db->queryOne("SELECT id, email, name, status FROM users WHERE id = ?", [$cjoinUid]);
                if ($ex) {
                    if (($ex->status ?? '') !== 'active') {
                        $this->db->execute("UPDATE users SET status = 'active' WHERE id = ?", [$ex->id]);
                    }
                    $this->ensureCommunityMembership((int)$ex->id, $webappId);
                    try { DigistoreTrackingService::confirmDelivery($orderId, $webappId); } catch (\Throwable $e) {}
                    error_log("[CommunityAccess] cjoin: bestehender User {$ex->id} -> Webapp {$webappId} (Order {$orderId}) — keine neue Zugangsdaten-Mail");
                    return true;
                }
            }
        }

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
            if (($user->status ?? '') !== 'active') {
                $this->db->execute(
                    "UPDATE users SET status = 'active', paid_access_until = NULL WHERE id = ?",
                    [$user->id]
                );
            } else {
                $this->db->execute("UPDATE users SET paid_access_until = NULL WHERE id = ?", [$user->id]);
            }
        }

        // v1.4: Membership-Eintrag sicherstellen — sonst erscheint die
        // gekaufte Community NICHT im Dashboard ("kein Zugang").
        $this->ensureCommunityMembership((int)$user->id, $webappId);

        $this->sendWelcomeMail($user, $row, $tempPassword, $isNew);

        error_log("[CommunityAccess] User {$user->id} -> Webapp {$webappId} (Order {$orderId})" . ($isNew ? ' [NEW]' : ' [REACTIVATED]'));
        return true;
    }

    public function cancelFromDs24Subscription(array $data): bool
    {
        $productId = trim((string)($data['product_id'] ?? ''));
        $email     = strtolower(trim((string)($data['email'] ?? '')));
        if ($productId === '' || $email === '') return false;
        if ($this->isPlatformProduct($productId)) return false; // v1.5

        $row = $this->resolveWebapp($productId);
        if (!$row) return false;

        $tenantId = (int)$row->tenant_id;
        $user = $this->db->queryOne(
            "SELECT id, email, name FROM users WHERE email = ? AND tenant_id = ?",
            [$email, $tenantId]
        );
        if (!$user) return true;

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
        if ($this->isPlatformProduct($productId)) return false; // v1.5

        $row = $this->resolveWebapp($productId);
        if (!$row) return false;

        $tenantId = (int)$row->tenant_id;
        $user = $this->db->queryOne(
            "SELECT id, email, name FROM users WHERE email = ? AND tenant_id = ?",
            [$email, $tenantId]
        );
        if (!$user) return true;

        $this->db->execute(
            "UPDATE users SET status = 'suspended', paid_access_until = NULL WHERE id = ?",
            [$user->id]
        );
        $this->sendRefundMail($user, $row);

        error_log("[CommunityAccess] REFUND User {$user->id} suspended (Webapp {$row->id})");
        return true;
    }

    /**
     * v1.5: Erkennt, ob eine Produkt-ID ein Plattform-/Plan-/Founders-/Addon-
     * Produkt ist (Single-Source-of-Truth: platform_features + platform_settings).
     * Diese duerfen NIE als Community-Join verarbeitet werden.
     */
    private function isPlatformProduct(string $productId): bool
    {
        if ($productId === '') return false;

        // 1. Platform-Feature-Produkte
        $feat = $this->db->queryOne(
            "SELECT 1 AS x FROM platform_features
             WHERE digistore_product_id = ? OR digistore_product_id_upgrade = ? LIMIT 1",
            [$productId, $productId]
        );
        if ($feat) return true;

        // 2. Plan-/Founders-/Addon-Produkte aus platform_settings
        $rows = $this->db->query(
            "SELECT `key`, `value` FROM platform_settings
             WHERE `key` = 'founders_deal_digistore_product_id'
                OR `key` LIKE 'digistore_product_%'
                OR `key` = 'lite_addon_community_slots_map'
                OR `key` = 'lite_addon_community_product_ids'"
        );
        foreach ($rows as $r) {
            $v = (string)($r->value ?? '');
            if ($v === '') continue;

            if ($r->key === 'lite_addon_community_slots_map') {
                $map = json_decode($v, true);
                if (is_array($map) && isset($map[$productId])) return true;
            } elseif ($r->key === 'lite_addon_community_product_ids') {
                $ids = array_filter(array_map('trim', explode(',', $v)));
                if (in_array($productId, $ids, true)) return true;
            } elseif ($v === $productId) {
                return true;
            }
        }

        return false;
    }

    /**
     * v1.4: Stellt sicher, dass ein user_community_memberships-Eintrag fuer
     * (user, webapp) existiert. Inkrementiert members_count beim Neuanlegen.
     */
    private function ensureCommunityMembership(int $userId, int $webappId): void
    {
        if ($userId <= 0 || $webappId <= 0) return;
        $ex = $this->db->queryOne(
            "SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        if ($ex) return;
        $this->db->insert(
            "INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())",
            [$userId, $webappId]
        );
        $this->db->execute("UPDATE webapps SET members_count = members_count + 1 WHERE id = ?", [$webappId]);
    }

    /**
     * v1.3: Fallback nur +1 Tag (Gnadenfrist).
     * Wenn DS24 next_payment_at sendet UND in der Zukunft liegt → das nehmen.
     * Sonst: knapper Default, damit kein versehentlicher Gratis-Monat entsteht.
     */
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
        error_log("[CommunityAccess] WARN parseAccessUntil: kein gueltiges next_payment_at — Fallback +1 Tag");
        return date('Y-m-d H:i:s', strtotime('+1 day'));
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
