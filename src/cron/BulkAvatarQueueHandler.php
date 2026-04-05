<?php
/**
 * glulando — Bulk Avatar Queue Handler v1.0
 * Cron: minutely — generiert Coach-Avatare via fal.ai
 * Max 2 pro Durchlauf (Rate Limit schonen)
 */

namespace Glulando\Cron;

use Glulando\Core\Database;
use Glulando\Services\FalAiService;
use Glulando\Services\IntegrationKeyHelper;

class BulkAvatarQueueHandler
{
    private Database $db;
    private int $batchSize = 2;

    public function run(): void
    {
        $this->db = Database::getInstance();

        $pending = $this->db->queryAll(
            "SELECT * FROM bulk_avatar_queue WHERE status = 'pending' ORDER BY id ASC LIMIT ?",
            [$this->batchSize]
        );

        if (empty($pending)) return;

        $apiKey = IntegrationKeyHelper::resolve('fal_ai', 1);
        if (!$apiKey) {
            error_log('[BulkAvatar] fal.ai API key not found');
            return;
        }

        $fal = new FalAiService($apiKey, 60);

        foreach ($pending as $item) {
            $this->processItem($fal, $item);
        }
    }

    private function processItem(FalAiService $fal, array $item): void
    {
        $id = (int)$item['id'];
        $this->db->execute(
            "UPDATE bulk_avatar_queue SET status = 'processing', processed_at = NOW() WHERE id = ?",
            [$id]
        );

        $name  = $item['coach_name'] ?? 'Coach';
        $niche = $item['niche'] ?? 'coaching';

        // Geschlecht aus Name ableiten (heuristisch)
        $gender = $this->guessGender($name);

        $prompt = "Professional headshot portrait photo of a {$gender} expert coach named {$name}. "
            . "Niche: {$niche}. "
            . "Clean background, warm lighting, confident friendly smile, professional attire. "
            . "High quality, photorealistic, business portrait style. "
            . "Looking directly at camera, shoulders visible.";

        try {
            $result = $fal->generateImage($prompt, [
                'model' => 'fal-ai/flux/schnell',
                'size'  => 'square',
                'count' => 1,
            ]);

            if (!$result['success']) {
                throw new \RuntimeException($result['error'] ?? 'fal.ai error');
            }

            $imageUrl = $result['data']['images'][0]['url'] ?? null;
            if (!$imageUrl) {
                throw new \RuntimeException('No image URL in response');
            }

            // Bild herunterladen und lokal speichern
            $webappId = (int)$item['webapp_id'];
            $localPath = $this->downloadAndSave($imageUrl, $webappId);

            if (!$localPath) {
                throw new \RuntimeException('Download/Save failed');
            }

            // In webapps updaten
            $this->db->execute(
                "UPDATE webapps SET coach_avatar_url = ?, agent_avatar_url = ? WHERE id = ?",
                [$localPath, $localPath, $webappId]
            );

            $this->db->execute(
                "UPDATE bulk_avatar_queue SET status = 'done', result_url = ? WHERE id = ?",
                [$localPath, $id]
            );

        } catch (\Throwable $e) {
            $retry = (int)($item['retry_count'] ?? 0) + 1;
            $newStatus = $retry >= 3 ? 'failed' : 'pending';

            $this->db->execute(
                "UPDATE bulk_avatar_queue SET status = ?, error_message = ?, retry_count = ? WHERE id = ?",
                [$newStatus, $e->getMessage(), $retry, $id]
            );
        }
    }

    private function downloadAndSave(string $url, int $webappId): ?string
    {
        $imgData = @file_get_contents($url);
        if (!$imgData) return null;

        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/' . $webappId;
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filename = 'coach_avatar_' . bin2hex(random_bytes(4)) . '.png';
        $fullPath = $uploadDir . '/' . $filename;

        if (file_put_contents($fullPath, $imgData) === false) {
            return null;
        }

        return '/uploads/' . $webappId . '/' . $filename;
    }

    private function guessGender(string $name): string
    {
        $first = strtolower(explode(' ', trim($name))[0]);
        $first = str_replace(['dr.','prof.','mr.','ms.','mrs.'], '', $first);
        $first = trim($first, '. ');

        $female = ['sarah','jessica','lisa','anna','maria','emma','laura',
            'jennifer','nicole','sandra','melissa','amanda','stephanie',
            'rebecca','rachel','sophia','olivia','mia','charlotte','emily',
            'hannah','natalie','victoria','alexandra','caroline','diana',
            'elena','eva','isabella','julia','karen','linda','margaret',
            'michelle','patricia','samantha','susan','teresa','vanessa'];

        return in_array($first, $female) ? 'female' : 'male';
    }
}
