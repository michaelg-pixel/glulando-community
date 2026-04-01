<?php
/**
 * glulando.de — Reel Generator Service v1.0
 * Pipeline: KI-Skript → TTS Voice-Over → FFmpeg Slide-Video → MP4 (9:16)
 * Formate: Instagram Reel, TikTok, YouTube Short, Story
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ReelGeneratorService
{
    private Database $db;
    private int $webappId;
    private int $userId;

    private const REEL_DIR  = '/home/glulando/htdocs/glulando.de/storage/reels';
    private const FONT      = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    private const FONT_REG  = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    private const WIDTH     = 1080;
    private const HEIGHT    = 1920;

    public function __construct(int $webappId, int $userId)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
        $this->userId = $userId;
        if (!is_dir(self::REEL_DIR)) @mkdir(self::REEL_DIR, 0755, true);
    }

    /**
     * Komplette Pipeline: Skript generieren → TTS → Slides → MP4
     */
    public function generate(array $input): array
    {
        $topic    = trim($input['topic'] ?? '');
        $format   = $input['format'] ?? 'reel';       // reel|story|short
        $duration = (int)($input['duration'] ?? 30);   // 15|30|60
        $style    = $input['style'] ?? 'educational';  // educational|motivational|sales|storytelling
        $language = $input['language'] ?? 'de';

        if (empty($topic)) return ['success' => false, 'error' => 'Thema fehlt.'];

        // Step 1: KI-Skript
        $script = $this->generateScript($topic, $format, $duration, $style, $language);
        if (!$script) return ['success' => false, 'error' => 'Skript-Generierung fehlgeschlagen.'];

        // Step 2: TTS Voice-Over
        $tts = TtsService::createBestAvailable($this->webappId);
        if (!$tts) return ['success' => false, 'error' => 'Kein TTS-Provider verf\u00fcgbar. Bitte OpenAI/Google/ElevenLabs API-Key einrichten.'];

        $voiceText = $this->buildVoiceText($script);
        $audioFile = self::REEL_DIR . '/' . uniqid('reel_audio_') . '.mp3';
        $audioResult = $tts->synthesize($voiceText, $audioFile);
        if (!$audioResult['success']) return ['success' => false, 'error' => 'TTS fehlgeschlagen: ' . ($audioResult['error'] ?? '')];

        $audioDuration = $audioResult['duration_seconds'] ?: $duration;

        // Step 3: Slide-Videos generieren + zusammenfuegen
        $videoFile = $this->assembleVideo($script, $audioFile, $audioDuration, $input);
        if (!$videoFile) {
            @unlink($audioFile);
            return ['success' => false, 'error' => 'Video-Rendering fehlgeschlagen.'];
        }

        // Cleanup Audio
        @unlink($audioFile);

        // Oeffentliche URL
        $filename = basename($videoFile);
        $publicUrl = '/storage/reels/' . $filename;

        return [
            'success'    => true,
            'video_url'  => $publicUrl,
            'video_file' => $videoFile,
            'script'     => $script,
            'format'     => $format,
            'duration'   => $this->getVideoDuration($videoFile),
            'tts_provider' => $tts->getProviderName(),
        ];
    }

    /**
     * KI: Skript als JSON generieren
     */
    private function generateScript(string $topic, string $format, int $duration, string $style, string $lang): ?array
    {
        $slideCount = match(true) {
            $duration <= 15 => 3,
            $duration <= 30 => 5,
            default         => 7,
        };

        $formatLabel = match($format) {
            'story' => 'Instagram Story',
            'short' => 'YouTube Short',
            default => 'Instagram Reel / TikTok',
        };

        $system = "Du bist ein Social-Media-Experte. Erstelle virale {$formatLabel}-Skripte. "
            . ($lang === 'de' ? 'Antworte auf Deutsch.' : 'Respond in English.')
            . " WICHTIG: Antworte NUR mit validem JSON — kein Markdown, keine Backticks.";

        $prompt = "Erstelle ein {$formatLabel}-Skript zum Thema: \"{$topic}\"
Dauer: ca. {$duration} Sekunden, Stil: {$style}
Genau {$slideCount} Slides. Jeder Slide hat einen kurzen, praegnanten Text (max 12 Woerter).
Der erste Slide ist der Hook — muss sofort Aufmerksamkeit greifen.
Der letzte Slide ist der CTA.

Antworte NUR mit JSON:
{\"hook\":\"...\",\"slides\":[{\"text\":\"...\",\"speaker_text\":\"...\"}],\"caption\":\"...\",\"hashtags\":[\"#...\"],\"cta\":\"...\"}

hook = kurzer Hook-Text fuer Slide 1
slides = Array mit genau {$slideCount} Objekten. text = Slide-Overlay (kurz!), speaker_text = was gesprochen wird (1-2 Saetze)
caption = fertige Post-Caption
hashtags = 10-15 relevante Hashtags
cta = Call-to-Action Text";

        $keys = AiKeyResolver::resolve($this->webappId);
        $result = $this->callAI($keys, $system, $prompt);
        if (!$result) return null;

        $clean = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($result)));
        $parsed = json_decode($clean, true);
        if (!$parsed && preg_match('/\{[\s\S]*\}/m', $clean, $m)) $parsed = json_decode($m[0], true);

        return (isset($parsed['slides']) && is_array($parsed['slides'])) ? $parsed : null;
    }

    /**
     * Voice-Text aus Skript bauen
     */
    private function buildVoiceText(array $script): string
    {
        $parts = [];
        foreach ($script['slides'] ?? [] as $slide) {
            $parts[] = $slide['speaker_text'] ?? $slide['text'] ?? '';
        }
        return implode('. ', array_filter($parts));
    }

    /**
     * FFmpeg: Slides + Audio → MP4 (9:16)
     */
    private function assembleVideo(array $script, string $audioFile, int $audioDuration, array $input): ?string
    {
        $slides = $script['slides'] ?? [];
        if (empty($slides)) return null;

        $slideDuration = max(2, (int)floor($audioDuration / count($slides)));
        $bgColor1 = $input['bg_color'] ?? '#0F172A';
        $accentColor = $input['accent_color'] ?? '#667EEA';
        $outFile = self::REEL_DIR . '/' . uniqid('reel_') . '.mp4';

        // Slide-Segmente erzeugen
        $segmentFiles = [];
        foreach ($slides as $i => $slide) {
            $text = $slide['text'] ?? '';
            $isHook = ($i === 0);
            $isCta  = ($i === count($slides) - 1);
            $segFile = $this->renderSlideSegment($text, $slideDuration, $bgColor1, $accentColor, $isHook, $isCta, $i);
            if ($segFile) $segmentFiles[] = $segFile;
        }

        if (empty($segmentFiles)) return null;

        // Segmente zusammenfuegen
        $concatFile = self::REEL_DIR . '/' . uniqid('concat_') . '.txt';
        $lines = array_map(fn($f) => "file '" . addslashes($f) . "'", $segmentFiles);
        file_put_contents($concatFile, implode("\n", $lines));

        $silentVideo = self::REEL_DIR . '/' . uniqid('silent_') . '.mp4';
        exec("ffmpeg -y -f concat -safe 0 -i " . escapeshellarg($concatFile)
            . " -c:v libx264 -preset fast -pix_fmt yuv420p " . escapeshellarg($silentVideo) . " 2>&1", $out, $code);

        // Audio drauflegen
        if (file_exists($silentVideo) && file_exists($audioFile)) {
            exec("ffmpeg -y -i " . escapeshellarg($silentVideo) . " -i " . escapeshellarg($audioFile)
                . " -c:v copy -c:a aac -b:a 128k -shortest -movflags +faststart "
                . escapeshellarg($outFile) . " 2>&1", $out2, $code2);
        }

        // Cleanup temp files
        @unlink($concatFile);
        @unlink($silentVideo);
        foreach ($segmentFiles as $f) @unlink($f);

        return file_exists($outFile) ? $outFile : null;
    }

    /**
     * Einzelnes Slide-Segment als stummes Video rendern
     */
    private function renderSlideSegment(string $text, int $duration, string $bg, string $accent, bool $isHook, bool $isCta, int $idx): ?string
    {
        $outFile = self::REEL_DIR . '/' . uniqid("seg_{$idx}_") . '.mp4';
        $safeText = $this->esc($text);
        $fontSize = $isHook ? 56 : ($isCta ? 48 : 44);
        $w = self::WIDTH;
        $h = self::HEIGHT;

        // Zeilenumbruch bei langen Texten (max ~20 Zeichen pro Zeile)
        $wrapped = wordwrap($safeText, 22, '\n', true);

        $filters = "color=c={$bg}:s={$w}x{$h}:d={$duration},format=yuv420p";

        // Akzent-Linie oben
        $filters .= ",drawbox=x=0:y=0:w={$w}:h=6:color={$accent}:t=fill";

        // Slide-Nummer unten
        $numText = $this->esc(($idx + 1) . '');
        $filters .= ",drawtext=fontfile=" . self::FONT_REG
            . ":text='{$numText}':fontcolor=white@0.3:fontsize=24"
            . ":x=(w-text_w)/2:y=h-60";

        // Haupttext zentriert
        $filters .= ",drawtext=fontfile=" . self::FONT
            . ":text='{$wrapped}':fontcolor=white:fontsize={$fontSize}"
            . ":x=(w-text_w)/2:y=(h-text_h)/2"
            . ":line_spacing=16";

        $cmd = sprintf(
            'ffmpeg -y -f lavfi -i "%s" -t %d -c:v libx264 -preset fast -pix_fmt yuv420p %s 2>&1',
            $filters, $duration, escapeshellarg($outFile)
        );

        exec($cmd, $output, $exitCode);
        return ($exitCode === 0 && file_exists($outFile)) ? $outFile : null;
    }

    private function callAI(object $keys, string $system, string $prompt): ?string
    {
        // Gemini bevorzugt (schnell + guenstig)
        if (!empty($keys->gemini_api_key)) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$keys->gemini_api_key}";
            $payload = ['system_instruction' => ['parts' => [['text' => $system]]], 'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]], 'generationConfig' => ['temperature' => 0.8, 'maxOutputTokens' => 2048, 'responseMimeType' => 'application/json']];
            $r = $this->http($url, $payload);
            $text = $r['candidates'][0]['content']['parts'][0]['text'] ?? null;
            if ($text) return $text;
        }
        // OpenAI fallback
        if (!empty($keys->openai_api_key)) {
            $r = $this->http('https://api.openai.com/v1/chat/completions',
                ['model' => 'gpt-4o-mini', 'max_tokens' => 2048, 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $prompt]], 'response_format' => ['type' => 'json_object']],
                ['Authorization: Bearer ' . $keys->openai_api_key]);
            $text = $r['choices'][0]['message']['content'] ?? null;
            if ($text) return $text;
        }
        return null;
    }

    private function http(string $url, array $payload, array $extra = []): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $extra),
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
        $body = curl_exec($ch); curl_close($ch);
        return json_decode($body ?: '{}', true) ?: [];
    }

    private function esc(string $t): string
    {
        return str_replace(["'", ":", "\\", "%", '"'], ["'\\\\''", "\\\\:", "\\\\\\\\", "%%", '\\"'], $t);
    }

    private function getVideoDuration(string $file): int
    {
        $out = shell_exec("ffprobe -v error -show_entries format=duration -of csv=p=0 " . escapeshellarg($file) . " 2>/dev/null");
        return (int)round((float)trim($out ?: '0'));
    }

    public static function cleanup(): int
    {
        $count = 0; $cutoff = time() - 86400;
        foreach (glob(self::REEL_DIR . '/{reel_,seg_,reel_audio_,concat_,silent_}*', GLOB_BRACE) as $f) {
            if (filemtime($f) < $cutoff) { @unlink($f); $count++; }
        }
        return $count;
    }
}
