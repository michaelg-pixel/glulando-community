<?php
/**
 * glulando.de — ResourceRefillCronService v1.0
 *
 * Stufe-1 Auto-Refill (woechentlich):
 *   - Iteriert alle aktiven Tenant-Webapps (nicht SuperAdmin)
 *   - Prueft Anzahl aktiver public Resources
 *   - Wenn < TARGET: generiert N nachhaltige neue Resources via
 *     ResourceLibraryService (nutzt webapps.niche als Kontext)
 *   - Atomarer Lock pro Webapp gegen Doppel-Laeufe
 *   - Per-Run Cap (max. 5 Webapps pro Cron-Lauf) verhindert Token-Explosion
 *
 * Aufruf: cli/cron-weekly-resources.php oder src/cron/run.php (weekly mode).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ResourceRefillCronService
{
    private const TARGET_COUNT = 10;     // jede Webapp soll mind. so viele Resources haben
    private const ADD_PER_RUN  = 2;      // pro Woche werden so viele pro Webapp nachgelegt
    private const MAX_WEBAPPS_PER_RUN = 5; // pro Cron-Lauf max. so viele Webapps anpacken
    private const LOCK_TTL_HOURS = 6;    // Lock-Eintrag laeuft nach X Stunden ab

    /**
     * Hauptmethode — wird vom Cron aufgerufen.
     * @return array{processed:int,created_total:int,skipped:int}
     */
    public static function run(): array
    {
        $db = Database::getInstance();
        $processed = 0;
        $createdTotal = 0;
        $skipped = 0;

        // Ausgangs-Query: webapps mit zu wenig Resources, sortiert nach Aktivitaet
        $candidates = $db->query(
            "SELECT w.id AS webapp_id, w.niche, w.name AS com_name,
                    COALESCE(pr.cnt, 0) AS resource_count
             FROM webapps w
             LEFT JOIN (
                 SELECT webapp_id, COUNT(*) AS cnt
                 FROM pdf_resources
                 WHERE is_public = 1 AND status = 'active'
                 GROUP BY webapp_id
             ) pr ON pr.webapp_id = w.id
             WHERE w.status = 'active'
               AND w.id > 1
               AND COALESCE(pr.cnt, 0) < ?
             ORDER BY COALESCE(pr.cnt, 0) ASC, w.id ASC
             LIMIT ?",
            [self::TARGET_COUNT, self::MAX_WEBAPPS_PER_RUN * 3]
        ) ?: [];

        foreach ($candidates as $c) {
            if ($processed >= self::MAX_WEBAPPS_PER_RUN) break;
            $wid = (int)$c->webapp_id;
            $niche = trim((string)($c->niche ?? ''));
            if (mb_strlen($niche) < 3) {
                $skipped++;
                error_log("[ResRefill] skip wid={$wid} reason=niche_too_short");
                continue;
            }
            if (!self::acquireLock($db, $wid)) {
                $skipped++;
                continue;
            }
            try {
                $needed = min(self::ADD_PER_RUN, self::TARGET_COUNT - (int)$c->resource_count);
                if ($needed <= 0) { $skipped++; continue; }

                $svc = new ResourceLibraryService();
                $ids = $svc->generateForNiche($wid, $niche, $needed);
                $createdTotal += count($ids);
                $processed++;
                error_log("[ResRefill] refilled wid={$wid} added=" . count($ids) . " niche={$niche}");
            } catch (\Throwable $e) {
                error_log("[ResRefill] err wid={$wid}: " . $e->getMessage());
            } finally {
                self::releaseLock($db, $wid);
            }
        }

        error_log("[ResRefill] run done processed={$processed} created={$createdTotal} skipped={$skipped}");
        return ['processed' => $processed, 'created_total' => $createdTotal, 'skipped' => $skipped];
    }

    /**
     * Atomarer Lock via feature_flags(resource_refill_lock).
     * Wir nutzen activated_at als TTL-Indikator: ist Lock aelter als TTL, gilt er als abgelaufen.
     */
    private static function acquireLock(Database $db, int $webappId): bool
    {
        $existing = $db->queryOne(
            "SELECT id, enabled, activated_at FROM feature_flags
             WHERE webapp_id = ? AND feature = 'resource_refill_lock' LIMIT 1",
            [$webappId]
        );
        $ttlSql = "DATE_SUB(NOW(), INTERVAL " . self::LOCK_TTL_HOURS . " HOUR)";
        if ($existing) {
            if ((int)$existing->enabled === 1 && strtotime((string)$existing->activated_at) > time() - self::LOCK_TTL_HOURS * 3600) {
                return false;
            }
            $db->execute(
                "UPDATE feature_flags SET enabled = 1, source = 'superadmin', activated_at = NOW()
                 WHERE id = ?",
                [$existing->id]
            );
            return true;
        }
        try {
            $db->execute(
                "INSERT INTO feature_flags (webapp_id, feature, enabled, source, activated_at)
                 VALUES (?, 'resource_refill_lock', 1, 'superadmin', NOW())",
                [$webappId]
            );
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function releaseLock(Database $db, int $webappId): void
    {
        try {
            $db->execute(
                "UPDATE feature_flags SET enabled = 0
                 WHERE webapp_id = ? AND feature = 'resource_refill_lock'",
                [$webappId]
            );
        } catch (\Throwable $e) {
            error_log("[ResRefill] release_lock err wid={$webappId}: " . $e->getMessage());
        }
    }
}
