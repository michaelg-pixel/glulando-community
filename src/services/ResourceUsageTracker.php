<?php
/**
 * glulando.de — ResourceUsageTracker v1.0
 *
 * Stufe-3 Tracking-Hook: scannt Post-/Kommentar-Texte auf /resources/{id}
 * Links und aktualisiert last_linked_at + link_count via AntiHallucinationGuard.
 *
 * Idempotent, fail-safe (kein Exception-Throw). Wird aufgerufen aus:
 *   - CommunityAutoPostController::insertPost (KI-Auto-Posts)
 *   - FakeMemberCronService (Experten-Posts/Kommentare)
 *   - PostController::store (manuelle Member-Posts)
 *
 * Vorteil als separater Service: weniger Risiko grosse Controller-Files anzufassen.
 */

namespace Glulando\Services;

class ResourceUsageTracker
{
    /** Track-Hook fuer einen gerade gespeicherten Post/Kommentar. */
    public static function track(int $webappId, string $text): void
    {
        if ($webappId <= 0 || $text === '') return;
        try {
            AntiHallucinationGuard::recordUsageInText($webappId, $text);
        } catch (\Throwable $e) {
            error_log("[ResUsage] track err wid={$webappId}: " . $e->getMessage());
        }
    }

    /** Batch-Track fuer mehrere Texte (z.B. nach Bulk-Insert). */
    public static function trackBatch(int $webappId, array $texts): void
    {
        if ($webappId <= 0 || empty($texts)) return;
        foreach ($texts as $t) {
            if (!is_string($t) || $t === '') continue;
            self::track($webappId, $t);
        }
    }
}
