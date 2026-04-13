<?php
/**
 * VideoFeedbackService v1.0
 * "Invisible Form" — Conversational Feedback nach Video-Ende.
 * Der Agent fragt gezielt nach Verst\u00e4ndnis, analysiert Sentiment.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class VideoFeedbackService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Generiert eine kontextbezogene Feedback-Frage basierend auf dem Transkript.
     */
    public function generateFeedbackQuestion(int $webappId, int $videoId): array
    {
        $video = $this->db->queryOne(
            "SELECT cv.title, cv.transcript, cv.summary, c.title AS course_title
             FROM course_videos cv
             JOIN courses c ON c.id = cv.course_id
             WHERE cv.id = ?",
            [$videoId]
        );
        if (!$video) return ['question' => 'Wie hat dir das Video gefallen?', 'context' => ''];

        $snippet = mb_substr($video->transcript ?? $video->summary ?? '', 0, 1500);
        if (empty($snippet)) {
            return [
                'question' => "Hey, ich hoffe das Video \u201e{$video->title}\u201c hat dir geholfen! War alles verst\u00e4ndlich f\u00fcr dich?",
                'context' => $video->title
            ];
        }

        $prompt = "Du bist ein freundlicher KI-Coach. Ein Nutzer hat gerade das Video \"{$video->title}\" "
                . "aus dem Kurs \"{$video->course_title}\" fertig geschaut.\n\n"
                . "Hier ist ein Ausschnitt des Transkripts:\n{$snippet}\n\n"
                . "Stelle EINE kurze, nat\u00fcrliche Feedback-Frage, die:\n"
                . "1. Einen konkreten Punkt aus dem Video aufgreift\n"
                . "2. Freundlich und pers\u00f6nlich klingt\n"
                . "3. Max. 2 S\u00e4tze lang ist\n"
                . "Antworte NUR mit der Frage, kein Prefix.";

        try {
            $svc = new AiServiceHelper();
            $question = $svc->complete($webappId, $prompt, 'fast');
            $question = trim($question, " \t\n\r\"");
            if (strlen($question) < 10) throw new \Exception('Too short');
        } catch (\Throwable $e) {
            $question = "Hey, ich hoffe das Video \u201e{$video->title}\u201c hat dir weitergeholfen! Gab es einen Punkt, der unklar war?";
        }

        return ['question' => $question, 'context' => $video->title];
    }

    /**
     * Speichert Feedback + analysiert Sentiment.
     */
    public function storeFeedback(int $webappId, int $userId, array $data): int
    {
        $videoId = (int) ($data['video_id'] ?? 0);
        $courseId = (int) ($data['course_id'] ?? 0);
        $text = mb_substr(trim($data['feedback_text'] ?? ''), 0, 2000);
        $agentQuestion = mb_substr($data['agent_question'] ?? '', 0, 2000);

        if (!$videoId || empty($text)) return 0;

        $sentiment = $this->analyzeSentiment($webappId, $text);

        return $this->db->insert(
            "INSERT INTO video_feedback
             (webapp_id, user_id, video_id, course_id, feedback_text, sentiment,
              sentiment_score, agent_question)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$webappId, $userId, $videoId, $courseId, $text,
             $sentiment['label'], $sentiment['score'], $agentQuestion]
        );
    }

    /**
     * Schnelle Sentiment-Analyse per Keyword-Matching + optional KI.
     */
    private function analyzeSentiment(int $webappId, string $text): array
    {
        $lower = mb_strtolower($text);

        // Keyword-basiert (schnell, kostenlos)
        $positiveWords = ['super','toll','gut','verstanden','klar','hilfreich','danke','top','genial','perfekt','klasse','mega'];
        $negativeWords = ['schlecht','unklar','verwirrend','langweilig','nichts verstanden','bl\u00f6d','falsch','fehler','entt\u00e4uscht'];
        $confusedWords = ['verstehe nicht','unklar','was meinst','wie genau','nochmal erkl\u00e4ren','kapier','h\u00e4h','kompliziert'];

        $posHits = $negHits = $confHits = 0;
        foreach ($positiveWords as $w) { if (str_contains($lower, $w)) $posHits++; }
        foreach ($negativeWords as $w) { if (str_contains($lower, $w)) $negHits++; }
        foreach ($confusedWords as $w) { if (str_contains($lower, $w)) $confHits++; }

        if ($confHits > $posHits && $confHits > $negHits) return ['label' => 'confused', 'score' => 30];
        if ($negHits > $posHits) return ['label' => 'negative', 'score' => max(10, 50 - $negHits * 15)];
        if ($posHits > 0) return ['label' => 'positive', 'score' => min(100, 60 + $posHits * 10)];

        return ['label' => 'neutral', 'score' => 50];
    }

    /** GET: Feedback-Frage f\u00fcr Member nach Video-Ende */
    public function getFeedbackPrompt(int $webappId, int $videoId): array
    {
        return $this->generateFeedbackQuestion($webappId, $videoId);
    }

    /** Admin: Feedback-\u00dcbersicht pro Video */
    public function getVideoFeedback(int $webappId, int $videoId): array
    {
        return $this->db->query(
            "SELECT vf.*, u.display_name
             FROM video_feedback vf
             LEFT JOIN users u ON u.id = vf.user_id
             WHERE vf.webapp_id = ? AND vf.video_id = ?
             ORDER BY vf.created_at DESC LIMIT 50",
            [$webappId, $videoId]
        );
    }
}
