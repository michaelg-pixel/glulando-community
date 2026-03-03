<?php
/**
 * glulando.de — Qdrant Cloud Service
 * Verwaltet Collections + Punkte in Qdrant Cloud.
 * 
 * Keys: webapp_api_integrations (qdrant) → .env Fallback
 * UPDATE 03.03.2026: healthCheck Fix — /healthz gibt Plaintext, kein JSON
 */

namespace Glulando\Services;

class QdrantService
{
    private string $collectionPrefix;

    public function __construct()
    {
        $this->collectionPrefix = getenv('QDRANT_COLLECTION_PREFIX') ?: 'glulando_';
    }

    public function getCollectionName(int $webappId): string
    {
        return $this->collectionPrefix . 'webapp_' . $webappId;
    }

    public function createCollection(int $webappId, int $dimensions = 1536): bool
    {
        $collection = $this->getCollectionName($webappId);
        return $this->request($webappId, 'PUT', "/collections/{$collection}", [
            'vectors' => ['size' => $dimensions, 'distance' => 'Cosine'],
        ]) !== null;
    }

    public function deleteCollection(int $webappId): bool
    {
        $collection = $this->getCollectionName($webappId);
        return $this->request($webappId, 'DELETE', "/collections/{$collection}") !== null;
    }

    public function collectionExists(int $webappId): bool
    {
        return $this->getCollectionInfo($webappId) !== null;
    }

    public function upsertPoints(int $webappId, array $points): bool
    {
        $collection = $this->getCollectionName($webappId);
        return $this->request($webappId, 'PUT', "/collections/{$collection}/points", ['points' => $points]) !== null;
    }

    public function search(int $webappId, array $queryVector, int $limit = 5, float $scoreThreshold = 0.70, ?array $filter = null): array
    {
        $collection = $this->getCollectionName($webappId);
        $body = ['vector' => $queryVector, 'limit' => $limit, 'score_threshold' => $scoreThreshold, 'with_payload' => true];
        if ($filter) $body['filter'] = $filter;
        $response = $this->request($webappId, 'POST', "/collections/{$collection}/points/search", $body);
        return $response['result'] ?? [];
    }

    public function deletePoints(int $webappId, array $pointIds): bool
    {
        $collection = $this->getCollectionName($webappId);
        return $this->request($webappId, 'POST', "/collections/{$collection}/points/delete", ['points' => $pointIds]) !== null;
    }

    public function getCollectionInfo(int $webappId): ?array
    {
        $collection = $this->getCollectionName($webappId);
        $response = $this->request($webappId, 'GET', "/collections/{$collection}");
        return $response['result'] ?? null;
    }

    /**
     * Health-Check — /healthz gibt Plaintext zurück, kein JSON.
     * Deshalb eigene cURL-Logik statt request().
     */
    public function healthCheck(int $webappId): bool
    {
        $baseUrl = IntegrationKeyHelper::getEndpoint('qdrant', $webappId);
        $apiKey = IntegrationKeyHelper::getKey('qdrant', $webappId);
        if (!$baseUrl) return false;

        $ch = curl_init($baseUrl . '/healthz');
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER     => ["api-key: {$apiKey}"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $httpCode === 200;
    }

    private function request(int $webappId, string $method, string $path, ?array $body = null): ?array
    {
        $baseUrl = IntegrationKeyHelper::getEndpoint('qdrant', $webappId);
        $apiKey = IntegrationKeyHelper::getKey('qdrant', $webappId);

        if (!$baseUrl) {
            error_log("QdrantService: Kein Endpoint konfiguriert (webapp_id={$webappId})");
            return null;
        }

        $url = $baseUrl . $path;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', "api-key: {$apiKey}"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));

        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) { error_log("QdrantService cURL Error [{$method} {$path}]: {$error}"); return null; }
        $decoded = json_decode($result, true);
        if ($httpCode >= 400) { error_log("QdrantService HTTP {$httpCode} [{$method} {$path}]: " . ($decoded['status']['error'] ?? $result)); return null; }
        return $decoded;
    }
}
