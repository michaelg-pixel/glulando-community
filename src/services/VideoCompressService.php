<?php
/**
 * glulando.de — VideoCompressService v1.0
 * Komprimiert Videos via ffmpeg (720p, CRF 28)
 * Wird asynchron per exec() im Hintergrund gestartet
 */

namespace Glulando\Services;

class VideoCompressService
{
    public static function compressAsync(string $filePath): bool
    {
        if (!file_exists($filePath) || !self::ffmpegAvailable()) return false;
        $lockFile = $filePath . '.compressing';
        if (file_exists($lockFile)) return false;
        $scriptPath = __DIR__ . '/../cron/compress-video.php';
        $escaped = escapeshellarg($filePath);
        exec("php {$scriptPath} {$escaped} > /dev/null 2>&1 &");
        return true;
    }

    public static function compress(string $inputPath): bool
    {
        if (!file_exists($inputPath) || !self::ffmpegAvailable()) return false;
        $lockFile = $inputPath . '.compressing';
        if (file_exists($lockFile)) return false;
        file_put_contents($lockFile, date('c'));
        $tempOut = dirname($inputPath) . '/c_' . basename($inputPath);
        $size = filesize($inputPath);
        if ($size < 5 * 1024 * 1024) { @unlink($lockFile); return true; }
        $in = escapeshellarg($inputPath);
        $out = escapeshellarg($tempOut);
        $cmd = "ffmpeg -i {$in} -vf \"scale='min(1280,iw)':'-2'\" -c:v libx264 -crf 28 -preset fast -c:a aac -b:a 128k -movflags +faststart -y {$out} 2>&1";
        exec($cmd, $o, $rc);
        if ($rc === 0 && file_exists($tempOut) && filesize($tempOut) > 0) {
            if (filesize($tempOut) < $size) { @unlink($inputPath); rename($tempOut, $inputPath); }
            else @unlink($tempOut);
        } else { @unlink($tempOut); }
        @unlink($lockFile);
        return true;
    }

    public static function ffmpegAvailable(): bool
    {
        exec('which ffmpeg 2>/dev/null', $o);
        return !empty($o);
    }
}
