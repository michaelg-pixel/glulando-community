<?php
/**
 * glulando.de — VideoWatchBilling v1.1
 * Credits abrechnen wenn Member ein Kurs-Video schauen.
 * EINMALIG pro Video pro User (nicht täglich).
 * Credits gehen vom Admin-Konto (webapp_credits) ab.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class VideoWatchBilling
{
    /**
     * 1 Credit pro Video pro User — einmalig, nie doppelt.
     */
    public static function chargeIfNeeded(int $webappId, int $userId, string $videoId, int $courseId = 0): array
    {
        $db = Database::getInstance();

        // Bereits jemals abgerechnet für diesen User + Video?
        $existing = $db->queryOne(
            "SELECT id FROM video_watch_log WHERE webapp_id = ? AND user_id = ? AND video_id = ?",
            [$webappId, $userId, $videoId]
        );
        if ($existing) {
            return ['charged' => false, 'credits' => 0, 'reason' => 'already_charged'];
        }

        // Credit-Kosten ermitteln
        $costRow = $db->queryOne(
            "SELECT credits_required FROM credit_costs WHERE feature_key = 'video_watch' AND active = 1"
        );
        $cost = (int) ($costRow->credits_required ?? 1);
        if ($cost <= 0) {
            return ['charged' => false, 'credits' => 0, 'reason' => 'free'];
        }

        // Admin-Credits prüfen
        $creditRow = $db->queryOne(
            "SELECT balance FROM webapp_credits WHERE webapp_id = ?",
            [$webappId]
        );
        $balance = (int) ($creditRow->balance ?? 0);

        if ($balance < $cost) {
            // Loggen aber nicht chargen
            $db->execute(
                "INSERT IGNORE INTO video_watch_log (webapp_id, user_id, video_id, course_id, watch_date, credits_charged, charged_to) VALUES (?, ?, ?, ?, CURDATE(), 0, 'admin')",
                [$webappId, $userId, $videoId, $courseId]
            );
            return ['charged' => false, 'credits' => 0, 'reason' => 'insufficient_credits'];
        }

        // Credits abbuchen
        $db->execute(
            "UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ? WHERE webapp_id = ?",
            [$cost, $cost, $webappId]
        );

        $newBalance = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);

        // Transaktion loggen
        $db->execute(
            "INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after, created_at) VALUES (?, ?, 'usage', ?, 'video_watch', ?, ?, NOW())",
            [$webappId, $userId, -$cost, "Video-Wiedergabe (Video #{$videoId})", (int) $newBalance->balance]
        );

        // Watch-Log (einmalig)
        $db->execute(
            "INSERT IGNORE INTO video_watch_log (webapp_id, user_id, video_id, course_id, watch_date, credits_charged, charged_to) VALUES (?, ?, ?, ?, CURDATE(), ?, 'admin')",
            [$webappId, $userId, $videoId, $courseId, $cost]
        );

        return ['charged' => true, 'credits' => $cost, 'balance' => (int) $newBalance->balance];
    }
}
