<?php
/**
 * glulando.de — Unsubscribe Service v1.2
 * v1.2 01.10.2026: Abmeldung setzt jetzt auch contacts.status='unsubscribed'
 *       (Scope 'all'/'marketing'). Bisher blieben abgemeldete Kontakte in
 *       contacts auf 'confirmed' (113 Faelle) und waeren bei Newslettern
 *       ueber die Kontaktliste erneut angeschrieben worden. Fail-silent.
 *
 * v1.1 07.08.2026: Der Widerruf wird jetzt auch im consent_log dokumentiert.
 *       Bisher landete eine Abmeldung ausschliesslich in email_unsubscribes.
 *       Der Einwilligungs-Nachweis (SuperAdminConsentController, Art. 7
 *       Abs. 1 DSGVO) liest aber consent_log — dort stand also weiterhin
 *       "accepted", obwohl der Member sich laengst abgemeldet hatte. Ein
 *       Auszug haette damit einen Zustand belegt, der nicht mehr stimmte.
 *       Jetzt wird zusaetzlich ein Eintrag mit action='revoked' geschrieben,
 *       sofern zur Adresse ein Benutzerkonto existiert. Die Sperrlogik
 *       (email_unsubscribes) bleibt unveraendert — sie muss auch fuer
 *       Adressen ohne Konto funktionieren (Leads, Webinar-Anmeldungen).
 *       Fail-silent: die Abmeldung selbst darf hieran nie scheitern.
 *
 * v1.0: DSGVO/UWG-konforme 1-Click-Abmeldung ohne Login.
 *
 * Token-Strategie: stateless HMAC.
 *   token = base64url(email) . '.' . hash_hmac_sha256(email_lower, secret)
 *
 * Beim Klick auf den Link in der Mail:
 *   - Token wird parsed
 *   - HMAC validiert (hash_equals, timing-safe)
 *   - Eintrag in email_unsubscribes (idempotent via UNIQUE KEY)
 *
 * Secret: ENCRYPTION_KEY aus .env (existiert bereits, EncryptionService).
 *         Dadurch keine zusaetzliche Konfiguration noetig.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class UnsubscribeService
{
    private const SCOPE_ALL = 'all';

    /** Erzeugt einen signierten Token fuer eine Email-Adresse. */
    public static function makeToken(string $email): string
    {
        $email = strtolower(trim($email));
        if ($email === '') return '';
        $emailB64 = self::b64urlEncode($email);
        $sig      = self::sign($email);
        return $emailB64 . '.' . $sig;
    }

    /** Erzeugt die vollstaendige Abmelde-URL fuer den Footer. */
    public static function makeUrl(string $email): string
    {
        $base = rtrim(getenv('APP_URL') ?: 'https://glulando.de', '/');
        $token = self::makeToken($email);
        return $base . '/unsubscribe?t=' . urlencode($token);
    }

    /**
     * Verifiziert einen Token und gibt die enthaltene Email zurueck.
     * @return string|null Email bei gueltigem Token, sonst null.
     */
    public static function verifyToken(string $token): ?string
    {
        $token = trim($token);
        if ($token === '' || !str_contains($token, '.')) return null;

        [$emailB64, $sig] = explode('.', $token, 2);
        $email = self::b64urlDecode($emailB64);
        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) return null;

        $expected = self::sign($email);
        if (!hash_equals($expected, $sig)) return null;

        return strtolower($email);
    }

    /**
     * Markiert eine Email als abgemeldet. Idempotent via UNIQUE KEY.
     * @return bool true wenn neu eingetragen oder bereits abgemeldet.
     */
    public static function unsubscribe(string $email, string $scope = self::SCOPE_ALL, ?string $source = null): bool
    {
        $email = strtolower(trim($email));
        if ($email === '') return false;

        $db = Database::getInstance();
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? null;
        $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

        try {
            $db->execute(
                "INSERT IGNORE INTO email_unsubscribes (email, scope, ip_address, user_agent, source) VALUES (?,?,?,?,?)",
                [$email, $scope, $ip, $ua, $source]
            );
            // v1.1: Widerruf zusaetzlich im Einwilligungs-Nachweis festhalten.
            self::logRevocation($email, $ip, $ua);
            // v1.2: Kontaktstatus synchronisieren.
            self::syncContacts($email, $scope);
            return true;
        } catch (\Throwable $e) {
            error_log('[Unsubscribe] DB error: ' . $e->getMessage());
            return false;
        }
    }

    /** Re-Subscribe: Eintrag entfernen. */
    public static function resubscribe(string $email, string $scope = self::SCOPE_ALL): bool
    {
        $email = strtolower(trim($email));
        if ($email === '') return false;
        try {
            Database::getInstance()->execute(
                "DELETE FROM email_unsubscribes WHERE email = ? AND scope = ?",
                [$email, $scope]
            );
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Prueft ob eine Email abgemeldet ist. Vor jedem Versand aufrufen. */
    public static function isUnsubscribed(string $email, string $scope = self::SCOPE_ALL): bool
    {
        $email = strtolower(trim($email));
        if ($email === '') return false;
        $row = Database::getInstance()->queryOne(
            "SELECT id FROM email_unsubscribes WHERE email = ? AND scope IN (?, 'all') LIMIT 1",
            [$email, $scope]
        );
        return $row !== null;
    }

    // --- Helpers ---

    /**
     * v1.2: Setzt alle aktiven Kontakte dieser Adresse auf 'unsubscribed'.
     * Nur fuer Scope 'all'/'marketing' (Newsletter-relevant). Bounced bleibt
     * unangetastet. Kein Re-Confirm bei resubscribe (neue Einwilligung noetig).
     */
    private static function syncContacts(string $email, string $scope): void
    {
        if (!in_array($scope, ['all', 'marketing'], true)) return;
        try {
            Database::getInstance()->execute(
                "UPDATE contacts SET status = 'unsubscribed', updated_at = NOW()
                  WHERE LOWER(email) = ? AND status IN ('confirmed','pending')",
                [$email]
            );
        } catch (\Throwable $e) {
            error_log('[Unsubscribe] contacts sync failed for ' . $email . ': ' . $e->getMessage());
        }
    }

    /**
     * v1.1: Schreibt einen 'revoked'-Eintrag ins consent_log, damit der
     * Nachweis den tatsaechlichen Stand zeigt.
     *
     * Nur wenn (a) ein Benutzerkonto zur Adresse existiert und (b) zuletzt
     * eine Einwilligung vorlag. Ohne (b) gaebe es nichts zu widerrufen, und
     * ein Doppel-Widerruf bei mehrfachem Klick auf den Abmeldelink wuerde das
     * Protokoll nur aufblaehen. Fail-silent.
     */
    private static function logRevocation(string $email, ?string $ip, ?string $ua): void
    {
        try {
            $db = Database::getInstance();
            $user = $db->queryOne(
                "SELECT id, tenant_id FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1",
                [$email]
            );
            if (!$user) return;

            $last = $db->queryOne(
                "SELECT action FROM consent_log
                  WHERE user_id = ? AND consent_type = 'marketing_email'
                  ORDER BY id DESC LIMIT 1",
                [(int)$user->id]
            );
            if (!$last || ($last->action ?? '') !== 'accepted') return;

            $db->execute(
                "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent)
                 VALUES (?, ?, 'marketing_email', '1.0', 'revoked', ?, ?)",
                [(int)$user->id, $user->tenant_id, $ip, mb_substr((string)$ua, 0, 500)]
            );
        } catch (\Throwable $e) {
            error_log('[Unsubscribe] consent_log revoke failed for ' . $email . ': ' . $e->getMessage());
        }
    }

    private static function secret(): string
    {
        $key = getenv('ENCRYPTION_KEY') ?: getenv('JWT_SECRET') ?: '';
        if ($key === '') {
            // Defensive: niemals leeres Secret, sonst waeren alle Tokens identisch.
            // Fallback bricht dafuer Token-Validitaet zwischen Deploys, was ok ist.
            $key = (string)(getenv('APP_URL') ?: 'glulando-fallback');
        }
        return $key;
    }

    private static function sign(string $emailLower): string
    {
        return substr(hash_hmac('sha256', $emailLower, self::secret(), false), 0, 32);
    }

    private static function b64urlEncode(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private static function b64urlDecode(string $s): ?string
    {
        $pad = strlen($s) % 4;
        if ($pad) $s .= str_repeat('=', 4 - $pad);
        $r = base64_decode(strtr($s, '-_', '+/'), true);
        return $r === false ? null : $r;
    }
}
