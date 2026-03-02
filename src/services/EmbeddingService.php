<?php
/**
 * glulando.de — Embedding Service
 * Erzeugt Vektoren via OpenAI Embeddings API.
 * 
 * Model: text-embedding-3-small (1536 Dims, $0.02/1M Tokens)
 * Benötigt: OPENAI_API_KEY in .env
 */

namespace Glulando\Services;

class EmbeddingService
{
    private string $apiKey;
    private string $model;
    private int $dimensions;

    public function __construct()
    {
        $this->apiKey = getenv('OPENAI_API_KEY') ?: '';
        $this->model = 'text-embedding-3-small';
        $this->dimensions = 1536;

        if (!$this->apiKey) {
            throw new \RuntimeException('OPENAI_API_KEY in .env fehlt (wird für Embeddings benötigt).');
        }
    }

    /**
     * Embedding für einen einzelnen Text
     */
    public function embed(string $text): array
    {
        $text = $this->prepareText($text);
        if (empty($text)) return [];

        $result = $this->embedBatch([$text]);
        return $result[0] ?? [];
    }

    /**
     * Batch-Embedding (automatisches Chunking bei >100 Inputs)
     * OpenAI Limit: 2048 Inputs pro Request, wir nutzen 100 für Stabilität
     */
    public function embedBatch(array $texts): array
    {
        if (empty($texts)) return [];

        $texts = array_map([$this, 'prepareText'], $texts);
        $texts = array_filter($texts, fn($t) => !empty($t));

        if (empty($texts)) return [];

        $batches = array_chunk(array_values($texts), 100);
        $allEmbeddings = [];

        foreach ($batches as $batch) {
            $response = $this->callApi($batch);
            if ($response && isset($response['data'])) {
                // Sortieren nach Index (OpenAI gibt sie sortiert zurück, sicherheitshalber)
                usort($response['data'], fn($a, $b) => $a['index'] <=> $b['index']);
                foreach ($response['data'] as $item) {
                    $allEmbeddings[] = $item['embedding'];
                }
            } else {
                // Fehler: leere Vektoren als Platzhalter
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
     * text-embedding-3-small: $0.02 / 1M Tokens ≈ €0.018 / 1M Tokens
     */
    public function estimateCostEur(int $totalTokens): float
    {
        return ($totalTokens / 1_000_000) * 0.018;
    }

    /**
     * Token-Anzahl grob schätzen
     * Deutsch: ~1 Token pro 3.5 Zeichen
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

    /**
     * Text für Embedding vorbereiten
     */
    private function prepareText(string $text): string
    {
        // Whitespace normalisieren
        $text = preg_replace('/\s+/', ' ', trim($text));
        // Max 8191 Tokens (OpenAI Limit) → ~28.000 Zeichen
        if (mb_strlen($text) > 28000) {
            $text = mb_substr($text, 0, 28000);
        }
        return $text;
    }

    /**
     * OpenAI Embeddings API Call
     */
    private function callApi(array $texts): ?array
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
                "Authorization: Bearer {$this->apiKey}",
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
