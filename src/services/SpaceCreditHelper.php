<?php
/**
 * glulando.de — Space Credit Helper v1.0
 * 
 * Logik: Bezahlte Spaces (access_type = 'paid') = alles inklusive, keine Credits.
 * Kostenlose Spaces = Credits werden wie gewohnt abgerechnet.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceCreditHelper
{
    /**
     * Prueft ob ein Post in einem bezahlten Space liegt.
     * Wenn ja, sollen KI-Antworten KEINE Credits kosten.
     */
    public static function isPaidSpace(int $postId): bool
    {
        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT cs.access_type FROM posts p
             JOIN community_spaces cs ON cs.id = p.space_id
             WHERE p.id = ? AND p.space_id IS NOT NULL",
            [$postId]
        );
        return $row && $row->access_type === 'paid';
    }

    /**
     * Prueft ob ein Space direkt bezahlt ist.
     */
    public static function isSpacePaid(int $spaceId): bool
    {
        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT access_type FROM community_spaces WHERE id = ?",
            [$spaceId]
        );
        return $row && $row->access_type === 'paid';
    }

    /**
     * Credits pruefen und abziehen — nur wenn KEIN paid Space.
     * Gibt true zurueck wenn alles ok (entweder paid oder Credits reichen).
     * Gibt false zurueck wenn Credits nicht reichen.
     */
    public static function chargeIfNeeded(int $webappId, int $postId, string $creditSlug, string $description): bool
    {
        // Paid Space = kostenlos
        if (self::isPaidSpace($postId)) return true;

        // Normaler/kostenloser Space = Credits abziehen
        $credits = new CreditService();
        $cost = $credits->getCost($creditSlug, $webappId) ?: 1;

        if (!$credits->webappHasCredits($webappId, $cost)) return false;

        try {
            $credits->deductWebapp($webappId, $creditSlug, $description);
        } catch (\Throwable $e) {
            error_log("SpaceCreditHelper charge: " . $e->getMessage());
            return false;
        }
        return true;
    }

    /**
     * Nur Credit-Check ohne Abzug.
     */
    public static function canAfford(int $webappId, int $postId, string $creditSlug): bool
    {
        if (self::isPaidSpace($postId)) return true;

        $credits = new CreditService();
        $cost = $credits->getCost($creditSlug, $webappId) ?: 1;
        return $credits->webappHasCredits($webappId, $cost);
    }
}
