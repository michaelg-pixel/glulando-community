<?php
/**
 * glulando.de — Bunny.net Service v2.0
 * v2.0: fromWebApp() liest ALLES aus DB (config_json) — keine .env Fallbacks
 * v1.1: fromWebApp() nutzt IntegrationKeyHelper
 */

namespace Glulando\Services;

class BunnyService
{
    private string $apiKey;
    private string $libraryId;
    private string $cdnUrl;

    private const STREAM_API = 'https://video.bunnycdn.com/library';

    public function __construct(string $apiKey, string $libraryId, string $cdnUrl = '')
    {
        $this->apiKey = $apiKey;
        $this->libraryId = $libraryId;
        $this->cdnUrl = rtrim($cdnUrl, '/');
    }

    public function uploadFromUrl(string $videoUrl, string $title, string $collectionId = ''): array
    {
        $createPayload = ['title' => $title];
        if ($collectionId) $createPayload['collectionId'] = $collectionId;
        $video = $this->request('POST', "/{$this->libraryId}/videos", $createPayload);
        if (!$video['success']) return $video;
        $videoId = $video['data']['guid'];
        $fetch = $this->request('POST', "/{$this->libraryId}/videos/{$videoId}/fetch", ['url' => $videoUrl]);
        if (!$fetch['success']) return $fetch;
        return ['success'=>true,'video_id'=>$videoId,'title'=>$title,'status'=>'processing','embed_url'=>$this->getEmbedUrl($videoId),'stream_url'=>$this->getStreamUrl($videoId),'thumbnail_url'=>$this->getThumbnailUrl($videoId)];
    }

    public function uploadFile(string $filePath, string $title, string $collectionId = ''): array
    {
        if (!file_exists($filePath)) return ['success'=>false,'error'=>'Datei nicht gefunden: '.$filePath];
        $createPayload = ['title' => $title];
        if ($collectionId) $createPayload['collectionId'] = $collectionId;
        $video = $this->request('POST', "/{$this->libraryId}/videos", $createPayload);
        if (!$video['success']) return $video;
        $videoId = $video['data']['guid'];
        $url = self::STREAM_API . "/{$this->libraryId}/videos/{$videoId}";
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST=>'PUT',CURLOPT_POSTFIELDS=>file_get_contents($filePath),CURLOPT_HTTPHEADER=>['AccessKey: '.$this->apiKey,'Content-Type: application/octet-stream'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>300]);
        $body = curl_exec($ch); $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE); $error = curl_error($ch); curl_close($ch);
        if ($error || $httpCode >= 400) return ['success'=>false,'error'=>"Upload fehlgeschlagen: ".($error?:"HTTP {$httpCode}")];
        return ['success'=>true,'video_id'=>$videoId,'title'=>$title,'status'=>'processing','embed_url'=>$this->getEmbedUrl($videoId),'stream_url'=>$this->getStreamUrl($videoId),'thumbnail_url'=>$this->getThumbnailUrl($videoId)];
    }

    public function getVideoStatus(string $videoId): array
    {
        $result = $this->request('GET', "/{$this->libraryId}/videos/{$videoId}");
        if (!$result['success']) return $result;
        $video = $result['data'];
        $statusMap = [0=>'created',1=>'uploaded',2=>'processing',3=>'transcoding',4=>'finished',5=>'error',6=>'upload_failed'];
        return ['success'=>true,'video_id'=>$videoId,'title'=>$video['title']??'','status'=>$statusMap[$video['status']??0]??'unknown','duration'=>$video['length']??0,'embed_url'=>$this->getEmbedUrl($videoId),'stream_url'=>$this->getStreamUrl($videoId),'thumbnail_url'=>$this->getThumbnailUrl($videoId)];
    }

    public function listVideos(int $page = 1, int $perPage = 25, string $search = ''): array
    {
        $query = "?page={$page}&itemsPerPage={$perPage}&orderBy=date";
        if ($search) $query .= "&search=" . urlencode($search);
        return $this->request('GET', "/{$this->libraryId}/videos{$query}");
    }

    public function deleteVideo(string $videoId): array { return $this->request('DELETE', "/{$this->libraryId}/videos/{$videoId}"); }

    public function addCaptions(string $videoId, string $srtContent, string $lang = 'de', string $label = 'Deutsch'): array
    {
        return $this->request('POST', "/{$this->libraryId}/videos/{$videoId}/captions/{$lang}", ['srclang'=>$lang,'label'=>$label,'captionsFile'=>base64_encode($srtContent)]);
    }

    public function createCollection(string $name): array { return $this->request('POST', "/{$this->libraryId}/collections", ['name'=>$name]); }

    public function getEmbedUrl(string $videoId): string { return "https://iframe.mediadelivery.net/embed/{$this->libraryId}/{$videoId}"; }
    public function getStreamUrl(string $videoId): string { return $this->cdnUrl ? "{$this->cdnUrl}/{$videoId}/playlist.m3u8" : "https://vz-{$this->libraryId}.b-cdn.net/{$videoId}/playlist.m3u8"; }
    public function getThumbnailUrl(string $videoId): string { return $this->cdnUrl ? "{$this->cdnUrl}/{$videoId}/thumbnail.jpg" : "https://vz-{$this->libraryId}.b-cdn.net/{$videoId}/thumbnail.jpg"; }
    public function getMp4Url(string $videoId, string $resolution = '720p'): string { return $this->cdnUrl ? "{$this->cdnUrl}/{$videoId}/play_{$resolution}.mp4" : "https://vz-{$this->libraryId}.b-cdn.net/{$videoId}/play_{$resolution}.mp4"; }

    private function request(string $method, string $path, ?array $payload = null): array
    {
        $url = self::STREAM_API . $path;
        $ch = curl_init($url);
        $headers = ['AccessKey: '.$this->apiKey,'Content-Type: application/json','Accept: application/json'];
        $opts = [CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>60];
        switch ($method) { case 'POST': $opts[CURLOPT_POST]=true; if($payload) $opts[CURLOPT_POSTFIELDS]=json_encode($payload); break; case 'PUT': $opts[CURLOPT_CUSTOMREQUEST]='PUT'; if($payload) $opts[CURLOPT_POSTFIELDS]=json_encode($payload); break; case 'DELETE': $opts[CURLOPT_CUSTOMREQUEST]='DELETE'; break; }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch); $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE); $error = curl_error($ch); curl_close($ch);
        if ($error) return ['success'=>false,'error'=>"Bunny.net cURL: {$error}"];
        $data = json_decode($body, true);
        if ($httpCode >= 400) return ['success'=>false,'error'=>"Bunny.net ({$httpCode}): ".($data['Message']??"HTTP {$httpCode}")];
        return ['success'=>true,'data'=>$data?:[]];
    }

    /** v2.0: Alles aus DB — config_json fuer library_id + cdn_hostname */
    public static function fromWebApp(int $webappId): ?self
    {
        $apiKey = IntegrationKeyHelper::getKeySafe('bunny', $webappId);
        if (empty($apiKey)) return null;

        $config = IntegrationKeyHelper::getConfig('bunny', $webappId);
        $libraryId = $config['library_id'] ?? '';

        // Fallback: api_endpoint Feld (Legacy)
        if (empty($libraryId)) {
            $libraryId = IntegrationKeyHelper::getEndpoint('bunny', $webappId) ?: '';
        }
        if (empty($libraryId)) return null;

        $cdnHost = $config['cdn_hostname'] ?? '';
        $cdnUrl = $cdnHost ? 'https://' . ltrim($cdnHost, 'https://') : '';

        return new self($apiKey, $libraryId, $cdnUrl);
    }
}
