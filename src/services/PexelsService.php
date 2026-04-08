<?php
/**
 * glulando.de — Pexels Service v2.0
 * v2.0: ★ IntegrationKeyHelper — API-Key aus DB statt nur .env
 *        + Foto-Suche fuer VSL/Kurs-Slides
 *        + fromWebApp() Factory wie BunnyService
 * v1.0: Nur Videos, nur .env Key
 */

namespace Glulando\Services;

class PexelsService
{
    private string $apiKey;
    private const VIDEO_API = 'https://api.pexels.com/videos/search';
    private const PHOTO_API = 'https://api.pexels.com/v1/search';
    private const VIDEO_DIR = '/home/glulando/htdocs/glulando.de/storage/videos';

    public function __construct(?string $apiKey = null)
    {
        $this->apiKey = $apiKey ?: '';
    }

    public function isConfigured(): bool
    {
        return !empty($this->apiKey) && strlen($this->apiKey) > 10;
    }

    /**
     * v2.0: Factory — liest Key aus DB via IntegrationKeyHelper
     */
    public static function fromWebApp(int $webappId): ?self
    {
        $key = IntegrationKeyHelper::getKeySafe('pexels', $webappId);
        if (empty($key)) {
            // Fallback: .env
            $key = getenv('PEXELS_API_KEY') ?: '';
        }
        if (empty($key) || strlen($key) < 10) return null;
        return new self($key);
    }

    /**
     * Stock-Videos suchen
     */
    public function search(string $query, int $count = 3, string $orientation = 'landscape'): array
    {
        if (!$this->isConfigured()) return [];

        $url = self::VIDEO_API . '?' . http_build_query([
            'query' => $query, 'per_page' => min($count, 15),
            'orientation' => $orientation, 'size' => 'medium',
        ]);

        $data = $this->request($url);
        if (!$data) return [];

        $results = [];
        foreach ($data['videos'] ?? [] as $v) {
            $file = null;
            foreach ($v['video_files'] ?? [] as $f) {
                $h = $f['height'] ?? 0;
                if ($h >= 720 && $h <= 1080 && str_contains($f['file_type'] ?? '', 'mp4')) {
                    $file = $f; break;
                }
            }
            if (!$file) $file = $v['video_files'][0] ?? null;
            if ($file) {
                $results[] = [
                    'url' => $file['link'],
                    'width' => $file['width'] ?? 1920,
                    'height' => $file['height'] ?? 1080,
                    'duration' => $v['duration'] ?? 10,
                    'photographer' => $v['user']['name'] ?? '',
                ];
            }
        }
        return $results;
    }

    /**
     * v2.0: Stock-Fotos suchen — fuer VSL/Kurs-Slides
     */
    public function searchPhotos(string $query, int $count = 3, string $orientation = 'landscape'): array
    {
        if (!$this->isConfigured()) return [];

        $url = self::PHOTO_API . '?' . http_build_query([
            'query' => $query, 'per_page' => min($count, 15),
            'orientation' => $orientation, 'size' => 'large',
        ]);

        $data = $this->request($url);
        if (!$data) return [];

        $results = [];
        foreach ($data['photos'] ?? [] as $p) {
            $results[] = [
                'url' => $p['src']['large2x'] ?? $p['src']['large'] ?? $p['src']['original'] ?? '',
                'width' => $p['width'] ?? 1920,
                'height' => $p['height'] ?? 1080,
                'photographer' => $p['photographer'] ?? '',
                'alt' => $p['alt'] ?? '',
            ];
        }
        return $results;
    }

    /**
     * Video herunterladen
     */
    public function download(string $url): ?string
    {
        if (!is_dir(self::VIDEO_DIR)) @mkdir(self::VIDEO_DIR, 0755, true);
        $localFile = self::VIDEO_DIR . '/' . uniqid('pexels_') . '.mp4';

        $ch = curl_init($url);
        $fp = fopen($localFile, 'wb');
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp, CURLOPT_TIMEOUT => 60,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        fclose($fp);

        if ($code >= 400 || !file_exists($localFile) || filesize($localFile) < 1000) {
            @unlink($localFile);
            return null;
        }
        return $localFile;
    }

    /**
     * Foto herunterladen
     */
    public function downloadPhoto(string $url): ?string
    {
        if (!is_dir(self::VIDEO_DIR)) @mkdir(self::VIDEO_DIR, 0755, true);
        $ext = str_contains($url, '.png') ? '.png' : '.jpg';
        $localFile = self::VIDEO_DIR . '/' . uniqid('pexels_photo_') . $ext;

        $imgData = @file_get_contents($url);
        if (!$imgData || strlen($imgData) < 1000) return null;

        file_put_contents($localFile, $imgData);
        return $localFile;
    }

    /**
     * Suchen + bestes Video herunterladen
     */
    public function fetchBestMatch(string $query): ?string
    {
        $results = $this->search($query, 3);
        if (empty($results)) return null;
        usort($results, fn($a, $b) => ($b['duration'] ?? 0) - ($a['duration'] ?? 0));
        return $this->download($results[0]['url']);
    }

    /**
     * v2.0: API-Key testen — fuer SuperAdmin Integration Test
     */
    public function testConnection(): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'error' => 'Kein API-Key konfiguriert'];
        }

        $data = $this->request(self::VIDEO_API . '?query=nature&per_page=1');
        if ($data === null) {
            return ['success' => false, 'error' => 'API nicht erreichbar'];
        }

        $totalResults = $data['total_results'] ?? 0;
        return [
            'success' => true,
            'message' => 'Pexels API verbunden. ' . $totalResults . ' Videos verfuegbar.',
            'total_results' => $totalResults,
        ];
    }

    private function request(string $url): ?array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Authorization: ' . $this->apiKey],
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200) return null;
        return json_decode($body, true);
    }
}
