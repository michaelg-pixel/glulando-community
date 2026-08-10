<?php
/**
 * glulando.de — Course Payment Service v1.7
 *
 * Behandelt Digistore24-Kaeufe von Videokursen + Bundles:
 *  - Resolved Produkt-ID gegen courses.digistore_product_id und
 *    course_bundles.digistore_product_id
 *  - Legt Account an wenn Email-Kaeufer noch kein User ist
 *  - Schreibt course_enrollments (bei Bundle: pro enthaltenem Kurs einen)
 *  - Generiert Auto-Login-Token (course_access_tokens)
 *  - Versendet Welcome-Email via Mailjet mit Auto-Login-Link (Magic Link)
 *
 * v1.7 10.08.2026: FIX Zielbereich haengt jetzt an courses.audience, nicht
 *       mehr allein an webapp_id. Webapp 1 IST die Community
 *       (community.glulando.de) und enthaelt BEIDE Kurs-Arten:
 *       audience='community' (Community-Kurse) und audience='mitglied'
 *       (tenant-loser /mitglied-Bereich). v1.4-v1.6 schickten pauschal ALLE
 *       Kaeufe auf webapp 1 nach /mitglied — ein Community-Kurs (z.B. "Optin
 *       Pilot", audience='community') landete damit in einem Bereich, dessen
 *       Kursliste ausschliesslich audience='mitglied' anzeigt: der Kaeufer sah
 *       eine LEERE Kursliste. Neu:
 *         audience='mitglied' -> Magic Link /kurs/danke/zugang?token=...
 *                                (MemberMagicLoginController -> /mitglied)
 *         sonst               -> Community-Danke-Seite
 *                                {subdomain}/kurs/danke/{slug}?token=...
 *       Gleiche Weiche wie MemberDigistoreController v4.6.
 *       Ausserdem: Das temporaere Klartext-Passwort entfaellt in BEIDEN
 *       Zweigen — beide Links loggen ueber das course_access_token
 *       automatisch ein. Wer ein eigenes Passwort will, nutzt einmalig
 *       "Passwort vergessen" auf der jeweiligen Login-Seite.
 * v1.6.1 10.08.2026: FIX Magic-Link-URL. v1.6 verlinkte auf
 *       https://glulando.de/kurs/zugang?token=... — dieser Pfad steht NICHT
 *       in der Dispatch-Whitelist von public/index.php und fiel deshalb in
 *       den SPA-Fallback (app.php) -> der Kaeufer landete auf der Login-Seite.
 *       Neuer Pfad: /kurs/danke/zugang?token=... (index.php v3.21 dispatcht
 *       /kurs/danke/* bereits; die Route liegt in routes-magic-link.php und
 *       wird vor /kurs/danke/{slug} registriert -> greift zuerst).
 * v1.6 10.08.2026: MAGIC LINK statt temporaerem Passwort. Der Kauf erzeugt
 *       ohnehin ein course_access_token (7 Tage); im /mitglied-Zweig wurde es
 *       nur nie genutzt. MemberMagicLoginController loest es ein, setzt die
 *       gl_member-Cookies und leitet direkt in den Kurs.
 *       Zusaetzlich: Anrede-Bug behoben — bei fehlendem Namen stand in der
 *       Mail "Hallo Hallo,".
 * v1.5 27.07.2026: + TransformationAccessService-Hook (3 Stellen, additiv).
 *       1) Nach den Enrollments werden Zugangsstufe + Laufzeit + VIP-Space
 *          aus digistore_product_mappings angewendet.
 *       2) Produkte MIT befristeter Laufzeit sind Community-Produkte
 *          (Space/Q&A/KI sind Teil des Angebots) -> die Welcome-Mail zeigt
 *          auf die Community-Subdomain statt auf glulando.de/mitglied.
 *          Produkte OHNE Laufzeit verhalten sich exakt wie bisher.
 *       3) Refund entzieht zusaetzlich Laufzeit + Space-Zugang.
 *       Ohne passenden Mapping-Eintrag aendert sich NICHTS am alten Verhalten.
 * v1.4 25.06.2026: Master-Webapp (webapp_id=1) -> Mitgliederbereich.
 *       (v1.7: durch die audience-Weiche ersetzt.)
 * v1.3 02.06.2026: FIX Kaeufer landeten auf /mitglied statt in der Community.
 * v1.2: Neu angelegte Kaeufer bekommen email_verified_at = NOW() +
 *       signup_source_type = 'digistore24'. Ein DS24-Kauf belegt eine
 *       echte E-Mail -> Verify ist redundant.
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

        // Enrollments anlegen
        foreach ($courseIds as $cid) {
            $this->db->execute(
                "INSERT INTO course_enrollments
                    (user_id, course_id, webapp_id, source, status, order_id, enrolled_at)
                 VALUES (?, ?, ?, 'digistore24', 'active', ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    status = 'active',
                    order_id = VALUES(order_id),
                    source = 'digistore24'",
                [$user->id, (int)$cid, $resolved['webapp_id'], $orderId]
            );
        }

        // v1.5: Zugangsstufe + Laufzeit + VIP-Space (fail-silent).
        // Ohne Mapping-Eintrag passiert hier nichts.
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

        // v1.5: Laufzeit + Space-Zugang ebenfalls entziehen (fail-silent).
        // Laeuft auch dann, wenn es gar keine Enrollments gab.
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
        $course = $this->db->queryOne(
            "SELECT id, webapp_id, slug, title, audience, ds24_thankyou_url
             FROM courses
             WHERE digistore_product_id = ? AND status = 'published'
             LIMIT 1",
            [$productId]
        );
        if ($course) {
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
        $bundle = $this->db->queryOne(
            "SELECT id, webapp_id, slug, name AS title, courses, ds24_thankyou_url
             FROM course_bundles
             WHERE digistore_product_id = ? AND active = 1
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
            // Sicherstellen dass User Member dieser Community ist
            $this->ensureMembership((int)$user->id, $webappId);
            return $user;
        }

        // Tenant ueber webapp_id finden
        $tenantRow = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$webappId]);
        if (!$tenantRow) return null;

        $first = trim((string)($data['address_first_name'] ?? ''));
        $last  = trim((string)($data['address_last_name'] ?? ''));
        $name  = trim("{$first} {$last}") ?: 'Kursteilnehmer';
        // Zufalls-Passwort: der Account bekommt seinen Zugang ueber den
        // Auto-Login-Link; ein eigenes Passwort setzt der Kaeufer bei Bedarf
        // ueber "Passwort vergessen". Kein Klartext-Versand mehr (v1.7).
        $tempPw = bin2hex(random_bytes(8));

        // v1.2: email_verified_at = NOW() (DS24-Kauf belegt echte E-Mail) +
        // signup_source_type = 'digistore24'. Sonst sperrt der Login
        // den frischen Kaeufer (verlangt email_verified_at != NULL).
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
        // user_community_memberships - falls existiert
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

            // v1.7: Weiche haengt an courses.audience, nicht an webapp_id.
            // Webapp 1 ist die Community und enthaelt beide Kurs-Arten.
            //   audience='mitglied' -> tenant-loser Mitgliederbereich
            //   sonst               -> Community-Subdomain
            // $forceCommunity (v1.5, Produkte mit Laufzeit) kippt es zusaetzlich.
            $isMemberArea = ($resolved['audience'] ?? 'community') === 'mitglied'
                && (int)$resolved['webapp_id'] === self::MASTER_WEBAPP_ID
                && !$forceCommunity;

            if ($isMemberArea) {
                // Magic Link -> MemberMagicLoginController (Cookies + Redirect
                // in den Kurs). Route: routes-magic-link.php v1.2.
                $thankUrl = "https://glulando.de/kurs/danke/zugang?token=" . urlencode($token);
                $ctaLabel = "\u{1F680} Zu deinen Kursen";
                $loginUrl = "https://glulando.de/mitglied";
            } else {
                // Community-Danke-Seite mit Auto-Login-Token
                // (CourseThankYouController: Consent-Gate + Player-Redirect).
                $subdomain = $this->getSubdomain($resolved['webapp_id']);
                $base = "https://{$subdomain}.glulando.de";
                $thankUrl = "{$base}/kurs/danke/" . rawurlencode($resolved['slug']) . "?token=" . urlencode($token);
                $ctaLabel = "\u{1F680} Jetzt zum Kurs";
                $loginUrl = "{$base}/login";
            }

            // v1.6: Anrede-Fix. Vorher stand bei fehlendem Namen "Hallo Hallo,".
            $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
            $greeting = $fullName !== '' ? 'Hallo ' . htmlspecialchars($fullName) : 'Hallo';
            $name     = $fullName !== '' ? $fullName : 'Mitglied';

            $title = htmlspecialchars($resolved['title']);
            $orderIdEsc = htmlspecialchars($orderId);
            $amountFmt = number_format($amount, 2, ',', '.') . ' &euro;';
            $emailEsc = htmlspecialchars((string)$user->email);

            // v1.7: Kein Klartext-Passwort mehr — beide Links loggen per Token
            // automatisch ein.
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
