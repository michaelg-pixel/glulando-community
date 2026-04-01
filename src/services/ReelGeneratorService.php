<?php
/**
 * glulando.de — Reel Generator Service v2.0
 * Pipeline: KI-Skript → fal.ai Slide-Bilder → TTS Voice-Over → FFmpeg → MP4 (9:16)
 * v2.0: fal.ai Bild-Generierung fuer Slide-Hintergruende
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

    /** Komplette Pipeline: Skript → Bilder → TTS → FFmpeg → MP4 */
    public function generate(array $input): array
    {
        $topic    = trim($input['topic'] ?? '');
        $format   = $input['format'] ?? 'reel';
        $duration = (int)($input['duration'] ?? 30);
        $style    = $input['style'] ?? 'educational';
        $language = $input['language'] ?? 'de';
        if (empty($topic)) return ['success' => false, 'error' => 'Thema fehlt.'];

        // Step 1: KI-Skript
        $script = $this->generateScript($topic, $format, $duration, $style, $language);
        if (!$script) return ['success' => false, 'error' => 'Skript-Generierung fehlgeschlagen.'];

        // Step 2: fal.ai Slide-Bilder (Fallback: Farb-Slides)
        $slideImages = $this->generateSlideImages($topic, $script['slides'] ?? [], $style);

        // Step 3: TTS Voice-Over
        $tts = TtsService::createBestAvailable($this->webappId);
        if (!$tts) return ['success' => false, 'error' => 'Kein TTS-Provider. Bitte API-Key einrichten.'];

        $voiceText = $this->buildVoiceText($script);
        $audioFile = self::REEL_DIR . '/' . uniqid('reel_audio_') . '.mp3';
        $audioResult = $tts->synthesize($voiceText, $audioFile);
        if (!$audioResult['success']) {
            $this->cleanupFiles($slideImages);
            return ['success' => false, 'error' => 'TTS fehlgeschlagen: ' . ($audioResult['error'] ?? '')];
        }
        $audioDuration = $audioResult['duration_seconds'] ?: $duration;

        // Step 4: Video zusammenbauen
        $videoFile = $this->assembleVideo($script, $audioFile, $audioDuration, $input, $slideImages);
        @unlink($audioFile);
        $this->cleanupFiles($slideImages);

        if (!$videoFile) return ['success' => false, 'error' => 'Video-Rendering fehlgeschlagen.'];

        return [
            'success' => true, 'video_url' => '/storage/reels/' . basename($videoFile),
            'video_file' => $videoFile, 'script' => $script, 'format' => $format,
            'duration' => $this->getVideoDuration($videoFile), 'tts_provider' => $tts->getProviderName(),
            'has_ai_images' => !empty(array_filter($slideImages)),
        ];
    }

    /** fal.ai: Bild pro Slide generieren */
    private function generateSlideImages(string $topic, array $slides, string $style): array
    {
        $fal = $this->getFalService();
        if (!$fal) return array_fill(0, count($slides), null); // kein fal.ai → null-Array

        $styleHint = match($style) {
            'motivational' => 'inspiring, uplifting, warm colors, cinematic lighting',
            'sales'        => 'professional, premium, luxurious feel, corporate',
            'storytelling' => 'narrative, atmospheric, moody, dramatic lighting',
            default        => 'clean, modern, professional, educational',
        };

        $images = [];
        foreach ($slides as $i => $slide) {
            $slideText = $slide['text'] ?? '';
            $prompt = "Vertical background image (9:16 portrait) for a social media reel about: \"{$topic}\". "
                . "This slide says: \"{$slideText}\". "
                . "Style: {$styleHint}. "
                . "NO text, NO letters, NO words in the image. "
                . "Abstract or lifestyle, slightly dark/moody so white text overlay is readable. "
                . "Subtle blur, professional quality.";

            $result = $fal->generateImage($prompt, [
                'model' => 'fal-ai/flux/schnell',
                'size'  => 'portrait_16_9',
                'count' => 1,
            ]);

            $localFile = null;
            if ($result['success'] && !empty($result['data']['images'][0]['url'])) {
                $localFile = $this->downloadImage($result['data']['images'][0]['url'], $i);
            }
            $images[] = $localFile;
        }
        return $images;
    }

    /** Bild von URL herunterladen */
    private function downloadImage(string $url, int $idx): ?string
    {
        $localPath = self::REEL_DIR . '/' . uniqid("slide_img_{$idx}_") . '.png';
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => true]);
        $data = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 200 && $data && strlen($data) > 1000) {
            file_put_contents($localPath, $data);
            // Auf 1080x1920 skalieren
            exec("ffmpeg -y -i " . escapeshellarg($localPath) . " -vf 'scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920' "
                . escapeshellarg($localPath . '.scaled.png') . " 2>&1");
            if (file_exists($localPath . '.scaled.png')) {
                rename($localPath . '.scaled.png', $localPath);
            }
            return $localPath;
        }
        return null;
    }

    /** KI: Skript als JSON */
    private function generateScript(string $topic, string $format, int $duration, string $style, string $lang): ?array
    {
        $slideCount = match(true) { $duration <= 15 => 3, $duration <= 30 => 5, default => 7 };
        $formatLabel = match($format) { 'story' => 'Instagram Story', 'short' => 'YouTube Short', default => 'Instagram Reel / TikTok' };

        $system = "Du bist ein Social-Media-Experte. Erstelle virale {$formatLabel}-Skripte. "
            . ($lang === 'de' ? 'Antworte auf Deutsch.' : 'Respond in English.')
            . " WICHTIG: NUR valides JSON.";

        $prompt = "Erstelle ein {$formatLabel}-Skript: \"{$topic}\"\nDauer: ~{$duration}s, Stil: {$style}, genau {$slideCount} Slides.\nErster Slide = Hook, letzter = CTA. Max 12 Woerter pro Slide-Text.\n\nJSON: {\"hook\":\"...\",\"slides\":[{\"text\":\"...\",\"speaker_text\":\"...\"}],\"caption\":\"...\",\"hashtags\":[\"#...\"],\"cta\":\"...\"}";

        $keys = AiKeyResolver::resolve($this->webappId);
        $result = $this->callAI($keys, $system, $prompt);
        if (!$result) return null;

        $clean = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($result)));
        $parsed = json_decode($clean, true);
        if (!$parsed && preg_match('/\{[\s\S]*\}/m', $clean, $m)) $parsed = json_decode($m[0], true);
        return (isset($parsed['slides']) && is_array($parsed['slides'])) ? $parsed : null;
    }

    private function buildVoiceText(array $script): string
    {
        $parts = [];
        foreach ($script['slides'] ?? [] as $s) { $parts[] = $s['speaker_text'] ?? $s['text'] ?? ''; }
        return implode('. ', array_filter($parts));
    }

    /** FFmpeg: Slides + Audio → MP4 */
    private function assembleVideo(array $script, string $audioFile, int $audioDuration, array $input, array $slideImages): ?string
    {
        $slides = $script['slides'] ?? [];
        if (empty($slides)) return null;

        $slideDuration = max(2, (int)floor($audioDuration / count($slides)));
        $bgColor = $input['bg_color'] ?? '#0F172A';
        $accent  = $input['accent_color'] ?? '#667EEA';
        $outFile = self::REEL_DIR . '/' . uniqid('reel_') . '.mp4';

        $segmentFiles = [];
        foreach ($slides as $i => $slide) {
            $bgImage = $slideImages[$i] ?? null;
            $segFile = $this->renderSlideSegment(
                $slide['text'] ?? '', $slideDuration, $bgColor, $accent,
                $i === 0, $i === count($slides) - 1, $i, $bgImage
            );
            if ($segFile) $segmentFiles[] = $segFile;
        }
        if (empty($segmentFiles)) return null;

        // Concat
        $concatFile = self::REEL_DIR . '/' . uniqid('concat_') . '.txt';
        file_put_contents($concatFile, implode("\n", array_map(fn($f) => "file '" . addslashes($f) . "'", $segmentFiles)));

        $silentVideo = self::REEL_DIR . '/' . uniqid('silent_') . '.mp4';
        exec("ffmpeg -y -f concat -safe 0 -i " . escapeshellarg($concatFile) . " -c:v libx264 -preset fast -pix_fmt yuv420p " . escapeshellarg($silentVideo) . " 2>&1");

        // Audio merge
        if (file_exists($silentVideo) && file_exists($audioFile)) {
            exec("ffmpeg -y -i " . escapeshellarg($silentVideo) . " -i " . escapeshellarg($audioFile)
                . " -c:v copy -c:a aac -b:a 128k -shortest -movflags +faststart " . escapeshellarg($outFile) . " 2>&1");
        }

        @unlink($concatFile); @unlink($silentVideo);
        foreach ($segmentFiles as $f) @unlink($f);
        return file_exists($outFile) ? $outFile : null;
    }

    /** Slide-Segment rendern: mit Bild-Hintergrund oder Farb-Fallback */
    private function renderSlideSegment(string $text, int $duration, string $bg, string $accent, bool $isHook, bool $isCta, int $idx, ?string $bgImage = null): ?string
    {
        $outFile = self::REEL_DIR . '/' . uniqid("seg_{$idx}_") . '.mp4';
        $safeText = $this->esc($text);
        $fontSize = $isHook ? 56 : ($isCta ? 48 : 44);
        $w = self::WIDTH; $h = self::HEIGHT;
        $wrapped = wordwrap($safeText, 22, '\n', true);

        if ($bgImage && file_exists($bgImage)) {
            // Bild-Hintergrund mit dunklem Overlay fuer Lesbarkeit
            $inputSrc = "-loop 1 -i " . escapeshellarg($bgImage);
            $filters = "scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h},format=yuv420p";
            $filters .= ",drawbox=x=0:y=0:w={$w}:h={$h}:color=black@0.45:t=fill"; // dark overlay
        } else {
            // Farb-Fallback
            $inputSrc = "-f lavfi -i \"color=c={$bg}:s={$w}x{$h}:d={$duration},format=yuv420p\"";
            $filters = "null"; // no-op, Farbe ist schon im Input
        }

        // Akzent-Linie oben
        $filters .= ",drawbox=x=0:y=0:w={$w}:h=6:color={$accent}:t=fill";

        // Slide-Nummer unten
        $filters .= ",drawtext=fontfile=" . self::FONT_REG . ":text='" . $this->esc(($idx + 1) . '') . "':fontcolor=white@0.3:fontsize=24:x=(w-text_w)/2:y=h-60";

        // Text-Shadow + Haupttext
        $filters .= ",drawtext=fontfile=" . self::FONT . ":text='{$wrapped}':fontcolor=black@0.5:fontsize={$fontSize}:x=(w-text_w)/2+3:y=(h-text_h)/2+3:line_spacing=16";
        $filters .= ",drawtext=fontfile=" . self::FONT . ":text='{$wrapped}':fontcolor=white:fontsize={$fontSize}:x=(w-text_w)/2:y=(h-text_h)/2:line_spacing=16";

        $cmd = "ffmpeg -y {$inputSrc} -vf \"{$filters}\" -t {$duration} -c:v libx264 -preset fast -pix_fmt yuv420p " . escapeshellarg($outFile) . " 2>&1";
        exec($cmd, $output, $exitCode);
        return ($exitCode === 0 && file_exists($outFile)) ? $outFile : null;
    }

    private function getFalService(): ?FalAiService
    {
        $keys = AiKeyResolver::resolve($this->webappId);
        $falKey = $keys->fal_api_key ?? null;
        return ($falKey && strlen($falKey) > 10) ? new FalAiService($falKey) : null;
    }

    private function callAI(object $keys, string $system, string $prompt): ?string
    {
        if (!empty($keys->gemini_api_key)) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$keys->gemini_api_key}";
            $r = $this->http($url, ['system_instruction' => ['parts' => [['text' => $system]]], 'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]], 'generationConfig' => ['temperature' => 0.8, 'maxOutputTokens' => 2048, 'responseMimeType' => 'application/json']]);
            if ($t = ($r['candidates'][0]['content']['parts'][0]['text'] ?? null)) return $t;
        }
        if (!empty($keys->openai_api_key)) {
            $r = $this->http('https://api.openai.com/v1/chat/completions', ['model' => 'gpt-4o-mini', 'max_tokens' => 2048, 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $prompt]], 'response_format' => ['type' => 'json_object']], ['Authorization: Bearer ' . $keys->openai_api_key]);
            return $r['choices'][0]['message']['content'] ?? null;
        }
        return null;
    }

    private function http(string $url, array $p, array $h = []): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($p), CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $h), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
        $b = curl_exec($ch); curl_close($ch);
        return json_decode($b ?: '{}', true) ?: [];
    }

    private function esc(string $t): string { return str_replace(["'", ":", "\\", "%", '"'], ["'\\\\''", "\\\\:", "\\\\\\\\", "%%", '\\"'], $t); }

    private function getVideoDuration(string $f): int
    {
        $o = shell_exec("ffprobe -v error -show_entries format=duration -of csv=p=0 " . escapeshellarg($f) . " 2>/dev/null");
        return (int)round((float)trim($o ?: '0'));
    }

    private function cleanupFiles(array $files): void { foreach ($files as $f) { if ($f && file_exists($f)) @unlink($f); } }

    public static function cleanup(): int
    {
        $c = 0; $cut = time() - 86400;
        foreach (glob(self::REEL_DIR . '/{reel_,seg_,reel_audio_,concat_,silent_,slide_img_}*', GLOB_BRACE) as $f) { if (filemtime($f) < $cut) { @unlink($f); $c++; } }
        return $c;
    }
}
