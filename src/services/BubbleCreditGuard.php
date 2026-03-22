<?php
/**
 * glulando.de — Bubble Credit Guard v1.0
 * Free-Tier Logik: 5 Nachrichten/Tag kostenlos, danach Credits.
 * Wird vom BubbleChatController und routes-bubble-enhanced.php genutzt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class BubbleCreditGuard
{
    private Database $db;
    private CreditService $credits;

    private const FREE_MESSAGES_PER_DAY = 5;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
    }

    /**
     * Pruefen ob diese Bubble-Nachricht Credits kostet.
     * Erste 5 Nachrichten/Tag sind kostenlos.
     *
     * @return array{free: bool, cost: int, messages_today: int, remaining_free: int}
     */
    public function checkChatCost(int $userId, int $webappId): array
    {
        $today = $this->getMessageCountToday($userId, $webappId);
        $isFree = $today < self::FREE_MESSAGES_PER_DAY;

        return [
            'free'           => $isFree,
            'cost'           => $isFree ? 0 : $this->credits->getCost('bubble_chat_message', $webappId),
            'messages_today' => $today,
            'remaining_free' => max(0, self::FREE_MESSAGES_PER_DAY - $today),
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

        // Fallback: chat_messages Tabelle (alter Chat)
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
     * Credits abziehen falls noetig. Returnt neuen Balance oder wirft Exception.
     * Nutzt WebApp-Credits (Admin-Pool) fuer Member-Nachrichten.
     */
    public function chargeIfNeeded(int $userId, int $webappId, string $description = ''): array
    {
        $check = $this->checkChatCost($userId, $webappId);

        if ($check['free']) {
            return ['charged' => false, 'cost' => 0, 'balance' => null, 'remaining_free' => $check['remaining_free']];
        }

        $cost = $check['cost'];

        // Erst User-Credits pruefen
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

        // Keine Credits — Nachricht trotzdem erlauben aber warnen
        return ['charged' => false, 'cost' => 0, 'balance' => 0, 'warning' => 'no_credits', 'remaining_free' => 0];
    }

    /**
     * Pruefen ob WebApp genug Credits fuer ein Feature hat.
     * Wrapper fuer einheitliche API.
     */
    public function hasEnough(int $webappId, string $featureKey): bool
    {
        $cost = $this->credits->getCost($featureKey, $webappId);
        return $this->credits->webappHasCredits($webappId, $cost);
    }

    /**
     * WebApp-Credits fuer ein Feature abziehen.
     * Wrapper mit Error-Handling.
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
