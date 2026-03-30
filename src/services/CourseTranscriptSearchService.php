<?php
/**
 * CourseTranscriptSearchService v1.0
 * Durchsucht Kurs-Transkripte nach Themen/Keywords.
 * Gibt passende Stellen mit Timestamps zurueck.
 *
 * Strategie:
 * 1. Alle Transkripte des Kurses (oder aller Kurse) laden
 * 2. Transkript in Segmente aufteilen (je ~60 Sekunden)
 * 3. Keyword-Match + optional KI-Ranking
 * 4. Timestamps aus Wort-Position schaetzen
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseTranscriptSearchService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Alle Kurs-Transkripte eines Users durchsuchen.
     *
     * @param int    $webappId
     * @param string $query     Suchbegriff(e)
     * @param int|null $courseId  Optional: nur in einem Kurs suchen
     * @param int    $limit     Max Ergebnisse
     * @return array  Treffer mit Video-Info + geschaetztem Timestamp
     */
    public function search(int $webappId, string $query, ?int $courseId = null, int $limit = 5): array
    {
        $query = trim($query);
        if (empty($query) || mb_strlen($query) < 2) return [];

        // Keywords extrahieren (Stoppwoerter entfernen)
        $keywords = $this->extractKeywords($query);
        if (empty($keywords)) return [];

        // Transkripte laden
        $transcripts = $this->loadTranscripts($webappId, $courseId);
        if (empty($transcripts)) return [];

        $results = [];

        foreach ($transcripts as $item) {
            $transcript = $item['transcript'];
            if (empty($transcript) || mb_strlen($transcript) < 20) continue;

            // Transkript in Segmente aufteilen (~200 Woerter = ~60-90 Sekunden)
            $segments = $this->segmentTranscript($transcript, 200);

            foreach ($segments as $seg) {
                $score = $this->scoreSegment($seg['text'], $keywords);
                if ($score <= 0) continue;

                $results[] = [
                    'course_id' => $item['course_id'],
                    'course_title' => $item['course_title'],
                    'module_title' => $item['module_title'],
                    'lesson_title' => $item['lesson_title'],
                    'video_url' => $item['video_url'],
                    'video_id' => $item['video_id'],
                    'timestamp_seconds' => $seg['estimated_seconds'],
                    'timestamp_display' => $this->formatTimestamp($seg['estimated_seconds']),
                    'snippet' => $this->extractSnippet($seg['text'], $keywords),
                    'score' => $score,
                ];
            }
        }

        // Nach Score sortieren, beste zuerst
        usort($results, fn($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($results, 0, $limit);
    }

    /**
     * Transkripte aus course_videos oder video_ids JSON laden.
     */
    private function loadTranscripts(int $webappId, ?int $courseId): array
    {
        $items = [];

        // 1) Aus course_videos (relationale Tabellen)
        $sql = "SELECT cv.id as video_id, cv.title as lesson_title, cv.video_url,
                       cm.title as module_title, cm.sort_order as mod_order,
                       c.id as course_id, c.title as course_title
                FROM course_videos cv
                JOIN course_modules cm ON cm.id = cv.module_id
                JOIN courses c ON c.id = cv.course_id
                WHERE c.webapp_id = ? AND c.status = 'published'";
        $params = [$webappId];

        if ($courseId) {
            $sql .= " AND c.id = ?";
            $params[] = $courseId;
        }

        $sql .= " ORDER BY c.id, cm.sort_order, cv.sort_order";
        $rows = $this->db->query($sql, $params);

        // Hier haben wir leider kein transcript-Feld in course_videos,
        // also muessen wir es aus courses.video_ids JSON holen

        // 2) Aus courses.video_ids JSON (wo Transkripte gespeichert sind)
        $courseSql = "SELECT id, title, video_ids FROM courses WHERE webapp_id = ? AND status = 'published'";
        $courseParams = [$webappId];
        if ($courseId) {
            $courseSql .= " AND id = ?";
            $courseParams[] = $courseId;
        }

        $courses = $this->db->query($courseSql, $courseParams);

        foreach ($courses as $course) {
            $videoIds = json_decode($course->video_ids ?? '[]', true) ?: [];
            $currentModule = '';
            $videoIndex = 0;

            foreach ($videoIds as $i => $video) {
                if (!is_array($video)) continue;
                $transcript = $video['transcript'] ?? '';
                if (empty($transcript)) continue;

                $modTitle = $video['module_title'] ?? 'Modul 1';
                $lesTitle = $video['title'] ?? "Lektion " . ($i + 1);
                $videoUrl = $video['video_url'] ?? '';

                $items[] = [
                    'course_id' => (int) $course->id,
                    'course_title' => $course->title,
                    'module_title' => $modTitle,
                    'lesson_title' => $lesTitle,
                    'video_url' => $videoUrl,
                    'video_id' => "v{$i}",
                    'transcript' => $transcript,
                ];
            }
        }

        return $items;
    }

    /**
     * Transkript in Segmente aufteilen.
     * Jedes Segment hat ~$wordsPerSegment Woerter und einen geschaetzten Timestamp.
     *
     * Annahme: Durchschnittlich 150 Woerter pro Minute (normales Sprechtempo).
     */
    private function segmentTranscript(string $text, int $wordsPerSegment = 200): array
    {
        $words = preg_split('/\s+/', $text);
        $totalWords = count($words);
        if ($totalWords === 0) return [];

        $segments = [];
        $wordsPerSecond = 2.5; // ~150 WPM

        for ($offset = 0; $offset < $totalWords; $offset += $wordsPerSegment) {
            $chunk = array_slice($words, $offset, $wordsPerSegment);
            $estimatedSeconds = (int) round($offset / $wordsPerSecond);

            $segments[] = [
                'text' => implode(' ', $chunk),
                'word_offset' => $offset,
                'estimated_seconds' => $estimatedSeconds,
            ];
        }

        return $segments;
    }

    /**
     * Score berechnen: wie gut passt ein Segment zur Suchanfrage?
     */
    private function scoreSegment(string $text, array $keywords): float
    {
        $lower = mb_strtolower($text);
        $score = 0;

        foreach ($keywords as $kw) {
            $kwLower = mb_strtolower($kw);
            // Exakte Matches zaehlen
            $count = mb_substr_count($lower, $kwLower);
            if ($count > 0) {
                $score += $count * mb_strlen($kw); // Laengere Keywords sind wertvoller
            }
        }

        // Bonus fuer mehrere verschiedene Keywords im selben Segment
        $matchedKws = 0;
        foreach ($keywords as $kw) {
            if (mb_strpos($lower, mb_strtolower($kw)) !== false) $matchedKws++;
        }
        if ($matchedKws > 1) $score *= (1 + ($matchedKws * 0.3));

        return $score;
    }

    /**
     * Snippet um den ersten Treffer herum extrahieren.
     */
    private function extractSnippet(string $text, array $keywords, int $contextWords = 15): string
    {
        $lower = mb_strtolower($text);
        $words = preg_split('/\s+/', $text);
        $bestPos = null;

        foreach ($keywords as $kw) {
            $pos = mb_strpos($lower, mb_strtolower($kw));
            if ($pos !== false && ($bestPos === null || $pos < $bestPos)) {
                $bestPos = $pos;
            }
        }

        if ($bestPos === null) return mb_substr($text, 0, 200) . '...';

        // Wort-Position aus Char-Position berechnen
        $beforeText = mb_substr($text, 0, $bestPos);
        $wordIndex = count(preg_split('/\s+/', $beforeText)) - 1;

        $start = max(0, $wordIndex - $contextWords);
        $slice = array_slice($words, $start, $contextWords * 2 + 3);
        $snippet = implode(' ', $slice);

        if ($start > 0) $snippet = '...' . $snippet;
        if ($start + count($slice) < count($words)) $snippet .= '...';

        return $snippet;
    }

    /**
     * Keywords aus der Suchanfrage extrahieren.
     */
    private function extractKeywords(string $query): array
    {
        $stopwords = [
            'wird', 'im', 'in', 'etwas', 'ueber', 'über', 'zum', 'zur', 'thema',
            'der', 'die', 'das', 'ein', 'eine', 'und', 'oder', 'aber', 'ich', 'du',
            'es', 'ist', 'sind', 'hat', 'haben', 'von', 'zu', 'mit', 'auf', 'an',
            'fuer', 'für', 'was', 'wie', 'wo', 'wann', 'warum', 'ob', 'auch',
            'noch', 'schon', 'mal', 'mir', 'mich', 'dich', 'dir', 'uns', 'ihr',
            'gesagt', 'geht', 'gibt', 'kurs', 'kurse', 'videokurs', 'lektion',
            'video', 'modul', 'davon', 'darueber', 'darüber', 'dabei',
            'nicht', 'kein', 'keine', 'nur', 'den', 'dem', 'des', 'denn',
        ];

        $words = preg_split('/[\s,;.!?]+/', mb_strtolower($query));
        $keywords = [];

        foreach ($words as $w) {
            $w = trim($w);
            if (mb_strlen($w) < 2) continue;
            if (in_array($w, $stopwords)) continue;
            $keywords[] = $w;
        }

        // Auch den Original-Query als Phrase suchen (ohne Stoppwoerter-Entfernung)
        if (mb_strlen($query) > 4 && count($keywords) >= 2) {
            // Multi-Wort-Phrasen behalten (z.B. "Facebook Ads")
            $phrase = trim(preg_replace('/\s+/', ' ', $query));
            if (!in_array(mb_strtolower($phrase), $keywords)) {
                $keywords[] = $phrase;
            }
        }

        return array_unique($keywords);
    }

    /**
     * Sekunden in MM:SS Format.
     */
    private function formatTimestamp(int $seconds): string
    {
        $m = intdiv($seconds, 60);
        $s = $seconds % 60;
        return sprintf('%d:%02d', $m, $s);
    }
}
