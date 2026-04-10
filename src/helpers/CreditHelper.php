<?php
/**
 * glulando.de — Credit Helper v1.0
 * Einfache statische Methoden fuer Credit-Check und -Abzug.
 */

namespace Glulando\Helpers;

use Glulando\Core\Database;

class CreditHelper
{
    public static function check(int $webappId, int $amount): bool
    {
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
        return $row && (int) $row->balance >= $amount;
    }

    public static function balance(int $webappId): int
    {
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
        return $row ? (int) $row->balance : 0;
    }

    public static function deduct(int $webappId, int $amount, string $featureKey, string $description = ''): bool
    {
        $db = Database::getInstance();
        $bal = self::balance($webappId);
        if ($bal < $amount) return false;

        $db->execute("UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?", [$amount, $webappId]);
        $db->insert(
            "INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, description, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, ?, NOW())",
            [$webappId, -$amount, $featureKey, $description, $bal - $amount]
        );
        return true;
    }
}
