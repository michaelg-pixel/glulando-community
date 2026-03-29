<?php
/**
 * glulando.de — CourseRewardSync Service v1.0
 * Synchronisiert gamification_points auf Kursen mit gamification_rewards.
 * Wenn Admin Punkte setzt → Reward wird automatisch erstellt/aktualisiert.
 * Wenn Punkte auf 0 → Reward wird deaktiviert.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class CourseRewardSync
{
    /**
     * Nach Kurs-Create/Update aufrufen.
     * Erstellt/aktualisiert automatisch den passenden Reward.
     */
    public static function sync(int $webappId, int $courseId, int $points, string $courseTitle, ?string $thumbnailUrl = null): void
    {
        $db = Database::getInstance();

        // Bestehenden Reward für diesen Kurs suchen
        $existing = $db->queryOne(
            "SELECT id, status FROM gamification_rewards
             WHERE webapp_id = ? AND reward_type = 'course' AND reward_reference_id = ?",
            [$webappId, $courseId]
        );

        if ($points > 0) {
            $rewardTitle = $courseTitle;
            if ($existing) {
                // Reward aktualisieren
                $db->execute(
                    "UPDATE gamification_rewards
                     SET title = ?, points_cost = ?, image_url = ?, status = 'active'
                     WHERE id = ?",
                    [$rewardTitle, $points, $thumbnailUrl, $existing->id]
                );
            } else {
                // Neuen Reward erstellen
                $db->insert(
                    "INSERT INTO gamification_rewards
                     (webapp_id, title, description, points_cost, reward_type, reward_reference_id, image_url, status, sort_order)
                     VALUES (?, ?, ?, ?, 'course', ?, ?, 'active', 0)",
                    [
                        $webappId,
                        $rewardTitle,
                        "Schalte den Kurs \"{$courseTitle}\" mit Punkten frei.",
                        $points,
                        $courseId,
                        $thumbnailUrl
                    ]
                );
            }

            // Kurs access_level auf premium setzen wenn nötig
            $course = $db->queryOne("SELECT access_level FROM courses WHERE id = ?", [$courseId]);
            if ($course && $course->access_level !== 'premium') {
                $db->execute(
                    "UPDATE courses SET access_level = 'premium' WHERE id = ?",
                    [$courseId]
                );
            }
        } else {
            // Punkte = 0 → Reward deaktivieren (nicht löschen wegen bestehender Redemptions)
            if ($existing) {
                $db->execute(
                    "UPDATE gamification_rewards SET status = 'inactive' WHERE id = ?",
                    [$existing->id]
                );
            }
        }
    }
}
