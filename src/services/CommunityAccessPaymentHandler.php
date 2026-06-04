<?php
/**
 * glulando.de — Community Access Payment Handler v1.6
 *
 * v1.6 04.06.2026: 3 FIXES fuer den Pay-First-Community-Beitritt (das ist der
 *       Flow, der ueber BillingController::digistore24Webhook Schritt 0 laeuft —
 *       NICHT MemberDigistoreController).
 *       - FIX Name leer im Admin (#125 'Neues Mitglied'): extractBuyerName()
 *         liest Vor-/Nachname jetzt robust aus ALLEN gaengigen DS24-Feldnamen
 *         (address_*, buyer_*, customer_*, first_name/last_name, vorname/...),
 *         inkl. Aufsplittung eines vollen Namens. Vorher nur address_first_name.
 *       - FIX order_id fehlte (signup_source_id NULL): wird bei Neu-Anlage
 *         als signup_source_id gespeichert.
 *       - FIX Checkboxen nicht dokumentiert: logJoinConsents() schreibt die 4
 *         /join-Pflicht-Einwilligungen (tos, datenschutz, ai_disclosure,
 *         withdrawal_waiver) ins consent_log (IP + UA + Zeitstempel) — fuer
 *         Neu-/Bestands-Account UND cjoin-Pfad. Idempotent, fehlertolerant.
 * v1.5 21.05.2026: Plattform-Produkt-VORRANG. activateFromDs24() bricht jetzt
 *       SOFORT ab (return false), wenn die Produkt-ID gleichzeitig ein
 *       Plattform-/Plan-/Founders-/Addon-Produkt ist (platform_features oder
 *       platform_settings). Siehe isPlatformProduct().
 * v1.4 21.05.2026: FIX — activateFromDs24() legte NIE einen
 *       user_community_memberships-Eintrag an -> gekaufte Community erschien
 *       nicht im Dashboard ("kein Zugang"). Jetzt via ensureCommunityMembership().
 *       + Cross-Community-Support: custom=cjoin_{uid}.
 * v1.3 20.05.2026: Fix parseAccessUntil — Fallback +1 Tag statt +30 Tage.
 * v1.2 20.05.2026: + cancelFromDs24Subscription().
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

        // v1.5: Plattform-Produkt-VORRANG.
        if ($this->isPlatformProduct($productId)) {
            error_log("[CommunityAccess] Produkt {$productId} ist Plattform-/Plan-Produkt -> Community-Join uebersprungen (Plattform-Pfad hat Vorrang)");
            return false;
        }

        $row = $this->resolveWebapp($productId);
        if (!$row) return false;

        // v1.6: Namen robust aus allen moeglichen DS24-Feldern lesen.
        [$firstName, $lastName] = $this->extractBuyerName($data);
        $orderId   = (string)($data['order_id'] ?? '');

        $webappId  = (int)$row->id;
        $tenantId  = (int)$row->tenant_id;

        // v1.4: Cross-Community — eingeloggter Member kauft (custom=cjoin_{uid}).
        $custom = (string)($data['custom'] ?? '');
        if (str_starts_with($custom, 'cjoin_')) {
            $cjoinUid = (int)substr($custom, 6);
            if ($cjoinUid > 0) {
                $ex = $this->db->queryOne("SELECT id, email, name, status, first_name, last_name FROM users WHERE id = ?", [$cjoinUid]);
                if ($ex) {
                    if (($ex->status ?? '') !== 'active') {
                        $this->db->execute("UPDATE users SET status = 'active' WHERE id = ?", [$ex->id]);
                    }
                    // v1.6: Namen nachfuellen, falls beim Account bislang leer.
                    if (($firstName !== '' || $lastName !== '') && empty($ex->first_name) && empty($ex->last_name)) {
                        $fullName = trim("{$firstName} {$lastName}");
                        $this->db->execute(
                            "UPDATE users SET first_name = ?, last_name = ?, name = COALESCE(NULLIF(name, ''), ?) WHERE id = ?",
                            [$firstName, $lastName, $fullName ?: null, $ex->id]
                        );
                    }
                    $this->ensureCommunityMembership((int)$ex->id, $webappId);
                    $this->logJoinConsents((int)$ex->id, $tenantId); // v1.6
                    try { DigistoreTrackingService::confirmDelivery($orderId, $webappId); } catch (\Throwable $e) {}
                    error_log("[CommunityAccess] cjoin: bestehender User {$ex->id} -> Webapp {$webappId} (Order {$orderId}) — keine neue Zugangsdaten-Mail");
                    return true;
                }
            }
        }

        $user = $this->db->queryOne(
            "SELECT id, email, name, status, first_name, last_name FROM users WHERE email = ? AND tenant_id = ?",
            [$email, $tenantId]
        );

        $tempPassword = null;
        $isNew = false;

        if (!$user) {
            $isNew = true;
            $tempPassword = $this->generatePassword();
            $fullName = trim("{$firstName} {$lastName}") ?: 'Neues Mitglied';

            // v1.6: order_id als signup_source_id mitschreiben (war vorher NULL).
            $userId = $this->db->insert(
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, signup_source_id, email_verified_at, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'member', 'member', 'active', 'digistore24', ?, NOW(), NOW())",
                [$tenantId, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName, ($orderId !== '' ? $orderId : null)]
            );
            $user = (object)['id' => $userId, 'email' => $email, 'name' => $fullName];

            try { DigistoreTrackingService::confirmDelivery($orderId, $webappId); }
            catch (\Throwable $e) { error_log("[CommunityAccess] Delivery-Confirm Fehler: " . $e->getMessage()); }
        } else {
            // v1.6: Namen nachfuellen falls leer (Alt-Account ohne Namensfelder).
            if (($firstName !== '' || $lastName !== '') && empty($user->first_name) && empty($user->last_name)) {
                $fullName = trim("{$firstName} {$lastName}");
                $this->db->execute(
                    "UPDATE users SET first_name = ?, last_name = ?, name = COALESCE(NULLIF(name, ''), ?) WHERE id = ?",
                    [$firstName, $lastName, $fullName ?: null, $user->id]
                );
            }
            if (($user->status ?? '') !== 'active') {
                $this->db->execute(
                    "UPDATE users SET status = 'active', paid_access_until = NULL WHERE id = ?",
                    [$user->id]
                );
            } else {
                $this->db->execute("UPDATE users SET paid_access_until = NULL WHERE id = ?", [$user->id]);
            }
        }

        // v1.4: Membership-Eintrag sicherstellen.
        $this->ensureCommunityMembership((int)$user->id, $webappId);

        // v1.6: Pflicht-Einwilligungen aus dem /join-Consent-Gate protokollieren.
        $this->logJoinConsents((int)$user->id, $tenantId);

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
     * v1.6: Liest Vor-/Nachname robust aus den moeglichen DS24-IPN-Feldern.
     * DS24 benennt die Kaeuferfelder je nach Produkt-/IPN-Konfiguration
     * unterschiedlich. Rueckgabe: [firstName, lastName].
     */
    private function extractBuyerName(array $data): array
    {
        $firstKeys = ['address_first_name', 'buyer_first_name', 'customer_first_name', 'first_name', 'firstname', 'vorname'];
        $lastKeys  = ['address_last_name', 'buyer_last_name', 'customer_last_name', 'last_name', 'lastname', 'nachname'];

        $first = '';
        foreach ($firstKeys as $k) {
            if (!empty($data[$k])) { $first = trim((string)$data[$k]); break; }
        }
        $last = '';
        foreach ($lastKeys as $k) {
            if (!empty($data[$k])) { $last = trim((string)$data[$k]); break; }
        }

        if ($first === '' && $last === '') {
            foreach (['address_name', 'buyer_name', 'customer_name', 'name'] as $k) {
                if (!empty($data[$k])) {
                    $parts = preg_split('/\s+/', trim((string)$data[$k]), 2);
                    $first = $parts[0] ?? '';
                    $last  = $parts[1] ?? '';
                    break;
                }
            }
        }

        return [$first, $last];
    }

    /**
     * v1.6: Protokolliert die 4 Pflicht-Einwilligungen aus dem /join-Consent-Gate
     * ins consent_log (AGB->tos, Datenschutz->datenschutz, KI->ai_disclosure,
     * Widerruf-Verzicht->withdrawal_waiver). Der erfolgreiche Kauf belegt, dass
     * der Member das Consent-Gate durchlaufen hat (Buy-Button war sonst gesperrt).
     * Idempotent (pro user+type+version nur ein 'accepted'). Vollstaendig
     * fehlertolerant — darf den IPN-Flow nie abbrechen.
     */
    private function logJoinConsents(int $userId, ?int $tenantId): void
    {
        if ($userId <= 0) return;
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null;
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'DS24-IPN'), 0, 500);

        $consents = [
            ['tos', '3.0'],
            ['datenschutz', '3.0'],
            ['ai_disclosure', '1.0'],
            ['withdrawal_waiver', '2.0'],
        ];

        foreach ($consents as [$type, $version]) {
            try {
                $exists = $this->db->queryOne(
                    "SELECT id FROM consent_log WHERE user_id = ? AND consent_type = ? AND version = ? AND action = 'accepted' LIMIT 1",
                    [$userId, $type, $version]
                );
                if ($exists) continue;
                $this->db->insert(
                    "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent, created_at) VALUES (?, ?, ?, ?, 'accepted', ?, ?, NOW())",
                    [$userId, $tenantId, $type, $version, $ip, $ua]
                );
            } catch (\Throwable $e) {
                error_log("[CommunityAccess] Consent-Log Fehler ({$type}): " . $e->getMessage());
            }
        }
        error_log("[CommunityAccess] Join-Consents protokolliert: User {$userId}");
    }

    /**
     * v1.5: Erkennt, ob eine Produkt-ID ein Plattform-/Plan-/Founders-/Addon-
     * Produkt ist (Single-Source-of-Truth: platform_features + platform_settings).
     */
    private function isPlatformProduct(string $productId): bool
    {
        if ($productId === '') return false;

        $feat = $this->db->queryOne(
            "SELECT 1 AS x FROM platform_features
             WHERE digistore_product_id = ? OR digistore_product_id_upgrade = ? LIMIT 1",
            [$productId, $productId]
        );
        if ($feat) return true;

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
