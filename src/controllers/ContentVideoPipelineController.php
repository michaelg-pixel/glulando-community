<?php
/**
 * glulando.de — Video Pipeline Controller v1.0
 * Video/Audio → Whisper Transkription → KI extrahiert Kernaussagen
 * → Reel-Scripts, Carousel-Posts, Quote Cards
 * REGEL: < 400 Zeilen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Helpers\IntegrationKeyHelper;
use Glulando\Helpers\CreditHelper;

class ContentVideoPipelineController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function run(array $params = []): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) { Response::error('Keine WebApp.', 403); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $mediaUrl = trim($data['media_url'] ?? '');
        $context  = trim($data['context'] ?? '');
        $filename = trim($data['filename'] ?? '');

        if (!$mediaUrl) { Response::error('media_url fehlt.', 422); return; }

        $estimatedCr = 6;
        if (!CreditHelper::check($wid, $estimatedCr)) {
            Response::error('Nicht genug Credits (' . $estimatedCr . ' noetig).', 402); return;
        }

        // Get API keys
        $openaiKey = IntegrationKeyHelper::getKey($wid, 'openai');
        $geminiKey = IntegrationKeyHelper::getKey($wid, 'gemini');
        $aiKey = $geminiKey ?: $openaiKey;
        if (!$aiKey) { Response::error('Kein KI-API-Key konfiguriert.', 422); return; }

        // Step 1: Transcribe via Whisper (needs OpenAI key) or Gemini
        $transcript = '';
        $fullUrl = $this->resolveUrl($mediaUrl);

        if ($openaiKey) {
            $transcript = $this->transcribeWhisper($openaiKey, $fullUrl);
        }

        if (!$transcript && $geminiKey) {
            $transcript = $this->transcribeGemini($geminiKey, $fullUrl, $filename);
        }

        if (!$transcript) {
            Response::error('Transkription fehlgeschlagen. OpenAI-Key fuer Whisper empfohlen.', 500);
            return;
        }

        $wordCount = str_word_count($transcript);

        // Step 2: KI extrahiert Kernaussagen + erstellt Content
        $prompt = $this->buildPipelinePrompt($transcript, $context, $filename);
        $results = $this->callAi($aiKey, $prompt);

        if (!is_array($results) || empty($results)) {
            Response::error('KI-Analyse fehlgeschlagen.', 500); return;
        }

        // Ensure expected structure
        $results['transcript_length'] = $wordCount;

        // Step 3: Save pieces to content calendar
        $savedCount = $this->saveToCalendar($wid, $results);

        $actualCr = min($estimatedCr + (int)($wordCount / 1000), 10);
        CreditHelper::deduct($wid, $actualCr, 'video_pipeline', 'Pipeline: ' . $filename);

        Response::success([
            'results'      => $results,
            'credits_used' => $actualCr,
            'saved_count'  => $savedCount,
        ]);
    }

    private function transcribeWhisper(string $apiKey, string $fileUrl): string
    {
        // Download file to temp
        $tempFile = tempnam(sys_get_temp_dir(), 'whisper_');
        $fileData = @file_get_contents($fileUrl);
        if (!$fileData) return '';
        file_put_contents($tempFile, $fileData);

        // Check file size (Whisper max 25MB)
        if (filesize($tempFile) > 25 * 1024 * 1024) {
            // Try to compress with ffmpeg
            $compressed = $tempFile . '_compressed.mp3';
            exec("ffmpeg -i {$tempFile} -vn -ar 16000 -ac 1 -b:a 64k {$compressed} 2>/dev/null");
            if (file_exists($compressed) && filesize($compressed) < 25 * 1024 * 1024) {
                unlink($tempFile);
                $tempFile = $compressed;
            } else {
                // Still too large, take first 25 minutes
                $short = $tempFile . '_short.mp3';
                exec("ffmpeg -i {$tempFile} -vn -ar 16000 -ac 1 -b:a 64k -t 1500 {$short} 2>/dev/null");
                if (file_exists($short)) { unlink($tempFile); $tempFile = $short; }
            }
        }

        $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
        $cfile = new \CURLFile($tempFile);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey],
            CURLOPT_POSTFIELDS => ['file' => $cfile, 'model' => 'whisper-1', 'language' => 'de', 'response_format' => 'text'],
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        @unlink($tempFile);
        @unlink($tempFile . '_compressed.mp3');
        @unlink($tempFile . '_short.mp3');

        return ($httpCode >= 200 && $httpCode < 300) ? trim($response) : '';
    }

    private function transcribeGemini(string $apiKey, string $fileUrl, string $filename): string
    {
        $prompt = "Transkribiere dieses Audio/Video vollstaendig auf Deutsch. Gib NUR den Transkriptions-Text zurueck, keine Zeitstempel, keine Formatierung. Datei: {$filename}";
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$apiKey}";
        $payload = [
            'contents' => [['parts' => [
                ['text' => $prompt],
                ['text' => "Audio/Video URL: {$fileUrl} — Transkribiere den gesprochenen Inhalt."]
            ]]],
            'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 8000]
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload)]);
        $resp = curl_exec($ch); curl_close($ch);
        $r = json_decode($resp, true);
        return trim($r['candidates'][0]['content']['parts'][0]['text'] ?? '');
    }

    private function buildPipelinePrompt(string $transcript, string $context, string $filename): string
    {
        $shortened = mb_substr($transcript, 0, 6000);
        return "Analysiere diese Transkription und erstelle Social-Media Content daraus.
Kontext: {$context}
Datei: {$filename}

TRANSKRIPTION:
{$shortened}

Antworte NUR als JSON:
{
  \"key_quotes\": [{\"title\":\"Kernaussage 1\",\"text\":\"Exaktes Zitat oder Paraphrase\",\"timestamp_hint\":\"ca. Minute 3\"}],
  \"reel_scripts\": [{\"title\":\"Reel-Titel\",\"hook\":\"Attention-Hook\",\"text\":\"Script 15-30s\",\"caption\":\"IG-Caption\"}],
  \"carousel_posts\": [{\"title\":\"Carousel-Titel\",\"hook\":\"Slide 1 Hook\",\"slides\":[\"Slide 2\",\"Slide 3\",\"Slide 4\",\"Slide 5\"],\"caption\":\"Caption\"}],
  \"quote_cards\": [{\"quote\":\"Starkes Zitat\",\"attribution\":\"Name/Kontext\",\"caption\":\"Caption fuer Post\"}]
}

Erstelle: 3-5 Kernaussagen, 3 Reel-Scripts, 3 Carousel-Posts, 5 Quote Cards.
Alles auf Deutsch. Packend, teilbar, plattformgerecht.";
    }

    private function saveToCalendar(int $wid, array $results): int
    {
        $count = 0;
        $userId = (int)(($GLOBALS['auth_user']->id ?? $GLOBALS['auth_user']['id'] ?? 0));

        // Save reel scripts
        foreach (($results['reel_scripts'] ?? []) as $reel) {
            try {
                $this->db->insert(
                    "INSERT INTO content_calendar (webapp_id, user_id, title, content, platform, post_type, status, ai_generated, created_at) VALUES (?,?,?,?,'instagram','reel','idea',1,NOW())",
                    [$wid, $userId, $reel['title'] ?? 'Reel', $reel['caption'] ?? $reel['text'] ?? '']
                );
                $count++;
            } catch (\Throwable $e) { error_log('Pipeline save: ' . $e->getMessage()); }
        }

        // Save carousel posts
        foreach (($results['carousel_posts'] ?? []) as $car) {
            try {
                $this->db->insert(
                    "INSERT INTO content_calendar (webapp_id, user_id, title, content, platform, post_type, status, ai_generated, created_at) VALUES (?,?,?,?,'instagram','carousel','idea',1,NOW())",
                    [$wid, $userId, $car['title'] ?? 'Carousel', $car['caption'] ?? '']
                );
                $count++;
            } catch (\Throwable $e) { error_log('Pipeline save: ' . $e->getMessage()); }
        }

        // Save quote cards
        foreach (($results['quote_cards'] ?? []) as $qc) {
            try {
                $this->db->insert(
                    "INSERT INTO content_calendar (webapp_id, user_id, title, content, platform, post_type, status, ai_generated, created_at) VALUES (?,?,?,?,'instagram','image','idea',1,NOW())",
                    [$wid, $userId, 'Quote: ' . mb_substr($qc['quote'] ?? '', 0, 60), $qc['caption'] ?? $qc['quote'] ?? '']
                );
                $count++;
            } catch (\Throwable $e) { error_log('Pipeline save: ' . $e->getMessage()); }
        }

        return $count;
    }

    private function callAi(string $apiKey, string $prompt): array
    {
        $isGemini = strlen($apiKey) > 30 && !str_starts_with($apiKey, 'sk-');
        if ($isGemini) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$apiKey}";
            $payload = ['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['temperature' => 0.6, 'maxOutputTokens' => 4000]];
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($payload)]);
            $resp = curl_exec($ch); curl_close($ch);
            $r = json_decode($resp, true);
            $text = $r['candidates'][0]['content']['parts'][0]['text'] ?? '';
        } else {
            $url = 'https://api.openai.com/v1/chat/completions';
            $payload = ['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]], 'max_tokens' => 4000];
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
                CURLOPT_POSTFIELDS => json_encode($payload)]);
            $resp = curl_exec($ch); curl_close($ch);
            $r = json_decode($resp, true);
            $text = $r['choices'][0]['message']['content'] ?? '';
        }
        $text = trim($text);
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/', $text, $m)) $text = trim($m[1]);
        return json_decode($text, true) ?: [];
    }

    private function resolveUrl(string $url): string
    {
        if (str_starts_with($url, 'http')) return $url;
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        return 'https://' . $host . $url;
    }
}
