<?php
/**
 * CourseCompletionService v1.0
 * Vervollstaendigt einen KI-generierten Kurs mit:
 * 1. Quizzes pro Modul/Lektion (KI-generiert, nischenspezifisch)
 * 2. Abschluss-Quiz als Gate fuer Zertifikat
 * 3. Zertifikat-Konfiguration
 * 4. Salespage verlinken + erstellen
 * 5. VSL (Verkaufsvideo) generieren
 *
 * Wird vom BusinessBuilderController nach CourseGeneratorPipeline aufgerufen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseCompletionService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * Quizzes fuer alle Lektionen + Abschluss-Quiz generieren
     * @return array{quizzes_created: int, questions_total: int}
     */
    public function generateQuizzes(int $courseId, int $wid, int $userId, string $niche = ''): array
    {
        $videos = $this->db->query(
            "SELECT id, title, description FROM course_videos WHERE course_id = ? ORDER BY sort_order",
            [$courseId]
        ) ?: [];

        if (empty($videos)) return ['quizzes_created' => 0, 'questions_total' => 0];

        $quizzesCreated = 0;
        $questionsTotal = 0;

        // Pro Lektion: 3 Fragen
        foreach ($videos as $v) {
            $questions = $this->generateQuestions($wid, $v->title, $v->description ?? '', $niche, 3);
            if (empty($questions)) continue;

            $quizId = $this->db->insert(
                "INSERT INTO quizzes (webapp_id, course_id, video_id, title, description, pass_percentage, shuffle_questions, shuffle_answers, show_correct_answers, is_gate, status, generated_by, question_count, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, 70, 1, 1, 1, 0, 'published', 'ai', ?, ?, NOW())",
                [$wid, $courseId, $v->id, "Quiz: {$v->title}", "Teste dein Wissen zu \"{$v->title}\"", count($questions), $userId]
            );

            foreach ($questions as $qi => $q) {
                $qId = $this->db->insert(
                    "INSERT INTO quiz_questions (quiz_id, type, question_text, explanation, sort_order, points) VALUES (?, ?, ?, ?, ?, 1)",
                    [$quizId, $q['type'] ?? 'single_choice', $q['question'], $q['explanation'] ?? '', $qi]
                );
                foreach ($q['answers'] as $ai => $a) {
                    $this->db->insert(
                        "INSERT INTO quiz_answers (question_id, answer_text, is_correct, sort_order) VALUES (?, ?, ?, ?)",
                        [$qId, $a['text'], $a['correct'] ? 1 : 0, $ai]
                    );
                }
                $questionsTotal++;
            }
            $quizzesCreated++;
        }

        // Abschluss-Quiz: 5 Fragen ueber den gesamten Kurs (Gate fuer Zertifikat)
        $course = $this->db->queryOne("SELECT title, description FROM courses WHERE id = ?", [$courseId]);
        $allTopics = implode(', ', array_map(fn($v) => $v->title, $videos));
        $finalQuestions = $this->generateQuestions($wid, $course->title ?? 'Kurs', "Themen: {$allTopics}. " . ($course->description ?? ''), $niche, 5);

        if (!empty($finalQuestions)) {
            $finalQuizId = $this->db->insert(
                "INSERT INTO quizzes (webapp_id, course_id, title, description, pass_percentage, shuffle_questions, shuffle_answers, show_correct_answers, is_gate, status, generated_by, question_count, created_by, created_at)
                 VALUES (?, ?, ?, ?, 80, 1, 1, 1, 1, 'published', 'ai', ?, ?, NOW())",
                [$wid, $courseId, "Abschlusspr\u{00fc}fung: " . ($course->title ?? 'Kurs'), "Bestehe diese Pr\u{00fc}fung um dein Zertifikat zu erhalten.", count($finalQuestions), $userId]
            );
            foreach ($finalQuestions as $qi => $q) {
                $qId = $this->db->insert("INSERT INTO quiz_questions (quiz_id, type, question_text, explanation, sort_order, points) VALUES (?, ?, ?, ?, ?, 2)", [$finalQuizId, $q['type'] ?? 'single_choice', $q['question'], $q['explanation'] ?? '', $qi]);
                foreach ($q['answers'] as $ai => $a) {
                    $this->db->insert("INSERT INTO quiz_answers (question_id, answer_text, is_correct, sort_order) VALUES (?, ?, ?, ?)", [$qId, $a['text'], $a['correct'] ? 1 : 0, $ai]);
                }
                $questionsTotal++;
            }
            $quizzesCreated++;
        }

        return ['quizzes_created' => $quizzesCreated, 'questions_total' => $questionsTotal];
    }

    /**
     * KI-generierte Quiz-Fragen
     */
    private function generateQuestions(int $wid, string $topic, string $context, string $niche, int $count): array
    {
        $system = "Du erstellst Quiz-Fragen fuer einen Online-Kurs. Deutsch, nischenspezifisch.\n"
            . "Antworte NUR als JSON-Array. Kein Markdown.\n"
            . "Jede Frage: 4 Antworten, genau 1 korrekt. Erklaerung warum.\n"
            . '[{"question":"...","type":"single_choice","answers":[{"text":"...","correct":true},{"text":"...","correct":false},{"text":"...","correct":false},{"text":"...","correct":false}],"explanation":"..."}]';

        $msg = "Erstelle {$count} Quiz-Fragen zum Thema: \"{$topic}\""
            . ($niche ? "\nNische: {$niche}" : '')
            . ($context ? "\nKontext: {$context}" : '');

        try {
            $r = $this->ai->chat($system, [['role'=>'user','content'=>$msg]], $this->ai->resolveModel($wid, 'content'), $wid, 0.6, 2000);
            $json = preg_replace('/^```json?\s*|```$/m', '', trim($r['content'] ?? ''));
            $parsed = json_decode($json, true);
            if (!$parsed && preg_match('/\[[\s\S]*\]/m', $json, $m)) $parsed = json_decode($m[0], true);
            return is_array($parsed) ? $parsed : [];
        } catch (\Throwable $e) {
            error_log("QuizGen: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Zertifikat-Konfiguration erstellen
     */
    public function createCertificate(int $courseId, int $wid, string $niche, string $issuerName = ''): int
    {
        $course = $this->db->queryOne("SELECT title FROM courses WHERE id = ?", [$courseId]);
        $webapp = $this->db->queryOne("SELECT name, bubble_coach_name FROM webapps WHERE id = ?", [$wid]);
        $issuer = $issuerName ?: ($webapp->bubble_coach_name ?? $webapp->name ?? 'Coach');

        // Pruefen ob schon existiert
        $existing = $this->db->queryOne("SELECT id FROM course_certificates WHERE course_id = ?", [$courseId]);
        if ($existing) return (int)$existing->id;

        return $this->db->insert(
            "INSERT INTO course_certificates (webapp_id, course_id, enabled, title, subtitle, description, issuer_name, issuer_title, require_all_quizzes, require_all_videos, min_quiz_score, send_email, created_at)
             VALUES (?, ?, 1, ?, ?, ?, ?, ?, 1, 1, 70, 1, NOW())",
            [
                $wid, $courseId,
                'Teilnahmezertifikat',
                $course->title ?? 'Online-Kurs',
                "Hiermit wird best\u{00e4}tigt, dass der/die Teilnehmer/in den Kurs \"{$course->title}\" erfolgreich abgeschlossen hat.",
                $issuer,
                "Kursleiter/in \u{2014} {$niche}",
            ]
        );
    }

    /**
     * Salespage fuer den Kurs erstellen + am Kurs verlinken
     */
    public function createCourseSalespage(int $courseId, int $wid, int $userId, array $bp): ?int
    {
        $course = $this->db->queryOne("SELECT title, description, price FROM courses WHERE id = ?", [$courseId]);
        if (!$course) return null;

        $price = $course->price ?? $bp['price'] ?? '297';
        $niche = $bp['niche'] ?? '';

        // FunnelPageTemplates fuer Salespage
        $pageData = FunnelPageTemplates::generate('salespage', $niche, $course->title, (string)$price);

        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $course->title), '-'));
        $slug = $slug ?: 'kurs';
        // Eindeutigkeit pruefen
        $i = 1;
        $baseSlug = $slug;
        while ($this->db->queryOne("SELECT id FROM landing_pages WHERE slug = ? AND webapp_id = ?", [$slug, $wid])) {
            $slug = $baseSlug . '-' . $i++;
        }

        $pageId = $this->db->insert(
            "INSERT INTO landing_pages (webapp_id, title, slug, page_type, page_data, status, created_by, created_at)
             VALUES (?, ?, ?, 'salespage', ?, 'draft', ?, NOW())",
            [$wid, "Salespage: {$course->title}", $slug, $pageData, $userId]
        );

        // Am Kurs verlinken
        $this->db->execute("UPDATE courses SET salespage_id = ? WHERE id = ?", [$pageId, $courseId]);

        // Dankeseite auch erstellen (mit DS24-Vermerk)
        $thankData = FunnelPageTemplates::generate('thankyou', $niche, $course->title, (string)$price);
        $thankId = $this->db->insert(
            "INSERT INTO landing_pages (webapp_id, title, slug, page_type, page_data, status, created_by, created_at)
             VALUES (?, ?, ?, 'thankyou', ?, 'draft', ?, NOW())",
            [$wid, "Danke: {$course->title}", $slug . '-danke', $thankData, $userId]
        );
        $this->db->execute("UPDATE courses SET thankyou_page_id = ? WHERE id = ?", [$thankId, $courseId]);

        return $pageId;
    }

    /**
     * VSL (Verkaufsvideo) fuer den Kurs generieren
     * Erstellt KI-Skript → TTS → Video → Bunny
     * @return string|null Video-URL
     */
    public function createSalesVideo(int $courseId, int $wid, array $bp): ?string
    {
        $course = $this->db->queryOne("SELECT title, description FROM courses WHERE id = ?", [$courseId]);
        if (!$course) return null;

        $niche = $bp['niche'] ?? '';
        $price = $bp['price'] ?? '297';

        // KI-Skript fuer Verkaufsvideo (3-5 Min)
        try {
            $r = $this->ai->chat(
                "Du schreibst ein 3-Minuten Verkaufsvideo-Skript. Deutsch, emotional, conversion-optimiert.\n"
                . "Aufbau: Hook (10s) → Problem (30s) → Loesung (30s) → Features (45s) → Social Proof (20s) → CTA (15s) → Dringlichkeit (10s)\n"
                . "Ca. 450 Woerter. Nur den Sprechtext, keine Regieanweisungen.",
                [['role'=>'user','content'=>"Kurs: \"{$course->title}\"\nNische: {$niche}\nPreis: {$price} EUR inkl. MwSt.\nBeschreibung: " . ($course->description ?? '')]],
                $this->ai->resolveModel($wid, 'content'), $wid, 0.7, 1500
            );
            $script = trim($r['content'] ?? '');
            if (mb_strlen($script) < 100) return null;
        } catch (\Throwable $e) { return null; }

        // TTS
        $tts = TtsService::createBestAvailable($wid);
        if (!$tts) return null;
        $tmpAudio = sys_get_temp_dir() . '/vsl_' . $courseId . '.mp3';
        $ttsResult = $tts->synthesize($script, $tmpAudio);
        if (!($ttsResult['success'] ?? false)) return null;

        // Slide-Bild
        $renderer = new VideoRenderService();
        $slideImage = $renderer->generateSlideImage($course->title, "Jetzt f\u{00fc}r {$price}\u{20ac} inkl. MwSt.", [
            'bg_color_1' => '#1E40AF', 'bg_color_2' => '#7C3AED',
        ]);

        // Video rendern
        $renderResult = $renderer->render($slideImage ?: '', $tmpAudio, [
            'title' => $course->title, 'chapter_number' => 1, 'total_chapters' => 1,
        ]);
        @unlink($tmpAudio);
        if (!($renderResult['success'] ?? false)) return null;

        // Bunny Upload
        $bunny = BunnyService::fromWebApp($wid);
        if (!$bunny) return null;
        $upload = $bunny->uploadFile($renderResult['file'], "VSL: {$course->title}");
        @unlink($renderResult['file']);

        return $upload['embed_url'] ?? $upload['stream_url'] ?? null;
    }
}
