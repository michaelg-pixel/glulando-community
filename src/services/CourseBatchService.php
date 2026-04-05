<?php
/**
 * CourseBatchService v1.0
 * Queut bis zu 100 Kurse fuer asynchrone Verarbeitung.
 *
 * Flow:
 *   1. Admin waehlt Nische(n) oder gibt eigene ein
 *   2. Pro Nische: course_complete Task in Queue
 *   3. Cron verarbeitet 1 Kurs alle 3-5 Minuten
 *   4. Nach jedem Kurs: tool_generation Task in Queue
 *   5. Ergebnis: 100 Kurse + Tools in 3-4 Tagen
 *
 * POST /api/v1/admin/course-batch/start   → Queue fuellen
 * GET  /api/v1/admin/course-batch/status   → Fortschritt
 * POST /api/v1/admin/course-batch/cancel   → Abbrechen
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseBatchService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Batch starten: Nischen-Liste → Queue fuellen
     *
     * @param array $courses [{topic, chapters, level, niche, language}]
     */
    public function queueBatch(int $webappId, int $userId, array $courses, string $voiceProvider = 'google', array $voiceConfig = []): array
    {
        $limit = 100;
        $courses = array_slice($courses, 0, $limit);
        $queued = 0;

        foreach ($courses as $i => $c) {
            $topic = trim($c['topic'] ?? '');
            if (empty($topic)) continue;

            $payload = [
                'topic'          => $topic,
                'chapters'       => max(3, min(15, (int)($c['chapters'] ?? 5))),
                'level'          => $c['level'] ?? 'beginner',
                'niche'          => $c['niche'] ?? '',
                'language'       => $c['language'] ?? 'en',
                'voice_provider' => $voiceProvider,
                'voice_config'   => $voiceConfig,
                'user_id'        => $userId,
                'batch_index'    => $i,
                'auto_tools'     => true,
            ];

            $this->db->insert(
                "INSERT INTO course_generation_queue
                 (webapp_id, task_type, status, priority, payload, created_at)
                 VALUES (?, 'course_complete', 'pending', ?, ?, NOW())",
                [$webappId, 10 + $i, json_encode($payload)]
            );
            $queued++;
        }

        return ['queued' => $queued, 'total' => count($courses)];
    }

    /**
     * Nischen-Vorschlaege generieren lassen
     */
    public function generateNiches(int $webappId, string $mainNiche, int $count = 20): array
    {
        $ai = new AiService();
        $prompt = "Generate exactly {$count} specific online course topics "
            . "in the niche \"{$mainNiche}\".\n\n"
            . "Rules:\n"
            . "- Each topic must be specific enough for a 5-10 chapter video course\n"
            . "- Target audience: English-speaking, 25-55 years old\n"
            . "- Price range: \$47-\$297\n"
            . "- Mix of beginner and intermediate level\n"
            . "- No duplicate concepts\n\n"
            . "Return ONLY JSON array:\n"
            . "[{\"topic\":\"...\",\"chapters\":5,\"level\":\"beginner\","
            . "\"target_audience\":\"...\",\"suggested_price\":97}]";

        try {
            $r = $ai->chat(
                'Course topic expert. Return ONLY valid JSON.',
                [['role' => 'user', 'content' => $prompt]],
                '', $webappId, 0.9, 2048
            );
            $content = $r['content'] ?? '';
            $content = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($content)));
            $parsed = json_decode($content, true);
            if (!$parsed && preg_match('/\[[\s\S]*\]/m', $content, $m)) {
                $parsed = json_decode($m[0], true);
            }
            return is_array($parsed) ? $parsed : [];
        } catch (\Throwable $e) {
            error_log("CourseBatch niches: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Status aller Queue-Eintraege einer WebApp
     */
    public function getStatus(int $webappId): array
    {
        $stats = $this->db->queryOne(
            "SELECT
                COUNT(*) as total,
                SUM(status = 'pending') as pending,
                SUM(status = 'processing') as processing,
                SUM(status = 'done') as done,
                SUM(status = 'failed') as failed
             FROM course_generation_queue WHERE webapp_id = ?",
            [$webappId]
        );

        $recent = $this->db->query(
            "SELECT id, task_type, status, payload, error_message,
                    created_at, started_at, finished_at
             FROM course_generation_queue
             WHERE webapp_id = ?
             ORDER BY id DESC LIMIT 20",
            [$webappId]
        );

        // Fortschrittsbalken-Daten
        $total = (int)($stats->total ?? 0);
        $done  = (int)($stats->done ?? 0);

        return [
            'total'      => $total,
            'pending'    => (int)($stats->pending ?? 0),
            'processing' => (int)($stats->processing ?? 0),
            'done'       => $done,
            'failed'     => (int)($stats->failed ?? 0),
            'percent'    => $total > 0 ? round(($done / $total) * 100) : 0,
            'recent'     => array_map(function($r) {
                $p = json_decode($r->payload ?? '{}', true);
                return [
                    'id'      => $r->id,
                    'type'    => $r->task_type,
                    'status'  => $r->status,
                    'topic'   => $p['topic'] ?? '—',
                    'error'   => $r->error_message,
                    'started' => $r->started_at,
                    'done'    => $r->finished_at,
                ];
            }, $recent ?: []),
        ];
    }

    /**
     * Alle pending Tasks einer WebApp abbrechen
     */
    public function cancelPending(int $webappId): int
    {
        $this->db->execute(
            "UPDATE course_generation_queue SET status = 'failed', error_message = 'Abgebrochen'
             WHERE webapp_id = ? AND status = 'pending'",
            [$webappId]
        );
        return $this->db->queryOne(
            "SELECT ROW_COUNT() as cnt", []
        )->cnt ?? 0;
    }
}
