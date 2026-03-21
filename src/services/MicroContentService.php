<?php
/**
 * glulando.de — Micro Content Service v1.0
 * Generiert automatisch aus RAG:
 *   - Daily Nuggets (kurzer Tipp aus Kurs-Content)
 *   - Quiz des Tages (1 Frage aus letzter Lektion)
 *   - Wochen-Report (Fortschritts-Zusammenfassung)
 *
 * Je 1 Credit pro generiertem Stueck (Admin-Pool).
 * Wird vom Cron aufgerufen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MicroContentService
{
    private Database $db;
    private AiService $ai;
    private RagService $rag;
    private CreditService $credits;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->rag = new RagService();
        $this->credits = new CreditService();
    }

    /**
     * Daily Nugget: Kurzer Tipp aus RAG fuer einen Member.
     * Returnt null wenn kein RAG-Content oder Credits fehlen.
     */
    public function generateDailyNugget(int $wid, int $userId, string $coachName): ?array
    {
        if ($this->alreadySentToday($wid, $userId, 'daily_nugget')) return null;
        if (!$this->webappHasCredits($wid, 1)) return null;

        // RAG-Chunks holen (zufaellig, nicht die letzten)
        $chunks = $this->getRandomChunks($wid, 3);
        if (empty($chunks)) return null;

        $chunkTexts = implode("\n\n", array_map(fn($c) => $c['text'], $chunks));
        $prompt = "Du bist {$coachName}. Erstelle einen kurzen, motivierenden Tipp des Tages (max 3 Saetze) basierend auf diesem Wissen. Sprich den User direkt an (du/dein). Kein Titel, nur der Tipp-Text. Am Ende: ein konkreter Mini-Tipp fuer heute.\n\nWISSEN:\n{$chunkTexts}";

        try {
            $model = $this->ai->resolveModel($wid, 'coaching');
            $result = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Erstelle den Tipp des Tages.']], $model, $wid, 0.8, 300);
            $text = trim($result['content'] ?? '');
            if (empty($text) || mb_strlen($text) < 20) return null;

            $this->deductWebappCredits($wid, 1, 'Daily Nugget');

            $id = $this->db->insert(
                "INSERT INTO micro_content_log (webapp_id, user_id, content_type, title, body, source_chunk_ids, credit_cost) VALUES (?, ?, 'daily_nugget', ?, ?, ?, 1)",
                [$wid, $userId, "Tipp von {$coachName}", $text, json_encode(array_column($chunks, 'source'))]
            );

            return ['id' => $id, 'title' => "Tipp von {$coachName}", 'body' => $text, 'type' => 'daily_nugget'];
        } catch (\Exception $e) {
            error_log("MicroContent Nugget Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Quiz des Tages: 1 Multiple-Choice Frage aus RAG.
     */
    public function generateQuiz(int $wid, int $userId, string $coachName): ?array
    {
        if ($this->alreadySentToday($wid, $userId, 'quiz')) return null;
        if (!$this->webappHasCredits($wid, 1)) return null;

        $chunks = $this->getRandomChunks($wid, 2);
        if (empty($chunks)) return null;

        $chunkTexts = implode("\n\n", array_map(fn($c) => $c['text'], $chunks));
        $prompt = "Erstelle genau 1 Quiz-Frage im JSON-Format basierend auf diesem Wissen. Die Frage soll lehrreich und nicht zu schwer sein.\n\nFormat (NUR JSON, kein anderer Text):\n{\"question\":\"...\",\"options\":[\"A) ...\",\"B) ...\",\"C) ...\",\"D) ...\"],\"correct\":0,\"explanation\":\"...\"}\n\ncorrect = Index der richtigen Antwort (0-3).\n\nWISSEN:\n{$chunkTexts}";

        try {
            $model = $this->ai->resolveModel($wid, 'coaching');
            $result = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Erstelle die Quiz-Frage.']], $model, $wid, 0.5, 500);
            $raw = trim($result['content'] ?? '');

            // JSON extrahieren
            if (preg_match('/\{[^{}]*"question"[^{}]*\}/s', $raw, $m)) {
                $quiz = json_decode($m[0], true);
            } else {
                $quiz = json_decode($raw, true);
            }

            if (!$quiz || empty($quiz['question']) || empty($quiz['options']) || !isset($quiz['correct'])) return null;

            $this->deductWebappCredits($wid, 1, 'Quiz des Tages');

            $title = "Quiz von {$coachName}";
            $body = $quiz['question'];

            $id = $this->db->insert(
                "INSERT INTO micro_content_log (webapp_id, user_id, content_type, title, body, quiz_data, credit_cost) VALUES (?, ?, 'quiz', ?, ?, ?, 1)",
                [$wid, $userId, $title, $body, json_encode($quiz, JSON_UNESCAPED_UNICODE)]
            );

            return ['id' => $id, 'title' => $title, 'body' => $body, 'quiz' => $quiz, 'type' => 'quiz'];
        } catch (\Exception $e) {
            error_log("MicroContent Quiz Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Wochen-Report: Zusammenfassung der Member-Aktivitaet.
     */
    public function generateWeeklyReport(int $wid, int $userId, string $coachName): ?array
    {
        if (!$this->webappHasCredits($wid, 1)) return null;

        // Daten sammeln
        $stats = $this->getWeeklyStats($wid, $userId);
        if (empty($stats['any_activity'])) return null;

        $prompt = "Du bist {$coachName}. Erstelle einen kurzen, motivierenden Wochen-Report (max 5 Saetze) fuer diesen Member. Nutze du/dein. Feiere Erfolge, ermutige bei wenig Aktivitaet.\n\n"
            . "STATS DIESE WOCHE:\n"
            . "- Lektionen abgeschlossen: {$stats['lessons_done']}\n"
            . "- Quiz bestanden: {$stats['quizzes_passed']}\n"
            . "- Community-Posts: {$stats['posts']}\n"
            . "- Chat-Nachrichten: {$stats['chat_msgs']}\n"
            . "- Tage aktiv: {$stats['days_active']}/7\n"
            . ($stats['streak'] > 0 ? "- Aktueller Streak: {$stats['streak']} Tage\n" : '');

        try {
            $model = $this->ai->resolveModel($wid, 'coaching');
            $result = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Erstelle den Wochen-Report.']], $model, $wid, 0.7, 400);
            $text = trim($result['content'] ?? '');
            if (empty($text)) return null;

            $this->deductWebappCredits($wid, 1, 'Wochen-Report');

            $id = $this->db->insert(
                "INSERT INTO micro_content_log (webapp_id, user_id, content_type, title, body, credit_cost) VALUES (?, ?, 'weekly_report', ?, ?, 1)",
                [$wid, $userId, "Deine Woche mit {$coachName}", $text]
            );

            return ['id' => $id, 'title' => "Deine Woche mit {$coachName}", 'body' => $text, 'type' => 'weekly_report', 'stats' => $stats];
        } catch (\Exception $e) {
            error_log("MicroContent Report Error: " . $e->getMessage());
            return null;
        }
    }

    /** Zufaellige RAG-Chunks holen */
    private function getRandomChunks(int $wid, int $limit = 3): array
    {
        $rows = $this->db->query(
            "SELECT chunk_text as text, ks.title as source FROM knowledge_chunks kc JOIN knowledge_sources ks ON ks.id = kc.source_id WHERE kc.webapp_id = ? AND ks.status = 'active' ORDER BY RAND() LIMIT ?",
            [$wid, $limit]
        );
        return array_map(fn($r) => ['text' => mb_substr($r->text, 0, 800), 'source' => $r->source], $rows);
    }

    /** Wochen-Stats aggregieren */
    private function getWeeklyStats(int $wid, int $userId): array
    {
        $lessons = $this->db->queryOne("SELECT COUNT(*) as cnt FROM course_progress WHERE user_id = ? AND completed = 1 AND completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$userId]);
        $quizzes = $this->db->queryOne("SELECT COUNT(*) as cnt FROM quiz_results WHERE user_id = ? AND passed = 1 AND completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$userId]);
        $posts = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE user_id = ? AND webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$userId, $wid]);
        $chats = $this->db->queryOne("SELECT COUNT(*) as cnt FROM chat_messages WHERE user_id = ? AND webapp_id = ? AND role = 'user' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$userId, $wid]);
        $days = $this->db->queryOne("SELECT COUNT(DISTINCT DATE(created_at)) as cnt FROM chat_messages WHERE user_id = ? AND webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$userId, $wid]);

        $streak = 0;
        try {
            $s = $this->db->queryOne("SELECT current_streak FROM gamification_balances WHERE user_id = ? AND webapp_id = ?", [$userId, $wid]);
            $streak = (int)($s->current_streak ?? 0);
        } catch (\Exception $e) {}

        $ld = (int)($lessons->cnt ?? 0);
        $qp = (int)($quizzes->cnt ?? 0);
        $pc = (int)($posts->cnt ?? 0);
        $cm = (int)($chats->cnt ?? 0);

        return [
            'lessons_done' => $ld, 'quizzes_passed' => $qp,
            'posts' => $pc, 'chat_msgs' => $cm,
            'days_active' => (int)($days->cnt ?? 0), 'streak' => $streak,
            'any_activity' => ($ld + $qp + $pc + $cm) > 0,
        ];
    }

    private function alreadySentToday(int $wid, int $userId, string $type): bool
    {
        $row = $this->db->queryOne(
            "SELECT id FROM micro_content_log WHERE webapp_id = ? AND user_id = ? AND content_type = ? AND DATE(created_at) = CURDATE()",
            [$wid, $userId, $type]
        );
        return (bool)$row;
    }

    private function webappHasCredits(int $wid, int $cost): bool
    {
        try { return $this->credits->webappHasCredits($wid, $cost); }
        catch (\Exception $e) { return true; } // Fallback: erlauben
    }

    private function deductWebappCredits(int $wid, int $cost, string $reason): void
    {
        try { $this->credits->deductWebapp($wid, 'micro_content', $reason); }
        catch (\Exception $e) {}
    }
}
