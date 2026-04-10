<?php
/**
 * glulando.de — Content Repurpose Controller v1.1
 * v1.1: FIX multi_carousel action + user_id in saveToCalendar
 * Upload eigene Medien → KI analysiert → Reel/Story/Carousel erzeugen
 * REGEL: < 400 Zeilen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Helpers\IntegrationKeyHelper;
use Glulando\Helpers\CreditHelper;

class ContentRepurposeController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    private function getUserId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) return 0;
        if (is_object($u)) return (int)($u->id ?? $u->sub ?? 0);
        if (is_array($u)) return (int)($u['id'] ?? $u['sub'] ?? 0);
        return 0;
    }

    public function analyze(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp.', 403); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $mediaUrl  = trim($data['media_url'] ?? '');
        $mediaType = trim($data['media_type'] ?? 'image');
        $filename  = trim($data['filename'] ?? '');

        if (!$mediaUrl) { Response::error('media_url fehlt.', 422); return; }
        if (!CreditHelper::check($webappId, 1)) { Response::error('Nicht genug Credits.', 402); return; }

        $apiKey = IntegrationKeyHelper::getKey($webappId, 'gemini');
        $provider = 'gemini';
        if (!$apiKey) { $apiKey = IntegrationKeyHelper::getKey($webappId, 'openai'); $provider = 'openai'; }
        if (!$apiKey) { Response::error('Kein KI-API-Key konfiguriert.', 422); return; }

        $isVideo = ($mediaType === 'video');
        $prompt = $this->buildAnalyzePrompt($isVideo, $filename);

        try {
            $analysis = $this->callVisionApi($provider, $apiKey, $mediaUrl, $prompt, $isVideo);
        } catch (\Throwable $e) {
            error_log('ContentRepurpose analyze error: ' . $e->getMessage());
            Response::error('KI-Analyse fehlgeschlagen: ' . $e->getMessage(), 500); return;
        }

        CreditHelper::deduct($webappId, 1, 'content_repurpose_analyze', 'Content Repurpose Analyse');
        $suggestions = $this->buildSuggestions($isVideo, $analysis);

        Response::success([
            'description' => $analysis['description'] ?? '',
            'keywords'    => $analysis['keywords'] ?? [],
            'suggestions' => $suggestions,
        ]);
    }

    public function execute(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp.', 403); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $mediaUrl   = trim($data['media_url'] ?? '');
        $mediaType  = trim($data['media_type'] ?? 'image');
        $action     = trim($data['action'] ?? '');
        $title      = trim($data['title'] ?? 'Repurposed Content');
        $multiUrls  = $data['multi_urls'] ?? [];

        if (!$mediaUrl || !$action) { Response::error('media_url und action noetig.', 422); return; }

        $creditCost = match($action) {
            'reel' => 4, 'story' => 3, 'carousel' => 3, 'multi_carousel' => 2, 'thumbnail' => 1, default => 2,
        };

        if (!CreditHelper::check($webappId, $creditCost)) {
            Response::error('Nicht genug Credits (' . $creditCost . ' noetig).', 402); return;
        }

        $apiKey = IntegrationKeyHelper::getKey($webappId, 'gemini');
        $provider = 'gemini';
        if (!$apiKey) { $apiKey = IntegrationKeyHelper::getKey($webappId, 'openai'); $provider = 'openai'; }
        if (!$apiKey) { Response::error('Kein KI-API-Key.', 422); return; }

        try {
            $result = match($action) {
                'reel'            => $this->createReel($webappId, $provider, $apiKey, $mediaUrl, $mediaType, $title),
                'story'           => $this->createStorySlides($webappId, $provider, $apiKey, $mediaUrl, $mediaType, $title),
                'carousel'        => $this->createCarousel($webappId, $provider, $apiKey, $mediaUrl, $mediaType, $title),
                'multi_carousel'  => $this->createMultiCarousel($webappId, $provider, $apiKey, $multiUrls, $title),
                'thumbnail'       => $this->createThumbnail($webappId, $provider, $apiKey, $mediaUrl, $title),
                default           => throw new \RuntimeException('Unbekannte Aktion: ' . $action),
            };
        } catch (\Throwable $e) {
            error_log('ContentRepurpose execute error: ' . $e->getMessage());
            Response::error('Verarbeitung fehlgeschlagen: ' . $e->getMessage(), 500); return;
        }

        CreditHelper::deduct($webappId, $creditCost, 'content_repurpose_' . $action, $title);
        $this->saveToCalendar($webappId, $title, $action, $result);

        Response::success(array_merge($result, ['credits_used' => $creditCost]));
    }

    // ═══ CONTENT CREATORS ═══

    private function createReel(int $wid, string $prov, string $key, string $url, string $type, string $title): array
    {
        $script = $this->generateScript($prov, $key, $title, 'reel', 30);
        return [
            'outputs' => [['url' => $url, 'type' => $type, 'label' => 'Original', 'aspect' => '9/16']],
            'caption' => $script['caption'] ?? '', 'hashtags' => $script['hashtags'] ?? [],
            'script' => $script, 'note' => 'Reel-Script erstellt. Nutze den Reel Generator fuer Video-Rendering.',
        ];
    }

    private function createStorySlides(int $wid, string $prov, string $key, string $url, string $type, string $title): array
    {
        $script = $this->generateScript($prov, $key, $title, 'story', 5);
        $outputs = [['url' => $url, 'type' => ($type === 'video' ? 'video' : 'image'), 'label' => 'Slide 1 (Original)', 'aspect' => '9/16']];
        foreach (($script['slides'] ?? []) as $i => $sl) {
            $outputs[] = ['url' => $url, 'type' => 'image', 'label' => 'Slide ' . ($i+2) . ': ' . ($sl['text'] ?? ''), 'aspect' => '9/16'];
        }
        return ['outputs' => $outputs, 'caption' => $script['caption'] ?? '', 'hashtags' => $script['hashtags'] ?? [], 'script' => $script];
    }

    private function createCarousel(int $wid, string $prov, string $key, string $url, string $type, string $title): array
    {
        $script = $this->generateScript($prov, $key, $title, 'carousel', 5);
        $outputs = [['url' => $url, 'type' => 'image', 'label' => 'Cover', 'aspect' => '1']];
        foreach (($script['slides'] ?? []) as $i => $sl) {
            $outputs[] = ['url' => $url, 'type' => 'image', 'label' => 'Slide ' . ($i+2) . ': ' . ($sl['text'] ?? ''), 'aspect' => '1'];
        }
        return ['outputs' => $outputs, 'caption' => $script['caption'] ?? '', 'hashtags' => $script['hashtags'] ?? []];
    }

    private function createMultiCarousel(int $wid, string $prov, string $key, array $urls, string $title): array
    {
        if (empty($urls)) throw new \RuntimeException('Keine Bilder fuer Multi-Carousel.');

        // Generate caption + hashtags via KI
        $script = $this->generateScript($prov, $key, $title, 'carousel', count($urls));

        $outputs = [];
        foreach ($urls as $i => $url) {
            $outputs[] = [
                'url' => $url, 'type' => 'image',
                'label' => $i === 0 ? 'Cover' : ('Slide ' . ($i+1)),
                'aspect' => '1',
            ];
        }

        return [
            'outputs'  => $outputs,
            'caption'  => $script['caption'] ?? '',
            'hashtags' => $script['hashtags'] ?? [],
        ];
    }

    private function createThumbnail(int $wid, string $prov, string $key, string $url, string $title): array
    {
        return ['outputs' => [['url' => $url, 'type' => 'image', 'label' => 'Thumbnail', 'aspect' => '16/9']], 'caption' => $title, 'hashtags' => []];
    }

    // ═══ HELPERS ═══

    private function buildAnalyzePrompt(bool $isVideo, string $filename): string
    {
        $type = $isVideo ? 'Video' : 'Bild';
        return "Analysiere dieses {$type} (Dateiname: {$filename}) fuer Content-Repurposing.
Antworte NUR als JSON:
{\"description\":\"Kurze Beschreibung (1-2 Saetze, deutsch)\",\"keywords\":[\"k1\",\"k2\",\"k3\"],\"mood\":\"energetic|calm|professional\",\"best_format\":\"reel|story|carousel\",\"caption_suggestion\":\"Caption (deutsch)\"}";
    }

    private function buildSuggestions(bool $isVideo, array $analysis): array
    {
        $s = [];
        if ($isVideo) {
            $s[] = ['action'=>'reel','icon'=>"\xF0\x9F\x8E\xAC",'title'=>'Reel / Short schneiden','description'=>'KI schneidet die besten 15-60s mit Text-Overlay','format'=>'1080x1920 (9:16)','credits'=>4];
            $s[] = ['action'=>'story','icon'=>"\xF0\x9F\x93\xB7",'title'=>'Story Slides','description'=>'Key-Frames als Story-Slides mit Text','format'=>'1080x1920 (9:16)','credits'=>3];
        }
        $s[] = ['action'=>'carousel','icon'=>"\xF0\x9F\x93\x9A",'title'=>'Carousel Post','description'=>$isVideo?'Szenen als Carousel mit Texten':'Varianten + Text-Overlays als Carousel','format'=>'1080x1080 (1:1)','credits'=>3];
        $s[] = ['action'=>'thumbnail','icon'=>"\xF0\x9F\x96\xBC\xEF\xB8\x8F",'title'=>'Thumbnail mit Text','description'=>'Optimiertes Thumbnail mit Headline-Overlay','format'=>'1280x720 (16:9)','credits'=>1];
        return $s;
    }

    private function callVisionApi(string $provider, string $apiKey, string $mediaUrl, string $prompt, bool $isVideo): array
    {
        $fullUrl = $this->resolveMediaUrl($mediaUrl);
        if ($provider === 'gemini') return $this->callGeminiVision($apiKey, $fullUrl, $prompt, $isVideo);
        return $this->callOpenAiVision($apiKey, $fullUrl, $prompt);
    }

    private function callGeminiVision(string $apiKey, string $mediaUrl, string $prompt, bool $isVideo): array
    {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$apiKey}";
        $parts = [['text' => $prompt]];
        if ($isVideo && str_starts_with($mediaUrl, 'http')) {
            $parts[] = ['text' => "Video-URL: {$mediaUrl} — Analysiere basierend auf Titel und Kontext."];
        } else {
            $imageData = @file_get_contents($mediaUrl);
            if ($imageData) {
                $parts[] = ['inline_data' => ['mime_type' => $this->detectMime($mediaUrl), 'data' => base64_encode($imageData)]];
            }
        }
        $payload = ['contents' => [['parts' => $parts]], 'generationConfig' => ['temperature' => 0.4, 'maxOutputTokens' => 500]];
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>30, CURLOPT_HTTPHEADER=>['Content-Type: application/json'], CURLOPT_POSTFIELDS=>json_encode($payload)]);
        $resp = curl_exec($ch); curl_close($ch);
        $r = json_decode($resp, true);
        return $this->parseJson($r['candidates'][0]['content']['parts'][0]['text'] ?? '');
    }

    private function callOpenAiVision(string $apiKey, string $mediaUrl, string $prompt): array
    {
        $payload = ['model'=>'gpt-4o-mini','messages'=>[['role'=>'user','content'=>[['type'=>'text','text'=>$prompt],['type'=>'image_url','image_url'=>['url'=>$mediaUrl]]]]],'max_tokens'=>500];
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>30, CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$apiKey], CURLOPT_POSTFIELDS=>json_encode($payload)]);
        $resp = curl_exec($ch); curl_close($ch);
        $r = json_decode($resp, true);
        return $this->parseJson($r['choices'][0]['message']['content'] ?? '');
    }

    private function generateScript(string $provider, string $apiKey, string $title, string $format, int $slideCount): array
    {
        $prompt = "Erstelle ein Social-Media Script fuer '{$title}' im Format '{$format}'.
Antworte NUR als JSON:
{\"hook\":\"Hook\",\"slides\":[{\"text\":\"Slide-Text\",\"speaker_text\":\"Sprechtext\"}],\"caption\":\"Caption (deutsch)\",\"hashtags\":[\"#tag1\"],\"cta\":\"CTA\"}
Erstelle {$slideCount} Slides. Deutsch.";

        $isGemini = strlen($apiKey) > 30 && !str_starts_with($apiKey, 'sk-');
        if ($isGemini) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$apiKey}";
            $payload = ['contents'=>[['parts'=>[['text'=>$prompt]]]],'generationConfig'=>['temperature'=>0.7,'maxOutputTokens'=>800]];
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>25,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload)]);
            $resp = curl_exec($ch); curl_close($ch);
            $r = json_decode($resp, true);
            return $this->parseJson($r['candidates'][0]['content']['parts'][0]['text'] ?? '');
        }
        $payload = ['model'=>'gpt-4o-mini','messages'=>[['role'=>'user','content'=>$prompt]],'max_tokens'=>800];
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>25,CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$apiKey],CURLOPT_POSTFIELDS=>json_encode($payload)]);
        $resp = curl_exec($ch); curl_close($ch);
        $r = json_decode($resp, true);
        return $this->parseJson($r['choices'][0]['message']['content'] ?? '');
    }

    private function saveToCalendar(int $webappId, string $title, string $action, array $result): void
    {
        try {
            $userId = $this->getUserId();
            $mediaUrls = array_map(fn($o) => $o['url'] ?? '', $result['outputs'] ?? []);
            $this->db->insert(
                "INSERT INTO content_calendar (webapp_id, user_id, title, content, platform, post_type, status, media_urls, hashtags, ai_generated, created_at) VALUES (?,?,?,?,'instagram',?,'draft',?,?,1,NOW())",
                [$webappId, $userId, $title . ' (' . $action . ')', $result['caption'] ?? '',
                 $action === 'reel' ? 'reel' : ($action === 'story' ? 'story' : 'carousel'),
                 json_encode(array_filter($mediaUrls)), json_encode($result['hashtags'] ?? [])]
            );
        } catch (\Throwable $e) { error_log('ContentRepurpose saveToCalendar: ' . $e->getMessage()); }
    }

    private function resolveMediaUrl(string $url): string
    {
        if (str_starts_with($url, 'http')) return $url;
        return 'https://' . ($_SERVER['HTTP_HOST'] ?? 'glulando.de') . $url;
    }

    private function detectMime(string $url): string
    {
        $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: $url, PATHINFO_EXTENSION));
        return match($ext) { 'png'=>'image/png','gif'=>'image/gif','webp'=>'image/webp','mp4'=>'video/mp4','mov'=>'video/quicktime', default=>'image/jpeg' };
    }

    private function parseJson(string $text): array
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/', $text, $m)) $text = trim($m[1]);
        $p = json_decode($text, true);
        return is_array($p) ? $p : ['description' => $text, 'keywords' => []];
    }
}
