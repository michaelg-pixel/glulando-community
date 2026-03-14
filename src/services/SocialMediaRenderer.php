<?php
/**
 * glulando.de — Social Media Renderer v1.0
 * Erstellt Bilder + Videos in plattform-spezifischen Abmessungen mit Text-Overlay
 * Nutzt: fal.ai (Base-Image) + GD (Text-Overlay) + FFmpeg (Video)
 */

namespace Glulando\Services;

class SocialMediaRenderer
{
    private const MEDIA_DIR = '/home/glulando/htdocs/glulando.de/storage/social-media';
    private const FONT_BOLD = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    private const FONT_REG = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    private const CDN_BASE = '/storage/social-media';

    // Plattform-Formate: [width, height, fal_size, aspect_ratio_video]
    private const FORMATS = [
        'instagram_post'    => [1080, 1080, 'square',         '1:1'],
        'instagram_story'   => [1080, 1920, 'portrait_16_9',  '9:16'],
        'instagram_reel'    => [1080, 1920, 'portrait_16_9',  '9:16'],
        'facebook_post'     => [1200, 630,  'landscape_16_9', '16:9'],
        'tiktok'            => [1080, 1920, 'portrait_16_9',  '9:16'],
        'youtube_thumbnail' => [1280, 720,  'landscape_16_9', '16:9'],
        'youtube_short'     => [1080, 1920, 'portrait_16_9',  '9:16'],
        'linkedin_post'     => [1200, 627,  'landscape_16_9', '16:9'],
        'twitter_post'      => [1200, 675,  'landscape_16_9', '16:9'],
        'pinterest_pin'     => [1000, 1500, 'portrait_4_3',   '2:3'],
    ];

    private FalAiService $fal;

    public function __construct(FalAiService $fal)
    {
        $this->fal = $fal;
        if (!is_dir(self::MEDIA_DIR)) @mkdir(self::MEDIA_DIR, 0755, true);
    }

    /**
     * Social Media Bild erstellen mit Text-Overlay
     */
    public function createImage(string $format, string $prompt, string $headline = '', string $subline = '', array $options = []): array
    {
        $spec = self::FORMATS[$format] ?? self::FORMATS['instagram_post'];
        [$w, $h, $falSize] = $spec;

        // 1) Base-Image via fal.ai
        $imgResult = $this->fal->generateImage($prompt, ['size' => $falSize, 'count' => 1]);
        if (!$imgResult['success']) return ['success' => false, 'error' => 'Bild-Generierung fehlgeschlagen: ' . ($imgResult['error'] ?? '')];

        $imgUrl = $imgResult['data']['images'][0]['url'] ?? null;
        if (!$imgUrl) return ['success' => false, 'error' => 'Kein Bild erhalten'];

        // 2) Download
        $tmpFile = self::MEDIA_DIR . '/' . uniqid('base_') . '.png';
        $imgData = @file_get_contents($imgUrl);
        if (!$imgData) return ['success' => false, 'error' => 'Bild-Download fehlgeschlagen'];
        file_put_contents($tmpFile, $imgData);

        // 3) Resize + Text-Overlay mit GD
        $outFile = self::MEDIA_DIR . '/' . uniqid('social_') . '.png';
        $result = $this->overlayText($tmpFile, $outFile, $w, $h, $headline, $subline, $options);
        @unlink($tmpFile);

        if (!$result) return ['success' => false, 'error' => 'Text-Overlay fehlgeschlagen'];

        $publicUrl = self::CDN_BASE . '/' . basename($outFile);
        return ['success' => true, 'url' => $publicUrl, 'width' => $w, 'height' => $h, 'format' => $format];
    }

    /**
     * Social Media Video/Reel erstellen mit Text-Overlay
     */
    public function createVideo(string $format, string $prompt, string $headline = '', string $subline = '', array $options = []): array
    {
        $spec = self::FORMATS[$format] ?? self::FORMATS['instagram_reel'];
        [$w, $h, $falSize, $aspectRatio] = $spec;
        $duration = $options['duration'] ?? 5;

        // 1) Base-Image generieren
        $imgResult = $this->createImage($format, $prompt, $headline, $subline, $options);
        if (!$imgResult['success']) return $imgResult;

        $imgPath = self::MEDIA_DIR . '/' . basename($imgResult['url']);

        // 2) FFmpeg: Bild → Video mit Text
        $outFile = self::MEDIA_DIR . '/' . uniqid('video_') . '.mp4';

        $cmd = sprintf(
            'ffmpeg -y -loop 1 -i %s -t %d '
            . '-vf "scale=%d:%d:force_original_aspect_ratio=decrease,pad=%d:%d:(ow-iw)/2:(oh-ih)/2:color=black,format=yuv420p" '
            . '-c:v libx264 -preset fast -crf 23 -tune stillimage '
            . '-movflags +faststart -an '
            . '%s 2>&1',
            escapeshellarg($imgPath),
            $duration,
            $w, $h, $w, $h,
            escapeshellarg($outFile)
        );

        exec($cmd, $output, $exitCode);

        if ($exitCode !== 0 || !file_exists($outFile)) {
            return ['success' => false, 'error' => 'Video-Rendering fehlgeschlagen'];
        }

        $publicUrl = self::CDN_BASE . '/' . basename($outFile);
        return [
            'success' => true,
            'url' => $publicUrl,
            'thumbnail_url' => $imgResult['url'],
            'width' => $w, 'height' => $h,
            'duration' => $duration,
            'format' => $format,
        ];
    }

    /**
     * Bild resizen + Text-Overlay mit PHP GD
     */
    private function overlayText(string $srcPath, string $outPath, int $w, int $h, string $headline, string $subline, array $options = []): bool
    {
        $src = @imagecreatefromstring(file_get_contents($srcPath));
        if (!$src) return false;

        // Resize auf Zielgröße (crop to fill)
        $canvas = imagecreatetruecolor($w, $h);
        $srcW = imagesx($src);
        $srcH = imagesy($src);
        $scale = max($w / $srcW, $h / $srcH);
        $newW = (int)($srcW * $scale);
        $newH = (int)($srcH * $scale);
        $offX = (int)(($w - $newW) / 2);
        $offY = (int)(($h - $newH) / 2);
        imagecopyresampled($canvas, $src, $offX, $offY, 0, 0, $newW, $newH, $srcW, $srcH);
        imagedestroy($src);

        if (!$headline && !$subline) {
            imagepng($canvas, $outPath, 8);
            imagedestroy($canvas);
            return true;
        }

        // Semi-transparentes Overlay
        $overlayH = ($subline) ? (int)($h * 0.35) : (int)($h * 0.25);
        $position = $options['text_position'] ?? 'bottom'; // bottom, center, top
        $overlayY = match ($position) {
            'top' => 0,
            'center' => (int)(($h - $overlayH) / 2),
            default => $h - $overlayH,
        };

        $overlay = imagecreatetruecolor($w, $overlayH);
        $black = imagecolorallocatealpha($overlay, 0, 0, 0, 50);
        imagefill($overlay, 0, 0, $black);
        imagecopy($canvas, $overlay, 0, $overlayY, 0, 0, $w, $overlayH);
        imagedestroy($overlay);

        $white = imagecolorallocate($canvas, 255, 255, 255);
        $gray = imagecolorallocate($canvas, 200, 200, 200);

        // Headline
        if ($headline) {
            $fontSize = $this->calcFontSize($headline, $w, 0.85, self::FONT_BOLD);
            $bbox = imagettfbbox($fontSize, 0, self::FONT_BOLD, $headline);
            $textW = $bbox[2] - $bbox[0];
            $textX = (int)(($w - $textW) / 2);
            $textY = $overlayY + (int)($overlayH * ($subline ? 0.4 : 0.55));
            imagettftext($canvas, $fontSize, 0, $textX, $textY, $white, self::FONT_BOLD, $headline);
        }

        // Subline
        if ($subline) {
            $fontSize = $this->calcFontSize($subline, $w, 0.8, self::FONT_REG, 18, 28);
            $bbox = imagettfbbox($fontSize, 0, self::FONT_REG, $subline);
            $textW = $bbox[2] - $bbox[0];
            $textX = (int)(($w - $textW) / 2);
            $textY = $overlayY + (int)($overlayH * 0.72);
            imagettftext($canvas, $fontSize, 0, $textX, $textY, $gray, self::FONT_REG, $subline);
        }

        imagepng($canvas, $outPath, 8);
        imagedestroy($canvas);
        return true;
    }

    /**
     * Schriftgröße berechnen, damit Text in Breite passt
     */
    private function calcFontSize(string $text, int $maxWidth, float $fillRatio, string $font, int $min = 22, int $max = 64): int
    {
        $targetW = (int)($maxWidth * $fillRatio);
        for ($size = $max; $size >= $min; $size -= 2) {
            $bbox = imagettfbbox($size, 0, $font, $text);
            if (($bbox[2] - $bbox[0]) <= $targetW) return $size;
        }
        return $min;
    }

    /**
     * Verfügbare Formate
     */
    public static function formats(): array
    {
        return [
            'instagram_post'    => 'Instagram Post (1080×1080)',
            'instagram_story'   => 'Instagram Story (1080×1920)',
            'instagram_reel'    => 'Instagram Reel (1080×1920)',
            'facebook_post'     => 'Facebook Post (1200×630)',
            'tiktok'            => 'TikTok (1080×1920)',
            'youtube_thumbnail' => 'YouTube Thumbnail (1280×720)',
            'youtube_short'     => 'YouTube Short (1080×1920)',
            'linkedin_post'     => 'LinkedIn Post (1200×627)',
            'twitter_post'      => 'Twitter/X Post (1200×675)',
            'pinterest_pin'     => 'Pinterest Pin (1000×1500)',
        ];
    }

    /**
     * Cleanup: Dateien älter als 7 Tage löschen
     */
    public static function cleanup(): int
    {
        $count = 0;
        $cutoff = time() - 604800;
        foreach (glob(self::MEDIA_DIR . '/{social_,video_,base_}*', GLOB_BRACE) as $f) {
            if (filemtime($f) < $cutoff) { @unlink($f); $count++; }
        }
        return $count;
    }
}
