<?php
/**
 * VideoInsightsService v1.0
 * Aggregiert wiederkehrende Fragen zu Videos, clustert sie per KI,
 * erstellt Optimierungsvorschl\u00e4ge f\u00fcr Admins.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class VideoInsightsService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Cron: Analysiert alle User-Fragen der letzten 7 Tage pro Video.
     * Gruppiert \u00e4hnliche Fragen und erstellt/aktualisiert Cluster.
     */
    public function analyzeWeekly(int $webappId): array
    {
        $questions = $this->db->query(
            "SELECT lcm.video_id, lcm.course_id, lcm.content, cv.title AS video_title
             FROM lesson_chat_messages lcm
             JOIN course_videos cv ON cv.id = lcm.video_id
             WHERE lcm.role = 'user'
               AND lcm.created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
               AND cv.course_id IN (SELECT id FROM courses WHERE webapp_id = ?)
             ORDER BY lcm.video_id, lcm.created_at",
            [$webappId]
        );

        if (empty($questions)) return ['analyzed' => 0];

        // Gruppiere nach video_id
        $grouped = [];
        foreach ($questions as $q) {
            $vid = (int) $q->video_id;
            if (!isset($grouped[$vid])) {
                $grouped[$vid] = [
                    'course_id' => (int) $q->course_id,
                    'title' => $q->video_title,
                    'questions' => []
                ];
            }
            $grouped[$vid]['questions'][] = $q->content;
        }

        $clustered = 0;
        foreach ($grouped as $videoId => $data) {
            if (count($data['questions']) < 2) continue;
            $result = $this->clusterQuestions($webappId, $videoId, $data);
            $clustered += $result;
        }

        return ['analyzed' => count($questions), 'clusters_created' => $clustered];
    }

    /**
     * KI-basiertes Clustering der Fragen zu einem Video.
     */
    private function clusterQuestions(int $webappId, int $videoId, array $data): int
    {
        $questionList = array_slice($data['questions'], 0, 50);
        $prompt = "Analysiere diese User-Fragen zu einem Kursvideo:\n\n";
        $prompt .= "Video: \"{$data['title']}\"\n\n";
        foreach ($questionList as $i => $q) {
            $prompt .= ($i + 1) . ". " . mb_substr($q, 0, 200) . "\n";
        }
        $prompt .= "\nGruppiere die Fragen in max. 5 Themen-Cluster. "
                 . "Antworte NUR als JSON-Array:\n"
                 . '[{"topic":"Kurzes Thema","count":3,"severity":"low|medium|high",'
                 . '"samples":["Frage1","Frage2"],"suggestion":"Verbesserungsvorschlag"}]';

        try {
            $aiResponse = $this->callAi($webappId, $prompt);
            $clusters = json_decode($aiResponse, true);
            if (!is_array($clusters)) return 0;
        } catch (\Throwable $e) {
            return 0;
        }

        $created = 0;
        foreach ($clusters as $cl) {
            $topic = mb_substr($cl['topic'] ?? 'Unbekannt', 0, 255);
            $count = (int) ($cl['count'] ?? 1);
            $severity = in_array($cl['severity'] ?? '', ['low','medium','high']) ? $cl['severity'] : 'medium';
            $samples = json_encode(array_slice($cl['samples'] ?? [], 0, 5), JSON_UNESCAPED_UNICODE);
            $suggestion = mb_substr($cl['suggestion'] ?? '', 0, 2000);

            // Existierenden Cluster updaten oder neu anlegen
            $existing = $this->db->queryOne(
                "SELECT id, question_count FROM video_question_clusters
                 WHERE webapp_id = ? AND video_id = ? AND cluster_topic = ? AND resolved = 0",
                [$webappId, $videoId, $topic]
            );

            if ($existing) {
                $this->db->execute(
                    "UPDATE video_question_clusters
                     SET question_count = question_count + ?, sample_questions = ?,
                         ai_suggestion = ?, severity = ?, last_seen_at = NOW()
                     WHERE id = ?",
                    [$count, $samples, $suggestion, $severity, $existing->id]
                );
            } else {
                $this->db->insert(
                    "INSERT INTO video_question_clusters
                     (webapp_id, video_id, course_id, cluster_topic, question_count,
                      sample_questions, ai_suggestion, severity, last_seen_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    [$webappId, $videoId, $data['course_id'], $topic, $count,
                     $samples, $suggestion, $severity]
                );
            }
            $created++;
        }
        return $created;
    }

    /** Admin: Dashboard-Daten */
    public function getDashboard(int $webappId): array
    {
        $clusters = $this->db->query(
            "SELECT vqc.*, cv.title AS video_title, c.title AS course_title
             FROM video_question_clusters vqc
             JOIN course_videos cv ON cv.id = vqc.video_id
             JOIN courses c ON c.id = vqc.course_id
             WHERE vqc.webapp_id = ? AND vqc.resolved = 0
             ORDER BY vqc.severity DESC, vqc.question_count DESC
             LIMIT 50",
            [$webappId]
        );

        $hotVideos = $this->db->query(
            "SELECT cv.id, cv.title AS video_title, c.title AS course_title,
                    COUNT(*) AS total_questions,
                    COUNT(DISTINCT lcm.user_id) AS unique_askers
             FROM lesson_chat_messages lcm
             JOIN course_videos cv ON cv.id = lcm.video_id
             JOIN courses c ON c.id = cv.course_id
             WHERE c.webapp_id = ? AND lcm.role = 'user'
               AND lcm.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY cv.id ORDER BY total_questions DESC LIMIT 10",
            [$webappId]
        );

        $feedbackStats = $this->db->query(
            "SELECT vf.video_id, cv.title AS video_title, vf.sentiment,
                    COUNT(*) AS cnt
             FROM video_feedback vf
             JOIN course_videos cv ON cv.id = vf.video_id
             WHERE vf.webapp_id = ?
               AND vf.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY vf.video_id, vf.sentiment
             ORDER BY cnt DESC LIMIT 30",
            [$webappId]
        );

        return [
            'clusters' => array_map(fn($c) => [
                'id' => (int) $c->id,
                'video_id' => (int) $c->video_id,
                'video_title' => $c->video_title,
                'course_title' => $c->course_title,
                'topic' => $c->cluster_topic,
                'count' => (int) $c->question_count,
                'severity' => $c->severity,
                'samples' => json_decode($c->sample_questions ?: '[]', true),
                'suggestion' => $c->ai_suggestion,
                'last_seen' => $c->last_seen_at,
            ], $clusters),
            'hot_videos' => $hotVideos,
            'feedback_stats' => $feedbackStats,
        ];
    }

    /** Admin: Cluster als gel\u00f6st markieren */
    public function resolveCluster(int $webappId, int $clusterId): bool
    {
        return $this->db->execute(
            "UPDATE video_question_clusters SET resolved = 1 WHERE id = ? AND webapp_id = ?",
            [$clusterId, $webappId]
        ) > 0;
    }

    private function callAi(int $webappId, string $prompt): string
    {
        $key = IntegrationKeyHelper::getKeySafe('gemini', $webappId)
            ?: IntegrationKeyHelper::getKeySafe('openai', $webappId);
        if (!$key) return '[]';

        $svc = new AiServiceHelper();
        return $svc->complete($webappId, $prompt, 'fast') ?: '[]';
    }
}
