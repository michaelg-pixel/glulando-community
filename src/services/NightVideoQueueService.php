<?php
/**
 * NightVideoQueueService v1.0
 * Async Video-Generierung ueber Nacht via fal.ai
 * Unterstuetzt Kling 2.5, Veo 3.1, Minimax — Admin waehlt Qualitaetsstufe.
 * Flow: Queue → fal.ai async Submit → Poll Status → Download → Bunny Upload
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class NightVideoQueueService
{
    private Database $db;

    private const MODELS = [
        'premium'  => 'fal-ai/veo3',
        'standard' => 'fal-ai/kling-video/v2.5/master/text-to-video',
        'budget'   => 'fal-ai/minimax-video/video-01-live',
    ];

    private const CREDITS_PER_VIDEO = ['premium' => 8, 'standard' => 3, 'budget' => 1];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Cron: Offene Video-Jobs verarbeiten (max $limit pro Durchlauf)
     */
    public function processQueue(int $limit = 5): array
    {
        $stats = ['submitted' => 0, 'completed' => 0, 'failed' => 0];

        // 1. Neue Jobs submitten
        $pending = $this->db->query(
            "SELECT * FROM agent_tasks WHERE task_type = 'video_render' AND status = 'queued'
             ORDER BY created_at ASC LIMIT ?", [$limit]
        ) ?: [];

        foreach ($pending as $task) {
            $ok = $this->submitToFal($task);
            if ($ok) $stats['submitted']++;
            else $stats['failed']++;
        }

        // 2. Laufende Jobs pruefen
        $running = $this->db->query(
            "SELECT * FROM agent_tasks WHERE task_type = 'video_render' AND status = 'running'
             ORDER BY started_at ASC LIMIT 20"
        ) ?: [];

        foreach ($running as $task) {
            $result = $this->checkAndFinalize($task);
            if ($result === 'completed') $stats['completed']++;
            elseif ($result === 'failed') $stats['failed']++;
        }

        return $stats;
    }

    /**
     * Video-Job in Queue einfuegen
     */
    public function enqueue(int $wid, int $userId, array $params): int
    {
        $tier = $params['quality'] ?? 'standard';
        $credits = self::CREDITS_PER_VIDEO[$tier] ?? 3;

        return $this->db->insert(
            "INSERT INTO agent_tasks (webapp_id, user_id, task_type, task_input, status, credits_estimated, created_at)
             VALUES (?, ?, 'video_render', ?, 'queued', ?, NOW())",
            [$wid, $userId, json_encode($params), $credits]
        );
    }

    /**
     * Batch: Mehrere Slides/Lektionen als Videos queuen
     */
    public function enqueueBatch(int $wid, int $userId, array $items, string $tier = 'standard'): int
    {
        $queued = 0;
        foreach ($items as $item) {
            $item['quality'] = $tier;
            $this->enqueue($wid, $userId, $item);
            $queued++;
        }
        return $queued;
    }

    // ── fal.ai Submit (async) ──

    private function submitToFal(object $task): bool
    {
        $input = json_decode($task->task_input, true) ?: [];
        $tier = $input['quality'] ?? 'standard';
        $model = self::MODELS[$tier] ?? self::MODELS['standard'];

        $fal = $this->getFal((int)$task->webapp_id);
        if (!$fal) {
            $this->failTask((int)$task->id, 'Kein fal.ai API-Key');
            return false;
        }

        $prompt = $input['prompt'] ?? $this->buildPrompt($input);
        $payload = [
            'prompt' => $prompt,
            'duration' => (string)min(10, (int)($input['duration'] ?? 5)),
            'aspect_ratio' => $input['aspect_ratio'] ?? '16:9',
        ];

        // Image-to-Video wenn Quellbild vorhanden
        if (!empty($input['image_url'])) {
            $model = str_replace('text-to-video', 'image-to-video', $model);
            $payload['image_url'] = $input['image_url'];
        }

        try {
            $result = $fal->generateVideo($prompt, array_merge($payload, ['model' => $model]));
            if (!$result['success']) {
                $this->failTask((int)$task->id, $result['error'] ?? 'fal.ai Submit fehlgeschlagen');
                return false;
            }

            $requestId = $result['data']['request_id'] ?? null;
            if (!$requestId) {
                // Sync-Ergebnis? (manche Modelle sind schnell genug)
                $videoUrl = $result['data']['video']['url'] ?? null;
                if ($videoUrl) {
                    $this->completeWithVideo($task, $videoUrl, $input);
                    return true;
                }
                $this->failTask((int)$task->id, 'Keine request_id und kein Video');
                return false;
            }

            // Async: request_id speichern, Status → running
            $this->db->execute(
                "UPDATE agent_tasks SET status = 'running', started_at = NOW(),
                 task_input = JSON_SET(task_input, '$.fal_request_id', ?, '$.fal_model', ?)
                 WHERE id = ?",
                [$requestId, $model, $task->id]
            );
            return true;

        } catch (\Throwable $e) {
            $this->failTask((int)$task->id, $e->getMessage());
            return false;
        }
    }

    // ── Status pruefen + finalisieren ──

    private function checkAndFinalize(object $task): string
    {
        $input = json_decode($task->task_input, true) ?: [];
        $requestId = $input['fal_request_id'] ?? '';
        $model = $input['fal_model'] ?? '';
        if (!$requestId || !$model) return 'failed';

        $fal = $this->getFal((int)$task->webapp_id);
        if (!$fal) return 'failed';

        try {
            $status = $fal->checkStatus($model, $requestId);
            $state = $status['data']['status'] ?? 'UNKNOWN';

            if ($state === 'COMPLETED') {
                $result = $fal->getResult($model, $requestId);
                $videoUrl = $result['data']['video']['url']
                    ?? $result['data']['output']['video']['url']
                    ?? $result['data']['videos'][0]['url']
                    ?? null;
                if ($videoUrl) {
                    $this->completeWithVideo($task, $videoUrl, $input);
                    return 'completed';
                }
                $this->failTask((int)$task->id, 'Video-URL nicht gefunden in Response');
                return 'failed';
            }

            if ($state === 'FAILED') {
                $this->failTask((int)$task->id, 'fal.ai: Job failed');
                return 'failed';
            }

            // Noch IN_QUEUE oder IN_PROGRESS → weiter warten
            // Timeout nach 30 Min
            if ($task->started_at && (time() - strtotime($task->started_at)) > 1800) {
                $this->failTask((int)$task->id, 'Timeout nach 30 Minuten');
                return 'failed';
            }

            return 'pending';
        } catch (\Throwable $e) {
            $this->failTask((int)$task->id, $e->getMessage());
            return 'failed';
        }
    }

    private function completeWithVideo(object $task, string $videoUrl, array $input): void
    {
        $wid = (int)$task->webapp_id;
        $finalUrl = $videoUrl;

        // Optional: Bunny Upload
        $bunny = BunnyService::fromWebApp($wid);
        if ($bunny) {
            $title = $input['title'] ?? 'KI-Video';
            $tmpFile = '/tmp/fal_video_' . $task->id . '.mp4';
            $data = @file_get_contents($videoUrl);
            if ($data) {
                file_put_contents($tmpFile, $data);
                $upload = $bunny->uploadFile($tmpFile, $title);
                if ($upload['success'] ?? false) $finalUrl = $upload['embed_url'] ?? $videoUrl;
                @unlink($tmpFile);
            }
        }

        // Target updaten (Kurs-Lektion, Webinar etc.)
        $this->applyVideo($wid, $input, $finalUrl);

        $credits = self::CREDITS_PER_VIDEO[$input['quality'] ?? 'standard'] ?? 3;
        $this->db->execute("UPDATE webapp_credits SET balance = GREATEST(0, balance - ?), total_used = total_used + ? WHERE webapp_id = ?", [$credits, $credits, $wid]);

        $svc = new AgentTaskService();
        $svc->complete((int)$task->id, ['video_url' => $finalUrl, 'quality' => $input['quality'] ?? 'standard'], $credits);
    }

    private function applyVideo(int $wid, array $input, string $url): void
    {
        $target = $input['target_type'] ?? '';
        $targetId = (int)($input['target_id'] ?? 0);
        if (!$targetId) return;

        match ($target) {
            'course_video' => $this->db->execute("UPDATE course_videos SET video_url = ? WHERE id = ? AND course_id IN (SELECT id FROM courses WHERE webapp_id = ?)", [$url, $targetId, $wid]),
            'webinar' => $this->db->execute("UPDATE webinars SET video_url = ? WHERE id = ? AND webapp_id = ?", [$url, $targetId, $wid]),
            'course_thumb' => $this->db->execute("UPDATE courses SET thumbnail_url = ? WHERE id = ? AND webapp_id = ?", [$url, $targetId, $wid]),
            default => null,
        };
    }

    private function buildPrompt(array $input): string
    {
        $title = $input['title'] ?? 'Professional video';
        $niche = $input['niche'] ?? 'business';
        return "Professional cinematic video for online course about '{$title}'. Niche: {$niche}. "
            . "Modern, clean, inspiring. Suitable for coaching/education. No text overlay. 16:9.";
    }

    private function getFal(int $wid): ?FalAiService
    {
        $key = IntegrationKeyHelper::getKeySafe('fal', $wid);
        if (!$key) $key = getenv('FAL_AI_API_KEY') ?: '';
        return $key ? new FalAiService($key, 180) : null;
    }

    private function failTask(int $id, string $error): void
    {
        $this->db->execute("UPDATE agent_tasks SET status = 'failed', error_message = ?, completed_at = NOW() WHERE id = ?", [mb_substr($error, 0, 500), $id]);
    }
}
