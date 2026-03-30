<?php
/**
 * glulando — Pipeline Transcript Patch v1.1
 * v1.1: Speichert KI-Skripte auch in course_videos.transcript (relationale Tabelle)
 * v1.0: Speicherte nur in courses.video_ids JSON
 *
 * Bei KI-generierten Kursen IST das Skript das Transkript — kein Whisper noetig.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PipelineTranscriptPatch
{
    public static function apply(int $courseId, array $chapterResults): void
    {
        $db = Database::getInstance();
        $course = $db->queryOne("SELECT video_ids FROM courses WHERE id = ?", [$courseId]);
        if (!$course) return;

        // ─── 1. Relationale Tabelle: course_videos.transcript updaten ───
        $videoRows = $db->query(
            "SELECT id, title, video_url, description, sort_order FROM course_videos WHERE course_id = ? ORDER BY sort_order ASC",
            [$courseId]
        );

        $objectArray = [];
        foreach ($videoRows as $i => $row) {
            $script = $chapterResults[$i]['script'] ?? '';

            // course_videos.transcript direkt updaten
            if (!empty($script)) {
                $db->execute(
                    "UPDATE course_videos SET transcript = ? WHERE id = ?",
                    [$script, $row->id]
                );
            }

            // JSON-Objekt fuer courses.video_ids (Backward-Compat)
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

        // ─── 2. JSON-Fallback in courses.video_ids pflegen ───
        if (!empty($objectArray)) {
            $db->execute("UPDATE courses SET video_ids = ? WHERE id = ?", [json_encode($objectArray), $courseId]);
        }
    }
}
