<?php
/**
 * glulando.de — EmbeddingService v1.0
 *
 * Erzeugt Text-Embeddings via OpenAI (text-embedding-3-small, 1536 dims).
 * Key kommt ueber AiKeyResolver aus der DB (kein .env), bleibt im Abo.
 *
 * Ersetzt die alte Qdrant-Cloud-Pipeline. Vektoren werden als JSON-Array
 * in knowledge_chunks.embedding gespeichert (MySQL-Vektorsuche, 0 Kosten).
 */

namespace Glulando\Services;

class EmbeddingService
{
    private const API_URL    = 'https://api.openai.com/v1/embeddings';
    private const MODEL      = 'text-embedding-3-small';
    private const DIMS       = 1536;
    private const MAX_CHARS  = 30000; // Sicherheitslimit pro Chunk (~8k Tokens)

    private string $apiKey;

    public function __construct(int $webappId)
    {
        $keys = AiKeyResolver::resolve($webappId);
        $this->apiKey = (string)($keys->openai_api_key ?? '');
    }

    public function isReady(): bool
    {
        return strlen($this->apiKey) > 10;
    }

    /**
     * Einzelnen Text einbetten. Gibt float[] (1536) zurueck oder null bei Fehler.
     */
    public function embed(string $text): ?array
    {
        $vectors = $this->embedBatch([$text]);
        return $vectors[0] ?? null;
    }

    /**
     * Mehrere Texte in einem Request einbetten (kosteneffizient).
     * Gibt array<int,float[]> zurueck, Index-treu zur Eingabe.
     *
     * @param string[] $texts
     * @return array<int, array<int, float>>
     */
    public function embedBatch(array $texts): array
    {
        if (!$this->isReady() || empty($texts)) return [];

        $clean = [];
        foreach ($texts as $t) {
            $t = trim((string)$t);
            if ($t === '') $t = ' ';
            $clean[] = mb_substr($t, 0, self::MAX_CHARS);
        }

        $payload = json_encode([
            'model' => self::MODEL,
            'input' => array_values($clean),
        ]);

        $ch = curl_init(self::API_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ],
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($resp === false || $code !== 200) {
            error_log("[EmbeddingService] HTTP $code — " . ($err ?: substr((string)$resp, 0, 300)));
            return [];
        }

        $data = json_decode($resp, true);
        if (empty($data['data']) || !is_array($data['data'])) {
            error_log("[EmbeddingService] Unerwartete Antwort: " . substr($resp, 0, 300));
            return [];
        }

        // OpenAI liefert Reihenfolge-stabil mit "index"
        $out = [];
        foreach ($data['data'] as $row) {
            $idx = $row['index'] ?? count($out);
            $out[$idx] = $row['embedding'] ?? [];
        }
        ksort($out);
        return array_values($out);
    }

    public static function dims(): int
    {
        return self::DIMS;
    }

    /**
     * Cosine-Similarity zweier gleichlanger Vektoren. Bereich -1..1.
     *
     * @param array<int,float> $a
     * @param array<int,float> $b
     */
    public static function cosine(array $a, array $b): float
    {
        $n = count($a);
        if ($n === 0 || $n !== count($b)) return 0.0;

        $dot = 0.0; $na = 0.0; $nb = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $x = (float)$a[$i];
            $y = (float)$b[$i];
            $dot += $x * $y;
            $na  += $x * $x;
            $nb  += $y * $y;
        }
        if ($na <= 0.0 || $nb <= 0.0) return 0.0;
        return $dot / (sqrt($na) * sqrt($nb));
    }
}
