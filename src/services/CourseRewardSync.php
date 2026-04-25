<?php
/**
 * glulando.de — CourseRewardSync Service v1.1
 * v1.1: Beschreibung wird vom Kurs uebernommen (statt generischem Text)
 *       UPDATE setzt jetzt auch description (war vorher nur INSERT)
 * v1.0: Synchronisiert gamification_points auf Kursen mit gamification_rewards.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class CourseRewardSync
{
    /**
     * Nach Kurs-Create/Update aufrufen.
     * Erstellt/aktualisiert automatisch den passenden Reward.
     */
    public static function sync(
        int $webappId,
        int $courseId,
        int $points,
        string $courseTitle,
        ?string $thumbnailUrl = null,
        ?string $courseDescription = null
    ): void {
        $db = Database::getInstance();

        // Bestehenden Reward für diesen Kurs suchen
        $existing = $db->queryOne(
            "SELECT id, status FROM gamification_rewards
             WHERE webapp_id = ? AND reward_type = 'course' AND reward_reference_id = ?",
            [$webappId, $courseId]
        );

        if ($points > 0) {
            // Beschreibung: Kurs-Beschreibung bevorzugen, sonst Fallback-Text
            $description = trim($courseDescription ?? '');
            if ($description === '') {
                $description = "Schalte den Kurs \"{$courseTitle}\" mit Punkten frei.";
            }

            if ($existing) {
                // Reward aktualisieren — inkl. description
                $db->execute(
                    "UPDATE gamification_rewards
                     SET title = ?, description = ?, points_cost = ?, image_url = ?, status = 'active'
                     WHERE id = ?",
                    [$courseTitle, $description, $points, $thumbnailUrl, $existing->id]
                );
            } else {
                // Neuen Reward erstellen
                $db->insert(
                    "INSERT INTO gamification_rewards
                     (webapp_id, title, description, points_cost, reward_type, reward_reference_id, image_url, status, sort_order)
                     VALUES (?, ?, ?, ?, 'course', ?, ?, 'active', 0)",
                    [$webappId, $courseTitle, $description, $points, $courseId, $thumbnailUrl]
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
