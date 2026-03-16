<?php
/**
 * glulando — Pipeline Transcript Patch v1.0
 * Wird von CourseGeneratorPipeline nach saveCourseToDb aufgerufen.
 * Speichert die KI-Skripte als Transkripte in courses.video_ids (Objekt-Format).
 *
 * Bei KI-generierten Kursen IST das Skript das Transkript — kein Whisper noetig.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PipelineTranscriptPatch
{
    /**
     * Konvertiert Integer video_ids zu Objekt-Array mit Transkripten.
     * @param int $courseId  Die Kurs-ID
     * @param array $chapterResults  Die Pipeline-Ergebnisse mit 'script', 'title', etc.
     */
    public static function apply(int $courseId, array $chapterResults): void
    {
        $db = Database::getInstance();
        $course = $db->queryOne("SELECT video_ids FROM courses WHERE id = ?", [$courseId]);
        if (!$course) return;

        $videoIds = json_decode($course->video_ids ?? '[]', true) ?: [];
        if (empty($videoIds)) return;

        // Lade Videos aus course_videos
        $videoRows = $db->query(
            "SELECT id, title, video_url, description, sort_order FROM course_videos WHERE course_id = ? ORDER BY sort_order ASC",
            [$courseId]
        );

        $objectArray = [];
        foreach ($videoRows as $i => $row) {
            $script = $chapterResults[$i]['script'] ?? '';
            $objectArray[] = [
                'id' => 'v' . $row->id,
                'db_id' => (int) $row->id,
                'title' => $row->title,
                'video_url' => $row->video_url ?? '',
                'description' => $row->description ?? '',
                'is_free_preview' => $i === 0,
                'transcript' => $script,
            ];
        }

        if (!empty($objectArray)) {
            $db->execute("UPDATE courses SET video_ids = ? WHERE id = ?", [json_encode($objectArray), $courseId]);
        }
    }
}
