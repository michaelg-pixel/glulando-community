<?php
/**
 * glulando.de — Unsubscribe Service v1.0
 *
 * DSGVO/UWG-konforme 1-Click-Abmeldung ohne Login.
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
