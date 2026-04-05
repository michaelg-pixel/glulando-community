<?php
/**
 * PipelineToolGeneratorPatch v1.0
 * Wird nach erfolgreicher Kurs-Pipeline aufgerufen.
 * Generiert automatisch Bonus-Tools fuer den neuen Kurs.
 *
 * Aufruf: PipelineToolGeneratorPatch::run($courseId, $webappId);
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PipelineToolGeneratorPatch
{
    /**
     * Tools fuer einen frisch generierten Kurs erstellen.
     * Prueift ob bereits Tools existieren und generiert nur wenn keine da sind.
     *
     * @return array{ideas: int, built: int, skipped: bool}
     */
    public static function run(int $courseId, int $webappId): array
    {
        $db = Database::getInstance();

        // Schon Tools vorhanden? Skip
        $existing = $db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_tools WHERE course_id = ? AND webapp_id = ?",
            [$courseId, $webappId]
        );
        if ($existing && (int)$existing->cnt > 0) {
            return ['ideas' => 0, 'built' => 0, 'skipped' => true];
        }

        // Kurs muss existieren
        $course = $db->queryOne("SELECT id, title FROM courses WHERE id = ?", [$courseId]);
        if (!$course) {
            return ['ideas' => 0, 'built' => 0, 'skipped' => true];
        }

        try {
            $svc = new CourseToolGeneratorService();
            $result = $svc->generateForCourse($courseId, $webappId);

            error_log("PipelineToolGen: Kurs #{$courseId} — {$result['ideas']} Ideen, {$result['built']} gebaut");

            return [
                'ideas' => $result['ideas'] ?? 0,
                'built' => $result['built'] ?? 0,
                'skipped' => false,
            ];
        } catch (\Throwable $e) {
            error_log("PipelineToolGen Fehler: " . $e->getMessage());
            return ['ideas' => 0, 'built' => 0, 'skipped' => false, 'error' => $e->getMessage()];
        }
    }
}
