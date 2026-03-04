<?php
/**
 * glulando.de — Video Render Service v1.0
 * FFmpeg: Hintergrundbild + Voice-Audio → MP4 Video
 * 
 * Rendert Kurs-Videos: statisches Bild (1920x1080) + Audiotrack
 * Optional: Titel-Overlay, Kapitel-Nummer, Fortschrittsbalken
 */

namespace Glulando\Services;

class VideoRenderService
{
    private const VIDEO_DIR = '/home/glulando/htdocs/glulando.de/storage/videos';
    private const FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';

    public function __construct()
    {
        if (!is_dir(self::VIDEO_DIR)) @mkdir(self::VIDEO_DIR, 0755, true);
    }

    /**
     * Video aus Bild + Audio rendern
     * 
     * @param string $imagePath  Hintergrundbild (wird auf 1920x1080 skaliert)
     * @param string $audioPath  Voice-Over MP3
     * @param array  $options    title, chapter_number, total_chapters
     * @return array             success, file, duration_seconds
     */
    public function render(string $imagePath, string $audioPath, array $options = []): array
    {
        if (!file_exists($imagePath)) return ['success' => false, 'error' => 'Bild nicht gefunden: ' . $imagePath];
        if (!file_exists($audioPath)) return ['success' => false, 'error' => 'Audio nicht gefunden: ' . $audioPath];

        $outFile = self::VIDEO_DIR . '/' . uniqid('course_') . '.mp4';
        $title = $options['title'] ?? '';
        $chapterNum = $options['chapter_number'] ?? 0;
        $totalChapters = $options['total_chapters'] ?? 0;

        // Filter-Chain bauen
        $filters = [];

        // Bild auf 1920x1080 skalieren + padding
        $filters[] = "scale=1920:1080:force_original_aspect_ratio=decrease,pad=1920:1080:(ow-iw)/2:(oh-ih)/2:color=#0F172A";

        // Semi-transparentes Overlay unten fuer Titel
        if ($title) {
            $filters[] = "drawbox=y=ih-120:w=iw:h=120:color=black@0.6:t=fill";
            $safeTitle = $this->escapeFFmpeg($title);
            $filters[] = "drawtext=fontfile=" . self::FONT
                . ":text='{$safeTitle}'"
                . ":fontcolor=white:fontsize=36"
                . ":x=(w-text_w)/2:y=h-90";
        }

        // Kapitel-Nummer oben links
        if ($chapterNum > 0) {
            $chapText = $this->escapeFFmpeg("Kapitel {$chapterNum}" . ($totalChapters ? " von {$totalChapters}" : ''));
            $filters[] = "drawtext=fontfile=" . self::FONT
                . ":text='{$chapText}'"
                . ":fontcolor=white@0.8:fontsize=24"
                . ":x=40:y=30"
                . ":box=1:boxcolor=black@0.4:boxborderw=8";
        }

        $filterStr = implode(',', $filters);

        // FFmpeg-Kommando: Loop-Bild + Audio → Video
        $cmd = sprintf(
            'ffmpeg -y -loop 1 -i %s -i %s '
            . '-vf "%s" '
            . '-c:v libx264 -preset fast -crf 23 -tune stillimage '
            . '-c:a aac -b:a 128k '
            . '-shortest -pix_fmt yuv420p '
            . '-movflags +faststart '
            . '%s 2>&1',
            escapeshellarg($imagePath),
            escapeshellarg($audioPath),
            $filterStr,
            escapeshellarg($outFile)
        );

        $output = [];
        $exitCode = 0;
        exec($cmd, $output, $exitCode);

        if ($exitCode !== 0 || !file_exists($outFile)) {
            $errMsg = implode("\n", array_slice($output, -5));
            return ['success' => false, 'error' => "FFmpeg Fehler (Code {$exitCode}): {$errMsg}"];
        }

        $duration = $this->getVideoDuration($outFile);
        $size = filesize($outFile);

        return [
            'success' => true,
            'file' => $outFile,
            'duration_seconds' => $duration,
            'file_size' => $size,
        ];
    }

    /**
     * Einfaches Slide-Bild generieren (falls kein fal.ai Bild)
     * Erzeugt ein 1920x1080 PNG mit Farbverlauf + Text
     */
    public function generateSlideImage(string $title, string $subtitle = '', array $options = []): string
    {
        $outFile = self::VIDEO_DIR . '/' . uniqid('slide_') . '.png';
        $bgColor1 = $options['bg_color_1'] ?? '#0F172A';
        $bgColor2 = $options['bg_color_2'] ?? '#1E40AF';
        $safeTitle = $this->escapeFFmpeg($title);
        $safeSub = $this->escapeFFmpeg($subtitle);

        // Farbverlauf mit ImageMagick (convert) oder FFmpeg
        $filters = "color=c={$bgColor1}:s=1920x1080:d=1,format=rgb24";

        // Titel zentriert
        $filters .= ",drawtext=fontfile=" . self::FONT
            . ":text='{$safeTitle}'"
            . ":fontcolor=white:fontsize=52"
            . ":x=(w-text_w)/2:y=(h-text_h)/2-30";

        // Subtitle
        if ($subtitle) {
            $filters .= ",drawtext=fontfile=" . self::FONT
                . ":text='{$safeSub}'"
                . ":fontcolor=white@0.7:fontsize=28"
                . ":x=(w-text_w)/2:y=(h/2)+40";
        }

        $cmd = sprintf(
            'ffmpeg -y -f lavfi -i "%s" -frames:v 1 %s 2>&1',
            $filters,
            escapeshellarg($outFile)
        );

        exec($cmd, $output, $exitCode);

        return file_exists($outFile) ? $outFile : '';
    }

    /**
     * Temporaere Dateien aufraeumen (aelter als 24h)
     */
    public static function cleanup(): int
    {
        $count = 0;
        $cutoff = time() - 86400;
        foreach (glob(self::VIDEO_DIR . '/{course_,slide_}*', GLOB_BRACE) as $f) {
            if (filemtime($f) < $cutoff) { @unlink($f); $count++; }
        }
        return $count;
    }

    // ═══════════════════════════════════════════════════════════

    private function escapeFFmpeg(string $text): string
    {
        return str_replace(["'", ":", "\\", "%"], ["'\\\\''", "\\\\:", "\\\\\\\\", "%%"], $text);
    }

    private function getVideoDuration(string $file): int
    {
        $out = shell_exec("ffprobe -v error -show_entries format=duration -of csv=p=0 " . escapeshellarg($file) . " 2>/dev/null");
        return (int)round((float)trim($out ?: '0'));
    }
}
