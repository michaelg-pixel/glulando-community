<?php
/**
 * glulando.de — VideoWatchBilling v1.0
 * Credits abrechnen wenn Member ein Kurs-Video schauen.
 * Wird 1x pro Video pro Tag pro User abgerechnet.
 * Credits gehen vom Admin-Konto ab (Bunny kostet den Plattform-Betreiber).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class VideoWatchBilling
{
    /**
     * Prüfe ob dieses Video heute schon abgerechnet wurde.
     * Falls nein: Credits abbuchen + loggen.
     * Gibt ['charged' => bool, 'credits' => int] zurück.
     */
    public static function chargeIfNeeded(int $webappId, int $userId, string $videoId, int $courseId = 0): array
    {
        $db = Database::getInstance();
        $today = date('Y-m-d');

        // Bereits heute abgerechnet?
        $existing = $db->queryOne(
            "SELECT id FROM video_watch_log WHERE webapp_id = ? AND user_id = ? AND video_id = ? AND watch_date = ?",
            [$webappId, $userId, $videoId, $today]
        );
        if ($existing) {
            return ['charged' => false, 'credits' => 0, 'reason' => 'already_charged_today'];
        }

        // Credit-Kosten ermitteln
        $costRow = $db->queryOne(
            "SELECT credits_required FROM credit_costs WHERE feature_key = 'video_watch' AND active = 1"
        );
        $cost = (int)($costRow->credits_required ?? 1);
        if ($cost <= 0) {
            return ['charged' => false, 'credits' => 0, 'reason' => 'free'];
        }

        // Admin-Credits prüfen
        $creditRow = $db->queryOne(
            "SELECT balance FROM webapp_credits WHERE webapp_id = ?",
            [$webappId]
        );
        $balance = (int)($creditRow->balance ?? 0);

        if ($balance < $cost) {
            // Nicht genug Credits — trotzdem loggen (0 charged) damit wir tracken
            $db->insert(
                "INSERT INTO video_watch_log (webapp_id, user_id, video_id, course_id, watch_date, credits_charged, charged_to) VALUES (?, ?, ?, ?, ?, 0, 'admin')",
                [$webappId, $userId, $videoId, $courseId, $today]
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
        $db->insert(
            "INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after, created_at) VALUES (?, ?, 'usage', ?, 'video_watch', ?, ?, NOW())",
            [$webappId, $userId, -$cost, "Video-Wiedergabe (Video #{$videoId})", (int)$newBalance->balance]
        );

        // Watch-Log
        $db->insert(
            "INSERT INTO video_watch_log (webapp_id, user_id, video_id, course_id, watch_date, credits_charged, charged_to) VALUES (?, ?, ?, ?, ?, ?, 'admin')",
            [$webappId, $userId, $videoId, $courseId, $today, $cost]
        );

        return ['charged' => true, 'credits' => $cost, 'balance' => (int)$newBalance->balance];
    }
}
