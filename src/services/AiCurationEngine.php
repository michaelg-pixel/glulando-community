<?php
/**
 * glulando.de — AiCurationEngine v1.0
 * Erstellt personalisierte Lernpfade aus dem Video-Pool eines Admins.
 *
 * Workflow:
 * 1. Bedarf des Members analysieren (Chat-Verlauf, Signale, Fortschritt)
 * 2. Passende Videos via Keyword + Transkript-Suche finden
 * 3. KI waehlt + sortiert die besten Videos
 * 4. Preis berechnen nach Admin-Regeln
 * 5. Lernpfad in DB speichern + ID zurueckgeben
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiCurationEngine
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Erstellt einen Lernpfad basierend auf Member-Kontext.
     * @return int|null  Learning Path ID oder null
     */
    public function curate(int $wid, int $userId, string $topic, string $trigger = 'explicit', ?array $triggerData = null): ?int
    {
        // 1) Verfuegbare Videos laden (nur ai_bundle_available = 1)
        $videos = $this->db->query(
            "SELECT cv.id, cv.title, cv.description, cv.summary, cv.transcript,
                    cv.thumbnail_url, cv.video_url, cv.duration_seconds,
                    cv.ai_tags, cv.difficulty_level,
                    c.id as course_id, c.title as course_title, c.category
             FROM course_videos cv
             JOIN courses c ON c.id = cv.course_id
             WHERE c.webapp_id = ? AND c.status = 'published' AND cv.ai_bundle_available = 1
             ORDER BY c.sort_order, cv.sort_order",
            [$wid]
        );
        if (count($videos) < 2) return null;

        // 2) Videos scoren nach Relevanz zum Topic
        $scored = $this->scoreVideos($videos, $topic);
        if (empty($scored)) return null;

        // Top 2-6 Videos nehmen
        $selected = array_slice($scored, 0, min(6, count($scored)));
        if (count($selected) < 2) return null;

        // 3) KI-Titel + Beschreibung generieren
        $meta = $this->generateMeta($wid, $topic, $selected);

        // 4) Preis berechnen
        $priceCents = $this->calculatePrice($wid, count($selected));

        // 5) In DB speichern
        $pathId = $this->db->insert(
            "INSERT INTO ai_learning_paths (webapp_id, user_id, title, description, trigger_type, trigger_data, price_cents, status, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'proposed', DATE_ADD(NOW(), INTERVAL 7 DAY))",
            [$wid, $userId, $meta['title'], $meta['description'], $trigger,
             json_encode($triggerData ?: ['topic' => $topic]), $priceCents]
        );
        if (!$pathId) return null;

        // 6) Items einfuegen
        foreach ($selected as $i => $v) {
            $this->db->insert(
                "INSERT INTO ai_learning_path_items (learning_path_id, video_id, course_id, sort_order, relevance_reason)
                 VALUES (?, ?, ?, ?, ?)",
                [(int)$pathId, (int)$v['id'], (int)$v['course_id'], $i, $v['reason'] ?? '']
            );
        }

        // 7) Signal loggen
        $this->db->insert(
            "INSERT INTO course_interest_signals (webapp_id, user_id, course_id, signal_type, signal_data)
             VALUES (?, ?, ?, 'nudged', ?)",
            [$wid, $userId, (int)$selected[0]['course_id'],
             json_encode(['learning_path_id' => $pathId, 'topic' => $topic])]
        );

        return (int)$pathId;
    }

    /**
     * Scored Videos nach Relevanz zum Thema.
     */
    private function scoreVideos(array $videos, string $topic): array
    {
        $keywords = $this->extractKeywords($topic);
        if (empty($keywords)) return [];

        $scored = [];
        foreach ($videos as $v) {
            $score = 0;
            $searchable = mb_strtolower(
                ($v->title ?? '') . ' ' . ($v->description ?? '') . ' ' .
                ($v->summary ?? '') . ' ' . ($v->category ?? '') . ' ' .
                ($v->ai_tags ? implode(' ', json_decode($v->ai_tags, true) ?: []) : '')
            );

            // Keyword-Matching
            foreach ($keywords as $kw) {
                $kwl = mb_strtolower($kw);
                $cnt = mb_substr_count($searchable, $kwl);
                if ($cnt > 0) $score += $cnt * mb_strlen($kw);
            }

            // Transkript-Bonus (nur erste 2000 Zeichen)
            if (!empty($v->transcript)) {
                $tPart = mb_strtolower(mb_substr($v->transcript, 0, 2000));
                foreach ($keywords as $kw) {
                    if (mb_strpos($tPart, mb_strtolower($kw)) !== false) $score += 5;
                }
            }

            if ($score > 0) {
                $scored[] = [
                    'id' => $v->id, 'title' => $v->title,
                    'course_id' => $v->course_id, 'course_title' => $v->course_title,
                    'thumbnail_url' => $v->thumbnail_url, 'video_url' => $v->video_url,
                    'duration_seconds' => $v->duration_seconds,
                    'difficulty_level' => $v->difficulty_level,
                    'score' => $score,
                    'reason' => "Relevant f\u00fcr: " . implode(', ', $keywords),
                ];
            }
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        return $scored;
    }

    /**
     * KI-generierter Titel + Beschreibung fuer den Lernpfad.
     */
    private function generateMeta(int $wid, string $topic, array $videos): array
    {
        $videoTitles = array_map(fn($v) => $v['title'] . ' (' . $v['course_title'] . ')', $videos);
        $sys = "Du bist ein Lernberater. Erstelle einen kurzen Titel (max 50 Zeichen) und eine Beschreibung (max 150 Zeichen) fuer einen personalisierten Lernpfad. Auf Deutsch. NUR JSON: {\"title\":\"...\",\"description\":\"...\"}";
        $prompt = "Thema: {$topic}\nEnthaltene Videos: " . implode(', ', $videoTitles);

        $result = AiServiceHelper::callJson($wid, $sys, $prompt);

        return [
            'title' => $result['title'] ?? "Lernpfad: {$topic}",
            'description' => $result['description'] ?? "Dein personalisierter Lernpfad zum Thema {$topic}",
        ];
    }

    /**
     * Preis berechnen nach Admin-Bundle-Settings.
     */
    private function calculatePrice(int $wid, int $videoCount): int
    {
        $settings = $this->db->queryOne("SELECT * FROM ai_bundle_settings WHERE webapp_id = ?", [$wid]);
        if (!$settings) return 0;

        $base = (int)$settings->price_per_video_cents * $videoCount;
        $discount = $videoCount >= 3 ? (int)$settings->bundle_discount_pct : 0;
        $price = (int)round($base * (1 - $discount / 100));

        // Min/Max clamp
        $price = max((int)$settings->min_price_cents, min((int)$settings->max_price_cents, $price));

        return $price;
    }

    /**
     * Keywords aus Thema extrahieren.
     */
    private function extractKeywords(string $text): array
    {
        $stop = ['der','die','das','ein','eine','und','oder','ich','du','es','ist',
                 'sind','hat','von','zu','mit','auf','fuer','f\u00fcr','was','wie',
                 'wo','nicht','mein','dein','kann','will','soll','muss','habe',
                 'bin','wir','sie','er','bei','nach','vor','ueber','\u00fcber'];
        $words = preg_split('/[\s,;.!?]+/', mb_strtolower(trim($text)));
        $kw = [];
        foreach ($words as $w) {
            if (mb_strlen($w) >= 3 && !in_array($w, $stop)) $kw[] = $w;
        }
        return array_unique($kw);
    }
}
