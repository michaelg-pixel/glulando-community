<?php
/**
 * glulando.de — Enhanced Video Renderer v1.1
 * v1.1: FIX BUG-A FFmpeg Input-Index Mismatch in renderMultiSlide
 *       FIX BUG-D Pexels Rate-Limit (usleep zwischen Calls)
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
            usleep(300000); // BUG-D FIX: Rate-Limit Schutz
            $keywords = $this->extractKeywords($topic);
            $videoPath = $pexels->fetchBestMatch($keywords);
            if ($videoPath) {
                $result = $this->renderWithBRoll($videoPath, $audioPath, $title, $chapNum, $totalChaps);
                @unlink($videoPath);
                if ($result['success']) { $result['render_mode'] = 'stock_broll'; return $result; }
            }
        }

        // 2. Multi-Slide Ken Burns (wenn >= 2 gueltige Bilder)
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
            return ['success' => false, 'error' => 'B-Roll render failed: ' . implode("\n", array_slice($output, -3))];
        }
        return ['success' => true, 'file' => $outFile, 'duration_seconds' => $this->getDuration($outFile)];
    }

    /**
     * BUG-A FIX: Sequentieller Counter $idx statt PHP-Array-Index $i
     * Vorher: $images mit Luecken → FFmpeg [2:v] referenziert obwohl nur Input 0,1 existieren
     * Jetzt: $images ist schon pre-filtered (array_values), $idx = 0,1,2,... sequentiell
     */
    private function renderMultiSlide(array $images, string $audioPath, string $title, int $chapNum, int $total): array
    {
        $outFile = self::VIDEO_DIR . '/' . uniqid('slides_') . '.mp4';
        $audioDur = $this->getDuration($audioPath);
        if ($audioDur < 3) return ['success' => false, 'error' => 'Audio zu kurz'];

        $n = count($images);
        $durPerSlide = $audioDur / $n;
        $fps = 25;
        $framesPerSlide = max(1, (int)ceil($durPerSlide * $fps));

        $inputs = '';
        $filters = '';
        $concatInputs = '';

        // BUG-A FIX: $images ist bereits gefiltert (nur existierende Dateien)
        // $idx laeuft sequentiell 0,1,2... = korrekte FFmpeg Input-Indices
        foreach ($images as $idx => $img) {
            $inputs .= sprintf(' -loop 1 -t %s -i %s', $durPerSlide + 0.5, escapeshellarg($img));

            $zoomExpr = match ($idx % 3) {
                0 => "z='min(zoom+0.0008,1.25)'",
                1 => "z='if(eq(on,1),1.25,max(1.001,zoom-0.0008))'",
                2 => "z='1.15':x='min(iw,max(0,(iw-iw/zoom)/2+((iw/zoom)*0.1)*on/{$framesPerSlide}))'",
            };

            $filters .= "[{$idx}:v]scale=3840:2160,zoompan={$zoomExpr}:d={$framesPerSlide}:s=1920x1080:fps={$fps}[v{$idx}];";
            $concatInputs .= "[v{$idx}]";
        }

        $filters .= "{$concatInputs}concat=n={$n}:v=1:a=0[slideshow]";

        $overlays = '';
        if ($title) {
            $safe = $this->esc($title);
            $overlays .= ";[slideshow]drawbox=y=ih-100:w=iw:h=100:color=black@0.55:t=fill,"
                . "drawtext=fontfile=" . self::FONT . ":text='{$safe}':fontcolor=white:fontsize=32:x=(w-text_w)/2:y=h-72[final]";
        } else {
            $overlays .= ";[slideshow]null[final]";
        }

        // Audio-Input ist nach allen Bild-Inputs → Index = $n
        $cmd = sprintf(
            'ffmpeg -y%s -i %s -filter_complex "%s%s" -map "[final]" -map %d:a '
            . '-c:v libx264 -preset fast -crf 22 -c:a aac -b:a 128k '
            . '-shortest -pix_fmt yuv420p -movflags +faststart %s 2>&1',
            $inputs, escapeshellarg($audioPath),
            $filters, $overlays, $n,
            escapeshellarg($outFile)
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
        $words = preg_split('/[\s\-\x{2014}:]+/u', mb_strtolower($topic));
        $words = array_filter($words, fn($w) => mb_strlen($w) > 2 && !in_array($w, $stop));
        return implode(' ', array_slice(array_values($words), 0, 3));
    }

    private function esc(string $t): string { return str_replace(["'",":","\\","%"], ["'\\\\''","\\\\:","\\\\\\\\","%%"], $t); }
    private function getDuration(string $file): int { $o = shell_exec("ffprobe -v error -show_entries format=duration -of csv=p=0 " . escapeshellarg($file) . " 2>/dev/null"); return (int)round((float)trim($o ?: '0')); }
}
