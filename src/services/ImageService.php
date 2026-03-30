<?php
/**
 * glulando.de — ImageService v1.0
 * Generiert Bilder via Fal.ai (Flux Schnell) und speichert lokal
 * Fallback: OpenAI DALL-E 3 wenn kein Fal-Key vorhanden
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ImageService
{
    private Database $db;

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
        $keys = AiKeyResolver::resolve($wid);

        // Prompt immer auf Englisch + Foto-Stil
        $fullPrompt = "Professional high-quality stock photo, modern and clean aesthetic, soft lighting, no text overlays. Subject: {$prompt}";

        $imageUrl = null;

        // 1) Fal.ai (Flux Schnell) — bevorzugt
        if (!empty($keys->fal_api_key)) {
            $imageUrl = $this->generateFal($keys->fal_api_key, $fullPrompt, $size);
        }

        // 2) Fallback: OpenAI DALL-E 3
        if (!$imageUrl && !empty($keys->openai_api_key)) {
            $imageUrl = $this->generateDalle($keys->openai_api_key, $fullPrompt, $size);
        }

        if (!$imageUrl) {
            error_log("[ImageService] Kein Bild generiert — keine API-Keys oder Fehler");
            return null;
        }

        // Bild herunterladen und lokal speichern
        return $this->downloadAndStore($imageUrl, $wid);
    }

    /**
     * Generiert einen Bild-Prompt basierend auf Section-Typ und Admin-Kontext
     */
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
        // Fal.ai Flux size mapping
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

            if (!empty($data['images'][0]['url'])) {
                return $data['images'][0]['url'];
            }

            error_log("[ImageService] Fal.ai Fehler: " . substr($body, 0, 300));
        } catch (\Throwable $e) {
            error_log("[ImageService] Fal.ai Exception: " . $e->getMessage());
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

            if (!empty($data['data'][0]['url'])) {
                return $data['data'][0]['url'];
            }

            error_log("[ImageService] DALL-E Fehler: " . substr($body, 0, 300));
        } catch (\Throwable $e) {
            error_log("[ImageService] DALL-E Exception: " . $e->getMessage());
        }

        return null;
    }

    /* ── Download + lokaler Speicher ───────────────────────── */

    private function downloadAndStore(string $url, int $wid): ?string
    {
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/ki-images";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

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
                error_log("[ImageService] Download fehlgeschlagen: HTTP {$httpCode}");
                return null;
            }

            // Extension aus Content-Type
            $ext = match (true) {
                str_contains($contentType, 'png')  => 'png',
                str_contains($contentType, 'webp') => 'webp',
                default                            => 'jpg',
            };

            $filename = 'ki_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $path = "{$uploadDir}/{$filename}";
            file_put_contents($path, $imageData);

            return "/uploads/{$wid}/ki-images/{$filename}";
        } catch (\Throwable $e) {
            error_log("[ImageService] Download Exception: " . $e->getMessage());
            return null;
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
