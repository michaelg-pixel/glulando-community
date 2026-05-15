<?php
/**
 * glulando.de — BrandingAutoGenService v1.6
 * v1.6 15.05.2026: FIX OpenAI dall-e-3 ablehnt 'response_format' seit Mai 2026.
 *      Parameter komplett entfernt (url ist Default).
 *      FIX fal.ai 401 fuer flux: zweiter Versuch mit fal-ai/recraft-v3
 *      (niedrigerer Access-Tier), bevor zum naechsten Provider gewechselt wird.
 * v1.5: + Fallback-Modell-Chain bei fal.ai 4xx.
 * v1.4 14.05.2026: OpenAI Multi-Modell-Fallback: dall-e-3 -> dall-e-2.
 *      Falls Account keinen DALL-E-3-Zugriff hat (Org-Verification),
 *      wird automatisch auf dall-e-2 (1024x1024) zurueckgegriffen.
 * v1.3 05.05.2026: + Favicon wird beim KI-Generieren automatisch mit auf logo_url gesetzt,
 *      sofern bisher leer. Wenn der Admin bereits ein eigenes Favicon hochgeladen hat,
 *      wird es NICHT ueberschrieben (favicon_url bleibt erhalten).
 *      Quadratisches Logo eignet sich direkt als Favicon (Browser skaliert auf 16/32px).
 * v1.2: Multi-Provider Logo-Chain (fal -> OpenAI -> Gemini -> Default).
 * v1.1: + Lokaler Download, size:square, logo_error im Response.
 * v1.0: Initial.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class BrandingAutoGenService
{
    private Database $db;
    private int $webappId;

    public function __construct(int $webappId)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
    }

    public function generate(string $niche, string $communityName = ''): array
    {
        $niche = trim($niche);
        if ($niche === '') $niche = 'Online-Business';

        $text = $this->generateTextAssets($niche, $communityName);
        $logo = $this->generateLogo($niche, $text['primary_color']);

        $faviconUrl = $this->saveToWebapp(
            $text['primary_color'],
            $text['secondary_color'],
            $text['accent_color'],
            $text['slogan'],
            $logo['url']
        );

        return [
            'success'         => true,
            'logo_url'        => $logo['url'],
            'favicon_url'     => $faviconUrl,
            'logo_error'      => $logo['error'],
            'logo_provider'   => $logo['provider'],
            'primary_color'   => $text['primary_color'],
            'secondary_color' => $text['secondary_color'],
            'accent_color'    => $text['accent_color'],
            'slogan'          => $text['slogan'],
        ];
    }

    private function generateTextAssets(string $niche, string $communityName): array
    {
        $systemPrompt = 'Du bist Branding-Experte fuer Online-Communities im DACH-Raum. '
            . 'Antworte AUSSCHLIESSLICH mit valid JSON. Kein Markdown, keine Erklaerung.';
        $namePart = $communityName !== '' ? "Community-Name: {$communityName}\n" : '';
        $userPrompt = "Erstelle Branding fuer Online-Community in der Nische: {$niche}.\n"
            . $namePart
            . "Liefere ausschliesslich JSON in diesem Format:\n"
            . "{\n"
            . "  \"slogan\": \"max 8 Woerter, deutsch, motivierend, ohne Umlaute\",\n"
            . "  \"primary_color\": \"#RRGGBB\",\n"
            . "  \"secondary_color\": \"#RRGGBB\",\n"
            . "  \"accent_color\": \"#RRGGBB\"\n"
            . "}\n"
            . 'Farben: harmonisch, modern, zur Nische passend.';

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($this->webappId, 'coaching');
            $result = $ai->chat($systemPrompt, [['role' => 'user', 'content' => $userPrompt]], $model, $this->webappId, 0.7, 500);
            $content = $result['content'] ?? '';
            if (preg_match('/\{[\s\S]*\}/', $content, $m)) {
                $json = json_decode($m[0], true);
                if (is_array($json) && $this->validateAssets($json)) return $json;
            }
            error_log("[BrandingAutoGen] Invalid AI-JSON: " . substr($content, 0, 200));
        } catch (\Throwable $e) {
            error_log("[BrandingAutoGen] Text-AI: " . $e->getMessage());
        }
        return $this->getFallbackBranding($niche);
    }

    private function validateAssets(array $json): bool
    {
        foreach (['primary_color', 'secondary_color', 'accent_color'] as $k) {
            if (empty($json[$k]) || !preg_match('/^#[0-9A-Fa-f]{6}$/', $json[$k])) return false;
        }
        $slogan = trim($json['slogan'] ?? '');
        return $slogan !== '' && mb_strlen($slogan) <= 200;
    }

    private function getFallbackBranding(string $niche): array
    {
        return [
            'slogan'          => 'Deine Community fuer ' . $niche,
            'primary_color'   => '#6366F1',
            'secondary_color' => '#8B5CF6',
            'accent_color'    => '#EC4899',
        ];
    }

    /** Multi-Provider Chain: fal -> OpenAI -> Gemini -> Default */
    private function generateLogo(string $niche, string $primaryColor): array
    {
        $prompt = "Modern minimalist logo icon for online community in niche: {$niche}. "
            . "Use {$primaryColor} as dominant color. Clean geometric symbol only, "
            . "NO text, NO letters, NO words. Centered, high contrast, "
            . "suitable for circular avatar. White or transparent background.";

        $errors = [];
        foreach ([
            ['fal',    fn() => $this->tryFalLogo($prompt)],
            ['openai', fn() => $this->tryOpenAiLogo($prompt)],
            ['gemini', fn() => $this->tryGeminiLogo($prompt)],
        ] as [$name, $fn]) {
            $r = $fn();
            if (!empty($r['url'])) {
                return ['url' => $r['url'], 'error' => null, 'provider' => $name];
            }
            if (!empty($r['error'])) {
                $errors[] = "{$name}: {$r['error']}";
                error_log("[BrandingAutoGen] Logo {$name} failed: {$r['error']}");
            }
        }
        return [
            'url'      => '/assets/img/default-logo.png',
            'error'    => implode(' | ', $errors) ?: 'alle Provider fehlgeschlagen',
            'provider' => 'default',
        ];
    }

    /**
     * v1.6: Multi-Model-Fallback bei fal.ai.
     * Wenn flux/schnell 401/403 wirft (Tier-Problem), versuche recraft-v3.
     */
    private function tryFalLogo(string $prompt): array
    {
        $key = IntegrationKeyHelper::getKeySafe('fal', $this->webappId);
        if (empty($key)) return ['url' => null, 'error' => 'kein Key'];

        $models = [
            'fal-ai/flux/schnell',
            'fal-ai/recraft-v3',    // Fallback: oft niedrigerer Tier-Zugriff noetig
        ];

        $lastError = '';
        foreach ($models as $model) {
            try {
                $fal = new FalAiService($key, 30);
                $res = $fal->generateImage($prompt, [
                    'model' => $model,
                    'size'  => 'square',
                    'count' => 1,
                ]);
                if (!empty($res['success'])) {
                    $remote = $res['data']['images'][0]['url'] ?? '';
                    if ($remote) {
                        $local = $this->downloadImage($remote);
                        if ($local) return ['url' => $local, 'error' => null];
                        $lastError = "{$model}: Download fehlgeschlagen";
                        continue;
                    }
                    $lastError = "{$model}: kein Bild im Response";
                    continue;
                }
                $err = (string)($res['error'] ?? 'unknown');
                $lastError = "{$model}: {$err}";
                // Bei 401/403 -> naechstes Modell. Bei anderen Fehlern: abbrechen.
                if (stripos($err, '401') === false && stripos($err, '403') === false
                    && stripos($err, 'cannot access') === false) {
                    break;
                }
            } catch (\Throwable $e) {
                $lastError = "{$model}: " . $e->getMessage();
                continue;
            }
        }
        return ['url' => null, 'error' => $lastError ?: 'fal.ai alle Modelle fehlgeschlagen'];
    }

    /**
     * v1.6: response_format entfernt (OpenAI lehnt es seit Mai 2026 ab, 'url' ist Default).
     * v1.4: dall-e-3 -> dall-e-2 Fallback bei Org-Verification-Issues.
     */
    private function tryOpenAiLogo(string $prompt): array
    {
        $key = IntegrationKeyHelper::getKeySafe('openai', $this->webappId);
        if (empty($key)) return ['url' => null, 'error' => 'kein Key'];

        $lastError = '';
        foreach (['dall-e-3', 'dall-e-2'] as $model) {
            try {
                $payload = [
                    'model'  => $model,
                    'prompt' => $prompt,
                    'n'      => 1,
                    'size'   => '1024x1024',
                    // response_format wurde von OpenAI entfernt - 'url' ist jetzt Default
                ];
                if ($model === 'dall-e-3') $payload['quality'] = 'standard';

                $body = $this->curlPost('https://api.openai.com/v1/images/generations', $payload, [
                    'Authorization: Bearer ' . $key,
                    'Content-Type: application/json',
                ], 90);
                $data = json_decode($body, true) ?: [];

                // OpenAI liefert je nach Modell entweder 'url' oder 'b64_json' im Response
                $remote = $data['data'][0]['url'] ?? '';
                $b64    = $data['data'][0]['b64_json'] ?? '';

                if (empty($remote) && empty($b64)) {
                    $errMsg = $data['error']['message'] ?? 'kein Bild';
                    $lastError = "{$model}: {$errMsg}";
                    // Wenn Modell nicht existiert oder kein Zugriff: naechstes Modell probieren
                    if (stripos($errMsg, 'does not exist') !== false
                        || stripos($errMsg, 'do not have access') !== false
                        || stripos($errMsg, 'model_not_found') !== false) {
                        continue;
                    }
                    // Andere Fehler (Key, Quota): nicht weiter probieren
                    return ['url' => null, 'error' => $lastError];
                }

                $local = $b64
                    ? $this->saveBase64Image($b64)
                    : $this->downloadImage($remote);
                return $local
                    ? ['url' => $local, 'error' => null]
                    : ['url' => null, 'error' => "{$model}: Download/Save fehlgeschlagen"];
            } catch (\Throwable $e) {
                $lastError = "{$model}: " . $e->getMessage();
                continue;
            }
        }
        return ['url' => null, 'error' => $lastError ?: 'kein OpenAI-Modell verfuegbar'];
    }

    private function tryGeminiLogo(string $prompt): array
    {
        try {
            $key = IntegrationKeyHelper::getKeySafe('gemini', $this->webappId);
            if (empty($key)) return ['url' => null, 'error' => 'kein Key'];
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image:generateContent?key=' . $key;
            $body = $this->curlPost($url, [
                'contents' => [['parts' => [['text' => 'Generate an image: ' . $prompt]]]],
            ], ['Content-Type: application/json'], 60);
            $data = json_decode($body, true) ?: [];
            $b64 = '';
            foreach (($data['candidates'][0]['content']['parts'] ?? []) as $part) {
                $b64 = $part['inline_data']['data'] ?? $part['inlineData']['data'] ?? '';
                if ($b64) break;
            }
            if (empty($b64)) return ['url' => null, 'error' => $data['error']['message'] ?? 'kein Bild'];
            $local = $this->saveBase64Image($b64);
            return $local ? ['url' => $local, 'error' => null] : ['url' => null, 'error' => 'Save'];
        } catch (\Throwable $e) {
            return ['url' => null, 'error' => $e->getMessage()];
        }
    }

    private function downloadImage(string $url): ?string
    {
        try {
            $dir = "/home/glulando/htdocs/glulando.de/public/uploads/{$this->webappId}/branding";
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            $file = 'logo_' . time() . '_' . bin2hex(random_bytes(4)) . '.jpg';
            $local = "{$dir}/{$file}";
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
                CURLOPT_FOLLOWLOCATION => true, CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $data = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code !== 200 || empty($data) || strlen($data) < 500) return null;
            file_put_contents($local, $data);
            return "/uploads/{$this->webappId}/branding/{$file}";
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function saveBase64Image(string $base64): ?string
    {
        try {
            $dir = "/home/glulando/htdocs/glulando.de/public/uploads/{$this->webappId}/branding";
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            $file = 'logo_' . time() . '_' . bin2hex(random_bytes(4)) . '.png';
            $local = "{$dir}/{$file}";
            $data = base64_decode($base64);
            if (empty($data) || strlen($data) < 500) return null;
            file_put_contents($local, $data);
            return "/uploads/{$this->webappId}/branding/{$file}";
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function curlPost(string $url, array $payload, array $headers, int $timeout = 60): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
        return is_string($body) ? $body : '';
    }

    /**
     * v1.3: Speichert Branding und uebernimmt Logo als Favicon, sofern noch keins vorhanden.
     * Bestehendes favicon_url wird NICHT ueberschrieben.
     * @return string|null Die nach dem Save gueltige favicon_url
     */
    private function saveToWebapp(string $primary, string $secondary, string $accent, string $slogan, string $logoUrl): ?string
    {
        $row = $this->db->query("SELECT favicon_url FROM webapps WHERE id = ?", [$this->webappId]);
        $existingFavicon = !empty($row) ? trim((string)($row[0]->favicon_url ?? '')) : '';
        $newFavicon = ($existingFavicon !== '') ? $existingFavicon : $logoUrl;

        $this->db->query(
            "UPDATE webapps SET primary_color = ?, secondary_color = ?, accent_color = ?, welcome_message = ?, logo_url = ?, favicon_url = ? WHERE id = ?",
            [$primary, $secondary, $accent, $slogan, $logoUrl, $newFavicon, $this->webappId]
        );

        return $newFavicon ?: null;
    }
}
