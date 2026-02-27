<?php
/**
 * glulando.de — Credit Service
 * Zentrale Credit-Verwaltung: Prüfen, Abziehen, Aufladen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CreditService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Aktuelles Credit-Guthaben eines Users.
     */
    public function getBalance(int $userId, int $webappId): int
    {
        $row = $this->db->queryOne(
            "SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        return (int) ($row->balance ?? 0);
    }

    /**
     * Prüft ob genug Credits vorhanden sind.
     */
    public function hasCredits(int $userId, int $webappId, int $required): bool
    {
        return $this->getBalance($userId, $webappId) >= $required;
    }

    /**
     * Credit-Kosten für ein Feature abrufen.
     */
    public function getCost(string $featureKey): int
    {
        $row = $this->db->queryOne(
            "SELECT credits_required FROM credit_costs WHERE feature_key = ?",
            [$featureKey]
        );
        return (int) ($row->credits_required ?? 1);
    }

    /**
     * Credits abziehen + Transaction loggen.
     *
     * @return int Neues Guthaben nach Abzug
     * @throws \RuntimeException Wenn nicht genug Credits
     */
    public function deduct(int $userId, int $webappId, string $featureKey, string $description = ''): int
    {
        $cost = $this->getCost($featureKey);
        $balance = $this->getBalance($userId, $webappId);

        if ($balance < $cost) {
            throw new \RuntimeException("Nicht genug Credits. Benötigt: {$cost}, Vorhanden: {$balance}");
        }

        $newBalance = $balance - $cost;

        // Atomares Update
        $this->db->execute(
            "UPDATE user_credits SET balance = balance - ?, total_used = total_used + ? 
             WHERE user_id = ? AND webapp_id = ? AND balance >= ?",
            [$cost, $cost, $userId, $webappId, $cost]
        );

        // Transaction Log
        $this->db->insert(
            "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, balance_after, created_at)
             VALUES (?, ?, ?, 'usage', ?, ?, NOW())",
            [$userId, $webappId, -$cost, $description ?: "Nutzung: {$featureKey}", $newBalance]
        );

        return $newBalance;
    }

    /**
     * Credits gutschreiben (Kauf, Bonus, Admin).
     */
    public function add(int $userId, int $webappId, int $amount, string $type, string $description = ''): int
    {
        $this->db->execute(
            "INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used)
             VALUES (?, ?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE balance = balance + ?, total_purchased = total_purchased + ?",
            [$userId, $webappId, $amount, $amount, $amount, $amount]
        );

        $newBalance = $this->getBalance($userId, $webappId);

        $this->db->insert(
            "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, balance_after, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$userId, $webappId, $amount, $type, $description, $newBalance]
        );

        return $newBalance;
    }
}
