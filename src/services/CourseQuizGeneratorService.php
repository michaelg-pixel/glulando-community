<?php
/**
 * CourseQuizGeneratorService v1.0
 * Generiert Quiz-Fragen aus Kurs-Transkripten via KI.
 * Nutzt bestehende Quiz-Infrastruktur (quizzes + quiz_questions + quiz_answers).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseQuizGeneratorService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Quiz fuer eine Lektion aus dem Transkript generieren.
     *
     * @param int    $webappId
     * @param int    $courseId
     * @param string $videoId
     * @param string $lessonTitle
     * @param string $transcript
     * @param int    $questionCount  Anzahl Fragen (3-10)
     * @return array|null  Quiz-Daten oder null bei Fehler
     */
    public function generateFromTranscript(
        int $webappId, int $courseId, string $videoId,
        string $lessonTitle, string $transcript, int $questionCount = 5
    ): ?array {
        if (empty($transcript) || mb_strlen($transcript) < 200) return null;
        $questionCount = max(3, min(10, $questionCount));

        // KI-Prompt bauen
        $prompt = $this->buildPrompt($lessonTitle, $transcript, $questionCount);

        // KI aufrufen
        $aiService = new AiService();
        $questions = null;

        try {
            $response = $aiService->chat(
                "Du bist ein Quiz-Generator. Antworte NUR mit dem geforderten JSON. Kein Text davor oder danach.",
                [['role' => 'user', 'content' => $prompt]],
                $aiService->resolveModel($webappId, 'coaching'),
                $webappId,
                0.3 // Niedrige Temperatur fuer konsistente Ergebnisse
            );

            $content = $response['content'] ?? '';
            // JSON extrahieren
            if (preg_match('/\[[\s\S]*\]/', $content, $matches)) {
                $questions = json_decode($matches[0], true);
            }
        } catch (\Exception $e) {
            error_log("CourseQuizGenerator KI Error: " . $e->getMessage());
            return null;
        }

        if (empty($questions) || !is_array($questions)) return null;

        // Quiz in DB speichern
        return $this->saveQuiz($webappId, $courseId, $videoId, $lessonTitle, $questions);
    }

    /**
     * Quiz fuer alle Lektionen eines Kurses generieren.
     */
    public function generateForCourse(int $webappId, int $courseId, int $questionsPerLesson = 5): array
    {
        $course = $this->db->queryOne("SELECT title, video_ids FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webappId]);
        if (!$course) return [];

        $videos = json_decode($course->video_ids ?? '[]', true) ?: [];
        $results = [];

        foreach ($videos as $i => $video) {
            if (!is_array($video)) continue;
            $transcript = $video['transcript'] ?? '';
            if (empty($transcript) || mb_strlen($transcript) < 200) continue;

            $videoId = $video['id'] ?? "v{$i}";
            $title = $video['title'] ?? "Lektion " . ($i + 1);

            // Pruefen ob schon ein Quiz existiert
            $existing = $this->db->queryOne(
                "SELECT id FROM quizzes WHERE webapp_id = ? AND course_id = ? AND video_id = ?",
                [$webappId, $courseId, $videoId]
            );
            if ($existing) {
                $results[] = ['video_id' => $videoId, 'title' => $title, 'status' => 'exists', 'quiz_id' => $existing->id];
                continue;
            }

            $quiz = $this->generateFromTranscript($webappId, $courseId, $videoId, $title, $transcript, $questionsPerLesson);
            $results[] = [
                'video_id' => $videoId,
                'title' => $title,
                'status' => $quiz ? 'created' : 'failed',
                'quiz_id' => $quiz['quiz_id'] ?? null,
                'question_count' => $quiz['question_count'] ?? 0,
            ];
        }

        return $results;
    }

    /**
     * KI-Prompt fuer Quiz-Generierung.
     */
    private function buildPrompt(string $title, string $transcript, int $count): string
    {
        $truncated = mb_substr($transcript, 0, 8000);
        return <<<PROMPT
Erstelle exakt {$count} Quiz-Fragen basierend auf dem folgenden Transkript der Lektion "{$title}".

TRANSKRIPT:
{$truncated}

REGELN:
- Fragen muessen sich direkt auf den Inhalt beziehen
- Mix aus leichten und schweren Fragen
- Jede Frage hat genau 4 Antwortmoeglichkeiten (A-D)
- Genau eine Antwort ist korrekt
- Die Erklaerung soll den Kontext aus dem Video nennen
- question_type ist immer "single_choice"

Antworte NUR mit einem JSON-Array in diesem Format:
[
  {
    "question": "Was ist der wichtigste Faktor bei...?",
    "answers": [
      {"text": "Antwort A", "is_correct": false},
      {"text": "Antwort B", "is_correct": true},
      {"text": "Antwort C", "is_correct": false},
      {"text": "Antwort D", "is_correct": false}
    ],
    "explanation": "Im Video wird erklaert, dass...",
    "difficulty": "medium"
  }
]
PROMPT;
    }

    /**
     * Quiz + Fragen + Antworten in DB speichern.
     */
    private function saveQuiz(int $webappId, int $courseId, string $videoId, string $title, array $questions): array
    {
        // Quiz erstellen
        $quizId = $this->db->insert(
            "INSERT INTO quizzes (webapp_id, course_id, video_id, title, description, pass_percentage, max_attempts, shuffle_questions, shuffle_answers, show_correct_answers, status, generated_by, question_count, created_at)
             VALUES (?, ?, ?, ?, ?, 70, 0, 1, 1, 1, 'draft', 'ai', ?, NOW())",
            [$webappId, $courseId, $videoId, "Quiz: {$title}", "Automatisch generiertes Quiz zur Lektion \"{$title}\"", count($questions)]
        );

        $savedCount = 0;
        foreach ($questions as $qi => $q) {
            if (empty($q['question']) || empty($q['answers'])) continue;

            $questionId = $this->db->insert(
                "INSERT INTO quiz_questions (quiz_id, type, question_text, explanation, sort_order, points, is_active, created_at)
                 VALUES (?, 'single_choice', ?, ?, ?, ?, 1, NOW())",
                [(int) $quizId, $q['question'], $q['explanation'] ?? '', $qi, $q['difficulty'] === 'hard' ? 2 : 1]
            );

            foreach ($q['answers'] as $ai => $a) {
                $this->db->insert(
                    "INSERT INTO quiz_answers (question_id, answer_text, is_correct, sort_order, created_at)
                     VALUES (?, ?, ?, ?, NOW())",
                    [(int) $questionId, $a['text'], $a['is_correct'] ? 1 : 0, $ai]
                );
            }
            $savedCount++;
        }

        return [
            'quiz_id' => (int) $quizId,
            'question_count' => $savedCount,
            'title' => "Quiz: {$title}",
            'status' => 'draft',
        ];
    }
}
