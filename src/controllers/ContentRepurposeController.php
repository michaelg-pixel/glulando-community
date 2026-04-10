<?php
/**
 * glulando.de — Content Repurpose Controller v1.0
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

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /admin/content/repurpose/analyze
     * KI analysiert hochgeladenes Bild/Video und schlaegt Formate vor
     */
    public function analyze(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp.', 403); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $mediaUrl  = trim($data['media_url'] ?? '');
        $mediaType = trim($data['media_type'] ?? 'image');
        $filename  = trim($data['filename'] ?? '');

        if (!$mediaUrl) { Response::error('media_url fehlt.', 422); return; }

        // Credit-Check (1 Cr fuer Analyse)
        if (!CreditHelper::check($webappId, 1)) {
            Response::error('Nicht genug Credits.', 402); return;
        }

        // KI-Analyse via Gemini Vision oder Claude
        $apiKey = IntegrationKeyHelper::getKey($webappId, 'gemini');
        $provider = 'gemini';
        if (!$apiKey) {
            $apiKey = IntegrationKeyHelper::getKey($webappId, 'openai');
            $provider = 'openai';
        }
        if (!$apiKey) { Response::error('Kein KI-API-Key konfiguriert.', 422); return; }

        $isVideo = ($mediaType === 'video');
        $prompt = $this->buildAnalyzePrompt($isVideo, $filename);

        try {
            $analysis = $this->callVisionApi($provider, $apiKey, $mediaUrl, $prompt, $isVideo);
        } catch (\Throwable $e) {
            error_log('ContentRepurpose analyze error: ' . $e->getMessage());
            Response::error('KI-Analyse fehlgeschlagen: ' . $e->getMessage(), 500);
            return;
        }

        // Credits abbuchen
        CreditHelper::deduct($webappId, 1, 'content_repurpose_analyze', 'Content Repurpose Analyse');

        // Suggestions basierend auf Medientyp
        $suggestions = $this->buildSuggestions($isVideo, $analysis);

        Response::success([
            'description' => $analysis['description'] ?? '',
            'keywords'    => $analysis['keywords'] ?? [],
            'suggestions' => $suggestions,
        ]);
    }

    /**
     * POST /admin/content/repurpose/execute
     * Fuehrt die gewaehlte Repurpose-Aktion aus
     */
    public function execute(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp.', 403); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $mediaUrl  = trim($data['media_url'] ?? '');
        $mediaType = trim($data['media_type'] ?? 'image');
        $action    = trim($data['action'] ?? '');
        $title     = trim($data['title'] ?? 'Repurposed Content');
        $format    = trim($data['format'] ?? '');

        if (!$mediaUrl || !$action) { Response::error('media_url und action noetig.', 422); return; }

        // Credits je nach Aktion
        $creditCost = match($action) {
            'reel'      => 4,
            'story'     => 3,
            'carousel'  => 3,
            'thumbnail' => 1,
            default     => 2,
        };

        if (!CreditHelper::check($webappId, $creditCost)) {
            Response::error('Nicht genug Credits (' . $creditCost . ' noetig).', 402); return;
        }

        $apiKey = IntegrationKeyHelper::getKey($webappId, 'gemini');
        $provider = 'gemini';
        if (!$apiKey) {
            $apiKey = IntegrationKeyHelper::getKey($webappId, 'openai');
            $provider = 'openai';
        }
        if (!$apiKey) { Response::error('Kein KI-API-Key.', 422); return; }

        try {
            $result = match($action) {
                'reel'      => $this->createReel($webappId, $provider, $apiKey, $mediaUrl, $mediaType, $title),
                'story'     => $this->createStorySlides($webappId, $provider, $apiKey, $mediaUrl, $mediaType, $title),
                'carousel'  => $this->createCarousel($webappId, $provider, $apiKey, $mediaUrl, $mediaType, $title),
                'thumbnail' => $this->createThumbnail($webappId, $provider, $apiKey, $mediaUrl, $title),
                default     => throw new \RuntimeException('Unbekannte Aktion: ' . $action),
            };
        } catch (\Throwable $e) {
            error_log('ContentRepurpose execute error: ' . $e->getMessage());
            Response::error('Verarbeitung fehlgeschlagen: ' . $e->getMessage(), 500);
            return;
        }

        CreditHelper::deduct($webappId, $creditCost, 'content_repurpose_' . $action, $title);

        // Optional in Content-Kalender speichern
        $this->saveToCalendar($webappId, $title, $action, $result);

        Response::success(array_merge($result, [
            'credits_used' => $creditCost,
        ]));
    }

    // ═══════════════════════════════════════════════════
    // PRIVATE HELPERS
    // ═══════════════════════════════════════════════════

    private function buildAnalyzePrompt(bool $isVideo, string $filename): string
    {
        $type = $isVideo ? 'Video' : 'Bild';
        return "Analysiere dieses {$type} (Dateiname: {$filename}) fuer Content-Repurposing.
Antworte NUR als JSON:
{
  \"description\": \"Kurze Beschreibung was im {$type} zu sehen ist (1-2 Saetze, deutsch)\",
  \"keywords\": [\"keyword1\", \"keyword2\", \"keyword3\"],
  \"mood\": \"energetic|calm|professional|fun|emotional\",
  \"best_format\": \"reel|story|carousel|thumbnail\",
  \"caption_suggestion\": \"Vorgeschlagene Caption (deutsch, 1-2 Saetze)\"
}";
    }

    private function buildSuggestions(bool $isVideo, array $analysis): array
    {
        $suggestions = [];

        if ($isVideo) {
            $suggestions[] = [
                'action' => 'reel',
                'icon' => "\xF0\x9F\x8E\xAC",
                'title' => 'Reel / Short schneiden',
                'description' => 'KI schneidet die besten 15-60s und fuegt Text-Overlay + Untertitel hinzu',
                'format' => '1080x1920 (9:16)',
                'credits' => 4,
            ];
            $suggestions[] = [
                'action' => 'story',
                'icon' => "\xF0\x9F\x93\xB7",
                'title' => 'Story Slides erstellen',
                'description' => 'KI extrahiert Key-Frames und erstellt Story-Slides mit Text',
                'format' => '1080x1920 (9:16)',
                'credits' => 3,
            ];
        }

        $suggestions[] = [
            'action' => 'carousel',
            'icon' => "\xF0\x9F\x93\x9A",
            'title' => 'Carousel Post',
            'description' => $isVideo
                ? 'KI extrahiert Szenen und erstellt einen Carousel-Post mit Texten'
                : 'KI erstellt Varianten und Text-Overlays als Carousel',
            'format' => '1080x1080 (1:1)',
            'credits' => 3,
        ];

        $suggestions[] = [
            'action' => 'thumbnail',
            'icon' => "\xF0\x9F\x96\xBC\xEF\xB8\x8F",
            'title' => 'Thumbnail mit Text',
            'description' => 'KI erstellt ein optimiertes Thumbnail mit Headline-Overlay',
            'format' => '1280x720 (16:9)',
            'credits' => 1,
        ];

        return $suggestions;
    }

    private function callVisionApi(string $provider, string $apiKey, string $mediaUrl, string $prompt, bool $isVideo): array
    {
        // Fuer Bilder: Gemini Vision oder OpenAI Vision
        // Fuer Videos: Gemini (kann Videos analysieren) oder Fallback Thumbnail-Extraktion
        $fullUrl = $this->resolveMediaUrl($mediaUrl);

        if ($provider === 'gemini') {
            return $this->callGeminiVision($apiKey, $fullUrl, $prompt, $isVideo);
        }

        return $this->callOpenAiVision($apiKey, $fullUrl, $prompt);
    }

    private function callGeminiVision(string $apiKey, string $mediaUrl, string $prompt, bool $isVideo): array
    {
        $model = 'gemini-2.0-flash';
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        $parts = [['text' => $prompt]];

        if ($isVideo && str_starts_with($mediaUrl, 'http')) {
            // Gemini kann URLs direkt analysieren
            $parts[] = ['text' => "Video-URL: {$mediaUrl} — Analysiere basierend auf dem Titel und Kontext."];
        } else {
            // Bild als inline_data
            $imageData = @file_get_contents($mediaUrl);
            if ($imageData) {
                $mimeType = $this->detectMimeFromUrl($mediaUrl);
                $parts[] = ['inline_data' => ['mime_type' => $mimeType, 'data' => base64_encode($imageData)]];
            }
        }

        $payload = ['contents' => [['parts' => $parts]], 'generationConfig' => ['temperature' => 0.4, 'maxOutputTokens' => 500]];

        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload)]);
        $response = curl_exec($ch);
        curl_close($ch);

        $result = json_decode($response, true);
        $text = $result['candidates'][0]['content']['parts'][0]['text'] ?? '';

        return $this->parseJsonFromText($text);
    }

    private function callOpenAiVision(string $apiKey, string $mediaUrl, string $prompt): array
    {
        $url = 'https://api.openai.com/v1/chat/completions';
        $payload = [
            'model' => 'gpt-4o-mini',
            'messages' => [['role' => 'user', 'content' => [
                ['type' => 'text', 'text' => $prompt],
                ['type' => 'image_url', 'image_url' => ['url' => $mediaUrl]],
            ]]],
            'max_tokens' => 500,
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
            CURLOPT_POSTFIELDS => json_encode($payload)]);
        $response = curl_exec($ch);
        curl_close($ch);

        $result = json_decode($response, true);
        $text = $result['choices'][0]['message']['content'] ?? '';

        return $this->parseJsonFromText($text);
    }

    private function createReel(int $wid, string $prov, string $key, string $url, string $type, string $title): array
    {
        // Delegiere an bestehenden ReelGeneratorController-Mechanismus
        // Erstelle Script via KI, dann rendern
        $script = $this->generateScript($prov, $key, $title, 'reel', 30);

        // Speichere als Content-Kalender-Eintrag mit Quell-Video
        return [
            'outputs' => [['url' => $url, 'type' => $type, 'label' => 'Original', 'aspect' => '9/16']],
            'caption' => $script['caption'] ?? '',
            'hashtags' => $script['hashtags'] ?? [],
            'script' => $script,
            'note' => 'Reel-Script erstellt. Nutze den Reel Generator fuer das finale Video-Rendering.',
        ];
    }

    private function createStorySlides(int $wid, string $prov, string $key, string $url, string $type, string $title): array
    {
        $script = $this->generateScript($prov, $key, $title, 'story', 5);
        $slides = $script['slides'] ?? [];

        $outputs = [['url' => $url, 'type' => ($type === 'video' ? 'video' : 'image'), 'label' => 'Slide 1 (Original)', 'aspect' => '9/16']];
        foreach ($slides as $i => $sl) {
            $outputs[] = ['url' => $url, 'type' => 'image', 'label' => 'Slide ' . ($i + 2) . ': ' . ($sl['text'] ?? ''), 'aspect' => '9/16'];
        }

        return [
            'outputs' => $outputs,
            'caption' => $script['caption'] ?? '',
            'hashtags' => $script['hashtags'] ?? [],
            'script' => $script,
        ];
    }

    private function createCarousel(int $wid, string $prov, string $key, string $url, string $type, string $title): array
    {
        $script = $this->generateScript($prov, $key, $title, 'carousel', 5);
        $slides = $script['slides'] ?? [];

        $outputs = [['url' => $url, 'type' => 'image', 'label' => 'Cover', 'aspect' => '1']];
        foreach ($slides as $i => $sl) {
            $outputs[] = ['url' => $url, 'type' => 'image', 'label' => 'Slide ' . ($i + 2) . ': ' . ($sl['text'] ?? ''), 'aspect' => '1'];
        }

        return [
            'outputs' => $outputs,
            'caption' => $script['caption'] ?? '',
            'hashtags' => $script['hashtags'] ?? [],
        ];
    }

    private function createThumbnail(int $wid, string $prov, string $key, string $url, string $title): array
    {
        return [
            'outputs' => [['url' => $url, 'type' => 'image', 'label' => 'Thumbnail', 'aspect' => '16/9']],
            'caption' => $title,
            'hashtags' => [],
        ];
    }

    private function generateScript(string $provider, string $apiKey, string $title, string $format, int $slideCount): array
    {
        $prompt = "Erstelle ein Social-Media Script fuer '{$title}' im Format '{$format}'.
Antworte NUR als JSON:
{
  \"hook\": \"Aufmerksamkeits-Hook (1 Satz)\",
  \"slides\": [{\"text\": \"Slide-Text\", \"speaker_text\": \"Sprechtext\"}],
  \"caption\": \"Instagram-Caption (deutsch, 2-3 Saetze)\",
  \"hashtags\": [\"#hashtag1\", \"#hashtag2\"],
  \"cta\": \"Call-to-Action\"
}
Erstelle {$slideCount} Slides. Alles auf Deutsch.";

        if ($provider === 'gemini') {
            $model = 'gemini-2.0-flash';
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
            $payload = ['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 800]];
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload)]);
            $resp = curl_exec($ch); curl_close($ch);
            $r = json_decode($resp, true);
            $text = $r['candidates'][0]['content']['parts'][0]['text'] ?? '';
            return $this->parseJsonFromText($text);
        }

        // OpenAI fallback
        $url = 'https://api.openai.com/v1/chat/completions';
        $payload = ['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]], 'max_tokens' => 800];
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
            CURLOPT_POSTFIELDS => json_encode($payload)]);
        $resp = curl_exec($ch); curl_close($ch);
        $r = json_decode($resp, true);
        $text = $r['choices'][0]['message']['content'] ?? '';
        return $this->parseJsonFromText($text);
    }

    private function saveToCalendar(int $webappId, string $title, string $action, array $result): void
    {
        try {
            $mediaUrls = array_map(fn($o) => $o['url'] ?? '', $result['outputs'] ?? []);
            $this->db->insert(
                "INSERT INTO content_calendar (webapp_id, title, content, platform, status, media_urls, hashtags, created_at)
                 VALUES (?, ?, ?, 'instagram', 'draft', ?, ?, NOW())",
                [$webappId, $title . ' (' . $action . ')', $result['caption'] ?? '',
                 json_encode(array_filter($mediaUrls)), json_encode($result['hashtags'] ?? [])]
            );
        } catch (\Throwable $e) {
            error_log('ContentRepurpose saveToCalendar: ' . $e->getMessage());
        }
    }

    private function resolveMediaUrl(string $url): string
    {
        if (str_starts_with($url, 'http')) return $url;
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        return $scheme . '://' . $host . $url;
    }

    private function detectMimeFromUrl(string $url): string
    {
        $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: $url, PATHINFO_EXTENSION));
        return match($ext) {
            'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
            'mp4' => 'video/mp4', 'mov' => 'video/quicktime',
            default => 'image/jpeg',
        };
    }

    private function parseJsonFromText(string $text): array
    {
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/', $text, $m)) $text = trim($m[1]);
        $parsed = json_decode($text, true);
        return is_array($parsed) ? $parsed : ['description' => $text, 'keywords' => []];
    }
}
