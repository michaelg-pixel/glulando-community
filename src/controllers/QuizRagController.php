<?php
/**
 * glulando.de — Quiz RAG Controller v1.0
 * 
 * 3 Features:
 * 1. POST /api/v1/admin/quizzes/suggest-question   → KI-Vorschlag beim manuellen Anlegen
 * 2. POST /api/v1/admin/quizzes/{id}/generate-rag   → KI-Generierung MIT RAG (ersetzt alte generate)
 * 3. POST /api/v1/quizzes/{id}/explain              → Member: RAG-Erklärung bei falscher Antwort
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;

class QuizRagController
{
    private Database $db;
    private AiService $ai;
    private RagService $rag;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->rag = new RagService();
    }

    // ═══════════════════════════════════════════════════════════
    // 1. ADMIN: KI-Vorschlag beim manuellen Fragen-Anlegen
    // ═══════════════════════════════════════════════════════════

    public function suggestQuestion(array $params = []): void
    {
        $this->requireAuth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->jsonInput();

        $topic = trim($input['topic'] ?? '');
        $quizTitle = trim($input['quiz_title'] ?? '');
        $existingQuestions = $input['existing_questions'] ?? [];
        $count = min((int)($input['count'] ?? 3), 5);
        $difficulty = $input['difficulty'] ?? 'medium';

        if (empty($topic) && empty($quizTitle)) {
            Response::error('Thema oder Quiz-Titel erforderlich.', 422);
            return;
        }

        $searchQuery = implode(' ', array_filter([$topic, $quizTitle, $difficulty]));
        $ragContext = $this->getRag($wid, $searchQuery);

        // Bestehende Fragen als Kontext, damit keine Duplikate kommen
        $existingCtx = '';
        if (!empty($existingQuestions)) {
            $existingCtx = "\n\nBEREITS VORHANDENE FRAGEN (keine Duplikate!):\n";
            foreach (array_slice($existingQuestions, 0, 10) as $i => $q) {
                $existingCtx .= ($i + 1) . ". " . ($q['question_text'] ?? $q) . "\n";
            }
        }

        $system = "Du bist ein Quiz-Experte. Antworte NUR mit validem JSON-Array.";
        if ($ragContext) {
            $system .= "\nNutze das Fachwissen aus der Wissensdatenbank fuer praezise, relevante Fragen.";
        }

        $prompt = "Erstelle {$count} Quiz-Fragen auf Deutsch zum Thema: \"{$topic}\""
            . ($quizTitle ? " (Quiz: \"{$quizTitle}\")" : "")
            . "\nSchwierigkeit: {$difficulty}"
            . "\n\nRegeln:\n- Mix aus single_choice, true_false, multiple_choice"
            . "\n- single_choice/multiple_choice: 4 Antworten"
            . "\n- true_false: 2 Antworten (Wahr, Falsch)"
            . "\n- Jede Frage mit explanation"
            . "\n- Verstaendnis testen, nicht nur Fakten"
            . $existingCtx
            . ($ragContext ? "\n{$ragContext}" : "")
            . "\n\nJSON-Format:\n[{\"type\":\"single_choice\",\"question_text\":\"...\",\"explanation\":\"...\",\"answers\":[{\"text\":\"...\",\"is_correct\":false}]}]";

        try {
            $r = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.7, 3000);
            $parsed = $this->parseJson($r['content'] ?? '');

            if (!is_array($parsed) || empty($parsed)) {
                Response::error('KI konnte keine Vorschlaege generieren.', 500);
                return;
            }

            Response::success([
                'suggestions' => $parsed,
                'count' => count($parsed),
                'rag_used' => !empty($ragContext),
            ], count($parsed) . ' Vorschlaege generiert.');
        } catch (\Throwable $e) {
            error_log("QuizRagController::suggestQuestion error: " . $e->getMessage());
            Response::error('Fehler bei der KI-Generierung.', 500);
        }
    }

    // ═══════════════════════════════════════════════════════════
    // 2. ADMIN: KI-Generierung MIT RAG (Upgrade der alten generate)
    // ═══════════════════════════════════════════════════════════

    public function generateWithRag(string $id = ''): void
    {
        $this->requireAuth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->jsonInput();
        $quizId = (int)$id;

        $quiz = $this->db->queryOne(
            "SELECT q.*, c.title as course_title FROM quizzes q LEFT JOIN courses c ON c.id = q.course_id WHERE q.id = ? AND q.webapp_id = ?",
            [$quizId, $wid]
        );
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); return; }

        // Credit-Check
        $creditRow = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        $costRow = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = 'course_quiz_generate' AND active = 1");
        $cost = (int)($costRow->credits_required ?? 1);
        $balance = (int)($creditRow->balance ?? 0);
        if ($balance < $cost) {
            Response::error("Nicht genug Credits. Benoetigt: {$cost}, Verfuegbar: {$balance}", 402);
            return;
        }

        $count = min((int)($input['count'] ?? 8), 15);
        $difficulty = $input['difficulty'] ?? 'medium';

        // RAG-Kontext holen
        $searchQuery = implode(' ', array_filter([
            $quiz->title, $quiz->course_title ?? '', $difficulty, 'Quiz Pruefungsfragen'
        ]));
        $ragContext = $this->getRag($wid, $searchQuery);

        $system = "Du bist ein Quiz-Experte fuer Online-Kurse. Antworte NUR mit validem JSON.";
        if ($ragContext) {
            $system .= "\nNutze das Fachwissen aus der Wissensdatenbank fuer praezisere, relevantere Fragen.";
        }

        $prompt = "Erstelle {$count} Quiz-Fragen auf Deutsch."
            . "\n\nQUIZ: {$quiz->title}"
            . "\nKURS: " . ($quiz->course_title ?? 'Unbekannt')
            . "\nSCHWIERIGKEIT: {$difficulty}"
            . "\n\nRegeln:\n- ca. 50% single_choice, 25% true_false, 25% multiple_choice"
            . "\n- single_choice/multiple_choice: genau 4 Antworten"
            . "\n- true_false: genau 2 (Wahr, Falsch)"
            . "\n- Jede Frage mit kurzer Erklaerung (explanation)"
            . "\n- Verstaendnis testen, nicht nur Fakten"
            . ($ragContext ? "\n{$ragContext}" : "")
            . "\n\nJSON:\n[{\"type\":\"single_choice\",\"question_text\":\"...\",\"explanation\":\"...\",\"answers\":[{\"text\":\"...\",\"is_correct\":false}]}]";

        try {
            $r = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.7, 4000);
            $parsed = $this->parseJson($r['content'] ?? '');

            if (!is_array($parsed) || empty($parsed)) {
                Response::error('KI konnte keine Fragen generieren.', 500);
                return;
            }

            // Credits abbuchen
            $user = $GLOBALS['auth_user'];
            $this->db->execute(
                "UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ? WHERE webapp_id = ?",
                [$cost, $cost, $wid]
            );
            $newBal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
            $this->db->insert(
                "INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after, created_at) VALUES (?, ?, 'usage', ?, 'course_quiz_generate', 'Quiz KI-Generierung (RAG)', ?, NOW())",
                [$wid, $user->sub ?? 0, -$cost, (int)($newBal->balance ?? 0)]
            );

            Response::success([
                'generated_questions' => $parsed,
                'count' => count($parsed),
                'credits_used' => $cost,
                'balance' => (int)($newBal->balance ?? 0),
                'rag_used' => !empty($ragContext),
            ], count($parsed) . ' Fragen generiert (RAG-enhanced).');
        } catch (\Throwable $e) {
            error_log("QuizRagController::generateWithRag error: " . $e->getMessage());
            Response::error('Fehler bei der KI-Generierung.', 500);
        }
    }

    // ═══════════════════════════════════════════════════════════
    // 3. MEMBER: RAG-Erklaerung bei falscher Antwort
    // ═══════════════════════════════════════════════════════════

    public function explainAnswer(string $id = ''): void
    {
        $user = $this->requireAuth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->jsonInput();
        $questionId = (int)$id;

        // Frage + Quiz laden
        $question = $this->db->queryOne(
            "SELECT qq.*, q.webapp_id, q.title as quiz_title, q.course_id
             FROM quiz_questions qq
             JOIN quizzes q ON q.id = qq.quiz_id
             WHERE qq.id = ? AND q.webapp_id = ? AND q.status = 'published'",
            [$questionId, $wid]
        );
        if (!$question) { Response::error('Frage nicht gefunden.', 404); return; }

        // Richtige Antworten holen
        $correctAnswers = $this->db->query(
            "SELECT answer_text FROM quiz_answers WHERE question_id = ? AND is_correct = 1",
            [$questionId]
        );
        $correctTexts = array_map(fn($a) => $a->answer_text, $correctAnswers);

        // Gewaehlte (falsche) Antwort
        $selectedAnswer = trim($input['selected_answer'] ?? '');

        // RAG-Kontext
        $ragContext = $this->getRag($wid, $question->question_text);

        $system = "Du bist ein freundlicher Lern-Coach. Erklaere kurz und verstaendlich auf Deutsch, warum die Antwort falsch war und was richtig ist. Nutze das Fachwissen wenn vorhanden. Max 3-4 Saetze, ermutigend.";

        $prompt = "Quiz: \"{$question->quiz_title}\"\nFrage: \"{$question->question_text}\""
            . "\nRichtige Antwort(en): " . implode(', ', $correctTexts)
            . ($selectedAnswer ? "\nGewaehlt (falsch): \"{$selectedAnswer}\"" : "")
            . ($question->explanation ? "\nOriginal-Erklaerung: \"{$question->explanation}\"" : "")
            . ($ragContext ? "\n{$ragContext}" : "")
            . "\n\nErklaere freundlich warum die richtige Antwort korrekt ist.";

        try {
            $r = $this->ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.7, 500);
            $explanation = trim($r['content'] ?? '');

            if (empty($explanation)) {
                // Fallback auf gespeicherte Erklaerung
                $explanation = $question->explanation ?? 'Leider keine Erklaerung verfuegbar.';
            }

            Response::success([
                'question_id' => $questionId,
                'explanation' => $explanation,
                'correct_answers' => $correctTexts,
                'rag_used' => !empty($ragContext),
            ]);
        } catch (\Throwable $e) {
            // Fallback
            Response::success([
                'question_id' => $questionId,
                'explanation' => $question->explanation ?? 'Erklaerung konnte nicht generiert werden.',
                'correct_answers' => $correctTexts,
                'rag_used' => false,
            ]);
        }
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

    private function getRag(int $wid, string $query): string
    {
        try {
            $chunks = $this->rag->retrieve($wid, $query);
            return empty($chunks) ? '' : $this->rag->buildContextBlock($chunks);
        } catch (\Throwable $e) { return ''; }
    }

    private function parseJson(string $content): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', trim($content));
        $clean = preg_replace('/\s*```$/m', '', $clean);
        $parsed = json_decode($clean, true);
        if (!$parsed && preg_match('/[\[\{][\s\S]*[\]\}]/m', $clean, $m)) {
            $parsed = json_decode($m[0], true);
        }
        return $parsed;
    }

    private function requireAuth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function jsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
