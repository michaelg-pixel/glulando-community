<?php
/**
 * glulando.de — Push Preferences Controller v1.1 (Lite)
 *
 * v1.1: BUGFIXES
 *  - decodePrefs() handles string OR array OR stdClass (DB driver may return JSON pre-decoded)
 *  - userWants() with userId <= 0 returns true (do not block system/anonymous pushes)
 *  - set() uses FILTER_VALIDATE_BOOLEAN instead of (bool) cast (string "false" was true)
 * v1.0: initial
 *
 * Per-trigger push opt-in/out for members.
 * Triggers (default: all true):
 *   - replies        : Antworten auf eigene Posts/Kommentare
 *   - auto_posts     : Auto-Posts von KI-Coach/Experten (rate-limited 3/Tag)
 *   - admin_pushes   : Manuelle Pushes vom Admin
 *   - affiliate      : Affiliate-Empfehlungen von KI-Experten
 *
 * Storage: users.notification_preferences (JSON)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PushPreferencesController
{
    /** Default — alle Trigger an, wie im Lite-Plan §8 spezifiziert */
    public const DEFAULTS = [
        'replies'      => true,
        'auto_posts'   => true,
        'admin_pushes' => true,
        'affiliate'    => true,
    ];

    private function authUserId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user) return (int)($user->sub ?? $user->id ?? 0);
        return 0;
    }

    /**
     * v1.1: DB drivers may return JSON columns as:
     *  - string ("...")     → needs json_decode
     *  - array (assoc)      → already decoded (PDO with attribute set)
     *  - stdClass           → already decoded as object
     *  - null               → no value stored yet
     */
    private static function decodePrefs($raw): array
    {
        if ($raw === null || $raw === '' || $raw === false) return self::DEFAULTS;

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) return self::DEFAULTS;
            return array_merge(self::DEFAULTS, $decoded);
        }

        if (is_object($raw)) {
            $arr = json_decode(json_encode($raw), true);
            if (!is_array($arr)) return self::DEFAULTS;
            return array_merge(self::DEFAULTS, $arr);
        }

        if (is_array($raw)) {
            return array_merge(self::DEFAULTS, $raw);
        }

        return self::DEFAULTS;
    }

    private function loadPrefs(int $userId): array
    {
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT notification_preferences FROM users WHERE id = ? LIMIT 1", [$userId]);
        if (!$row) return self::DEFAULTS;
        $raw = is_object($row) ? ($row->notification_preferences ?? null) : ($row['notification_preferences'] ?? null);
        return self::decodePrefs($raw);
    }

    /**
     * GET /api/v1/push/preferences
     */
    public function get(array $params = []): void
    {
        $userId = $this->authUserId();
        if (!$userId) { Response::error('Nicht eingeloggt', 401); return; }
        Response::success(['preferences' => $this->loadPrefs($userId)]);
    }

    /**
     * POST /api/v1/push/preferences
     * Body: { "preferences": { "replies": true, "auto_posts": false, ... } }
     */
    public function set(array $params = []): void
    {
        $userId = $this->authUserId();
        if (!$userId) { Response::error('Nicht eingeloggt', 401); return; }

        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $incoming = $body['preferences'] ?? null;
        if (!is_array($incoming)) {
            Response::error('Ungültiges Format. Erwartet: { preferences: {...} }', 400);
            return;
        }

        // v1.1: FILTER_VALIDATE_BOOLEAN handles "true"/"false"/1/0/true/false correctly,
        // unlike (bool) cast which makes "false" -> true.
        $clean = [];
        foreach (self::DEFAULTS as $key => $default) {
            if (array_key_exists($key, $incoming)) {
                $val = filter_var($incoming[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $clean[$key] = $val === null ? $default : $val;
            } else {
                $clean[$key] = $default;
            }
        }

        try {
            $db = Database::getInstance();
            $db->insert(
                "UPDATE users SET notification_preferences = ? WHERE id = ?",
                [json_encode($clean, JSON_UNESCAPED_UNICODE), $userId]
            );
            Response::success(['preferences' => $clean], 'Einstellungen gespeichert');
        } catch (\Throwable $e) {
            error_log('[PushPreferences] save failed: ' . $e->getMessage());
            Response::error('Speichern fehlgeschlagen', 500);
        }
    }

    /**
     * Helper für andere Services: Prüft, ob der User für einen Trigger Pushes erhalten möchte.
     *
     * v1.1:
     *  - userId <= 0 -> TRUE (System/anonymous pushes nicht blockieren)
     *  - DB-Wert robust decodiert (string/array/object)
     *  - Unbekannter Trigger -> TRUE (nie blockieren)
     */
    public static function userWants(int $userId, string $trigger): bool
    {
        if ($userId <= 0) return true; // v1.1: do not block system pushes
        if (!array_key_exists($trigger, self::DEFAULTS)) return true;

        try {
            $db = Database::getInstance();
            $row = $db->queryOne("SELECT notification_preferences FROM users WHERE id = ? LIMIT 1", [$userId]);
            if (!$row) return self::DEFAULTS[$trigger];
            $raw = is_object($row) ? ($row->notification_preferences ?? null) : ($row['notification_preferences'] ?? null);
            $prefs = self::decodePrefs($raw);
            return array_key_exists($trigger, $prefs) ? (bool)$prefs[$trigger] : self::DEFAULTS[$trigger];
        } catch (\Throwable $e) {
            error_log('[PushPreferences] userWants failed: ' . $e->getMessage());
            return self::DEFAULTS[$trigger]; // im Fehlerfall: Default (an)
        }
    }
}
