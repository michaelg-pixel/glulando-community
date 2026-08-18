<?php
/**
 * glulando.de — Course Payment Service v1.9
 *
 * Behandelt Digistore24-Kaeufe von Videokursen + Bundles:
 *  - Resolved Produkt-ID gegen courses.digistore_product_id und
 *    course_bundles.digistore_product_id
 *  - Legt Account an wenn Email-Kaeufer noch kein User ist
 *  - Schreibt course_enrollments (bei Bundle: pro enthaltenem Kurs einen)
 *  - Generiert Auto-Login-Token (course_access_tokens)
 *  - Versendet Welcome-Email via Mailjet mit Auto-Login-Link (Magic Link)
 *
 * v1.9 18.08.2026 FIX: resolvePurchase() waehlte bei MEHRFACH vergebener
 *       DS24-Produkt-ID (z.B. weil ein Kurs in eine Tenant-Community kopiert
 *       wurde und die Produkt-ID mitkam) irgendeinen Treffer — praktisch immer
 *       den mit der KLEINSTEN id, also den Tenant-Klon. Folge: Der Kaeufer
 *       wurde in die FREMDE Community (webapp_id des Klons) eingeschrieben,
 *       bekam dort Enrollment + Membership, und im eigenen Dashboard
 *       (community.glulando.de, webapp_id=1) blieb der gekaufte Kurs GESPERRT.
 *       Belegt an Order TAX2RMSE / Produkt 702273: Kurs #75 (Webapp 131)
 *       statt Kurs #126 (Webapp 1).
 *       Fix: ORDER BY (webapp_id = MASTER) DESC, id DESC -> der Plattform-Kurs
 *       gewinnt immer, sonst der zuletzt angelegte. Zusaetzlich Warn-Log, wenn
 *       eine Produkt-ID mehreren Kursen zugeordnet ist. Kein Schema-Eingriff.
 * v1.8 15.08.2026 FIX: scope = 'full' beim Kauf explizit setzen.
 *       Seit course_enrollments.scope existiert (Anfuettern, v2.9 Player)
 *       kann ein Mitglied bereits ein Enrollment mit scope='preview' haben —
 *       naemlich dann, wenn es den Kurs als Willkommensgeschenk vom Typ
 *       "Einblick" bekommen hat. Der Kauf lief hier in den ON-DUPLICATE-
 *       Zweig und setzte nur status/order_id/source. scope blieb auf
 *       'preview' stehen: Der Kaeufer haette BEZAHLT und trotzdem weiterhin
 *       nur die Gratis-Lektionen gesehen. Genau der Fall, auf den das
 *       Anfuettern hinauslaeuft. Jetzt wird scope in INSERT und UPDATE
 *       gesetzt. Fuer alle bisherigen Kaeufe aendert sich nichts
 *       (DB-Default war schon 'full').
 * v1.7 10.08.2026: FIX Zielbereich haengt jetzt an courses.audience, nicht
 *       mehr allein an webapp_id. Webapp 1 IST die Community
 *       (community.glulando.de) und enthaelt BEIDE Kurs-Arten:
 *       audience='community' (Community-Kurse) und audience='mitglied'
 *       (tenant-loser /mitglied-Bereich).
 *         audience='mitglied' -> Magic Link /kurs/danke/zugang?token=...
 *         sonst               -> Community-Danke-Seite
 *                                {subdomain}/kurs/danke/{slug}?token=...
 * v1.6.1 10.08.2026: FIX Magic-Link-URL (/kurs/danke/zugang statt /kurs/zugang).
 * v1.6 10.08.2026: MAGIC LINK statt temporaerem Passwort.
 * v1.5 27.07.2026: + TransformationAccessService-Hook (3 Stellen, additiv).
 * v1.4 25.06.2026: Master-Webapp (webapp_id=1) -> Mitgliederbereich.
 * v1.3 02.06.2026: FIX Kaeufer landeten auf /mitglied statt in der Community.
 * v1.2: Neu angelegte Kaeufer bekommen email_verified_at = NOW() +
 *       signup_source_type = 'digistore24'.
 * v1.1: (rueckgaengig in v1.3) Master-Webapp -> /mitglied.
 *
 * Refund: setzt enrollment.status = 'revoked' fuer betroffene Käufe.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class CoursePaymentService
{
    private Database $db;
    private const MASTER_WEBAPP_ID = 1;

    public function __construct() { $this->db = Database::getInstance(); }

    // ───────────────────────────────────────────────────────────────
    // Public API (vom BillingController gerufen)
    // ───────────────────────────────────────────────────────────────

    /**
     * Versucht Kurs- oder Bundle-Kauf zu aktivieren.
     * Returns true wenn Produkt-ID erkannt + verarbeitet, false sonst.
     */
    public function activateFromDs24(array $data): bool
    {
        $productId = (string)($data['product_id'] ?? '');
        $email     = strtolower(trim((string)($data['email'] ?? '')));
        if ($productId === '' || $email === '') return false;

        $resolved = $this->resolvePurchase($productId);
        if (!$resolved) return false;

        // User finden oder anlegen
        $user = $this->findOrCreateUser($email, $data, $resolved['webapp_id']);
        if (!$user) {
            error_log("[CoursePayment] User-Setup fehlgeschlagen fuer {$email}");
            return false;
        }

        $orderId = (string)($data['order_id'] ?? '');
        $courseIds = $resolved['course_ids'];

        // Enrollments anlegen.
        // v1.8: scope = 'full' explizit — ein evtl. vorhandenes
        // preview-Enrollment (Willkommensgeschenk "Einblick") MUSS durch den
        // Kauf zum Vollzugang werden. Ohne diese Zeile bliebe der Kaeufer
        // trotz Zahlung auf den Gratis-Lektionen sitzen.
        foreach ($courseIds as $cid) {
            $this->db->execute(
                "INSERT INTO course_enrollments
                    (user_id, course_id, webapp_id, source, scope, status, order_id, enrolled_at)
                 VALUES (?, ?, ?, 'digistore24', 'full', 'active', ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    status = 'active',
                    scope = 'full',
                    order_id = VALUES(order_id),
                    source = 'digistore24'",
                [$user->id, (int)$cid, $resolved['webapp_id'], $orderId]
            );
        }

        // v1.5: Zugangsstufe + Laufzeit + VIP-Space (fail-silent).
        $isCommunityProduct = false;
        try {
            TransformationAccessService::grant((int)$user->id, $productId, $orderId);
            $isCommunityProduct = TransformationAccessService::isCommunityProduct($productId);
        } catch (\Throwable $e) {
            error_log('[CoursePayment] Zugangsregel uebersprungen: ' . $e->getMessage());
        }

        // Auto-Login-Token
        $token = $this->createAccessToken(
            (int)$user->id,
            $resolved['type'] === 'course' ? (int)$courseIds[0] : null,
            $resolved['type'] === 'bundle' ? (int)$resolved['bundle_id'] : null
        );

        // Mail senden
        $this->sendAccessMail(
            $user, $resolved, $token, $orderId,
            (float)($data['billing_amount'] ?? 0),
            $isCommunityProduct
        );

        error_log("[CoursePayment] OK: {$resolved['type']} \u{2192} User {$user->id} (Order {$orderId})");
        return true;
    }

    /**
     * Refund: sperrt enrollments fuer betroffene Order-ID.
     */
    public function cancelFromDs24Refund(array $data): bool
    {
        $orderId = (string)($data['order_id'] ?? '');
        if ($orderId === '') return false;

        $rows = $this->db->query(
            "SELECT id FROM course_enrollments WHERE order_id = ? AND status = 'active'",
            [$orderId]
        );

        try {
            TransformationAccessService::revoke($orderId);
        } catch (\Throwable $e) {
            error_log('[CoursePayment] Revoke uebersprungen: ' . $e->getMessage());
        }

        if (empty($rows)) return false;

        $this->db->execute(
            "UPDATE course_enrollments SET status = 'revoked' WHERE order_id = ?",
            [$orderId]
        );
        error_log("[CoursePayment] Refund \u{2192} " . count($rows) . " Enrollment(s) gesperrt (Order {$orderId})");
        return true;
    }

    // ───────────────────────────────────────────────────────────────
    // Resolve: Produkt-ID gegen courses + course_bundles
    // ───────────────────────────────────────────────────────────────
    private function resolvePurchase(string $productId): ?array
    {
        // 1. Einzelkurs — v1.7: + audience (steuert den Zielbereich).
        // v1.9: Deterministische Reihenfolge. Ist dieselbe DS24-Produkt-ID
        // versehentlich mehreren Kursen zugeordnet (Kurs-Kopie in eine
        // Tenant-Community), gewinnt IMMER der Plattform-Kurs (webapp_id = 1),
        // danach der zuletzt angelegte. Vorher entschied die Storage-Engine —
        // faktisch die kleinste id, also der Klon -> Kaeufer landete in der
        // falschen Community und der Kurs blieb im eigenen Dashboard gesperrt.
        $course = $this->db->queryOne(
            "SELECT id, webapp_id, slug, title, audience, ds24_thankyou_url
             FROM courses
             WHERE digistore_product_id = ? AND status = 'published'
             ORDER BY (webapp_id = " . self::MASTER_WEBAPP_ID . ") DESC, id DESC
             LIMIT 1",
            [$productId]
        );
        if ($course) {
            // v1.9: Mehrdeutigkeit sichtbar machen, damit die doppelte
            // Produkt-ID in den Kursdaten bereinigt werden kann.
            try {
                $dupes = $this->db->query(
                    "SELECT id, webapp_id FROM courses WHERE digistore_product_id = ? AND status = 'published'",
                    [$productId]
                );
                if (is_array($dupes) && count($dupes) > 1) {
                    $list = [];
                    foreach ($dupes as $d) { $list[] = '#' . (int)$d->id . '@w' . (int)$d->webapp_id; }
                    error_log("[CoursePayment] WARN: DS24-Produkt {$productId} ist " . count($dupes)
                        . " Kursen zugeordnet (" . implode(', ', $list) . ") \u{2192} gewaehlt: #{$course->id} (Webapp {$course->webapp_id})");
                }
            } catch (\Throwable $e) { /* Diagnose darf den Kauf nie blockieren */ }

            return [
                'type'        => 'course',
                'course_ids'  => [(int)$course->id],
                'webapp_id'   => (int)$course->webapp_id,
                'slug'        => (string)$course->slug,
                'title'       => (string)$course->title,
                'audience'    => (string)($course->audience ?? 'community'),
                'thankyou_url'=> (string)($course->ds24_thankyou_url ?? ''),
            ];
        }

        // 2. Bundle — Bundles haben kein audience-Feld: immer Community-Flow.
        // v1.9: gleiche deterministische Reihenfolge wie bei Einzelkursen.
        $bundle = $this->db->queryOne(
            "SELECT id, webapp_id, slug, name AS title, courses, ds24_thankyou_url
             FROM course_bundles
             WHERE digistore_product_id = ? AND active = 1
             ORDER BY (webapp_id = " . self::MASTER_WEBAPP_ID . ") DESC, id DESC
             LIMIT 1",
            [$productId]
        );
        if ($bundle) {
            $courseIds = array_map('intval', json_decode((string)$bundle->courses, true) ?: []);
            if (empty($courseIds)) return null;
            return [
                'type'        => 'bundle',
                'bundle_id'   => (int)$bundle->id,
                'course_ids'  => $courseIds,
                'webapp_id'   => (int)$bundle->webapp_id,
                'slug'        => (string)$bundle->slug,
                'title'       => (string)$bundle->title,
                'audience'    => 'community',
                'thankyou_url'=> (string)($bundle->ds24_thankyou_url ?? ''),
            ];
        }

        return null;
    }

    // ───────────────────────────────────────────────────────────────
    // User: finden oder anlegen
    // ───────────────────────────────────────────────────────────────
    private function findOrCreateUser(string $email, array $data, int $webappId): ?object
    {
        $user = $this->db->queryOne("SELECT id, email, first_name, last_name FROM users WHERE email = ?", [$email]);
        if ($user) {
            $this->ensureMembership((int)$user->id, $webappId);
            return $user;
        }

        $tenantRow = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$webappId]);
        if (!$tenantRow) return null;

        $first = trim((string)($data['address_first_name'] ?? ''));
        $last  = trim((string)($data['address_last_name'] ?? ''));
        $name  = trim("{$first} {$last}") ?: 'Kursteilnehmer';
        $tempPw = bin2hex(random_bytes(8));

        $userId = $this->db->insert(
            "INSERT INTO users (tenant_id, email, password, name, first_name, last_name,
                                role, status, email_verified_at, signup_source_type, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'member', 'active', NOW(), 'digistore24', NOW())",
            [(int)$tenantRow->tenant_id, $email, password_hash($tempPw, PASSWORD_ARGON2ID), $name, $first, $last]
        );

        $this->ensureMembership($userId, $webappId);

        $user = $this->db->queryOne("SELECT id, email, first_name, last_name FROM users WHERE id = ?", [$userId]);
        return $user;
    }

    private function ensureMembership(int $userId, int $webappId): void
    {
        try {
            $this->db->execute(
                "INSERT IGNORE INTO user_community_memberships (user_id, webapp_id, role, joined_at)
                 VALUES (?, ?, 'member', NOW())",
                [$userId, $webappId]
            );
        } catch (\Throwable $e) { /* Tabelle nicht da oder anderer Fehler */ }
    }

    // ───────────────────────────────────────────────────────────────
    // Access-Token
    // ───────────────────────────────────────────────────────────────
    private function createAccessToken(int $userId, ?int $courseId, ?int $bundleId): string
    {
        $token = bin2hex(random_bytes(32));
        $this->db->insert(
            "INSERT INTO course_access_tokens
                (token, user_id, course_id, bundle_id, expires_at, created_at)
             VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 7 DAY), NOW())",
            [$token, $userId, $courseId, $bundleId]
        );
        return $token;
    }

    // ───────────────────────────────────────────────────────────────
    // Mail
    // ───────────────────────────────────────────────────────────────
    private function sendAccessMail(
        object $user,
        array $resolved,
        string $token,
        string $orderId,
        float $amount,
        bool $forceCommunity = false
    ): void {
        try {
            $ms = new MailService();
            if (!$ms->isConfigured()) { error_log('[CoursePayment] Mailjet nicht konfiguriert'); return; }

            $isMemberArea = ($resolved['audience'] ?? 'community') === 'mitglied'
                && (int)$resolved['webapp_id'] === self::MASTER_WEBAPP_ID
                && !$forceCommunity;

            if ($isMemberArea) {
                $thankUrl = "https://glulando.de/kurs/danke/zugang?token=" . urlencode($token);
                $ctaLabel = "\u{1F680} Zu deinen Kursen";
                $loginUrl = "https://glulando.de/mitglied";
            } else {
                $subdomain = $this->getSubdomain($resolved['webapp_id']);
                $base = "https://{$subdomain}.glulando.de";
                $thankUrl = "{$base}/kurs/danke/" . rawurlencode($resolved['slug']) . "?token=" . urlencode($token);
                $ctaLabel = "\u{1F680} Jetzt zum Kurs";
                $loginUrl = "{$base}/login";
            }

            $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
            $greeting = $fullName !== '' ? 'Hallo ' . htmlspecialchars($fullName) : 'Hallo';
            $name     = $fullName !== '' ? $fullName : 'Mitglied';

            $title = htmlspecialchars($resolved['title']);
            $orderIdEsc = htmlspecialchars($orderId);
            $amountFmt = number_format($amount, 2, ',', '.') . ' &euro;';
            $emailEsc = htmlspecialchars((string)$user->email);

            $pwBlock = "<p style='margin:0 0 14px;font-size:14px;color:#475569;'><strong>Kein Passwort n&ouml;tig.</strong><br>"
                . "<span style='font-size:12px;color:#94a3b8'>Der Button loggt dich automatisch ein &mdash; der Link ist <strong>7 Tage</strong> g&uuml;ltig. "
                . "Danach kommst du jederzeit &uuml;ber <a href='{$loginUrl}' style='color:#64748b'>{$loginUrl}</a> rein "
                . "(dort einmalig &bdquo;Passwort vergessen&ldquo; nutzen, um ein eigenes Passwort zu setzen).</span></p>";

            $subject = "\u{1F393} Dein Zugang zu: {$resolved['title']}";

            $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head>
<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>
<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'>
<tr><td align='center'>
<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;max-width:560px;'>
  <tr><td style='background:#0f0f0f;padding:20px 24px;'><span style='color:#e8c97a;font-size:20px;font-weight:700;'>glulando</span></td></tr>
  <tr><td style='padding:32px 24px;'>
    <h1 style='margin:0 0 8px;font-size:22px;color:#1e293b;'>\u{1F389} Willkommen!</h1>
    <p style='margin:0 0 16px;font-size:15px;color:#475569;'>{$greeting},<br>vielen Dank f&uuml;r deinen Kauf. Dein Zugang zu <strong>{$title}</strong> ist sofort aktiv.</p>

    {$pwBlock}

    <table cellspacing='0' cellpadding='0' style='margin:24px 0;'><tr>
      <td style='background:#4f46e5;border-radius:8px;padding:14px 28px;'>
        <a href='{$thankUrl}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>{$ctaLabel}</a>
      </td>
    </tr></table>

    <p style='margin:0 0 12px;font-size:13px;color:#94a3b8;'>Falls der Button nicht funktioniert, nutze diesen Link:<br><span style='word-break:break-all;font-family:monospace;font-size:11px'>{$thankUrl}</span></p>

    <table width='100%' cellspacing='0' cellpadding='0' style='border:1px solid #e2e8f0;border-radius:8px;margin:20px 0 0;'>
      <tr><td style='padding:13px 20px;border-bottom:1px solid #f1f5f9;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Bestellnummer</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;font-family:monospace;'>{$orderIdEsc}</span>
      </td></tr>
      <tr><td style='padding:13px 20px;border-bottom:1px solid #f1f5f9;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Betrag</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;'>{$amountFmt}</span>
      </td></tr>
      <tr><td style='padding:13px 20px;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Email</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;'>{$emailEsc}</span>
      </td></tr>
    </table>

    <p style='margin:20px 0 0;font-size:12px;color:#94a3b8;'>\u{1F4B3} Abbuchung erfolgt durch <strong>Digistore24 GmbH</strong>.</p>
  </td></tr>
  <tr><td style='padding:16px 24px;background:#f8fafc;font-size:11px;color:#94a3b8;text-align:center;'>glulando.de</td></tr>
</table>
</td></tr>
</table>
</body></html>";

            $ms->send((string)$user->email, $name, $subject, $html);
            error_log("[CoursePayment] Mail an {$user->email} (Order {$orderId}, Ziel: " . ($isMemberArea ? '/mitglied' : 'community') . ")");
        } catch (\Throwable $e) {
            error_log('[CoursePayment] Mail-Fehler: ' . $e->getMessage());
        }
    }

    private function getSubdomain(int $webappId): string
    {
        $row = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        return (string)($row->subdomain ?? 'app');
    }
}
