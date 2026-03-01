<?php
/**
 * glulando.de — fal.ai Service
 * Universeller API-Client fuer fal.ai (Bild, Video, Audio, LLM)
 * 
 * Primaerer Provider fuer:
 * - Bild-Generierung (Flux, SDXL, Recraft)
 * - Video-Generierung (Kling, Minimax, Wan)
 * - Voice/TTS (F5-TTS, Kokoro)
 * - LLM Text (AnyLLM Endpoint)
 * 
 * API Docs: https://fal.ai/docs
 * Endpunkt: https://fal.run/{model_id} (sync) oder https://queue.fal.run/{model_id} (async)
 */

namespace Glulando\Services;

class FalAiService
{
    private string $apiKey;
    private int $timeout;

    public function __construct(string $apiKey, int $timeout = 120)
    {
        $this->apiKey = $apiKey;
        $this->timeout = $timeout;
    }

    // ═══════════════════════════════════════════════════════════
    // BILD-GENERIERUNG
    // ═══════════════════════════════════════════════════════════

    /**
     * Bild generieren mit Flux (Standard-Empfehlung)
     */
    public function generateImage(string $prompt, array $options = []): array
    {
        $model = $options['model'] ?? 'fal-ai/flux/schnell'; // schnell = schnell+guenstig, dev = besser
        $payload = [
            'prompt' => $prompt,
            'image_size' => $options['size'] ?? 'landscape_16_9',
            'num_images' => $options['count'] ?? 1,
            'enable_safety_checker' => true,
        ];

        if (!empty($options['negative_prompt'])) {
            $payload['negative_prompt'] = $options['negative_prompt'];
        }
        if (!empty($options['seed'])) {
            $payload['seed'] = (int) $options['seed'];
        }

        return $this->callSync($model, $payload);
    }

    /**
     * Thumbnail generieren (optimiert fuer YouTube/Kurs-Thumbnails)
     */
    public function generateThumbnail(string $title, string $style = 'professional'): array
    {
        $prompt = "Professional thumbnail for online course or webinar: \"{$title}\". "
            . "Style: {$style}, modern, clean, eye-catching, suitable for coaching/business. "
            . "No text in image, vibrant colors, high contrast.";

        return $this->generateImage($prompt, [
            'model' => 'fal-ai/flux/schnell',
            'size' => 'landscape_16_9',
            'count' => 1,
        ]);
    }

    /**
     * Hero-Bild fuer Landing Page generieren
     */
    public function generateHeroImage(string $topic, string $style = 'modern'): array
    {
        $prompt = "Hero image for landing page about: \"{$topic}\". "
            . "Style: {$style}, professional, inspiring, suitable for sales page. "
            . "Abstract or lifestyle, no text overlay needed, high quality, 16:9.";

        return $this->generateImage($prompt, [
            'model' => 'fal-ai/flux/dev',
            'size' => 'landscape_16_9',
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // VIDEO-GENERIERUNG
    // ═══════════════════════════════════════════════════════════

    /**
     * Video generieren (Kling / Minimax / Wan)
     * Gibt request_id zurueck — Video muss async abgeholt werden
     */
    public function generateVideo(string $prompt, array $options = []): array
    {
        $model = $options['model'] ?? 'fal-ai/kling-video/v2/master/text-to-video';
        $payload = [
            'prompt' => $prompt,
            'duration' => $options['duration'] ?? '5', // 5 oder 10 Sekunden
            'aspect_ratio' => $options['aspect_ratio'] ?? '16:9',
        ];

        if (!empty($options['image_url'])) {
            $model = $options['model'] ?? 'fal-ai/kling-video/v2/master/image-to-video';
            $payload['image_url'] = $options['image_url'];
        }

        // Videos immer async (dauern 1-5 Minuten)
        return $this->callAsync($model, $payload);
    }

    /**
     * Async-Job Status pruefen
     */
    public function checkStatus(string $model, string $requestId): array
    {
        return $this->request('GET', "https://queue.fal.run/{$model}/requests/{$requestId}/status");
    }

    /**
     * Async-Job Ergebnis abholen
     */
    public function getResult(string $model, string $requestId): array
    {
        return $this->request('GET', "https://queue.fal.run/{$model}/requests/{$requestId}");
    }

    // ═══════════════════════════════════════════════════════════
    // VOICE / TTS
    // ═══════════════════════════════════════════════════════════

    /**
     * Text-to-Speech (F5-TTS oder Kokoro)
     */
    public function textToSpeech(string $text, array $options = []): array
    {
        $model = $options['model'] ?? 'fal-ai/kokoro/v1';
        $payload = [
            'text' => $text,
            'voice' => $options['voice'] ?? 'af_heart', // kokoro default voice
        ];

        if (!empty($options['reference_audio_url'])) {
            $model = 'fal-ai/f5-tts';
            $payload = [
                'gen_text' => $text,
                'ref_audio_url' => $options['reference_audio_url'],
                'ref_text' => $options['reference_text'] ?? '',
            ];
        }

        return $this->callSync($model, $payload);
    }

    // ═══════════════════════════════════════════════════════════
    // LLM / TEXT (fal.ai hosted models)
    // ═══════════════════════════════════════════════════════════

    /**
     * Text-Generierung via fal.ai LLM Endpoint
     * Unterstuetzt verschiedene gehostete Modelle
     */
    public function generateText(string $systemPrompt, string $userPrompt, array $options = []): array
    {
        $model = $options['model'] ?? 'fal-ai/any-llm';
        $payload = [
            'model' => $options['llm_model'] ?? 'google/gemini-flash-2.0',
            'prompt' => $userPrompt,
            'system_prompt' => $systemPrompt,
        ];

        $result = $this->callSync($model, $payload);

        if ($result['success'] && isset($result['data']['output'])) {
            $result['content'] = $result['data']['output'];
        }

        return $result;
    }

    // ═══════════════════════════════════════════════════════════
    // HTTP CORE
    // ═══════════════════════════════════════════════════════════

    /**
     * Synchroner API-Call (wartet auf Ergebnis)
     */
    private function callSync(string $model, array $payload): array
    {
        return $this->request('POST', "https://fal.run/{$model}", $payload);
    }

    /**
     * Asynchroner API-Call (gibt request_id zurueck)
     */
    private function callAsync(string $model, array $payload): array
    {
        return $this->request('POST', "https://queue.fal.run/{$model}", $payload);
    }

    private function request(string $method, string $url, ?array $payload = null): array
    {
        $ch = curl_init($url);

        $headers = [
            'Authorization: Key ' . $this->apiKey,
            'Content-Type: application/json',
        ];

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
        ];

        if ($method === 'POST' && $payload) {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
        }

        curl_setopt_array($ch, $opts);

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return ['success' => false, 'error' => "cURL: {$error}"];
        }

        $data = json_decode($body, true);

        if ($httpCode >= 400) {
            $errMsg = $data['detail'] ?? $data['error'] ?? $data['message'] ?? "HTTP {$httpCode}";
            return ['success' => false, 'error' => "fal.ai ({$httpCode}): {$errMsg}"];
        }

        return ['success' => true, 'data' => $data];
    }

    // ═══════════════════════════════════════════════════════════
    // HELPER
    // ═══════════════════════════════════════════════════════════

    /**
     * Verfuegbare Bild-Modelle
     */
    public static function imageModels(): array
    {
        return [
            'fal-ai/flux/schnell' => 'Flux Schnell (schnell, guenstig)',
            'fal-ai/flux/dev' => 'Flux Dev (bessere Qualitaet)',
            'fal-ai/flux-pro/v1.1' => 'Flux Pro 1.1 (beste Qualitaet)',
            'fal-ai/recraft-v3' => 'Recraft v3 (Design-fokussiert)',
            'fal-ai/stable-diffusion-v3-medium' => 'Stable Diffusion 3 Medium',
        ];
    }

    /**
     * Verfuegbare Video-Modelle
     */
    public static function videoModels(): array
    {
        return [
            'fal-ai/kling-video/v2/master/text-to-video' => 'Kling v2 Text→Video',
            'fal-ai/kling-video/v2/master/image-to-video' => 'Kling v2 Bild→Video',
            'fal-ai/minimax-video/video-01-live' => 'Minimax Video-01',
            'fal-ai/wan/v2.1/1080p' => 'Wan 2.1 1080p',
        ];
    }

    /**
     * Bild-Groessen
     */
    public static function imageSizes(): array
    {
        return [
            'square' => '1024×1024',
            'square_hd' => '1536×1536',
            'landscape_4_3' => '1024×768',
            'landscape_16_9' => '1024×576',
            'portrait_4_3' => '768×1024',
            'portrait_16_9' => '576×1024',
        ];
    }
}
