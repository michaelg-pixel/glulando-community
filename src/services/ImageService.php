<?php
/**
 * glulando.de — ImageService v1.5
 * v1.5: EU KI-VO Art. 50 — jedes generierte Bild wird am Ende von generate()
 *       via AiImageTagger maschinenlesbar als KI-generiert markiert (IPTC-
 *       Metadaten), UNABHAENGIG vom optionalen sichtbaren Watermark. Das
 *       sichtbare Eck-Badge bleibt opt-in ueber $watermark. Fail-silent.
 * v1.4: + Gemini-Fallback (gemini-2.5-flash-image) als 3. Provider analog zu
 *         BrandingAutoGenService. Funktioniert wenn Fal-Tier blockiert und
 *         OpenAI-Account keinen DALL-E-Zugriff hat.
 *       Architektur: generate() macht Watermark am Ende ueber alle Provider hinweg.
 * v1.3: + Multi-Modell-Fallback (Fal recraft-v3, OpenAI dall-e-2).
 * v1.2: Watermark optional.
 * v1.1: + applyAiWatermark() + $lastError Property.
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

    public function generate(int $wid, string $prompt, string $size = 'landscape_16_9', bool $watermark = false): ?string
    {
        $this->lastError = '';
        $errors = [];
        $keys = AiKeyResolver::resolve($wid);
        $fullPrompt = "Professional high-quality stock photo, modern and clean aesthetic, soft lighting, no text overlays. Subject: {$prompt}";

        $localPath = null;

        // 1) Fal.ai (flux/schnell -> recraft-v3)
        if (!empty($keys->fal_api_key)) {
            $url = $this->generateFal($keys->fal_api_key, $fullPrompt, $size);
            if ($url) {
                $localPath = $this->downloadAndStore($url, $wid);
                if (!$localPath && $this->lastError) $errors[] = $this->lastError;
            } elseif ($this->lastError) {
                $errors[] = $this->lastError;
            }
        }

        // 2) OpenAI (dall-e-3 -> dall-e-2)
        if (!$localPath && !empty($keys->openai_api_key)) {
            $url = $this->generateDalle($keys->openai_api_key, $fullPrompt, $size);
            if ($url) {
                $localPath = $this->downloadAndStore($url, $wid);
                if (!$localPath && $this->lastError) $errors[] = $this->lastError;
            } elseif ($this->lastError) {
                $errors[] = $this->lastError;
            }
        }

        // 3) Gemini (Base64 -> direkt speichern)
        if (!$localPath && !empty($keys->gemini_api_key)) {
            $localPath = $this->generateGeminiAndStore($keys->gemini_api_key, $fullPrompt, $wid);
            if (!$localPath && $this->lastError) $errors[] = $this->lastError;
        }

        if (!$localPath) {
            $this->lastError = $errors ? implode(' | ', $errors) : 'Keine KI-API verfuegbar';
            error_log("[ImageService] Kein Bild generiert: " . $this->lastError);
            return null;
        }

        $fullSys = $_SERVER['DOCUMENT_ROOT'] . $localPath;
        $ext = strtolower(pathinfo($fullSys, PATHINFO_EXTENSION)) ?: 'jpg';

        if ($watermark) {
            $this->applyAiWatermark($fullSys, $ext);
        }

        // EU KI-VO Art. 50: maschinenlesbare KI-Kennzeichnung IMMER (Metadaten).
        // Sichtbares Badge wurde ggf. oben schon via $watermark gesetzt -> hier
        // kein zweites Badge, nur Metadaten. Fail-silent.
        try {
            AiImageTagger::tag($fullSys, false);
        } catch (\Throwable $e) {
            error_log("[ImageService] KI-Metadaten-Tag fehl: " . $e->getMessage());
        }

        $this->lastError = '';
        return $localPath;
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

    /* ── Fal.ai ─────────────────────────────────────────────── */
    private function generateFal(string $key, string $prompt, string $size): ?string
    {
        $sizeMap = ['landscape_16_9'=>'landscape_16_9','landscape_4_3'=>'landscape_4_3',
                    'square'=>'square','square_hd'=>'square_hd','portrait_4_3'=>'portrait_4_3'];
        $falSize = $sizeMap[$size] ?? 'landscape_16_9';
        $models  = ['fal-ai/flux/schnell', 'fal-ai/recraft-v3'];

        $lastErr = '';
        foreach ($models as $model) {
            try {
                $body = $this->curlPost("https://fal.run/{$model}", [
                    'prompt' => $prompt, 'image_size' => $falSize, 'num_images' => 1,
                    'num_inference_steps' => 4, 'enable_safety_checker' => true,
                ], ["Authorization: Key {$key}", 'Content-Type: application/json']);
                $data = json_decode($body, true);
                if (!empty($data['images'][0]['url'])) return $data['images'][0]['url'];
                $msg = $data['detail'] ?? $data['error'] ?? substr($body, 0, 200);
                if (is_array($msg)) $msg = json_encode($msg);
                $lastErr = "Fal {$model}: " . $msg;
                error_log("[ImageService] " . $lastErr);
                if (stripos((string)$msg, '401') === false && stripos((string)$msg, '403') === false
                    && stripos((string)$msg, 'access') === false && stripos((string)$msg, 'tier') === false
                    && stripos((string)$msg, 'forbidden') === false && stripos((string)$msg, 'authentication') === false) break;
            } catch (\Throwable $e) {
                $lastErr = "Fal {$model} Exception: " . $e->getMessage();
                error_log("[ImageService] " . $lastErr);
            }
        }
        $this->lastError = $lastErr ?: 'Fal: alle Modelle fehlgeschlagen';
        return null;
    }

    /* ── OpenAI DALL-E ──────────────────────────────────────── */
    private function generateDalle(string $key, string $prompt, string $size): ?string
    {
        $sizeFor3 = match ($size) {
            'square','square_hd' => '1024x1024',
            'portrait_4_3'       => '1024x1792',
            default              => '1792x1024',
        };
        $lastErr = '';
        foreach (['dall-e-3', 'dall-e-2'] as $model) {
            $payload = ['model'=>$model, 'prompt'=>$prompt, 'n'=>1,
                        'size'=> $model === 'dall-e-3' ? $sizeFor3 : '1024x1024'];
            if ($model === 'dall-e-3') $payload['quality'] = 'standard';
            try {
                $body = $this->curlPost('https://api.openai.com/v1/images/generations', $payload,
                    ["Authorization: Bearer {$key}", 'Content-Type: application/json']);
                $data = json_decode($body, true);
                if (!empty($data['data'][0]['url'])) return $data['data'][0]['url'];
                $msg = $data['error']['message'] ?? substr($body, 0, 200);
                $lastErr = "OpenAI {$model}: " . $msg;
                error_log("[ImageService] " . $lastErr);
                if (stripos($msg, 'does not exist') === false && stripos($msg, 'do not have access') === false
                    && stripos($msg, 'model_not_found') === false) break;
            } catch (\Throwable $e) {
                $lastErr = "OpenAI {$model} Exception: " . $e->getMessage();
                error_log("[ImageService] " . $lastErr);
            }
        }
        $this->lastError = $lastErr ?: 'OpenAI: alle Modelle fehlgeschlagen';
        return null;
    }

    /* ── Gemini Image (Base64 -> direkt speichern) ─────────── */
    private function generateGeminiAndStore(string $key, string $prompt, int $wid): ?string
    {
        try {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image:generateContent?key=' . $key;
            $body = $this->curlPost($url, [
                'contents' => [['parts' => [['text' => 'Generate a photographic image: ' . $prompt]]]],
            ], ['Content-Type: application/json']);
            $data = json_decode($body, true) ?: [];
            $b64 = '';
            foreach (($data['candidates'][0]['content']['parts'] ?? []) as $part) {
                $b64 = $part['inline_data']['data'] ?? $part['inlineData']['data'] ?? '';
                if ($b64) break;
            }
            if (!$b64) {
                $this->lastError = 'Gemini: ' . ($data['error']['message'] ?? 'kein Bild im Response');
                error_log("[ImageService] " . $this->lastError);
                return null;
            }
            return $this->saveBase64Image($b64, $wid);
        } catch (\Throwable $e) {
            $this->lastError = 'Gemini Exception: ' . $e->getMessage();
            error_log("[ImageService] " . $this->lastError);
            return null;
        }
    }

    private function saveBase64Image(string $base64, int $wid): ?string
    {
        $dir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/ki-images";
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            $this->lastError = 'Upload-Verzeichnis nicht erstellbar'; return null;
        }
        $data = base64_decode($base64);
        if (empty($data) || strlen($data) < 500) { $this->lastError = 'Gemini: Bild zu klein'; return null; }
        $file = 'ki_' . time() . '_' . bin2hex(random_bytes(4)) . '.png';
        file_put_contents("{$dir}/{$file}", $data);
        return "/uploads/{$wid}/ki-images/{$file}";
    }

    /* ── Download (für URL-basierte Provider) ──────────────── */
    private function downloadAndStore(string $url, int $wid): ?string
    {
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/ki-images";
        if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            $this->lastError = 'Upload-Verzeichnis nicht erstellbar'; return null;
        }
        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>30,
                CURLOPT_FOLLOWLOCATION=>true, CURLOPT_MAXREDIRS=>3]);
            $imageData = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            curl_close($ch);
            if ($httpCode !== 200 || empty($imageData)) {
                $this->lastError = "Download fehlgeschlagen (HTTP {$httpCode})"; return null;
            }
            $ext = match (true) {
                str_contains($contentType, 'png')  => 'png',
                str_contains($contentType, 'webp') => 'webp',
                default                            => 'jpg',
            };
            $filename = 'ki_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            file_put_contents("{$uploadDir}/{$filename}", $imageData);
            return "/uploads/{$wid}/ki-images/{$filename}";
        } catch (\Throwable $e) {
            $this->lastError = 'Speicher-Exception: ' . $e->getMessage(); return null;
        }
    }

    /** Stempelt Roboter-Kopf + "KI generiert"-Badge unten rechts. */
    private function applyAiWatermark(string $path, string $ext): void
    {
        if (!function_exists('imagecreatefromjpeg')) return;
        try {
            $src = match ($ext) {
                'png'  => @imagecreatefrompng($path),
                'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null,
                default => @imagecreatefromjpeg($path),
            };
            if (!$src) return;
            imagealphablending($src, true); imagesavealpha($src, true);
            $w = imagesx($src); $h = imagesy($src);
            $scale = max(1.0, $w / 800);
            $bw = (int)(160*$scale); $bh = (int)(44*$scale); $pad = (int)(14*$scale);
            $bx = $w - $bw - $pad; $by = $h - $bh - $pad;
            $bg = imagecolorallocatealpha($src, 17, 24, 39, 40);
            imagefilledrectangle($src, $bx, $by, $bx+$bw, $by+$bh, $bg);
            $white = imagecolorallocate($src, 255, 255, 255);
            $black = imagecolorallocate($src, 17, 24, 39);
            $accent = imagecolorallocate($src, 139, 92, 246);
            $hx = $bx + (int)(10*$scale); $hy = $by + (int)(8*$scale); $hs = (int)(28*$scale);
            imagesetthickness($src, max(2, (int)(2*$scale)));
            imageline($src, $hx + (int)($hs/2), $hy - (int)(6*$scale), $hx + (int)($hs/2), $hy + (int)(2*$scale), $white);
            imagefilledellipse($src, $hx + (int)($hs/2), $hy - (int)(7*$scale), (int)(6*$scale), (int)(6*$scale), $accent);
            imagefilledrectangle($src, $hx, $hy + (int)(2*$scale), $hx + $hs, $hy + $hs + (int)(2*$scale), $white);
            $eyeY = $hy + (int)(12*$scale); $eyeR = (int)(4*$scale);
            imagefilledellipse($src, $hx + (int)(8*$scale),  $eyeY, $eyeR, $eyeR, $black);
            imagefilledellipse($src, $hx + (int)(20*$scale), $eyeY, $eyeR, $eyeR, $black);
            $mY = $hy + (int)(22*$scale);
            imagefilledrectangle($src, $hx + (int)(6*$scale), $mY, $hx + $hs - (int)(6*$scale), $mY + (int)(3*$scale), $black);
            $tx = $hx + $hs + (int)(10*$scale); $ty = $by + (int)(14*$scale);
            $fontSize = $scale >= 1.5 ? 5 : 4;
            imagestring($src, $fontSize, $tx, $ty, 'KI generiert', $white);
            switch ($ext) {
                case 'png':  imagepng($src, $path); break;
                case 'webp':
                    if (function_exists('imagewebp')) imagewebp($src, $path, 90);
                    else imagejpeg($src, $path, 90);
                    break;
                default: imagejpeg($src, $path, 90);
            }
            imagedestroy($src);
        } catch (\Throwable $e) {
            error_log("[ImageService] Watermark fehlgeschlagen: " . $e->getMessage());
        }
    }

    private function curlPost(string $url, array $payload, array $headers): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER=>$headers, CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>60, CURLOPT_CONNECTTIMEOUT=>10,
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) throw new \RuntimeException('cURL: ' . $err);
        return $body;
    }
}
