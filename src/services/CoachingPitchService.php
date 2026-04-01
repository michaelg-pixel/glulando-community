<?php
/**
 * glulando.de — Coaching Pitch Service v1.0
 * Automatischer KI-Pitch am Ende einer Gruppen-Coaching-Session.
 *
 * Flow:
 * 1. Session endet → analysiert alle Nachrichten/Themen
 * 2. Durchsucht Kurse + Produktkatalog des Admins
 * 3. Generiert personalisierte, hilfreiche Empfehlung
 * 4. Sendet als letzte KI-Nachricht im Coaching-Room
 * 5. Kann Fragen zum empfohlenen Kurs beantworten
 *
 * Aufruf: CoachingPitchService::generateEndPitch($roomId)
 * Wird aus GroupCoachingController bei status→ended aufgerufen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CoachingPitchService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Hauptmethode: Pitch am Session-Ende generieren */
    public function generateEndPitch(int $roomId): ?array
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) return null;

        // 1) Session-Themen aus Nachrichten extrahieren
        $topics = $this->extractTopics($roomId);
        if (empty($topics)) return null;

        // 2) Passende Kurse finden
        $courses = $this->findMatchingCourses($room->webapp_id, $topics);
        if (empty($courses)) return null;

        // 3) KI-Pitch generieren
        $pitch = $this->generatePitchText($room, $topics, $courses);
        if (!$pitch) return null;

        // 4) Als letzte KI-Nachricht im Room posten
        $msgId = $this->db->insert(
            "INSERT INTO group_coaching_messages (room_id, user_id, role, content, moderation_status)
             VALUES (?, NULL, 'assistant', ?, 'approved')",
            [$roomId, $pitch['message']]
        );

        // 5) Empfehlung tracken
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

        // Auch Transkripte/Summaries der Lektionen laden (fuer detaillierte Antworten)
        $lessonDetails = $this->db->query(
            "SELECT title, description, summary FROM course_videos WHERE course_id = ? ORDER BY sort_order LIMIT 20",
            [$courseId]
        );
        $lessonInfo = array_map(fn($l) => "{$l->title}: " . ($l->summary ?: $l->description ?: ''), $lessonDetails);

        // Produkt-Info (Preis, Benefits etc.)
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

    /** Themen aus der Coaching-Session extrahieren */
    private function extractTopics(int $roomId): array
    {
        // Alle User-Nachrichten laden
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

    /** Kurse finden die zu den Session-Themen passen */
    private function findMatchingCourses(int $wid, array $topics): array
    {
        // Alle publizierten Kurse mit Lektionen laden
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

        // Auch Produkt-Katalog-Eintraege mit ref_course_id laden
        $products = $this->db->query(
            "SELECT ref_course_id, price_eur, benefits, target_audience, pain_points, ai_pitch_hint, purchase_url
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1 AND ref_course_id IS NOT NULL",
            [$wid]
        );
        $productMap = [];
        foreach ($products as $p) $productMap[(int)$p->ref_course_id] = $p;

        // Kurse anreichern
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
                'thumbnail' => $c->thumbnail_url,
            ];
        }

        return $enriched;
    }

    /** KI-Pitch-Text generieren */
    private function generatePitchText(object $room, array $topics, array $courses): ?array
    {
        $topicSample = array_slice($topics, -10); // Letzte 10 Nachrichten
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
        ], $courses), JSON_UNESCAPED_UNICODE);

        $sys = "Du bist ein hilfreicher KI-Coach am Ende einer Gruppen-Coaching-Session. "
            . "Deine Aufgabe: Empfehle den passendsten Videokurs basierend auf den Fragen und Themen der Session. "
            . "Sei hilfreich, nicht aufdringlich. Erklaere WARUM der Kurs passt. "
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
