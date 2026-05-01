<?php
/**
 * glulando.de — Push Preferences Controller v1.0 (Lite)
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

    private function loadPrefs(int $userId): array
    {
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT notification_preferences FROM users WHERE id = ? LIMIT 1", [$userId]);
        if (!$row) return self::DEFAULTS;
        $raw = $row->notification_preferences ?? null;
        if (!$raw) return self::DEFAULTS;
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($decoded)) return self::DEFAULTS;
        return array_merge(self::DEFAULTS, $decoded);
    }

    /**
     * GET /api/v1/push/preferences
     * Liefert alle Trigger-Einstellungen des Members.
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
     * Persistiert die per-Trigger-Settings; unbekannte Keys werden verworfen.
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

        // Nur erlaubte Keys übernehmen, in bool casten
        $clean = [];
        foreach (self::DEFAULTS as $key => $default) {
            if (array_key_exists($key, $incoming)) {
                $clean[$key] = (bool)$incoming[$key];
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
     * Helper für andere Services (PushService, NotificationDispatcher etc.):
     * Prüft, ob der User für einen bestimmten Trigger Pushes erhalten möchte.
     *
     * Beispiel:
     *   if (!PushPreferencesController::userWants($userId, 'auto_posts')) return;
     */
    public static function userWants(int $userId, string $trigger): bool
    {
        if ($userId <= 0) return false;
        if (!array_key_exists($trigger, self::DEFAULTS)) return true; // unbekannte Trigger nicht blockieren
        try {
            $db = Database::getInstance();
            $row = $db->queryOne("SELECT notification_preferences FROM users WHERE id = ? LIMIT 1", [$userId]);
            if (!$row || !$row->notification_preferences) return self::DEFAULTS[$trigger];
            $prefs = json_decode($row->notification_preferences, true);
            if (!is_array($prefs)) return self::DEFAULTS[$trigger];
            return array_key_exists($trigger, $prefs) ? (bool)$prefs[$trigger] : self::DEFAULTS[$trigger];
        } catch (\Throwable $e) {
            return self::DEFAULTS[$trigger]; // im Fehlerfall: Default (an)
        }
    }
}
