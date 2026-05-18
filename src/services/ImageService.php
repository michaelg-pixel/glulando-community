<?php
/**
 * glulando.de — ImageService v1.1
 * v1.1: + applyAiWatermark() stempelt Roboter-Kopf + "KI generiert"-Badge
 *         unten rechts auf jedes generierte Bild (EU AI Act Art. 50 Transparenz).
 *       + $lastError Property fuer bessere Frontend-Diagnose.
 * v1.0: Generiert Bilder via Fal.ai (Flux Schnell), Fallback OpenAI DALL-E 3.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ImageService
{
    private Database $db;
    public string $lastError = '';

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Generiert ein Bild passend zum Kontext und speichert es lokal.
     * @return string|null  URL zum gespeicherten Bild oder null bei Fehler
     */
    public function generate(int $wid, string $prompt, string $size = 'landscape_16_9'): ?string
    {
        $this->lastError = '';
        $keys = AiKeyResolver::resolve($wid);

        $fullPrompt = "Professional high-quality stock photo, modern and clean aesthetic, soft lighting, no text overlays. Subject: {$prompt}";

        $imageUrl = null;

        if (!empty($keys->fal_api_key)) {
            $imageUrl = $this->generateFal($keys->fal_api_key, $fullPrompt, $size);
        } else {
            $this->lastError = 'Kein Fal.ai-Key';
        }

        if (!$imageUrl && !empty($keys->openai_api_key)) {
            $this->lastError = '';
            $imageUrl = $this->generateDalle($keys->openai_api_key, $fullPrompt, $size);
        }

        if (!$imageUrl) {
            if (!$this->lastError) $this->lastError = 'Keine KI-API verfuegbar (Fal/OpenAI Key fehlt)';
            error_log("[ImageService] Kein Bild generiert: " . $this->lastError);
            return null;
        }

        return $this->downloadAndStore($imageUrl, $wid);
    }

    public function buildPromptForSection(string $sectionType, string $adminContext): string
    {
        $map = [
            'hero'      => "Confident person or team in a professional coaching/business environment, representing: {$adminContext}",
            'about'     => "Friendly professional portrait or workspace scene, warm and approachable, related to: {$adminContext}",
            'portfolio' => "Elegant showcase or workspace related to: {$adminContext}",
            'products'  => "Clean product display or service visualization for: {$adminContext}",
            'cases'     => "Successful person celebrating achievement in context of: {$adminContext}",
        ];
        return $map[$sectionType] ?? "Modern business scene related to: {$adminContext}";
    }

    /* ── Fal.ai (Flux Schnell) ─────────────────────────────── */

    private function generateFal(string $key, string $prompt, string $size): ?string
    {
        $sizeMap = [
            'landscape_16_9' => 'landscape_16_9',
            'landscape_4_3'  => 'landscape_4_3',
            'square'         => 'square',
            'square_hd'      => 'square_hd',
            'portrait_4_3'   => 'portrait_4_3',
        ];
        $falSize = $sizeMap[$size] ?? 'landscape_16_9';

        $payload = [
            'prompt'     => $prompt,
            'image_size' => $falSize,
            'num_images' => 1,
            'num_inference_steps' => 4,
            'enable_safety_checker' => true,
        ];

        try {
            $body = $this->curlPost(
                'https://fal.run/fal-ai/flux/schnell',
                $payload,
                ["Authorization: Key {$key}", 'Content-Type: application/json']
            );
            $data = json_decode($body, true);
            if (!empty($data['images'][0]['url'])) return $data['images'][0]['url'];
            $msg = $data['detail'] ?? $data['error'] ?? substr($body, 0, 200);
            $this->lastError = 'Fal.ai: ' . (is_string($msg) ? $msg : json_encode($msg));
            error_log("[ImageService] " . $this->lastError);
        } catch (\Throwable $e) {
            $this->lastError = 'Fal.ai Exception: ' . $e->getMessage();
            error_log("[ImageService] " . $this->lastError);
        }
        return null;
    }

    /* ── OpenAI DALL-E 3 (Fallback) ────────────────────────── */

    private function generateDalle(string $key, string $prompt, string $size): ?string
    {
        $dalleSize = match ($size) {
            'square', 'square_hd' => '1024x1024',
            'portrait_4_3'        => '1024x1792',
            default               => '1792x1024',
        };

        $payload = [
            'model'  => 'dall-e-3',
            'prompt' => $prompt,
            'n'      => 1,
            'size'   => $dalleSize,
            'quality' => 'standard',
        ];

        try {
            $body = $this->curlPost(
                'https://api.openai.com/v1/images/generations',
                $payload,
                ["Authorization: Bearer {$key}", 'Content-Type: application/json']
            );
            $data = json_decode($body, true);
            if (!empty($data['data'][0]['url'])) return $data['data'][0]['url'];
            $msg = $data['error']['message'] ?? substr($body, 0, 200);
            $this->lastError = 'OpenAI: ' . $msg;
            error_log("[ImageService] " . $this->lastError);
        } catch (\Throwable $e) {
            $this->lastError = 'OpenAI Exception: ' . $e->getMessage();
            error_log("[ImageService] " . $this->lastError);
        }
        return null;
    }

    /* ── Download + lokaler Speicher + Watermark ───────────── */

    private function downloadAndStore(string $url, int $wid): ?string
    {
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/ki-images";
        if (!is_dir($uploadDir)) {
            if (!@mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                $this->lastError = 'Upload-Verzeichnis nicht erstellbar';
                error_log("[ImageService] " . $this->lastError . ": {$uploadDir}");
                return null;
            }
        }

        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
            ]);
            $imageData = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            curl_close($ch);

            if ($httpCode !== 200 || empty($imageData)) {
                $this->lastError = "Download fehlgeschlagen (HTTP {$httpCode})";
                error_log("[ImageService] " . $this->lastError);
                return null;
            }

            $ext = match (true) {
                str_contains($contentType, 'png')  => 'png',
                str_contains($contentType, 'webp') => 'webp',
                default                            => 'jpg',
            };

            $filename = 'ki_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $path = "{$uploadDir}/{$filename}";
            file_put_contents($path, $imageData);

            // KI-Watermark drauf stempeln
            $this->applyAiWatermark($path, $ext);

            return "/uploads/{$wid}/ki-images/{$filename}";
        } catch (\Throwable $e) {
            $this->lastError = 'Speicher-Exception: ' . $e->getMessage();
            error_log("[ImageService] " . $this->lastError);
            return null;
        }
    }

    /**
     * Stempelt einen Roboter-Kopf + "KI generiert"-Badge unten rechts auf das Bild.
     * EU AI Act Art. 50 Transparenz-Kennzeichnung.
     */
    private function applyAiWatermark(string $path, string $ext): void
    {
        if (!function_exists('imagecreatefromjpeg')) {
            error_log("[ImageService] GD nicht verfuegbar — Watermark uebersprungen");
            return;
        }

        try {
            $src = match ($ext) {
                'png'  => @imagecreatefrompng($path),
                'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null,
                default => @imagecreatefromjpeg($path),
            };
            if (!$src) return;

            imagealphablending($src, true);
            imagesavealpha($src, true);

            $w = imagesx($src);
            $h = imagesy($src);

            // Badge-Box (skaliert leicht mit Bildbreite)
            $scale = max(1.0, $w / 800);
            $bw    = (int)(160 * $scale);
            $bh    = (int)(44 * $scale);
            $pad   = (int)(14 * $scale);
            $bx    = $w - $bw - $pad;
            $by    = $h - $bh - $pad;

            // Halb-transparenter dunkler Hintergrund mit Rundung-Andeutung
            $bg = imagecolorallocatealpha($src, 17, 24, 39, 40); // dunkelgrau, ~70% opak
            imagefilledrectangle($src, $bx, $by, $bx + $bw, $by + $bh, $bg);

            $white = imagecolorallocate($src, 255, 255, 255);
            $black = imagecolorallocate($src, 17, 24, 39);
            $accent = imagecolorallocate($src, 139, 92, 246); // lila Akzent

            // Roboter-Kopf links im Badge
            $hx = $bx + (int)(10 * $scale);
            $hy = $by + (int)(8  * $scale);
            $hs = (int)(28 * $scale); // head size

            // Antenne
            imagesetthickness($src, max(2, (int)(2 * $scale)));
            imageline($src, $hx + (int)($hs/2), $hy - (int)(6*$scale), $hx + (int)($hs/2), $hy + (int)(2*$scale), $white);
            imagefilledellipse($src, $hx + (int)($hs/2), $hy - (int)(7*$scale), (int)(6*$scale), (int)(6*$scale), $accent);

            // Kopf (rechteckig mit Pseudo-Rundung)
            imagefilledrectangle($src, $hx, $hy + (int)(2*$scale), $hx + $hs, $hy + $hs + (int)(2*$scale), $white);

            // Augen
            $eyeY = $hy + (int)(12 * $scale);
            $eyeR = (int)(4 * $scale);
            imagefilledellipse($src, $hx + (int)(8 * $scale),  $eyeY, $eyeR, $eyeR, $black);
            imagefilledellipse($src, $hx + (int)(20 * $scale), $eyeY, $eyeR, $eyeR, $black);

            // Mund (Linie)
            $mY = $hy + (int)(22 * $scale);
            imagefilledrectangle($src, $hx + (int)(6*$scale), $mY, $hx + $hs - (int)(6*$scale), $mY + (int)(3*$scale), $black);

            // Text "KI generiert"
            $tx = $hx + $hs + (int)(10 * $scale);
            $ty = $by + (int)(14 * $scale);
            $fontSize = $scale >= 1.5 ? 5 : 4;
            imagestring($src, $fontSize, $tx, $ty, 'KI generiert', $white);

            // Speichern
            switch ($ext) {
                case 'png':
                    imagepng($src, $path);
                    break;
                case 'webp':
                    if (function_exists('imagewebp')) imagewebp($src, $path, 90);
                    else imagejpeg($src, $path, 90);
                    break;
                default:
                    imagejpeg($src, $path, 90);
            }
            imagedestroy($src);
        } catch (\Throwable $e) {
            error_log("[ImageService] Watermark fehlgeschlagen: " . $e->getMessage());
        }
    }

    /* ── cURL Helper ───────────────────────────────────────── */

    private function curlPost(string $url, array $payload, array $headers): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) throw new \RuntimeException('cURL: ' . $err);
        return $body;
    }
}
