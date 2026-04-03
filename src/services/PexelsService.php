<?php
/**
 * glulando.de — Pexels Service v1.0
 * Kostenlose Stock-Videos von Pexels API fuer Kurs-B-Roll
 * Key: PEXELS_API_KEY in .env (kostenlos auf pexels.com/api)
 */

namespace Glulando\Services;

class PexelsService
{
    private string $apiKey;
    private const API = 'https://api.pexels.com/videos/search';
    private const VIDEO_DIR = '/home/glulando/htdocs/glulando.de/storage/videos';

    public function __construct(?string $apiKey = null)
    {
        $this->apiKey = $apiKey ?: (getenv('PEXELS_API_KEY') ?: '');
    }

    public function isConfigured(): bool
    {
        return !empty($this->apiKey);
    }

    /**
     * Stock-Videos suchen — liefert Array mit Download-URLs
     */
    public function search(string $query, int $count = 3, string $orientation = 'landscape'): array
    {
        if (!$this->isConfigured()) return [];
        $url = self::API . '?' . http_build_query([
            'query' => $query, 'per_page' => $count,
            'orientation' => $orientation, 'size' => 'medium',
        ]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Authorization: ' . $this->apiKey],
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code !== 200) return [];

        $data = json_decode($body, true);
        $results = [];
        foreach ($data['videos'] ?? [] as $v) {
            // HD-Datei bevorzugen (720p oder 1080p)
            $file = null;
            foreach ($v['video_files'] ?? [] as $f) {
                if (($f['height'] ?? 0) >= 720 && ($f['height'] ?? 0) <= 1080 && str_contains($f['file_type'] ?? '', 'mp4')) {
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
                ];
            }
        }
        return $results;
    }

    /**
     * Video herunterladen → lokaler Pfad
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
     * Suchen + bestes Video herunterladen — 1 Aufruf
     */
    public function fetchBestMatch(string $query): ?string
    {
        $results = $this->search($query, 3);
        if (empty($results)) return null;
        // Laengstes Video bevorzugen (mehr B-Roll)
        usort($results, fn($a, $b) => ($b['duration'] ?? 0) - ($a['duration'] ?? 0));
        return $this->download($results[0]['url']);
    }
}
