<?php
/**
 * glulando.de — Coaching Pitch Service v1.1
 * v1.1: + Fallback-Kette wenn Session leer/duenn:
 *        1. Wenn target_course_id auf Room → pitche diesen Kurs direkt
 *        2. Wenn Session-Inhalt < 50 Zeichen → highest-priority-Produkt
 *        3. Generiert "soft pitch" ohne tiefen Session-Kontext
 *       + Threshold-Logik (min 2 Nachrichten ODER 50 Zeichen fuer KI-Match)
 *
 * v1.0: KI-Pitch am Ende einer Gruppen-Coaching-Session.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CoachingPitchService
{
    private Database $db;
    private const MIN_CHARS_FOR_AI_MATCH = 50;
    private const MIN_MSGS_FOR_AI_MATCH  = 2;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Hauptmethode: Pitch am Session-Ende generieren */
    public function generateEndPitch(int $roomId): ?array
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) return null;

        // 1) Themen extrahieren
        $topics = $this->extractTopics($roomId);
        $totalChars = array_sum(array_map('mb_strlen', $topics));
        $isThin = count($topics) < self::MIN_MSGS_FOR_AI_MATCH || $totalChars < self::MIN_CHARS_FOR_AI_MATCH;

        // 2) Verfuegbare Kurse laden
        $courses = $this->findMatchingCourses($room->webapp_id, $topics);
        if (empty($courses)) return null;

        // 3) FALLBACK-KETTE bei duenner Session
        if ($isThin) {
            $fallback = $this->fallbackPitch($room, $courses);
            if ($fallback) return $this->postPitchMessage($roomId, $room, $fallback);
            // Falls Fallback selbst nichts findet: trotzdem KI versuchen
        }

        // 4) Normaler KI-Pitch mit Session-Kontext
        $pitch = $this->generatePitchText($room, $topics, $courses);
        if (!$pitch) {
            // KI-Fail → Fallback nutzen
            $fallback = $this->fallbackPitch($room, $courses);
            if (!$fallback) return null;
            return $this->postPitchMessage($roomId, $room, $fallback);
        }

        return $this->postPitchMessage($roomId, $room, $pitch);
    }

    /** Pitch als Nachricht im Room posten + Tracking */
    private function postPitchMessage(int $roomId, object $room, array $pitch): array
    {
        $msgId = $this->db->insert(
            "INSERT INTO group_coaching_messages (room_id, user_id, role, content, moderation_status)
             VALUES (?, NULL, 'assistant', ?, 'approved')",
            [$roomId, $pitch['message']]
        );

        foreach ($pitch['course_ids'] as $cid) {
            $this->db->insert(
                "INSERT INTO product_recommendations (webapp_id, user_id, product_id, agent_key, context_summary)
                 VALUES (?, 0, ?, 'coaching_pitch', ?)",
                [$room->webapp_id, $cid, "GC Session #{$roomId}: {$room->title}"]
            );
        }

        return [
            'message_id' => $msgId,
            'courses_recommended' => count($pitch['course_ids']),
            'pitch_length' => mb_strlen($pitch['message']),
            'fallback_used' => $pitch['fallback'] ?? false,
        ];
    }

    /** Fallback-Pitch ohne tiefen Session-Kontext */
    private function fallbackPitch(object $room, array $courses): ?array
    {
        // Prio 1: target_course_id auf dem Raum
        $target = null;
        if (!empty($room->target_course_id)) {
            foreach ($courses as $c) {
                if ($c['id'] === (int)$room->target_course_id) { $target = $c; break; }
            }
        }

        // Prio 2: Hoechste priority im Produktkatalog (default 5)
        if (!$target) {
            $sorted = $courses;
            usort($sorted, fn($a, $b) => ($b['priority'] ?? 5) <=> ($a['priority'] ?? 5));
            $target = $sorted[0] ?? null;
        }

        if (!$target) return null;

        // Soft-Pitch-Text generieren (ohne KI-Aufruf moeglich, aber mit ist besser)
        $hint = $target['pitch_hint'] ?? '';
        $benefits = $target['benefits'] ?? '';

        $msg = "Vielen Dank fuer eure Teilnahme! \u{1F44F}\n\n";
        $msg .= "Falls ihr noch tiefer in das Thema einsteigen moechtet, empfehle ich euch:\n\n";
        $msg .= "**\u{1F4DA} {$target['title']}**\n";
        if ($benefits) $msg .= "\u{2705} {$benefits}\n";
        if ($target['lessons']) $msg .= "\u{1F4D6} {$target['lessons']} Lektionen";
        if ($target['duration_min']) $msg .= " \u{00B7} ca. {$target['duration_min']} Min\n";
        else $msg .= "\n";
        if ($target['price']) {
            $price = number_format($target['price'], 2, ',', '.');
            $msg .= "\u{1F4B0} {$price} EUR\n";
        }
        if ($hint) $msg .= "\n{$hint}";

        return [
            'message' => $msg,
            'course_ids' => [$target['id']],
            'reason' => 'fallback',
            'fallback' => true,
        ];
    }

    /** Frage zu einem empfohlenen Kurs beantworten */
    public function answerCourseQuestion(int $wid, int $courseId, string $question): ?string
    {
        $course = $this->db->queryOne(
            "SELECT c.*, GROUP_CONCAT(cv.title ORDER BY cv.sort_order SEPARATOR ', ') as lesson_titles,
                    COUNT(cv.id) as lesson_count,
                    SUM(cv.duration_seconds) as total_duration
             FROM courses c
             LEFT JOIN course_videos cv ON cv.course_id = c.id
             WHERE c.id = ? AND c.webapp_id = ?
             GROUP BY c.id",
            [$courseId, $wid]
        );
        if (!$course) return null;

        $lessonDetails = $this->db->query(
            "SELECT title, description, summary FROM course_videos WHERE course_id = ? ORDER BY sort_order LIMIT 20",
            [$courseId]
        );
        $lessonInfo = array_map(fn($l) => "{$l->title}: " . ($l->summary ?: $l->description ?: ''), $lessonDetails);

        $product = $this->db->queryOne(
            "SELECT price_eur, benefits, target_audience, purchase_url FROM product_catalog WHERE ref_course_id = ? AND webapp_id = ? AND active = 1 LIMIT 1",
            [$courseId, $wid]
        );

        $sys = "Du bist ein hilfreicher Kurs-Berater. Beantworte Fragen zum Kurs ehrlich und hilfreich. Auf Deutsch. Nicht aufdringlich.";
        $prompt = "KURS: \"{$course->title}\"\n"
            . "Beschreibung: " . mb_substr($course->description ?? '', 0, 500) . "\n"
            . "Lektionen ({$course->lesson_count}): " . ($course->lesson_titles ?: 'keine') . "\n"
            . "Dauer: " . ($course->total_duration ? round($course->total_duration / 60) . ' Min' : 'unbekannt') . "\n"
            . (!empty($lessonInfo) ? "Lektion-Details:\n" . implode("\n", array_slice($lessonInfo, 0, 10)) . "\n" : '')
            . ($product ? "Preis: " . number_format((float)$product->price_eur, 2, ',', '.') . " EUR\nVorteile: {$product->benefits}\nZielgruppe: {$product->target_audience}\nKauf-Link: {$product->purchase_url}\n" : '')
            . "\nFRAGE: {$question}\n\nBeantworte kurz und hilfreich (max 150 Woerter).";

        return AiServiceHelper::callRaw($wid, $sys, $prompt)['content'] ?? null;
    }

    // ═══ Interne Methoden ═══

    private function extractTopics(int $roomId): array
    {
        $messages = $this->db->query(
            "SELECT m.content, m.role, u.name as user_name
             FROM group_coaching_messages m
             LEFT JOIN users u ON m.user_id = u.id
             WHERE m.room_id = ? AND m.moderation_status = 'approved'
             ORDER BY m.created_at ASC",
            [$roomId]
        );
        if (empty($messages)) return [];

        $userMessages = array_filter($messages, fn($m) => $m->role === 'user');
        if (empty($userMessages)) return [];

        return array_map(fn($m) => $m->content, $userMessages);
    }

    private function findMatchingCourses(int $wid, array $topics): array
    {
        $courses = $this->db->query(
            "SELECT c.id, c.title, c.description, c.category, c.price, c.thumbnail_url,
                    COUNT(cv.id) as lesson_count,
                    GROUP_CONCAT(cv.title ORDER BY cv.sort_order SEPARATOR ' | ') as lesson_titles,
                    SUM(cv.duration_seconds) as total_seconds
             FROM courses c
             LEFT JOIN course_videos cv ON cv.course_id = c.id
             WHERE c.webapp_id = ? AND c.status = 'published'
             GROUP BY c.id
             ORDER BY c.sort_order ASC",
            [$wid]
        );
        if (empty($courses)) return [];

        $products = $this->db->query(
            "SELECT ref_course_id, price_eur, benefits, target_audience, pain_points, ai_pitch_hint, purchase_url, priority
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1 AND ref_course_id IS NOT NULL",
            [$wid]
        );
        $productMap = [];
        foreach ($products as $p) $productMap[(int)$p->ref_course_id] = $p;

        $enriched = [];
        foreach ($courses as $c) {
            $prod = $productMap[(int)$c->id] ?? null;
            $enriched[] = [
                'id' => (int)$c->id,
                'title' => $c->title,
                'description' => mb_substr($c->description ?? '', 0, 300),
                'category' => $c->category,
                'lessons' => (int)$c->lesson_count,
                'lesson_titles' => $c->lesson_titles,
                'duration_min' => $c->total_seconds ? round($c->total_seconds / 60) : null,
                'price' => $prod ? (float)$prod->price_eur : ($c->price ? (float)$c->price : null),
                'benefits' => $prod->benefits ?? null,
                'target_audience' => $prod->target_audience ?? null,
                'pain_points' => $prod->pain_points ?? null,
                'pitch_hint' => $prod->ai_pitch_hint ?? null,
                'purchase_url' => $prod->purchase_url ?? null,
                'priority' => $prod ? (int)$prod->priority : 5,
                'thumbnail' => $c->thumbnail_url,
            ];
        }

        return $enriched;
    }

    private function generatePitchText(object $room, array $topics, array $courses): ?array
    {
        $topicSample = array_slice($topics, -10);
        $topicText = implode("\n", array_map(fn($t) => "- " . mb_substr($t, 0, 150), $topicSample));

        $courseJson = json_encode(array_map(fn($c) => [
            'id' => $c['id'], 'title' => $c['title'],
            'desc' => mb_substr($c['description'], 0, 150),
            'lessons' => $c['lessons'],
            'duration' => $c['duration_min'] ? $c['duration_min'] . ' Min' : null,
            'price' => $c['price'] ? number_format($c['price'], 0, ',', '.') . ' EUR' : 'kostenlos',
            'benefits' => $c['benefits'],
            'pain_points' => $c['pain_points'],
            'pitch_hint' => $c['pitch_hint'],
            'priority' => $c['priority'] ?? 5,
        ], $courses), JSON_UNESCAPED_UNICODE);

        $sys = "Du bist ein hilfreicher KI-Coach am Ende einer Gruppen-Coaching-Session. "
            . "Deine Aufgabe: Empfehle den passendsten Videokurs basierend auf den Fragen und Themen der Session. "
            . "Sei hilfreich, nicht aufdringlich. Erklaere WARUM der Kurs passt. "
            . "Bei Gleichstand: Kurs mit hoechster priority bevorzugen. "
            . "Auf Deutsch, Du-Form. Max 200 Woerter. NUR JSON.";

        $prompt = "SESSION: \"{$room->title}\"\n\n"
            . "FRAGEN/THEMEN DER TEILNEHMER:\n{$topicText}\n\n"
            . "VERFUEGBARE KURSE:\n{$courseJson}\n\n"
            . "Waehle den 1-2 besten passenden Kurse und erstelle eine natuerliche Empfehlung.\n\n"
            . "JSON: {\"message\":\"...\",\"course_ids\":[1,2],\"match_reason\":\"...\"}";

        $result = AiServiceHelper::callJson($room->webapp_id, $sys, $prompt);
        if (!$result || empty($result['message'])) return null;

        return [
            'message' => $result['message'],
            'course_ids' => $result['course_ids'] ?? [],
            'reason' => $result['match_reason'] ?? '',
        ];
    }
}
