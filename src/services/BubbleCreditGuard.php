<?php
/**
 * glulando.de — Bubble Credit Guard v1.1
 * v1.1: Free-Tier admin-konfigurierbar (Default: 3 statt 5)
 *       Revenue-optimiert: Admin entscheidet wie viel gratis.
 *       Cache-Hits kosten Credits (100% Marge statt 0 Revenue).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class BubbleCreditGuard
{
    private Database $db;
    private CreditService $credits;

    /** Default: 3 gratis/Tag (Admin kann auf 0-10 aendern) */
    private const DEFAULT_FREE_MESSAGES = 3;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
    }

    /**
     * Free-Tier Limit fuer eine WebApp laden.
     * Admin kann in webapp_settings ueberschreiben.
     */
    private function getFreeTierLimit(int $webappId): int
    {
        try {
            $row = $this->db->queryOne(
                "SELECT bubble_free_messages_day FROM webapp_settings WHERE webapp_id = ?",
                [$webappId]
            );
            if ($row && $row->bubble_free_messages_day !== null) {
                return max(0, min(10, (int) $row->bubble_free_messages_day));
            }
        } catch (\Throwable $e) {
            // Spalte existiert vielleicht noch nicht
        }
        return self::DEFAULT_FREE_MESSAGES;
    }

    /**
     * Pruefen ob diese Bubble-Nachricht Credits kostet.
     *
     * @return array{free: bool, cost: int, messages_today: int, remaining_free: int, free_limit: int}
     */
    public function checkChatCost(int $userId, int $webappId): array
    {
        $freeLimit = $this->getFreeTierLimit($webappId);
        $today = $this->getMessageCountToday($userId, $webappId);
        $isFree = $freeLimit > 0 && $today < $freeLimit;

        return [
            'free'           => $isFree,
            'cost'           => $isFree ? 0 : $this->credits->getCost('bubble_chat_message', $webappId),
            'messages_today' => $today,
            'remaining_free' => max(0, $freeLimit - $today),
            'free_limit'     => $freeLimit,
        ];
    }

    /**
     * Heutige User-Nachrichten in Bubble-Sessions zaehlen.
     */
    public function getMessageCountToday(int $userId, int $webappId): int
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) as cnt
             FROM coaching_messages cm
             JOIN coaching_sessions cs ON cs.id = cm.session_id
             WHERE cs.member_id = ? AND cs.webapp_id = ? AND cs.session_type = 'bubble'
               AND cm.is_ai_generated = 0 AND cm.is_test_mode = 0
               AND DATE(cm.created_at) = CURDATE()",
            [$userId, $webappId]
        );

        if ((int) ($row->cnt ?? 0) === 0) {
            $row2 = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM chat_messages
                 WHERE user_id = ? AND webapp_id = ? AND role = 'user' AND chat_type = 'coach'
                   AND DATE(created_at) = CURDATE()",
                [$userId, $webappId]
            );
            return (int) ($row2->cnt ?? 0);
        }

        return (int) ($row->cnt ?? 0);
    }

    /**
     * Credits abziehen falls noetig.
     * Revenue-optimiert: Erst User-Credits, dann WebApp-Credits.
     */
    public function chargeIfNeeded(int $userId, int $webappId, string $description = ''): array
    {
        $check = $this->checkChatCost($userId, $webappId);

        if ($check['free']) {
            return ['charged' => false, 'cost' => 0, 'balance' => null, 'remaining_free' => $check['remaining_free']];
        }

        $cost = $check['cost'];

        // Erst User-Credits
        $userBalance = $this->credits->getBalance($userId, $webappId);
        if ($userBalance >= $cost) {
            $newBalance = $this->credits->deduct($userId, $webappId, 'bubble_chat_message', $description ?: 'Bubble Chat');
            return ['charged' => true, 'cost' => $cost, 'balance' => $newBalance, 'source' => 'user', 'remaining_free' => 0];
        }

        // Dann WebApp-Credits (Admin-Pool)
        $webappBalance = $this->credits->getWebappBalance($webappId);
        if ($webappBalance >= $cost) {
            $newBalance = $this->credits->deductWebapp($webappId, 'bubble_chat_message', $description ?: 'Bubble Chat Member');
            return ['charged' => true, 'cost' => $cost, 'balance' => $newBalance, 'source' => 'webapp', 'remaining_free' => 0];
        }

        // Keine Credits — NICHT gratis durchlassen, sondern blocken
        return ['charged' => false, 'cost' => 0, 'balance' => 0, 'warning' => 'no_credits', 'remaining_free' => 0];
    }

    /**
     * Credits fuer Cache-Hit abziehen.
     * Cache spart UNS API-Kosten, nicht dem User Credits.
     */
    public function chargeForCacheHit(int $userId, int $webappId): array
    {
        // Free-Tier gilt auch fuer Cache-Hits
        $check = $this->checkChatCost($userId, $webappId);

        if ($check['free']) {
            return ['charged' => false, 'cost' => 0, 'was_free' => true];
        }

        // Normaler Credit-Abzug wie bei jeder Nachricht
        return $this->chargeIfNeeded($userId, $webappId, 'Bubble Chat (cached)');
    }

    /**
     * Pruefen ob WebApp genug Credits hat.
     */
    public function hasEnough(int $webappId, string $featureKey): bool
    {
        $cost = $this->credits->getCost($featureKey, $webappId);
        return $this->credits->webappHasCredits($webappId, $cost);
    }

    /**
     * WebApp-Credits fuer ein Feature abziehen.
     */
    public function consume(int $webappId, string $featureKey, string $description = ''): bool
    {
        try {
            $this->credits->deductWebapp($webappId, $featureKey, $description);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
