<?php
/**
 * glulando.de — Sales Guard Service v1.0
 *
 * Zentrale Guard-Logik fuer alle Sales-Auto-Reply-Entscheidungen.
 * Wird sowohl von SalesSignalDetector als auch von SalesReplyService genutzt.
 *
 * Features:
 *  1. Admin-Kill-Switch (community_ai_config.sales_replies_enabled)
 *  2. User-Opt-out (sales_user_optouts) — persistent nach Negativ-Intent
 *  3. User-Rate-Limit (max AI-Replies pro User / 7 Tage)
 *  4. Post-Cooldown (min Minuten zwischen zwei AI-Replies auf demselben Post)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesGuardService
{
    /** @var array<int, ?object> In-Memory-Cache pro Request */
    private static array $configCache = [];

    /**
     * Admin-Kill-Switch: Sind Sales-Auto-Replies fuer diese WebApp ueberhaupt aktiv?
     */
    public static function isKillSwitchActive(int $webappId): bool
    {
        $cfg = self::getConfig($webappId);
        if (!$cfg) return true; // Keine Config -> sicherheitshalber blockieren
        return (int)($cfg->sales_replies_enabled ?? 1) === 0;
    }

    /**
     * Hat der User einen permanenten Opt-out (z.B. durch Negativ-Keyword)?
     */
    public static function isUserOptedOut(int $webappId, int $userId): bool
    {
        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT id FROM sales_user_optouts WHERE webapp_id = ? AND user_id = ? LIMIT 1",
            [$webappId, $userId]
        );
        return (bool)$row;
    }

    /**
     * Registriert einen Opt-out (idempotent — doppelte INSERT werden ignoriert).
     */
    public static function registerUserOptOut(int $webappId, int $userId, string $reason = 'negative_intent', string $triggerText = ''): void
    {
        try {
            $db = Database::getInstance();
            $db->execute(
                "INSERT IGNORE INTO sales_user_optouts (webapp_id, user_id, reason, triggered_by_text, created_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$webappId, $userId, $reason, mb_substr($triggerText, 0, 500)]
            );
            error_log("[SalesGuard] Opt-out registriert: webapp={$webappId} user={$userId} reason={$reason}");
        } catch (\Throwable $e) {
            error_log("[SalesGuard] registerUserOptOut: " . $e->getMessage());
        }
    }

    /**
     * Rate-Limit: Max X Auto-Replies pro User in den letzten 7 Tagen.
     */
    public static function hasUserHitRateLimit(int $webappId, int $userId): bool
    {
        $cfg = self::getConfig($webappId);
        $limit = (int)($cfg->sales_user_rate_limit_7d ?? 3);
        if ($limit <= 0) return false; // 0 = deaktiviert

        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT COUNT(*) as cnt FROM sales_reply_conversions
             WHERE webapp_id = ? AND user_id = ?
               AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$webappId, $userId]
        );
        $count = (int)($row->cnt ?? 0);
        if ($count >= $limit) {
            error_log("[SalesGuard] User-Rate-Limit erreicht: user={$userId} count={$count}/{$limit}");
            return true;
        }
        return false;
    }

    /**
     * Cooldown: Seit dem letzten AI-Reply auf diesem Post muss mindestens X Minuten gewartet werden.
     */
    public static function isPostOnCooldown(int $webappId, int $postId): bool
    {
        $cfg = self::getConfig($webappId);
        $cooldownMin = (int)($cfg->sales_post_cooldown_minutes ?? 120);
        if ($cooldownMin <= 0) return false;

        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT id FROM comments
             WHERE post_id = ? AND is_ai_reply = 1
               AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)
             LIMIT 1",
            [$postId, $cooldownMin]
        );
        if ($row) {
            error_log("[SalesGuard] Post-Cooldown aktiv: post={$postId} cooldown={$cooldownMin}min");
            return true;
        }
        return false;
    }

    /**
     * Zentrale "Darf dieser Post beantwortet werden?"-Pruefung.
     * Liefert null = OK, sonst Grund-String fuer Log.
     */
    public static function blockReason(int $webappId, int $userId, int $postId): ?string
    {
        if (self::isKillSwitchActive($webappId)) return 'kill_switch';
        if (self::isUserOptedOut($webappId, $userId)) return 'user_optout';
        if (self::hasUserHitRateLimit($webappId, $userId)) return 'rate_limit';
        if (self::isPostOnCooldown($webappId, $postId)) return 'cooldown';
        return null;
    }

    /**
     * Config lesen (pro Request gecached).
     */
    private static function getConfig(int $webappId): ?object
    {
        if (array_key_exists($webappId, self::$configCache)) {
            return self::$configCache[$webappId];
        }
        try {
            $db = Database::getInstance();
            $cfg = $db->queryOne(
                "SELECT sales_replies_enabled, sales_user_rate_limit_7d, sales_post_cooldown_minutes
                 FROM community_ai_config WHERE webapp_id = ? LIMIT 1",
                [$webappId]
            );
            self::$configCache[$webappId] = $cfg ?: null;
            return self::$configCache[$webappId];
        } catch (\Throwable $e) {
            error_log("[SalesGuard] getConfig: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Cache invalidieren (z.B. nach Admin-Config-Change).
     */
    public static function flushCache(?int $webappId = null): void
    {
        if ($webappId === null) self::$configCache = [];
        else unset(self::$configCache[$webappId]);
    }
}
