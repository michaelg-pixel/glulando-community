<?php
/**
 * glulando.de — Bunny.net Service
 * Video-Upload, Streaming, CDN Management
 * 
 * Verwendet Bunny Stream API fuer:
 * - Video-Upload (direkt oder per URL)
 * - Video-Status pruefen
 * - Embed-URL generieren
 * - Thumbnail abrufen
 * - Video loeschen
 * 
 * API Docs: https://docs.bunny.net/reference/video
 */

namespace Glulando\Services;

class BunnyService
{
    private string $apiKey;
    private string $libraryId;
    private string $cdnUrl;

    private const STREAM_API = 'https://video.bunnycdn.com/library';
    private const STORAGE_API = 'https://storage.bunnycdn.com';

    public function __construct(string $apiKey, string $libraryId, string $cdnUrl = '')
    {
        $this->apiKey = $apiKey;
        $this->libraryId = $libraryId;
        $this->cdnUrl = rtrim($cdnUrl, '/');
    }

    // ═══════════════════════════════════════════════════════════
    // VIDEO UPLOAD
    // ═══════════════════════════════════════════════════════════

    /**
     * Video per URL hochladen (z.B. von fal.ai generiertes Video)
     * Bunny laedt das Video selbstaendig herunter und verarbeitet es.
     */
    public function uploadFromUrl(string $videoUrl, string $title, string $collectionId = ''): array
    {
        // 1. Video-Objekt anlegen
        $createPayload = ['title' => $title];
        if ($collectionId) {
            $createPayload['collectionId'] = $collectionId;
        }

        $video = $this->request('POST', "/{$this->libraryId}/videos", $createPayload);
        if (!$video['success']) return $video;

        $videoId = $video['data']['guid'];

        // 2. Video per URL fetchen lassen
        $fetch = $this->request('POST', "/{$this->libraryId}/videos/{$videoId}/fetch", [
            'url' => $videoUrl,
        ]);

        if (!$fetch['success']) return $fetch;

        return [
            'success' => true,
            'video_id' => $videoId,
            'title' => $title,
            'status' => 'processing',
            'embed_url' => $this->getEmbedUrl($videoId),
            'stream_url' => $this->getStreamUrl($videoId),
            'thumbnail_url' => $this->getThumbnailUrl($videoId),
        ];
    }

    /**
     * Video per Datei-Upload (fuer lokale Dateien / FFmpeg Output)
     */
    public function uploadFile(string $filePath, string $title, string $collectionId = ''): array
    {
        if (!file_exists($filePath)) {
            return ['success' => false, 'error' => 'Datei nicht gefunden: ' . $filePath];
        }

        // 1. Video-Objekt anlegen
        $createPayload = ['title' => $title];
        if ($collectionId) {
            $createPayload['collectionId'] = $collectionId;
        }

        $video = $this->request('POST', "/{$this->libraryId}/videos", $createPayload);
        if (!$video['success']) return $video;

        $videoId = $video['data']['guid'];

        // 2. Datei hochladen (PUT mit Binary)
        $url = self::STREAM_API . "/{$this->libraryId}/videos/{$videoId}";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_POSTFIELDS => file_get_contents($filePath),
            CURLOPT_HTTPHEADER => [
                'AccessKey: ' . $this->apiKey,
                'Content-Type: application/octet-stream',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 300, // 5 Min fuer grosse Videos
        ]);

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error || $httpCode >= 400) {
            return ['success' => false, 'error' => "Upload fehlgeschlagen: " . ($error ?: "HTTP {$httpCode}")];
        }

        return [
            'success' => true,
            'video_id' => $videoId,
            'title' => $title,
            'status' => 'processing',
            'embed_url' => $this->getEmbedUrl($videoId),
            'stream_url' => $this->getStreamUrl($videoId),
            'thumbnail_url' => $this->getThumbnailUrl($videoId),
        ];
    }

    // ═══════════════════════════════════════════════════════════
    // VIDEO MANAGEMENT
    // ═══════════════════════════════════════════════════════════

    /**
     * Video-Status pruefen (processing / finished / failed)
     */
    public function getVideoStatus(string $videoId): array
    {
        $result = $this->request('GET', "/{$this->libraryId}/videos/{$videoId}");
        if (!$result['success']) return $result;

        $video = $result['data'];
        $statusMap = [0 => 'created', 1 => 'uploaded', 2 => 'processing', 3 => 'transcoding', 4 => 'finished', 5 => 'error', 6 => 'upload_failed'];

        return [
            'success' => true,
            'video_id' => $videoId,
            'title' => $video['title'] ?? '',
            'status' => $statusMap[$video['status'] ?? 0] ?? 'unknown',
            'status_code' => $video['status'] ?? 0,
            'duration' => $video['length'] ?? 0,
            'size' => $video['storageSize'] ?? 0,
            'width' => $video['width'] ?? 0,
            'height' => $video['height'] ?? 0,
            'has_mp4' => $video['hasMP4Fallback'] ?? false,
            'embed_url' => $this->getEmbedUrl($videoId),
            'stream_url' => $this->getStreamUrl($videoId),
            'thumbnail_url' => $this->getThumbnailUrl($videoId),
            'captions' => $video['captions'] ?? [],
        ];
    }

    /**
     * Alle Videos auflisten
     */
    public function listVideos(int $page = 1, int $perPage = 25, string $search = '', string $collectionId = ''): array
    {
        $query = "?page={$page}&itemsPerPage={$perPage}&orderBy=date";
        if ($search) $query .= "&search=" . urlencode($search);
        if ($collectionId) $query .= "&collection={$collectionId}";

        return $this->request('GET', "/{$this->libraryId}/videos{$query}");
    }

    /**
     * Video loeschen
     */
    public function deleteVideo(string $videoId): array
    {
        return $this->request('DELETE', "/{$this->libraryId}/videos/{$videoId}");
    }

    /**
     * Untertitel/Captions hinzufuegen
     */
    public function addCaptions(string $videoId, string $srtContent, string $lang = 'de', string $label = 'Deutsch'): array
    {
        return $this->request('POST', "/{$this->libraryId}/videos/{$videoId}/captions/{$lang}", [
            'srclang' => $lang,
            'label' => $label,
            'captionsFile' => base64_encode($srtContent),
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // COLLECTIONS (Ordner fuer Kurse/Webinare)
    // ═══════════════════════════════════════════════════════════

    /**
     * Collection (Ordner) erstellen — z.B. pro Kurs eine Collection
     */
    public function createCollection(string $name): array
    {
        return $this->request('POST', "/{$this->libraryId}/collections", [
            'name' => $name,
        ]);
    }

    /**
     * Collections auflisten
     */
    public function listCollections(): array
    {
        return $this->request('GET', "/{$this->libraryId}/collections");
    }

    // ═══════════════════════════════════════════════════════════
    // URL HELPER
    // ═══════════════════════════════════════════════════════════

    /**
     * Embed-URL (iframe-fähig, mit Player)
     */
    public function getEmbedUrl(string $videoId): string
    {
        return "https://iframe.mediadelivery.net/embed/{$this->libraryId}/{$videoId}";
    }

    /**
     * Direct Stream URL (HLS)
     */
    public function getStreamUrl(string $videoId): string
    {
        if ($this->cdnUrl) {
            return "{$this->cdnUrl}/{$videoId}/playlist.m3u8";
        }
        return "https://vz-{$this->libraryId}.b-cdn.net/{$videoId}/playlist.m3u8";
    }

    /**
     * Thumbnail URL
     */
    public function getThumbnailUrl(string $videoId): string
    {
        if ($this->cdnUrl) {
            return "{$this->cdnUrl}/{$videoId}/thumbnail.jpg";
        }
        return "https://vz-{$this->libraryId}.b-cdn.net/{$videoId}/thumbnail.jpg";
    }

    /**
     * Direct MP4 URL (fuer Downloads)
     */
    public function getMp4Url(string $videoId, string $resolution = '720p'): string
    {
        if ($this->cdnUrl) {
            return "{$this->cdnUrl}/{$videoId}/play_{$resolution}.mp4";
        }
        return "https://vz-{$this->libraryId}.b-cdn.net/{$videoId}/play_{$resolution}.mp4";
    }

    // ═══════════════════════════════════════════════════════════
    // HTTP CORE
    // ═══════════════════════════════════════════════════════════

    private function request(string $method, string $path, ?array $payload = null): array
    {
        $url = self::STREAM_API . $path;

        $ch = curl_init($url);
        $headers = [
            'AccessKey: ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
        ];

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_SSL_VERIFYPEER => true,
        ];

        switch ($method) {
            case 'POST':
                $opts[CURLOPT_POST] = true;
                if ($payload) $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
                break;
            case 'PUT':
                $opts[CURLOPT_CUSTOMREQUEST] = 'PUT';
                if ($payload) $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
                break;
            case 'DELETE':
                $opts[CURLOPT_CUSTOMREQUEST] = 'DELETE';
                break;
        }

        curl_setopt_array($ch, $opts);

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return ['success' => false, 'error' => "Bunny.net cURL: {$error}"];
        }

        $data = json_decode($body, true);

        if ($httpCode >= 400) {
            $errMsg = $data['Message'] ?? $data['message'] ?? "HTTP {$httpCode}";
            return ['success' => false, 'error' => "Bunny.net ({$httpCode}): {$errMsg}"];
        }

        return ['success' => true, 'data' => $data ?: []];
    }

    // ═══════════════════════════════════════════════════════════
    // STATIC FACTORY
    // ═══════════════════════════════════════════════════════════

    /**
     * BunnyService aus webapp_api_configs erstellen
     */
    public static function fromWebApp(int $webappId): ?self
    {
        $db = \Glulando\Core\Database::getInstance();
        $cfg = $db->queryOne(
            "SELECT bunny_api_key, bunny_library_id, bunny_cdn_url FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );

        if (!$cfg || empty($cfg->bunny_api_key) || empty($cfg->bunny_library_id)) {
            // Fallback: Platform-Level Keys
            $cfg = $db->queryOne(
                "SELECT `value` FROM platform_settings WHERE `key` = 'bunny_api_key'"
            );
            $lib = $db->queryOne(
                "SELECT `value` FROM platform_settings WHERE `key` = 'bunny_library_id'"
            );
            $cdn = $db->queryOne(
                "SELECT `value` FROM platform_settings WHERE `key` = 'bunny_cdn_url'"
            );

            if (!$cfg || !$lib) return null;

            return new self($cfg->value, $lib->value, $cdn->value ?? '');
        }

        return new self($cfg->bunny_api_key, $cfg->bunny_library_id, $cfg->bunny_cdn_url ?? '');
    }
}
