<?php
/**
 * glulando.de — Course Payment Service v1.6.1
 *
 * Behandelt Digistore24-Kaeufe von Videokursen + Bundles:
 *  - Resolved Produkt-ID gegen courses.digistore_product_id und
 *    course_bundles.digistore_product_id
 *  - Legt Account an wenn Email-Kaeufer noch kein User ist
 *  - Schreibt course_enrollments (bei Bundle: pro enthaltenem Kurs einen)
 *  - Generiert Auto-Login-Token (course_access_tokens)
 *  - Versendet Welcome-Email via Mailjet mit Link zur Dankesseite
 *
 * v1.6.1 10.08.2026: FIX Magic-Link-URL. v1.6 verlinkte auf
 *       https://glulando.de/kurs/zugang?token=... — dieser Pfad steht NICHT
 *       in der Dispatch-Whitelist von public/index.php und fiel deshalb in
 *       den SPA-Fallback (app.php) -> der Kaeufer landete auf der Login-/
 *       Magic-Link-Seite statt im Kurs. Neuer Pfad:
 *         https://glulando.de/kurs/danke/zugang?token=...
 *       Der Block preg_match('#^/kurs/danke/[a-z0-9][a-z0-9\-_]*$#i', ...)
 *       (index.php v3.21) dispatcht das bereits an den Router; die Route
 *       liegt in routes-magic-link.php und wird vor /kurs/danke/{slug}
 *       registriert -> greift zuerst. Kein Eingriff in index.php noetig.
 * v1.6 10.08.2026: MAGIC LINK statt temporaerem Passwort im Mitgliederbereich.
 *       Die Kauf-Mail fuer Master-Kurse (glulando.de/mitglied) zeigte bisher
 *       ein Klartext-Passwort ("Temporaeres Passwort: fb0f84...") und einen
 *       Button auf /mitglied — der Kaeufer musste das Passwort abtippen.
 *       Der Kauf erzeugt ohnehin schon ein course_access_token (7 Tage); das
 *       wurde im /mitglied-Zweig nur nie genutzt. Jetzt loest
 *       MemberMagicLoginController dieses Token ein, setzt die gl_member-
 *       Cookies und leitet direkt in den Kurs. Kein Passwort mehr in der
 *       Mail; wer spaeter eines will, nutzt "Passwort vergessen" auf
 *       /mitglied. Der Community-Zweig (andere Tenants) bleibt unveraendert
 *       beim bisherigen Danke-Seiten-Flow.
 *       Zusaetzlich: Anrede-Bug behoben — bei fehlendem Namen stand in der
 *       Mail "Hallo Hallo,".
 * v1.5 27.07.2026: + TransformationAccessService-Hook (3 Stellen, additiv).
 *       1) Nach den Enrollments werden Zugangsstufe + Laufzeit + VIP-Space
 *          aus digistore_product_mappings angewendet.
 *       2) Produkte MIT befristeter Laufzeit sind Community-Produkte
 *          (Space/Q&A/KI sind Teil des Angebots) -> die Welcome-Mail zeigt
 *          auf die Community-Subdomain statt auf glulando.de/mitglied,
 *          auch wenn sie auf der Master-Webapp (id=1) liegen.
 *          Produkte OHNE Laufzeit verhalten sich exakt wie bisher.
 *       3) Refund entzieht zusaetzlich Laufzeit + Space-Zugang.
 *       Ohne passenden Mapping-Eintrag aendert sich NICHTS am alten Verhalten.
 * v1.4 25.06.2026: Master-Webapp (webapp_id=1) -> Mitgliederbereich.
 *       sendAccessMail() lenkt Kaeufe auf der Master-Webapp (eigene
 *       Mitglieder-Kurse) jetzt auf https://glulando.de/mitglied statt in die
 *       Community. (v1.6: Login jetzt per Magic Link statt Passwort.)
 *       Der /mitglied-Login (PlatformMemberAreaController) existiert bereits und
 *       liest course_enrollments auf webapp_id=1. ALLE anderen Tenants bleiben
 *       unveraendert beim Community-Danke-Seiten-Flow mit Auto-Login-Token
 *       (v1.3-Verhalten). Klarer webapp_id===1-Guard, kein Seiteneffekt.
 * v1.3 02.06.2026: FIX Kaeufer landeten auf /mitglied statt in der Community.
 *       sendAccessMail() nutzt fuer alle Tenants die Community-Subdomain +
 *       Danke-Seite mit Auto-Login-Token. (Fuer Master in v1.4 wieder gezielt
 *       auf /mitglied umgestellt — das war die urspruengliche Absicht.)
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
        // 1. Einzelkurs
        $course = $this->db->queryOne(
            "SELECT id, webapp_id, slug, title, ds24_thankyou_url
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
                'thankyou_url'=> (string)($course->ds24_thankyou_url ?? ''),
            ];
        }

        // 2. Bundle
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
        $user->_temp_password = $tempPw;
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

            // v1.4: Master-Webapp (eigene Mitglieder-Kurse) -> tenant-loser
            // Mitgliederbereich glulando.de/mitglied.
            // v1.6/v1.6.1: Login dort per MAGIC LINK
            // (/kurs/danke/zugang?token=...) statt temporaerem Passwort.
            // ALLE anderen Tenants: Community-Subdomain + Danke-Seite mit
            // Auto-Login-Token (v1.3-Verhalten, unveraendert).
            // v1.5: $forceCommunity kippt das gezielt fuer Produkte mit
            // Laufzeit (Space/Q&A/KI sind dort Teil des Produkts).
            $isMaster = ((int)$resolved['webapp_id'] === self::MASTER_WEBAPP_ID) && !$forceCommunity;

            if ($isMaster) {
                $base = "https://glulando.de";
                $thankUrl = "{$base}/kurs/danke/zugang?token=" . urlencode($token);
                $ctaLabel = "\u{1F680} Zu deinen Kursen";
                $loginUrl = "{$base}/mitglied";
            } else {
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

            $tempPw = $user->_temp_password ?? null;
            $title = htmlspecialchars($resolved['title']);
            $orderIdEsc = htmlspecialchars($orderId);
            $amountFmt = number_format($amount, 2, ',', '.') . ' &euro;';
            $emailEsc = htmlspecialchars((string)$user->email);

            // v1.6: Mitgliederbereich -> Magic-Link-Hinweis (kein Passwort mehr
            // in der Mail). Community -> unveraendert temporaeres Passwort.
            if ($isMaster) {
                $pwBlock = "<p style='margin:0 0 14px;font-size:14px;color:#475569;'><strong>Kein Passwort n&ouml;tig.</strong><br>"
                    . "<span style='font-size:12px;color:#94a3b8'>Der Button loggt dich automatisch ein &mdash; der Link ist <strong>7 Tage</strong> g&uuml;ltig. "
                    . "Danach kommst du jederzeit &uuml;ber <a href='{$loginUrl}' style='color:#64748b'>{$loginUrl}</a> rein "
                    . "(dort einmalig &bdquo;Passwort vergessen&ldquo; nutzen, um ein eigenes Passwort zu setzen).</span></p>";
            } elseif ($tempPw) {
                $pwBlock = "<p style='margin:0 0 14px;font-size:14px;color:#475569;'><strong>Tempor&auml;res Passwort:</strong> <code style='background:#f1f5f9;padding:3px 8px;border-radius:4px'>{$tempPw}</code><br><span style='font-size:12px;color:#94a3b8'>F&uuml;r den Login mit deiner E-Mail unter <a href='{$loginUrl}' style='color:#64748b'>{$loginUrl}</a>. Bitte &auml;ndere es nach dem ersten Login.</span></p>";
            } else {
                $pwBlock = '';
            }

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
            error_log("[CoursePayment] Mail an {$user->email} (Order {$orderId}, Magic: " . ($isMaster ? 'ja' : 'nein') . ")");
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
