<?php
/**
 * glulando.de — Embedding Service
 * Erzeugt Vektoren via OpenAI Embeddings API.
 * 
 * Model: text-embedding-3-small (1536 Dims, $0.02/1M Tokens)
 * Keys: webapp_api_integrations (OpenAI) → .env Fallback
 *
 * UPDATE 03.03.2026: Keys aus DB via IntegrationKeyHelper
 */

namespace Glulando\Services;

use Glulando\Helpers\IntegrationKeyHelper;

class EmbeddingService
{
    private string $model;
    private int $dimensions;

    public function __construct()
    {
        $this->model = 'text-embedding-3-small';
        $this->dimensions = 1536;
    }

    /**
     * Embedding für einen einzelnen Text
     */
    public function embed(string $text, int $webappId = 1): array
    {
        $text = $this->prepareText($text);
        if (empty($text)) return [];

        $result = $this->embedBatch([$text], $webappId);
        return $result[0] ?? [];
    }

    /**
     * Batch-Embedding (max 100 pro Request)
     */
    public function embedBatch(array $texts, int $webappId = 1): array
    {
        if (empty($texts)) return [];

        $texts = array_map([$this, 'prepareText'], $texts);
        $texts = array_filter($texts, fn($t) => !empty($t));
        if (empty($texts)) return [];

        $apiKey = IntegrationKeyHelper::getKey('openai', $webappId);

        $batches = array_chunk(array_values($texts), 100);
        $allEmbeddings = [];

        foreach ($batches as $batch) {
            $response = $this->callApi($batch, $apiKey);
            if ($response && isset($response['data'])) {
                usort($response['data'], fn($a, $b) => $a['index'] <=> $b['index']);
                foreach ($response['data'] as $item) {
                    $allEmbeddings[] = $item['embedding'];
                }
            } else {
                foreach ($batch as $_) {
                    $allEmbeddings[] = [];
                }
                error_log("EmbeddingService: Batch-Embedding fehlgeschlagen");
            }
        }

        return $allEmbeddings;
    }

    /**
     * Kosten schätzen (für Credit-Berechnung)
     */
    public function estimateCostEur(int $totalTokens): float
    {
        return ($totalTokens / 1_000_000) * 0.018;
    }

    /**
     * Token-Anzahl grob schätzen (Deutsch: ~1 Token pro 3.5 Zeichen)
     */
    public function estimateTokens(string $text): int
    {
        return (int)(mb_strlen($text) / 3.5);
    }

    public function getDimensions(): int
    {
        return $this->dimensions;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    // ═══════════════════════════════════════════════════════════
    // PRIVATE
    // ═══════════════════════════════════════════════════════════

    private function prepareText(string $text): string
    {
        $text = preg_replace('/\s+/', ' ', trim($text));
        if (mb_strlen($text) > 28000) {
            $text = mb_substr($text, 0, 28000);
        }
        return $text;
    }

    private function callApi(array $texts, string $apiKey): ?array
    {
        $ch = curl_init('https://api.openai.com/v1/embeddings');

        $payload = json_encode([
            'model' => $this->model,
            'input' => $texts,
        ]);

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                "Authorization: Bearer {$apiKey}",
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            error_log("EmbeddingService cURL Error: {$error}");
            return null;
        }

        $decoded = json_decode($result, true);

        if ($httpCode >= 400) {
            $errMsg = $decoded['error']['message'] ?? "HTTP {$httpCode}";
            error_log("EmbeddingService API Error ({$httpCode}): {$errMsg}");
            return null;
        }

        return $decoded;
    }
}
