<?php
/**
 * glulando.de — Enhanced Video Renderer v1.2
 * v1.2: FIX zoompan-Zentrierung + weniger Upscale (2x statt 3x) + sanftere Zoom-Range
 * v1.1: FIX BUG-A — Sequentieller FFmpeg-Index, BUG-D — usleep Pexels
 * v1.0: Stock-Video B-Roll vs Multi-Slide Ken Burns
 */

namespace Glulando\Services;

class EnhancedVideoRenderer
{
    private const VIDEO_DIR = '/home/glulando/htdocs/glulando.de/storage/videos';
    private const FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';

    private int $webappId;
    private string $language;

    public function __construct(int $webappId, string $language = 'de')
    {
        $this->webappId = $webappId;
        $this->language = $language;
        if (!is_dir(self::VIDEO_DIR)) @mkdir(self::VIDEO_DIR, 0755, true);
    }

    public function render(string $audioPath, array $opts): array
    {
        $title = $opts['title'] ?? '';
        $topic = $opts['topic'] ?? $title;
        $chapNum = $opts['chapter_number'] ?? 0;
        $totalChaps = $opts['total_chapters'] ?? 0;
        $images = $opts['images'] ?? [];

        // 1. Stock-Video wenn visuelles Thema + Pexels Key
        $pexels = new PexelsService();
        if ($pexels->isConfigured() && $this->isVisualTopic($topic)) {
            usleep(300000);
            $keywords = $this->extractKeywords($topic);
            $videoPath = $pexels->fetchBestMatch($keywords);
            if ($videoPath) {
                $result = $this->renderWithBRoll($videoPath, $audioPath, $title, $chapNum, $totalChaps);
                @unlink($videoPath);
                if ($result['success']) { $result['render_mode'] = 'stock_broll'; return $result; }
            }
        }

        // 2. Multi-Slide Ken Burns (mind. 2 Bilder)
        $validImages = array_values(array_filter($images, 'file_exists'));
        if (count($validImages) >= 2) {
            $result = $this->renderMultiSlide($validImages, $audioPath, $title, $chapNum, $totalChaps);
            if ($result['success']) { $result['render_mode'] = 'multi_slide'; return $result; }
        }

        // 3. Fallback: Standbild
        $renderer = new VideoRenderService();
        $image = $validImages[0] ?? $renderer->generateSlideImage($title, ($this->language === 'en' ? 'Lesson' : 'Lektion') . " {$chapNum}");
        $result = $renderer->render($image, $audioPath, $opts);
        $result['render_mode'] = 'static_slide';
        return $result;
    }

    private function renderWithBRoll(string $videoPath, string $audioPath, string $title, int $chapNum, int $total): array
    {
        $outFile = self::VIDEO_DIR . '/' . uniqid('broll_') . '.mp4';
        $audioDur = $this->getDuration($audioPath);
        if ($audioDur < 3) return ['success' => false, 'error' => 'Audio zu kurz'];

        $safeTitle = $this->esc($title);
        $chapLabel = $chapNum > 0 ? $this->esc(($this->language === 'en' ? "Lesson {$chapNum}" : "Lektion {$chapNum}") . ($total ? ($this->language === 'en' ? " of {$total}" : " von {$total}") : '')) : '';

        $vf = "scale=1920:1080:force_original_aspect_ratio=decrease,pad=1920:1080:(ow-iw)/2:(oh-ih)/2:color=#0F172A";
        if ($title) {
            $vf .= ",drawbox=y=ih-100:w=iw:h=100:color=black@0.55:t=fill";
            $vf .= ",drawtext=fontfile=" . self::FONT . ":text='{$safeTitle}':fontcolor=white:fontsize=32:x=(w-text_w)/2:y=h-72";
        }
        if ($chapLabel) {
            $vf .= ",drawtext=fontfile=" . self::FONT . ":text='{$chapLabel}':fontcolor=white@0.8:fontsize=22:x=30:y=25:box=1:boxcolor=black@0.4:boxborderw=6";
        }

        $cmd = sprintf(
            'ffmpeg -y -stream_loop -1 -i %s -i %s -vf "%s" '
            . '-c:v libx264 -preset fast -crf 22 -c:a aac -b:a 128k '
            . '-t %s -shortest -pix_fmt yuv420p -movflags +faststart %s 2>&1',
            escapeshellarg($videoPath), escapeshellarg($audioPath),
            $vf, $audioDur + 1, escapeshellarg($outFile)
        );

        exec($cmd, $output, $code);
        if ($code !== 0 || !file_exists($outFile)) {
            return ['success' => false, 'error' => 'B-Roll render: ' . implode("\n", array_slice($output, -3))];
        }
        return ['success' => true, 'file' => $outFile, 'duration_seconds' => $this->getDuration($outFile)];
    }

    /**
     * v1.2: Ken Burns mit zentriertem Zoom + sanfterem Upscale
     * - 2560x1440 statt 3840x2160 (weniger Unschaerfe)
     * - Alle zoompan-Ausdruecke mit x/y-Zentrierung
     * - Zoom-Range 1.0-1.12 statt 1.0-1.25
     */
    private function renderMultiSlide(array $images, string $audioPath, string $title, int $chapNum, int $total): array
    {
        $outFile = self::VIDEO_DIR . '/' . uniqid('slides_') . '.mp4';
        $audioDur = $this->getDuration($audioPath);
        if ($audioDur < 3) return ['success' => false, 'error' => 'Audio zu kurz'];

        $n = count($images);
        $durPerSlide = $audioDur / $n;
        $fps = 25;
        $frames = max(1, (int)ceil($durPerSlide * $fps));

        // v1.2: Zentrierung — x/y immer so dass Viewport mittig auf dem Bild liegt
        $cx = "'iw/2-(iw/zoom/2)'";
        $cy = "'ih/2-(ih/zoom/2)'";

        $inputs = '';
        $filters = '';
        $concat = '';

        foreach ($images as $idx => $img) {
            $inputs .= sprintf(' -loop 1 -t %s -i %s', $durPerSlide + 0.5, escapeshellarg($img));

            // v1.2: Sanftere Zoom-Range (max 1.12), immer zentriert
            $zoom = match ($idx % 3) {
                0 => "z='min(zoom+0.0005,1.12)':x={$cx}:y={$cy}",
                1 => "z='if(eq(on,1),1.12,max(1.001,zoom-0.0005))':x={$cx}:y={$cy}",
                2 => "z='1.08':x='iw/2-(iw/zoom/2)+((iw/zoom)*0.08)*(on/{$frames}-0.5)':y={$cy}",
            };

            // v1.2: 2x Upscale statt 3x → weniger Blur
            $filters .= "[{$idx}:v]scale=2560:1440,zoompan={$zoom}:d={$frames}:s=1920x1080:fps={$fps}[v{$idx}];";
            $concat .= "[v{$idx}]";
        }

        $filters .= "{$concat}concat=n={$n}:v=1:a=0[slideshow]";

        if ($title) {
            $safe = $this->esc($title);
            $filters .= ";[slideshow]drawbox=y=ih-80:w=iw:h=80:color=black@0.5:t=fill,"
                . "drawtext=fontfile=" . self::FONT . ":text='{$safe}':fontcolor=white:fontsize=26:x=(w-text_w)/2:y=h-52[final]";
        } else {
            $filters .= ";[slideshow]null[final]";
        }

        $cmd = sprintf(
            'ffmpeg -y%s -i %s -filter_complex "%s" -map "[final]" -map %d:a '
            . '-c:v libx264 -preset fast -crf 22 -c:a aac -b:a 128k '
            . '-shortest -pix_fmt yuv420p -movflags +faststart %s 2>&1',
            $inputs, escapeshellarg($audioPath), $filters, $n, escapeshellarg($outFile)
        );

        exec($cmd, $output, $code);
        if ($code !== 0 || !file_exists($outFile)) {
            error_log("MultiSlide FFmpeg: " . implode("\n", array_slice($output, -5)));
            return ['success' => false, 'error' => 'Multi-slide render failed'];
        }
        return ['success' => true, 'file' => $outFile, 'duration_seconds' => $this->getDuration($outFile)];
    }

    private function isVisualTopic(string $topic): bool
    {
        $visual = ['fitness','sport','yoga','workout','kochen','cooking','food','rezept','recipe',
            'natur','nature','reise','travel','fotografie','photography','garten','garden',
            'tier','animal','hund','dog','katze','cat','tanz','dance','musik','music',
            'handwerk','craft','diy','malen','painting','architektur','architecture',
            'mode','fashion','beauty','makeup','meditation','wellness','schwimm','swim'];
        $lower = mb_strtolower($topic);
        foreach ($visual as $kw) { if (str_contains($lower, $kw)) return true; }
        return false;
    }

    private function extractKeywords(string $topic): string
    {
        $stop = ['der','die','das','und','fuer','mit','von','zu','ein','eine','wie','dein','your','the','and','for','with','how','to','a','an'];
        $words = preg_split('/[\s\-:]+/', mb_strtolower($topic));
        $words = array_filter($words, fn($w) => mb_strlen($w) > 2 && !in_array($w, $stop));
        return implode(' ', array_slice(array_values($words), 0, 3));
    }

    private function esc(string $t): string { return str_replace(["'",":","\\","%"], ["'\\\\''","\\\\:","\\\\\\\\","%%"], $t); }
    private function getDuration(string $f): int { $o = shell_exec("ffprobe -v error -show_entries format=duration -of csv=p=0 " . escapeshellarg($f) . " 2>/dev/null"); return (int)round((float)trim($o ?: '0')); }
}
