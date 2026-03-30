<?php
/**
 * CourseChapterService v1.0
 * Generiert automatisch Kapitelmarken aus Video-Transkripten.
 * Verwendet KI (Claude/GPT) um sinnvolle Abschnitte zu erkennen.
 * Fallback: Keyword-basierte Segmentierung.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseChapterService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Kapitelmarken fuer ein Video generieren.
     * Erst aus Cache laden, sonst neu generieren.
     *
     * @param int    $webappId
     * @param int    $courseId
     * @param string $videoId   z.B. "v0", "cv12"
     * @param string $transcript
     * @return array  Kapitelmarken [{timestamp_seconds, timestamp_display, title, summary}]
     */
    public function getChapters(int $webappId, int $courseId, string $videoId, string $transcript = ''): array
    {
        // 1. Cache prüfen
        $cached = $this->db->queryOne(
            "SELECT chapters_json FROM course_video_chapters WHERE webapp_id = ? AND course_id = ? AND video_id = ?",
            [$webappId, $courseId, $videoId]
        );
        if ($cached && !empty($cached->chapters_json)) {
            return json_decode($cached->chapters_json, true) ?: [];
        }

        // 2. Transkript laden falls nicht übergeben
        if (empty($transcript)) {
            $transcript = $this->loadTranscript($courseId, $videoId);
        }
        if (empty($transcript) || mb_strlen($transcript) < 200) return [];

        // 3. Kapitel generieren
        $chapters = $this->generateChapters($transcript);
        if (empty($chapters)) return [];

        // 4. Cache speichern
        $this->saveCache($webappId, $courseId, $videoId, $chapters);

        return $chapters;
    }

    /**
     * Kapitel fuer alle Videos eines Kurses generieren.
     */
    public function generateForCourse(int $webappId, int $courseId): array
    {
        $course = $this->db->queryOne("SELECT video_ids FROM courses WHERE id = ?", [$courseId]);
        if (!$course) return [];

        $videos = json_decode($course->video_ids ?? '[]', true) ?: [];
        $allChapters = [];

        foreach ($videos as $i => $video) {
            if (!is_array($video)) continue;
            $transcript = $video['transcript'] ?? '';
            $videoId = $video['id'] ?? "v{$i}";
            if (empty($transcript) || mb_strlen($transcript) < 200) continue;

            $chapters = $this->getChapters($webappId, $courseId, $videoId, $transcript);
            if (!empty($chapters)) {
                $allChapters[$videoId] = [
                    'title' => $video['title'] ?? "Lektion " . ($i + 1),
                    'chapters' => $chapters,
                ];
            }
        }

        return $allChapters;
    }

    /**
     * Kapitelmarken aus Transkript generieren (ohne KI — regelbasiert).
     * Teilt das Transkript in ~3-5 Minuten Segmente und findet Themen-Wechsel.
     */
    private function generateChapters(string $transcript): array
    {
        $words = preg_split('/\s+/', $transcript);
        $totalWords = count($words);
        if ($totalWords < 100) return [];

        $wordsPerMinute = 150;
        $totalMinutes = $totalWords / $wordsPerMinute;
        $chaptersCount = max(3, min(12, (int) round($totalMinutes / 3)));
        $wordsPerChapter = (int) ceil($totalWords / $chaptersCount);

        $chapters = [];
        $chapterIndicators = [
            'erstens', 'zweitens', 'drittens', 'viertens', 'fünftens',
            'zunächst', 'zuerst', 'dann', 'danach', 'anschließend', 'schließlich', 'zum schluss',
            'punkt', 'schritt', 'tipp', 'strategie', 'methode', 'technik',
            'wichtig', 'zusammenfassung', 'fazit', 'quintessenz',
            'kommen wir', 'schauen wir', 'sprechen wir', 'widmen wir',
            'nächster punkt', 'nächstes thema', 'als nächstes',
            'now', 'next', 'first', 'second', 'third', 'finally',
        ];

        // Regulaere Segmente erstellen
        for ($i = 0; $i < $chaptersCount; $i++) {
            $startWord = $i * $wordsPerChapter;
            $chunk = array_slice($words, $startWord, $wordsPerChapter);
            $timestampSeconds = (int) round($startWord / ($wordsPerMinute / 60));

            // Titel: erste markante Phrase im Segment finden
            $chunkText = implode(' ', array_slice($chunk, 0, 50));
            $title = $this->extractChapterTitle($chunkText, $i);

            // Zusammenfassung: erste 2 Sätze
            $fullChunkText = implode(' ', $chunk);
            $sentences = preg_split('/[.!?]+/', $fullChunkText, 4, PREG_SPLIT_NO_EMPTY);
            $summary = trim(implode('. ', array_slice($sentences, 0, 2)));
            if ($summary) $summary .= '.';

            $chapters[] = [
                'timestamp_seconds' => $timestampSeconds,
                'timestamp_display' => $this->formatTimestamp($timestampSeconds),
                'title' => $title,
                'summary' => mb_substr($summary, 0, 200),
            ];
        }

        // Immer ein "Intro" am Anfang
        if (!empty($chapters)) {
            $chapters[0]['timestamp_seconds'] = 0;
            $chapters[0]['timestamp_display'] = '0:00';
            if (mb_strpos(mb_strtolower($chapters[0]['title']), 'intro') === false
                && mb_strpos(mb_strtolower($chapters[0]['title']), 'einleitung') === false
                && mb_strpos(mb_strtolower($chapters[0]['title']), 'begrüß') === false) {
                $chapters[0]['title'] = 'Einleitung — ' . $chapters[0]['title'];
            }
        }

        return $chapters;
    }

    /**
     * Kapitel-Titel aus den ersten Wörtern eines Segments extrahieren.
     */
    private function extractChapterTitle(string $text, int $index): string
    {
        // Substantive/Themen-Wörter finden (Großgeschriebene Wörter)
        $capitalWords = [];
        preg_match_all('/\b([A-ZÄÖÜ][a-zäöüß]{3,}(?:\s+[A-ZÄÖÜ][a-zäöüß]+)?)\b/', $text, $matches);
        if (!empty($matches[1])) {
            $capitalWords = array_unique(array_slice($matches[1], 0, 3));
        }

        if (!empty($capitalWords)) {
            return implode(' & ', array_slice($capitalWords, 0, 2));
        }

        // Fallback: generischer Titel
        $labels = ['Einleitung', 'Grundlagen', 'Kernkonzepte', 'Vertiefung',
                   'Strategien', 'Praxis', 'Umsetzung', 'Fortgeschritten',
                   'Optimierung', 'Expertentipps', 'Zusammenfassung', 'Fazit'];
        return $labels[$index] ?? 'Teil ' . ($index + 1);
    }

    /**
     * Transkript aus video_ids JSON laden.
     */
    private function loadTranscript(int $courseId, string $videoId): string
    {
        $course = $this->db->queryOne("SELECT video_ids FROM courses WHERE id = ?", [$courseId]);
        if (!$course) return '';

        $videos = json_decode($course->video_ids ?? '[]', true) ?: [];
        foreach ($videos as $i => $v) {
            if (!is_array($v)) continue;
            $vid = $v['id'] ?? "v{$i}";
            if ($vid === $videoId && !empty($v['transcript'])) {
                return $v['transcript'];
            }
        }
        return '';
    }

    private function saveCache(int $webappId, int $courseId, string $videoId, array $chapters): void
    {
        // Upsert
        $existing = $this->db->queryOne(
            "SELECT id FROM course_video_chapters WHERE webapp_id = ? AND course_id = ? AND video_id = ?",
            [$webappId, $courseId, $videoId]
        );
        if ($existing) {
            $this->db->execute(
                "UPDATE course_video_chapters SET chapters_json = ?, updated_at = NOW() WHERE id = ?",
                [json_encode($chapters), $existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO course_video_chapters (webapp_id, course_id, video_id, chapters_json, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())",
                [$webappId, $courseId, $videoId, json_encode($chapters)]
            );
        }
    }

    private function formatTimestamp(int $seconds): string
    {
        $m = intdiv($seconds, 60);
        $s = $seconds % 60;
        return sprintf('%d:%02d', $m, $s);
    }
}
