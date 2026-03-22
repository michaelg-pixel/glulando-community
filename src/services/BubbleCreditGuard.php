<?php
/**
 * glulando.de — Bubble Credit Guard v1.3
 * v1.3: FIX — chat_messages hat agent_key, nicht chat_type (SQL Error 1054)
 * v1.2: webapp_settings Key-Value Query korrekt
 * v1.1: Free-Tier admin-konfigurierbar (Default: 3)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class BubbleCreditGuard
{
    private Database $db;
    private CreditService $credits;

    private const DEFAULT_FREE_MESSAGES = 3;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
    }

    private function getFreeTierLimit(int $webappId): int
    {
        try {
            $row = $this->db->queryOne(
                "SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'bubble_free_messages_day'",
                [$webappId]
            );
            if ($row && $row->setting_value !== null) {
                return max(0, min(10, (int) $row->setting_value));
            }
        } catch (\Throwable $e) {}
        return self::DEFAULT_FREE_MESSAGES;
    }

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
     * Heutige User-Nachrichten zaehlen.
     * Primaer: coaching_messages (Bubble-Sessions).
     * Fallback: chat_messages (alter Chat, Spalte = agent_key).
     */
    public function getMessageCountToday(int $userId, int $webappId): int
    {
        // Primaer: coaching_messages mit session_type = 'bubble'
        $row = $this->db->queryOne(
            "SELECT COUNT(*) as cnt
             FROM coaching_messages cm
             JOIN coaching_sessions cs ON cs.id = cm.session_id
             WHERE cs.member_id = ? AND cs.webapp_id = ? AND cs.session_type = 'bubble'
               AND cm.is_ai_generated = 0 AND cm.is_test_mode = 0
               AND DATE(cm.created_at) = CURDATE()",
            [$userId, $webappId]
        );

        $count = (int) ($row->cnt ?? 0);

        // Fallback: chat_messages (agent_key = 'coach', NICHT chat_type!)
        if ($count === 0) {
            try {
                $row2 = $this->db->queryOne(
                    "SELECT COUNT(*) as cnt FROM chat_messages
                     WHERE user_id = ? AND webapp_id = ? AND role = 'user' AND agent_key = 'coach'
                       AND DATE(created_at) = CURDATE()",
                    [$userId, $webappId]
                );
                $count = (int) ($row2->cnt ?? 0);
            } catch (\Throwable $e) {
                // Tabelle/Spalte existiert evtl. nicht — ignorieren
            }
        }

        return $count;
    }

    public function chargeIfNeeded(int $userId, int $webappId, string $description = ''): array
    {
        $check = $this->checkChatCost($userId, $webappId);

        if ($check['free']) {
            return ['charged' => false, 'cost' => 0, 'balance' => null, 'remaining_free' => $check['remaining_free']];
        }

        $cost = $check['cost'];

        $userBalance = $this->credits->getBalance($userId, $webappId);
        if ($userBalance >= $cost) {
            $newBalance = $this->credits->deduct($userId, $webappId, 'bubble_chat_message', $description ?: 'Bubble Chat');
            return ['charged' => true, 'cost' => $cost, 'balance' => $newBalance, 'source' => 'user', 'remaining_free' => 0];
        }

        $webappBalance = $this->credits->getWebappBalance($webappId);
        if ($webappBalance >= $cost) {
            $newBalance = $this->credits->deductWebapp($webappId, 'bubble_chat_message', $description ?: 'Bubble Chat Member');
            return ['charged' => true, 'cost' => $cost, 'balance' => $newBalance, 'source' => 'webapp', 'remaining_free' => 0];
        }

        return ['charged' => false, 'cost' => 0, 'balance' => 0, 'warning' => 'no_credits', 'remaining_free' => 0];
    }

    public function chargeForCacheHit(int $userId, int $webappId): array
    {
        $check = $this->checkChatCost($userId, $webappId);
        if ($check['free']) {
            return ['charged' => false, 'cost' => 0, 'was_free' => true];
        }
        return $this->chargeIfNeeded($userId, $webappId, 'Bubble Chat (cached)');
    }

    public function hasEnough(int $webappId, string $featureKey): bool
    {
        $cost = $this->credits->getCost($featureKey, $webappId);
        return $this->credits->webappHasCredits($webappId, $cost);
    }

    public function consume(int $webappId, string $featureKey, string $description = ''): bool
    {
        try {
            $this->credits->deductWebapp($webappId, $featureKey, $description);
            return true;
        } catch (\Throwable $e) { return false; }
    }
}
