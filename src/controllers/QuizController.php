<?php
/**
 * glulando.de — Quiz Controller v1.0
 * Quizze für Videokurse: Admin CRUD + KI-Generierung + Member-Flow
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class QuizController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    //  ADMIN — Quiz CRUD
    // ═══════════════════════════════════════════════════════════

    public function index(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $courseId = $params['courseId'] ?? $_GET['course_id'] ?? null;

        if ($courseId) {
            $quizzes = $this->db->query(
                "SELECT q.*, 
                        (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = q.id AND qq.is_active = 1) as question_count_live,
                        (SELECT COUNT(*) FROM quiz_attempts qa WHERE qa.quiz_id = q.id) as total_attempts,
                        (SELECT ROUND(AVG(qa2.percentage), 1) FROM quiz_attempts qa2 WHERE qa2.quiz_id = q.id AND qa2.completed_at IS NOT NULL) as avg_score
                 FROM quizzes q 
                 WHERE q.webapp_id = ? AND q.course_id = ?
                 ORDER BY q.video_id ASC, q.created_at ASC",
                [$webapp->id, (int)$courseId]
            );
        } else {
            $quizzes = $this->db->query(
                "SELECT q.*, c.title as course_title,
                        (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = q.id AND qq.is_active = 1) as question_count_live,
                        (SELECT COUNT(*) FROM quiz_attempts qa WHERE qa.quiz_id = q.id) as total_attempts
                 FROM quizzes q
                 LEFT JOIN courses c ON c.id = q.course_id
                 WHERE q.webapp_id = ?
                 ORDER BY q.course_id ASC, q.created_at ASC",
                [$webapp->id]
            );
        }

        Response::success(['quizzes' => $quizzes, 'count' => count($quizzes)]);
    }

    public function show(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT * FROM quizzes WHERE id = ? AND webapp_id = ?",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); }

        $questions = $this->db->query(
            "SELECT * FROM quiz_questions WHERE quiz_id = ? ORDER BY sort_order ASC, id ASC",
            [$quizId]
        );

        $items = [];
        foreach ($questions as $q) {
            $answers = $this->db->query(
                "SELECT * FROM quiz_answers WHERE question_id = ? ORDER BY sort_order ASC, id ASC",
                [$q->id]
            );
            $q->answers = $answers;
            $items[] = $q;
        }

        Response::success(['quiz' => $quiz, 'questions' => $items]);
    }

    public function store(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $title = trim($input['title'] ?? '');
        $courseId = (int)($input['course_id'] ?? 0);
        if (empty($title)) { Response::error('Titel ist erforderlich.', 422); }
        if (!$courseId) { Response::error('course_id ist erforderlich.', 422); }

        $course = $this->db->queryOne(
            "SELECT id FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $webapp->id]
        );
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); }

        $quizId = $this->db->insert(
            "INSERT INTO quizzes (webapp_id, course_id, video_id, title, description, 
             pass_percentage, max_attempts, time_limit_minutes, shuffle_questions, 
             shuffle_answers, show_correct_answers, is_gate, status, generated_by, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', 'manual', ?)",
            [
                $webapp->id, $courseId,
                $input['video_id'] ?? null,
                $title,
                $input['description'] ?? null,
                (int)($input['pass_percentage'] ?? 70),
                (int)($input['max_attempts'] ?? 0),
                (int)($input['time_limit_minutes'] ?? 0),
                (bool)($input['shuffle_questions'] ?? false),
                (bool)($input['shuffle_answers'] ?? false),
                (bool)($input['show_correct_answers'] ?? true),
                (bool)($input['is_gate'] ?? false),
                $user->sub
            ]
        );

        Response::success(['id' => $quizId, 'title' => $title], 'Quiz erstellt.', 201);
    }

    public function update(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT id FROM quizzes WHERE id = ? AND webapp_id = ?",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); }

        $fields = [];
        $values = [];
        $allowed = ['title', 'description', 'video_id', 'status'];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $input)) {
                $fields[] = "{$f} = ?";
                $values[] = $input[$f];
            }
        }
        $intFields = ['pass_percentage', 'max_attempts', 'time_limit_minutes'];
        foreach ($intFields as $f) {
            if (array_key_exists($f, $input)) {
                $fields[] = "{$f} = ?";
                $values[] = (int)$input[$f];
            }
        }
        $boolFields = ['shuffle_questions', 'shuffle_answers', 'show_correct_answers', 'is_gate'];
        foreach ($boolFields as $f) {
            if (array_key_exists($f, $input)) {
                $fields[] = "{$f} = ?";
                $values[] = (bool)$input[$f] ? 1 : 0;
            }
        }

        if (empty($fields)) { Response::error('Keine Änderungen.', 422); }

        $values[] = $quizId;
        $this->db->execute("UPDATE quizzes SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        Response::success(null, 'Quiz aktualisiert.');
    }

    public function destroy(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT id FROM quizzes WHERE id = ? AND webapp_id = ?",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); }

        // Cascade delete
        $questions = $this->db->query("SELECT id FROM quiz_questions WHERE quiz_id = ?", [$quizId]);
        foreach ($questions as $q) {
            $this->db->execute("DELETE FROM quiz_answers WHERE question_id = ?", [$q->id]);
        }
        $this->db->execute("DELETE FROM quiz_questions WHERE quiz_id = ?", [$quizId]);
        $this->db->execute("DELETE FROM quiz_attempts WHERE quiz_id = ?", [$quizId]);
        $this->db->execute("DELETE FROM quizzes WHERE id = ?", [$quizId]);

        Response::success(null, 'Quiz gelöscht.');
    }

    public function togglePublish(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT id, question_count FROM quizzes WHERE id = ? AND webapp_id = ?",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); }

        $newStatus = ($input['status'] ?? '') === 'published' ? 'published' : 'draft';

        if ($newStatus === 'published') {
            $qCount = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM quiz_questions WHERE quiz_id = ? AND is_active = 1",
                [$quizId]
            );
            if ((int)$qCount->cnt === 0) {
                Response::error('Quiz braucht mindestens 1 Frage zum Veröffentlichen.', 422);
            }
        }

        $this->db->execute("UPDATE quizzes SET status = ? WHERE id = ?", [$newStatus, $quizId]);
        Response::success(['status' => $newStatus], $newStatus === 'published' ? 'Quiz veröffentlicht.' : 'Quiz zurückgezogen.');
    }

    // ═══════════════════════════════════════════════════════════
    //  ADMIN — Fragen CRUD
    // ═══════════════════════════════════════════════════════════

    public function addQuestion(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT id FROM quizzes WHERE id = ? AND webapp_id = ?",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); }

        $questionText = trim($input['question_text'] ?? '');
        if (empty($questionText)) { Response::error('Fragetext ist erforderlich.', 422); }

        $maxOrder = $this->db->queryOne(
            "SELECT COALESCE(MAX(sort_order), 0) + 1 as next_order FROM quiz_questions WHERE quiz_id = ?",
            [$quizId]
        );

        $questionId = $this->db->insert(
            "INSERT INTO quiz_questions (quiz_id, type, question_text, explanation, image_url, video_timestamp, sort_order, points)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $quizId,
                $input['type'] ?? 'single_choice',
                $questionText,
                $input['explanation'] ?? null,
                $input['image_url'] ?? null,
                isset($input['video_timestamp']) ? (int)$input['video_timestamp'] : null,
                (int)$maxOrder->next_order,
                (int)($input['points'] ?? 1)
            ]
        );

        // Antworten hinzufügen
        $answers = $input['answers'] ?? [];
        foreach ($answers as $i => $a) {
            $this->db->insert(
                "INSERT INTO quiz_answers (question_id, answer_text, is_correct, sort_order) VALUES (?, ?, ?, ?)",
                [$questionId, $a['text'] ?? $a['answer_text'] ?? '', (bool)($a['is_correct'] ?? false) ? 1 : 0, $i]
            );
        }

        $this->updateQuestionCount($quizId);

        Response::success(['id' => $questionId], 'Frage hinzugefügt.', 201);
    }

    public function updateQuestion(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $questionId = (int)($params['id'] ?? 0);

        $question = $this->db->queryOne(
            "SELECT qq.id, qq.quiz_id FROM quiz_questions qq
             JOIN quizzes q ON q.id = qq.quiz_id
             WHERE qq.id = ? AND q.webapp_id = ?",
            [$questionId, $webapp->id]
        );
        if (!$question) { Response::error('Frage nicht gefunden.', 404); }

        $fields = [];
        $values = [];
        foreach (['question_text', 'type', 'explanation', 'image_url'] as $f) {
            if (array_key_exists($f, $input)) {
                $fields[] = "{$f} = ?";
                $values[] = $input[$f];
            }
        }
        foreach (['video_timestamp', 'sort_order', 'points'] as $f) {
            if (array_key_exists($f, $input)) {
                $fields[] = "{$f} = ?";
                $values[] = (int)$input[$f];
            }
        }
        if (array_key_exists('is_active', $input)) {
            $fields[] = "is_active = ?";
            $values[] = (bool)$input['is_active'] ? 1 : 0;
        }

        if (!empty($fields)) {
            $values[] = $questionId;
            $this->db->execute("UPDATE quiz_questions SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        }

        // Antworten komplett ersetzen wenn mitgegeben
        if (isset($input['answers']) && is_array($input['answers'])) {
            $this->db->execute("DELETE FROM quiz_answers WHERE question_id = ?", [$questionId]);
            foreach ($input['answers'] as $i => $a) {
                $this->db->insert(
                    "INSERT INTO quiz_answers (question_id, answer_text, is_correct, sort_order) VALUES (?, ?, ?, ?)",
                    [$questionId, $a['text'] ?? $a['answer_text'] ?? '', (bool)($a['is_correct'] ?? false) ? 1 : 0, $i]
                );
            }
        }

        $this->updateQuestionCount($question->quiz_id);
        Response::success(null, 'Frage aktualisiert.');
    }

    public function deleteQuestion(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $questionId = (int)($params['id'] ?? 0);

        $question = $this->db->queryOne(
            "SELECT qq.id, qq.quiz_id FROM quiz_questions qq
             JOIN quizzes q ON q.id = qq.quiz_id
             WHERE qq.id = ? AND q.webapp_id = ?",
            [$questionId, $webapp->id]
        );
        if (!$question) { Response::error('Frage nicht gefunden.', 404); }

        $this->db->execute("DELETE FROM quiz_answers WHERE question_id = ?", [$questionId]);
        $this->db->execute("DELETE FROM quiz_questions WHERE id = ?", [$questionId]);
        $this->updateQuestionCount($question->quiz_id);

        Response::success(null, 'Frage gelöscht.');
    }

    public function reorderQuestions(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT id FROM quizzes WHERE id = ? AND webapp_id = ?",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); }

        $order = $input['order'] ?? [];
        foreach ($order as $i => $qId) {
            $this->db->execute(
                "UPDATE quiz_questions SET sort_order = ? WHERE id = ? AND quiz_id = ?",
                [$i, (int)$qId, $quizId]
            );
        }

        Response::success(null, 'Reihenfolge aktualisiert.');
    }

    // ═══════════════════════════════════════════════════════════
    //  ADMIN — KI-Generierung
    // ═══════════════════════════════════════════════════════════

    public function generate(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT q.*, c.title as course_title, c.video_ids 
             FROM quizzes q JOIN courses c ON c.id = q.course_id
             WHERE q.id = ? AND q.webapp_id = ?",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); }

        // Credit-Check
        $creditRow = $this->db->queryOne(
            "SELECT balance FROM webapp_credits WHERE webapp_id = ?",
            [$webapp->id]
        );
        $costRow = $this->db->queryOne(
            "SELECT credits_required FROM credit_costs WHERE feature_key = 'course_quiz_generate' AND active = 1"
        );
        $cost = (int)($costRow->credits_required ?? 1);
        $balance = (int)($creditRow->balance ?? 0);

        if ($balance < $cost) {
            Response::error('Nicht genug Credits. Benötigt: ' . $cost . ', Verfügbar: ' . $balance, 402);
        }

        $count = min((int)($input['count'] ?? 8), 15);
        $difficulty = $input['difficulty'] ?? 'medium';
        $videoId = $input['video_id'] ?? $quiz->video_id;

        // Video-Kontext aufbauen
        $videoContext = $this->buildVideoContext($quiz, $videoId);

        $prompt = "Du bist ein Quiz-Ersteller für Online-Kurse im deutschsprachigen Raum.

Erstelle {$count} Quiz-Fragen basierend auf folgendem Kurs-Inhalt:

KURS: {$quiz->course_title}
KAPITEL/VIDEO-ID: {$videoId}
QUIZ-TITEL: {$quiz->title}

KONTEXT:
{$videoContext}

REGELN:
- Schwierigkeit: {$difficulty} (easy = Grundverständnis, medium = Anwendung, hard = Analyse)
- Fragetypen verteilen: ca. 50% single_choice, 25% true_false, 25% multiple_choice
- Jede single_choice/multiple_choice Frage hat genau 4 Antwortoptionen
- true_false hat genau 2 Antworten: Wahr und Falsch
- Multiple Choice: 2-3 richtige Antworten
- Fragen auf Deutsch
- Jede Frage hat eine kurze Erklärung (explanation) warum die Antwort stimmt

Antworte NUR mit validem JSON Array, kein Markdown, kein Preamble:

[
  {
    \"type\": \"single_choice\",
    \"question_text\": \"...\",
    \"explanation\": \"...\",
    \"video_timestamp\": null,
    \"answers\": [
      { \"text\": \"...\", \"is_correct\": false },
      { \"text\": \"...\", \"is_correct\": true },
      { \"text\": \"...\", \"is_correct\": false },
      { \"text\": \"...\", \"is_correct\": false }
    ]
  }
]";

        // KI aufrufen (Gemini bevorzugt)
        $aiConfig = $this->db->queryOne(
            "SELECT gemini_api_key, openai_api_key FROM webapp_api_configs WHERE webapp_id = ?",
            [$webapp->id]
        );

        $apiKey = $aiConfig->gemini_api_key ?? $aiConfig->openai_api_key ?? null;
        if (!$apiKey) {
            Response::error('Kein KI-API-Key konfiguriert. Bitte unter Einstellungen > API-Keys hinterlegen.', 422);
        }

        // Gemini API Call
        $generated = $this->callGeminiForQuiz($apiKey, $prompt);

        if (!$generated || !is_array($generated)) {
            Response::error('KI konnte keine Fragen generieren. Bitte erneut versuchen.', 500);
        }

        // Credits abbuchen
        $this->db->execute(
            "UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ? WHERE webapp_id = ?",
            [$cost, $cost, $webapp->id]
        );
        $newBalance = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webapp->id]);
        $this->db->insert(
            "INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after, created_at)
             VALUES (?, ?, 'usage', ?, 'course_quiz_generate', 'Quiz-Fragen KI-generiert', ?, NOW())",
            [$webapp->id, $user->sub, -$cost, (int)$newBalance->balance]
        );

        // generated_by aktualisieren
        $currentType = $quiz->generated_by;
        $newType = $currentType === 'manual' ? 'ai' : 'mixed';
        $existingQuestions = $this->db->queryOne("SELECT COUNT(*) as cnt FROM quiz_questions WHERE quiz_id = ?", [$quizId]);
        if ((int)$existingQuestions->cnt > 0) { $newType = 'mixed'; }
        $this->db->execute("UPDATE quizzes SET generated_by = ? WHERE id = ?", [$newType, $quizId]);

        Response::success([
            'generated_questions' => $generated,
            'count' => count($generated),
            'credits_used' => $cost,
            'balance' => (int)$newBalance->balance
        ], count($generated) . ' Fragen generiert. Prüfe und übernimm die passenden.');
    }

    public function importGenerated(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT id FROM quizzes WHERE id = ? AND webapp_id = ?",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); }

        $questions = $input['questions'] ?? [];
        if (empty($questions)) { Response::error('Keine Fragen zum Importieren.', 422); }

        $maxOrder = $this->db->queryOne(
            "SELECT COALESCE(MAX(sort_order), 0) as max_order FROM quiz_questions WHERE quiz_id = ?",
            [$quizId]
        );
        $order = (int)$maxOrder->max_order;
        $imported = 0;

        foreach ($questions as $q) {
            $order++;
            $questionId = $this->db->insert(
                "INSERT INTO quiz_questions (quiz_id, type, question_text, explanation, video_timestamp, sort_order, points)
                 VALUES (?, ?, ?, ?, ?, ?, 1)",
                [
                    $quizId,
                    $q['type'] ?? 'single_choice',
                    $q['question_text'] ?? '',
                    $q['explanation'] ?? null,
                    isset($q['video_timestamp']) ? (int)$q['video_timestamp'] : null,
                    $order
                ]
            );

            foreach (($q['answers'] ?? []) as $i => $a) {
                $this->db->insert(
                    "INSERT INTO quiz_answers (question_id, answer_text, is_correct, sort_order) VALUES (?, ?, ?, ?)",
                    [$questionId, $a['text'] ?? '', (bool)($a['is_correct'] ?? false) ? 1 : 0, $i]
                );
            }
            $imported++;
        }

        $this->updateQuestionCount($quizId);
        $this->db->execute("UPDATE quizzes SET generated_by = 'mixed' WHERE id = ? AND generated_by = 'manual'", [$quizId]);

        Response::success(['imported' => $imported], $imported . ' Fragen importiert.');
    }

    // ═══════════════════════════════════════════════════════════
    //  ADMIN — Statistiken
    // ═══════════════════════════════════════════════════════════

    public function stats(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT id, title FROM quizzes WHERE id = ? AND webapp_id = ?",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); }

        $overview = $this->db->queryOne(
            "SELECT COUNT(*) as total_attempts,
                    ROUND(AVG(percentage), 1) as avg_score,
                    ROUND(SUM(CASE WHEN passed = 1 THEN 1 ELSE 0 END) / COUNT(*) * 100, 1) as pass_rate,
                    ROUND(AVG(time_spent_seconds), 0) as avg_time_seconds
             FROM quiz_attempts WHERE quiz_id = ? AND completed_at IS NOT NULL",
            [$quizId]
        );

        // Häufig falsche Fragen
        $attempts = $this->db->query(
            "SELECT answers_json FROM quiz_attempts WHERE quiz_id = ? AND completed_at IS NOT NULL",
            [$quizId]
        );

        $errorCounts = [];
        $totalAnswered = [];
        foreach ($attempts as $a) {
            $answers = json_decode($a->answers_json ?? '{}', true);
            foreach ($answers as $qId => $detail) {
                $totalAnswered[$qId] = ($totalAnswered[$qId] ?? 0) + 1;
                if (!($detail['is_correct'] ?? true)) {
                    $errorCounts[$qId] = ($errorCounts[$qId] ?? 0) + 1;
                }
            }
        }

        $hardQuestions = [];
        foreach ($errorCounts as $qId => $errors) {
            $total = $totalAnswered[$qId] ?? 1;
            $rate = round(($errors / $total) * 100, 1);
            $q = $this->db->queryOne("SELECT question_text FROM quiz_questions WHERE id = ?", [(int)$qId]);
            $hardQuestions[] = [
                'question_id' => (int)$qId,
                'question_text' => $q->question_text ?? '',
                'error_rate' => $rate,
                'wrong_count' => $errors,
                'total_count' => $total
            ];
        }
        usort($hardQuestions, fn($a, $b) => $b['error_rate'] <=> $a['error_rate']);

        Response::success([
            'quiz_title' => $quiz->title,
            'total_attempts' => (int)($overview->total_attempts ?? 0),
            'avg_score' => (float)($overview->avg_score ?? 0),
            'pass_rate' => (float)($overview->pass_rate ?? 0),
            'avg_time_seconds' => (int)($overview->avg_time_seconds ?? 0),
            'hard_questions' => array_slice($hardQuestions, 0, 10)
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    //  MEMBER — Quiz absolvieren
    // ═══════════════════════════════════════════════════════════

    public function byCourse(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $courseId = (int)($params['courseId'] ?? 0);

        $quizzes = $this->db->query(
            "SELECT q.id, q.title, q.description, q.video_id, q.pass_percentage,
                    q.max_attempts, q.time_limit_minutes, q.is_gate, q.question_count,
                    (SELECT MAX(qa.passed) FROM quiz_attempts qa WHERE qa.quiz_id = q.id AND qa.user_id = ?) as best_passed,
                    (SELECT MAX(qa2.percentage) FROM quiz_attempts qa2 WHERE qa2.quiz_id = q.id AND qa2.user_id = ?) as best_score,
                    (SELECT COUNT(*) FROM quiz_attempts qa3 WHERE qa3.quiz_id = q.id AND qa3.user_id = ?) as my_attempts
             FROM quizzes q
             WHERE q.webapp_id = ? AND q.course_id = ? AND q.status = 'published'
             ORDER BY q.video_id ASC",
            [$user->sub, $user->sub, $user->sub, $webapp->id, $courseId]
        );

        Response::success(['quizzes' => $quizzes]);
    }

    public function memberShow(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT id, title, description, pass_percentage, max_attempts, time_limit_minutes,
                    shuffle_questions, shuffle_answers, show_correct_answers, is_gate, question_count
             FROM quizzes WHERE id = ? AND webapp_id = ? AND status = 'published'",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); }

        $questions = $this->db->query(
            "SELECT id, type, question_text, image_url, video_timestamp, points
             FROM quiz_questions WHERE quiz_id = ? AND is_active = 1
             ORDER BY sort_order ASC",
            [$quizId]
        );

        $items = [];
        foreach ($questions as $q) {
            $answers = $this->db->query(
                "SELECT id, answer_text, sort_order FROM quiz_answers 
                 WHERE question_id = ? ORDER BY sort_order ASC",
                [$q->id]
            );
            // NICHT is_correct mitsenden an Member!
            $q->answers = $answers;
            $items[] = $q;
        }

        // Optional mischen
        if ($quiz->shuffle_questions) { shuffle($items); }
        if ($quiz->shuffle_answers) {
            foreach ($items as &$q) {
                shuffle($q->answers);
            }
        }

        Response::success(['quiz' => $quiz, 'questions' => $items]);
    }

    public function start(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT id, max_attempts FROM quizzes WHERE id = ? AND webapp_id = ? AND status = 'published'",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht verfügbar.', 404); }

        if ($quiz->max_attempts > 0) {
            $count = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM quiz_attempts WHERE quiz_id = ? AND user_id = ?",
                [$quizId, $user->sub]
            );
            if ((int)$count->cnt >= $quiz->max_attempts) {
                Response::error('Maximale Versuche (' . $quiz->max_attempts . ') erreicht.', 403);
            }
        }

        Response::success(['quiz_id' => $quizId, 'started_at' => date('c')], 'Quiz gestartet.');
    }

    public function submit(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT * FROM quizzes WHERE id = ? AND webapp_id = ? AND status = 'published'",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht verfügbar.', 404); }

        // Max-Versuche prüfen
        if ($quiz->max_attempts > 0) {
            $count = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM quiz_attempts WHERE quiz_id = ? AND user_id = ?",
                [$quizId, $user->sub]
            );
            if ((int)$count->cnt >= $quiz->max_attempts) {
                Response::error('Maximale Versuche erreicht.', 403);
            }
        }

        $submitted = $input['answers'] ?? [];
        $startedAt = $input['started_at'] ?? null;
        $timeSpent = $input['time_spent_seconds'] ?? 0;

        // Fragen + korrekte Antworten laden
        $questions = $this->db->query(
            "SELECT id, type, points, explanation FROM quiz_questions 
             WHERE quiz_id = ? AND is_active = 1",
            [$quizId]
        );

        $score = 0;
        $maxScore = 0;
        $details = [];

        foreach ($questions as $q) {
            $maxScore += (int)$q->points;
            $correctAnswers = $this->db->query(
                "SELECT id, is_correct FROM quiz_answers WHERE question_id = ?",
                [$q->id]
            );

            $correctIds = array_map(fn($a) => (string)$a->id, array_filter($correctAnswers, fn($a) => $a->is_correct));
            $selectedIds = array_map('strval', $submitted[$q->id] ?? []);

            // Single array wrapping
            if (!is_array($selectedIds)) { $selectedIds = [$selectedIds]; }

            $isCorrect = $this->evaluateAnswer($q->type, $correctIds, $selectedIds);
            if ($isCorrect) { $score += (int)$q->points; }

            $details[$q->id] = [
                'selected' => $selectedIds,
                'correct' => $correctIds,
                'is_correct' => $isCorrect,
                'explanation' => $quiz->show_correct_answers ? $q->explanation : null
            ];
        }

        $percentage = $maxScore > 0 ? round(($score / $maxScore) * 100, 2) : 0;
        $passed = $percentage >= $quiz->pass_percentage;

        $attemptNum = $this->db->queryOne(
            "SELECT COALESCE(MAX(attempt_number), 0) + 1 as next FROM quiz_attempts WHERE quiz_id = ? AND user_id = ?",
            [$quizId, $user->sub]
        );

        $this->db->insert(
            "INSERT INTO quiz_attempts (quiz_id, user_id, webapp_id, score, max_score, percentage, passed,
             started_at, completed_at, time_spent_seconds, answers_json, attempt_number)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)",
            [
                $quizId, $user->sub, $webapp->id,
                $score, $maxScore, $percentage, $passed ? 1 : 0,
                $startedAt ?? date('Y-m-d H:i:s'),
                (int)$timeSpent,
                json_encode($details),
                (int)$attemptNum->next
            ]
        );

        // course_progress.quiz_passed aktualisieren
        if ($passed && $quiz->video_id) {
            $this->db->execute(
                "UPDATE course_progress SET quiz_passed = 1 
                 WHERE user_id = ? AND course_id = ? AND video_id = ?",
                [$user->sub, $quiz->course_id, $quiz->video_id]
            );
        }

        Response::success([
            'score' => $score,
            'max_score' => $maxScore,
            'percentage' => $percentage,
            'passed' => $passed,
            'pass_percentage' => (int)$quiz->pass_percentage,
            'attempt_number' => (int)$attemptNum->next,
            'details' => $quiz->show_correct_answers ? $details : null
        ], $passed ? '🎉 Bestanden!' : 'Leider nicht bestanden. Versuch es erneut!');
    }

    public function myAttempts(array $params): void
    {
        $user = $this->getAuthUser();
        $quizId = (int)($params['id'] ?? 0);

        $attempts = $this->db->query(
            "SELECT id, score, max_score, percentage, passed, attempt_number, 
                    time_spent_seconds, completed_at
             FROM quiz_attempts WHERE quiz_id = ? AND user_id = ?
             ORDER BY attempt_number DESC",
            [$quizId, $user->sub]
        );

        Response::success(['attempts' => $attempts]);
    }

    public function gateStatus(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $quizId = (int)($params['id'] ?? 0);

        $quiz = $this->db->queryOne(
            "SELECT id, is_gate, pass_percentage FROM quizzes WHERE id = ? AND webapp_id = ?",
            [$quizId, $webapp->id]
        );
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); }

        if (!$quiz->is_gate) {
            Response::success(['unlocked' => true, 'is_gate' => false]);
            return;
        }

        $best = $this->db->queryOne(
            "SELECT MAX(percentage) as best_score, MAX(passed) as ever_passed
             FROM quiz_attempts WHERE quiz_id = ? AND user_id = ?",
            [$quizId, $user->sub]
        );

        Response::success([
            'unlocked' => (bool)($best->ever_passed ?? false),
            'is_gate' => true,
            'best_score' => (float)($best->best_score ?? 0),
            'required' => (int)$quiz->pass_percentage
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    //  PRIVATE HELPERS
    // ═══════════════════════════════════════════════════════════

    private function evaluateAnswer(string $type, array $correctIds, array $selectedIds): bool
    {
        if (empty($correctIds) || empty($selectedIds)) { return false; }

        sort($correctIds);
        sort($selectedIds);

        if ($type === 'single_choice' || $type === 'true_false') {
            return count($selectedIds) === 1 && in_array($selectedIds[0], $correctIds);
        }

        // multiple_choice: exakt gleiche Auswahl
        return $correctIds === $selectedIds;
    }

    private function updateQuestionCount(int $quizId): void
    {
        $count = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM quiz_questions WHERE quiz_id = ? AND is_active = 1",
            [$quizId]
        );
        $this->db->execute(
            "UPDATE quizzes SET question_count = ? WHERE id = ?",
            [(int)$count->cnt, $quizId]
        );
    }

    private function buildVideoContext(object $quiz, ?string $videoId): string
    {
        $context = "Kurstitel: {$quiz->course_title}\n";

        if ($videoId) {
            $videoIds = json_decode($quiz->video_ids ?? '[]', true) ?: [];
            foreach ($videoIds as $v) {
                if (is_array($v)) {
                    $vId = $v['id'] ?? '';
                    if ($vId === $videoId) {
                        $context .= "Video-Titel: " . ($v['title'] ?? 'Unbekannt') . "\n";
                        if (!empty($v['description'])) {
                            $context .= "Beschreibung: {$v['description']}\n";
                        }
                        break;
                    }
                }
            }
        }

        $context .= "\nBitte generiere Fragen die das Verständnis des Kurs-Inhalts testen.";
        return $context;
    }

    private function callGeminiForQuiz(string $apiKey, string $prompt): ?array
    {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . $apiKey;

        $payload = json_encode([
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature' => 0.7,
                'maxOutputTokens' => 4096,
                'responseMimeType' => 'application/json'
            ]
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) { return null; }

        $data = json_decode($response, true);
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!$text) { return null; }

        // JSON parsen (ggf. Markdown-Fence entfernen)
        $text = trim($text);
        $text = preg_replace('/^```json\s*/', '', $text);
        $text = preg_replace('/\s*```$/', '', $text);

        $parsed = json_decode($text, true);
        return is_array($parsed) ? $parsed : null;
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
