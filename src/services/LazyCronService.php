<?php
/**
 * glulando.de — LazyCronService v1.1
 *
 * Selbst-laufender Cron OHNE Server-Konfiguration.
 * Wird via register_shutdown_function() bei jedem PHP-Request getriggert,
 * laeuft NACH dem Response (blockt nicht), nutzt DB-Lock gegen parallele Ausfuehrung.
 *
 * Tasks:
 * - catalog_enrichment:     KI-Felder fuer product_catalog (alle 5 Min)
 * - gc_lifecycle:           Group-Coaching Auto-Transitions (alle 2 Min)
 * - community_public_sync:  Public Community Layer — KI-Posts oeffentlich +
 *                           Aktivitaets-Schwelle public_indexable (taeglich)
 *
 * Lock-Mechanismus: platform_settings mit Key "cron_lock_{task}" und Expiry.
 *
 * v1.1 26.05.2026: + community_public_sync (taeglich) via CommunityPublicService.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LazyCronService
{
    private const TASKS = [
        // task_name => intervall in Sekunden
        'catalog_enrichment'    => 300,    // 5 Min
        'gc_lifecycle'          => 120,    // 2 Min
        'community_public_sync' => 86400,  // 1x taeglich
    ];
    private const LOCK_TTL = 240;  // 4 Min — laenger als laengster Task

    /**
     * Hauptmethode — prueft alle Tasks und fuehrt fallige aus.
     * Wird via register_shutdown_function() aufgerufen.
     */
    public static function tickIfDue(): void
    {
        // Best-Effort — niemals den Hauptrequest beeinflussen
        try {
            // Prevent recursion + nested triggers
            if (defined('GL_LAZY_CRON_RUNNING')) return;
            define('GL_LAZY_CRON_RUNNING', 1);

            foreach (self::TASKS as $task => $intervalSec) {
                if (!self::isDue($task, $intervalSec)) continue;
                if (!self::acquireLock($task)) continue;

                try {
                    self::runTask($task);
                    self::markRun($task);
                } catch (\Throwable $e) {
                    error_log("[LazyCron:{$task}] " . $e->getMessage());
                } finally {
                    self::releaseLock($task);
                }
            }
        } catch (\Throwable $e) {
            error_log('[LazyCron] outer: ' . $e->getMessage());
        }
    }

    /**
     * Public HTTP-Endpoint Trigger (fuer cron-job.org etc.)
     * Token wird gegen platform_settings.cron_token geprueft.
     */
    public static function httpTrigger(?string $providedToken): array
    {
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'cron_token'");
        $stored = $row->value ?? '';

        if (empty($stored)) {
            // Auto-generate beim ersten Aufruf
            $stored = bin2hex(random_bytes(16));
            $db->execute(
                "INSERT INTO platform_settings (`key`, `value`) VALUES ('cron_token', ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
                [$stored]
            );
        }

        if ($providedToken !== $stored) {
            return ['success' => false, 'error' => 'invalid_token'];
        }

        // Force-Run alle Tasks (Token-Schutz reicht)
        $ran = [];
        foreach (self::TASKS as $task => $_) {
            if (!self::acquireLock($task)) { $ran[$task] = 'locked'; continue; }
            try {
                self::runTask($task);
                self::markRun($task);
                $ran[$task] = 'ok';
            } catch (\Throwable $e) {
                $ran[$task] = 'error: ' . $e->getMessage();
            } finally {
                self::releaseLock($task);
            }
        }
        return ['success' => true, 'ran' => $ran];
    }

    /** Liefert das Token (nur fuer SuperAdmin sichtbar) */
    public static function getToken(): string
    {
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'cron_token'");
        if (!empty($row->value)) return $row->value;
        $token = bin2hex(random_bytes(16));
        $db->execute(
            "INSERT INTO platform_settings (`key`, `value`) VALUES ('cron_token', ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            [$token]
        );
        return $token;
    }

    // ═══ Interne Methoden ═══

    private static function isDue(string $task, int $intervalSec): bool
    {
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ?", ["cron_last_{$task}"]);
        if (!$row || empty($row->value)) return true;
        $last = (int)$row->value;
        return (time() - $last) >= $intervalSec;
    }

    private static function markRun(string $task): void
    {
        Database::getInstance()->execute(
            "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            ["cron_last_{$task}", (string)time()]
        );
    }

    /**
     * Atomic Lock via INSERT — Race-condition-safe.
     * Returns true wenn Lock erworben, false wenn bereits gehalten.
     */
    private static function acquireLock(string $task): bool
    {
        $db = Database::getInstance();
        $key = "cron_lock_{$task}";
        $now = time();
        $expires = $now + self::LOCK_TTL;

        try {
            // Versuche INSERT — wenn duplicate, pruefe ob expired
            $existing = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ?", [$key]);
            if ($existing && !empty($existing->value)) {
                $expiresAt = (int)$existing->value;
                if ($expiresAt > $now) return false; // noch gelockt
            }
            // Frei oder abgelaufen — Lock setzen
            $db->execute(
                "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE `value` = IF(`value` < ?, VALUES(`value`), `value`)",
                [$key, (string)$expires, (string)$now]
            );
            // Verify lock is ours
            $check = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ?", [$key]);
            return $check && (int)$check->value === $expires;
        } catch (\Throwable $e) {
            error_log("[LazyCron:lock:{$task}] " . $e->getMessage());
            return false;
        }
    }

    private static function releaseLock(string $task): void
    {
        try {
            Database::getInstance()->execute(
                "DELETE FROM platform_settings WHERE `key` = ?",
                ["cron_lock_{$task}"]
            );
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * Routet Task-Name auf Service-Methode.
     */
    private static function runTask(string $task): void
    {
        switch ($task) {
            case 'catalog_enrichment':
                (new ProductCatalogSyncService())->enrichPending();
                break;
            case 'gc_lifecycle':
                (new GroupCoachingLiveService())->processReminders();
                break;
            case 'community_public_sync':
                (new CommunityPublicService())->run();
                break;
        }
    }
}
