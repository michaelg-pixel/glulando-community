<?php
/**
 * glulando.de — Qdrant Cloud Service
 * Verwaltet Collections + Punkte in Qdrant Cloud.
 * 
 * Benötigt in .env:
 *   QDRANT_URL=https://xxx.cloud.qdrant.io
 *   QDRANT_API_KEY=...
 *   QDRANT_COLLECTION_PREFIX=glulando_
 */

namespace Glulando\Services;

class QdrantService
{
    private string $baseUrl;
    private string $apiKey;
    private string $collectionPrefix;

    public function __construct()
    {
        $this->baseUrl = rtrim(getenv('QDRANT_URL') ?: '', '/');
        $this->apiKey = getenv('QDRANT_API_KEY') ?: '';
        $this->collectionPrefix = getenv('QDRANT_COLLECTION_PREFIX') ?: 'glulando_';

        if (!$this->baseUrl || !$this->apiKey) {
            throw new \RuntimeException('QDRANT_URL und QDRANT_API_KEY müssen in .env gesetzt sein.');
        }
    }

    /**
     * Collection-Name für eine WebApp
     */
    public function getCollectionName(int $webappId): string
    {
        return $this->collectionPrefix . 'webapp_' . $webappId;
    }

    /**
     * Collection erstellen (einmalig pro WebApp)
     */
    public function createCollection(int $webappId, int $dimensions = 1536): bool
    {
        $collection = $this->getCollectionName($webappId);

        $response = $this->request('PUT', "/collections/{$collection}", [
            'vectors' => [
                'size'     => $dimensions,
                'distance' => 'Cosine',
            ],
        ]);

        return $response !== null;
    }

    /**
     * Collection löschen
     */
    public function deleteCollection(int $webappId): bool
    {
        $collection = $this->getCollectionName($webappId);
        $response = $this->request('DELETE', "/collections/{$collection}");
        return $response !== null;
    }

    /**
     * Prüfe ob Collection existiert
     */
    public function collectionExists(int $webappId): bool
    {
        $info = $this->getCollectionInfo($webappId);
        return $info !== null;
    }

    /**
     * Punkte (Vektoren + Payload) einfügen/aktualisieren
     */
    public function upsertPoints(int $webappId, array $points): bool
    {
        $collection = $this->getCollectionName($webappId);

        $response = $this->request('PUT', "/collections/{$collection}/points", [
            'points' => $points,
        ]);

        return $response !== null;
    }

    /**
     * Ähnlichkeitssuche — Kernfunktion für RAG-Retrieval
     */
    public function search(
        int $webappId,
        array $queryVector,
        int $limit = 5,
        float $scoreThreshold = 0.70,
        ?array $filter = null
    ): array {
        $collection = $this->getCollectionName($webappId);

        $body = [
            'vector'          => $queryVector,
            'limit'           => $limit,
            'score_threshold' => $scoreThreshold,
            'with_payload'    => true,
        ];

        if ($filter) {
            $body['filter'] = $filter;
        }

        $response = $this->request('POST', "/collections/{$collection}/points/search", $body);

        return $response['result'] ?? [];
    }

    /**
     * Punkte löschen (nach IDs)
     */
    public function deletePoints(int $webappId, array $pointIds): bool
    {
        $collection = $this->getCollectionName($webappId);

        $response = $this->request('POST', "/collections/{$collection}/points/delete", [
            'points' => $pointIds,
        ]);

        return $response !== null;
    }

    /**
     * Collection-Info (Anzahl Punkte, Status etc.)
     */
    public function getCollectionInfo(int $webappId): ?array
    {
        $collection = $this->getCollectionName($webappId);
        $response = $this->request('GET', "/collections/{$collection}");
        return $response['result'] ?? null;
    }

    /**
     * Alle Collections auflisten
     */
    public function listCollections(): array
    {
        $response = $this->request('GET', '/collections');
        return $response['result']['collections'] ?? [];
    }

    /**
     * Health-Check: Ist Qdrant Cloud erreichbar?
     */
    public function healthCheck(): bool
    {
        $response = $this->request('GET', '/healthz');
        return $response !== null;
    }

    // ═══════════════════════════════════════════════════════════
    // HTTP CLIENT
    // ═══════════════════════════════════════════════════════════

    private function request(string $method, string $path, ?array $body = null): ?array
    {
        $url = $this->baseUrl . $path;
        $ch = curl_init($url);

        $headers = [
            'Content-Type: application/json',
            "api-key: {$this->apiKey}",
        ];

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }

        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            error_log("QdrantService cURL Error [{$method} {$path}]: {$error}");
            return null;
        }

        $decoded = json_decode($result, true);

        if ($httpCode >= 400) {
            $errMsg = $decoded['status']['error'] ?? $result;
            error_log("QdrantService HTTP {$httpCode} [{$method} {$path}]: {$errMsg}");
            return null;
        }

        return $decoded;
    }
}
