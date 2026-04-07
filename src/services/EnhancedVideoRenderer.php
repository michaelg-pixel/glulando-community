<?php
/**
 * glulando.de — Enhanced Video Renderer v1.3
 * v1.3: VisualQualityEngine-Integration — nischen-aware B-Roll + Multi-Clip Mix
 * v1.2: FIX zoompan-Zentrierung + 2x Upscale + sanftere Zoom-Range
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

    /**
     * v1.3: opts['visual'] = VisualQualityEngine Config
     *   visual.use_broll, visual.broll_clips, visual.pexels_keywords
     */
    public function render(string $audioPath, array $opts): array
    {
        $title = $opts['title'] ?? '';
        $topic = $opts['topic'] ?? $title;
        $chapNum = $opts['chapter_number'] ?? 0;
        $totalChaps = $opts['total_chapters'] ?? 0;
        $images = $opts['images'] ?? [];
        $visual = $opts['visual'] ?? [];
        $useBroll = $visual['use_broll'] ?? false;
        $brollCount = (int)($visual['broll_clips'] ?? 0);

        // 1. B-Roll wenn visual config es erlaubt (standard/premium)
        $brollFiles = [];
        if ($useBroll && $brollCount > 0) {
            $brollFiles = $this->fetchBrollClips($topic, $visual, $brollCount);
        }

        // 2. Slides + B-Roll mixen (standard/premium)
        $validImages = array_values(array_filter($images, 'file_exists'));
        if (count($validImages) >= 2 || count($brollFiles) > 0) {
            $result = $this->renderMixedVisuals($validImages, $brollFiles, $audioPath, $title, $chapNum, $totalChaps);
            foreach ($brollFiles as $bf) { if (file_exists($bf)) @unlink($bf); }
            if ($result['success']) return $result;
        }

        // 3. Nur Slides ohne B-Roll (basic)
        if (count($validImages) >= 2) {
            $result = $this->renderMultiSlide($validImages, $audioPath, $title, $chapNum, $totalChaps);
            if ($result['success']) { $result['render_mode'] = 'multi_slide'; return $result; }
        }

        // 4. Fallback: Standbild
        $renderer = new VideoRenderService();
        $image = $validImages[0] ?? $renderer->generateSlideImage($title, ($this->language === 'en' ? 'Lesson' : 'Lektion') . " {$chapNum}");
        $result = $renderer->render($image, $audioPath, $opts);
        $result['render_mode'] = 'static_slide';
        return $result;
    }

    /** v1.3: Nischen-aware B-Roll Clips von Pexels holen */
    private function fetchBrollClips(string $topic, array $visual, int $count): array
    {
        $pexels = new PexelsService();
        if (!$pexels->isConfigured()) return [];

        // Pexels-Keywords: erst nischen-spezifisch, dann aus Lektionstitel
        $keywords = $visual['pexels_keywords'] ?? [];
        if (empty($keywords)) $keywords = [$this->extractKeywords($topic)];

        $files = [];
        foreach (array_slice($keywords, 0, $count) as $kw) {
            usleep(300000); // Rate-Limit Pexels
            $results = $pexels->search($kw, 2);
            if (!empty($results)) {
                $file = $pexels->download($results[0]['url']);
                if ($file) $files[] = $file;
            }
            if (count($files) >= $count) break;
        }
        return $files;
    }

    /**
     * v1.3: Slides + B-Roll gemischt — Infografiken + Stock-Video abwechselnd
     * Pattern: Slide → B-Roll → Slide → B-Roll → Slide...
     */
    private function renderMixedVisuals(array $slides, array $broll, string $audioPath, string $title, int $chapNum, int $total): array
    {
        if (empty($slides) && empty($broll)) return ['success' => false, 'error' => 'Keine Visuals'];

        $outFile = self::VIDEO_DIR . '/' . uniqid('mixed_') . '.mp4';
        $audioDur = $this->getDuration($audioPath);
        if ($audioDur < 3) return ['success' => false, 'error' => 'Audio zu kurz'];

        // Visuals abwechselnd anordnen: Slide, BRoll, Slide, BRoll...
        $sequence = []; $si = 0; $bi = 0;
        $totalVisuals = count($slides) + count($broll);
        for ($v = 0; $v < $totalVisuals; $v++) {
            if ($v % 2 === 0 && $si < count($slides)) { $sequence[] = ['type'=>'slide','file'=>$slides[$si++]]; }
            elseif ($bi < count($broll)) { $sequence[] = ['type'=>'broll','file'=>$broll[$bi++]]; }
            elseif ($si < count($slides)) { $sequence[] = ['type'=>'slide','file'=>$slides[$si++]]; }
            elseif ($bi < count($broll)) { $sequence[] = ['type'=>'broll','file'=>$broll[$bi++]]; }
        }
        if (empty($sequence)) return ['success' => false, 'error' => 'Sequence leer'];

        $n = count($sequence);
        $durPerVisual = $audioDur / $n;
        $fps = 25;
        $frames = max(1, (int)ceil($durPerVisual * $fps));

        $cx = "'iw/2-(iw/zoom/2)'";
        $cy = "'ih/2-(ih/zoom/2)'";
        $inputs = '';
        $filters = '';
        $concat = '';

        foreach ($sequence as $idx => $item) {
            if ($item['type'] === 'broll') {
                // B-Roll: Video-Input, scale + crop to 1920x1080
                $inputs .= sprintf(' -t %s -i %s', $durPerVisual + 0.5, escapeshellarg($item['file']));
                $filters .= "[{$idx}:v]scale=1920:1080:force_original_aspect_ratio=decrease,pad=1920:1080:(ow-iw)/2:(oh-ih)/2:color=#0F172A,fps={$fps},setpts=PTS-STARTPTS[v{$idx}];";
            } else {
                // Slide: Ken Burns
                $inputs .= sprintf(' -loop 1 -t %s -i %s', $durPerVisual + 0.5, escapeshellarg($item['file']));
                $zoom = match ($idx % 3) {
                    0 => "z='min(zoom+0.0005,1.12)':x={$cx}:y={$cy}",
                    1 => "z='if(eq(on,1),1.12,max(1.001,zoom-0.0005))':x={$cx}:y={$cy}",
                    2 => "z='1.08':x='iw/2-(iw/zoom/2)+((iw/zoom)*0.08)*(on/{$frames}-0.5)':y={$cy}",
                };
                $filters .= "[{$idx}:v]scale=2560:1440,zoompan={$zoom}:d={$frames}:s=1920x1080:fps={$fps}[v{$idx}];";
            }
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
            error_log("MixedVisuals FFmpeg: " . implode("\n", array_slice($output, -5)));
            return ['success' => false, 'error' => 'Mixed render failed'];
        }
        $mode = count($broll) > 0 ? 'mixed_broll' : 'multi_slide';
        return ['success' => true, 'file' => $outFile, 'duration_seconds' => $this->getDuration($outFile), 'render_mode' => $mode];
    }

    /** Fallback: Nur Slides ohne B-Roll */
    private function renderMultiSlide(array $images, string $audioPath, string $title, int $chapNum, int $total): array
    {
        $outFile = self::VIDEO_DIR . '/' . uniqid('slides_') . '.mp4';
        $audioDur = $this->getDuration($audioPath);
        if ($audioDur < 3) return ['success' => false, 'error' => 'Audio zu kurz'];
        $n = count($images); $durPerSlide = $audioDur / $n; $fps = 25;
        $frames = max(1, (int)ceil($durPerSlide * $fps));
        $cx = "'iw/2-(iw/zoom/2)'"; $cy = "'ih/2-(ih/zoom/2)'";
        $inputs = ''; $filters = ''; $concat = '';
        foreach ($images as $idx => $img) {
            $inputs .= sprintf(' -loop 1 -t %s -i %s', $durPerSlide + 0.5, escapeshellarg($img));
            $zoom = match ($idx % 3) {
                0 => "z='min(zoom+0.0005,1.12)':x={$cx}:y={$cy}",
                1 => "z='if(eq(on,1),1.12,max(1.001,zoom-0.0005))':x={$cx}:y={$cy}",
                2 => "z='1.08':x='iw/2-(iw/zoom/2)+((iw/zoom)*0.08)*(on/{$frames}-0.5)':y={$cy}",
            };
            $filters .= "[{$idx}:v]scale=2560:1440,zoompan={$zoom}:d={$frames}:s=1920x1080:fps={$fps}[v{$idx}];";
            $concat .= "[v{$idx}]";
        }
        $filters .= "{$concat}concat=n={$n}:v=1:a=0[slideshow]";
        if ($title) { $safe = $this->esc($title); $filters .= ";[slideshow]drawbox=y=ih-80:w=iw:h=80:color=black@0.5:t=fill,drawtext=fontfile=".self::FONT.":text='{$safe}':fontcolor=white:fontsize=26:x=(w-text_w)/2:y=h-52[final]"; }
        else { $filters .= ";[slideshow]null[final]"; }
        $cmd = sprintf('ffmpeg -y%s -i %s -filter_complex "%s" -map "[final]" -map %d:a -c:v libx264 -preset fast -crf 22 -c:a aac -b:a 128k -shortest -pix_fmt yuv420p -movflags +faststart %s 2>&1',
            $inputs, escapeshellarg($audioPath), $filters, $n, escapeshellarg($outFile));
        exec($cmd, $output, $code);
        if ($code !== 0 || !file_exists($outFile)) return ['success' => false, 'error' => 'Multi-slide render failed'];
        return ['success' => true, 'file' => $outFile, 'duration_seconds' => $this->getDuration($outFile)];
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
