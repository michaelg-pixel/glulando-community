<?php
/**
 * glulando.de — BrandingAutoGenService v1.1
 * v1.1 03.05.2026: + Lokaler Download des fal.ai-Logos (URLs verfallen sonst).
 *      + size:'square' statt 'square_hd' (Portrait-Service-Pattern).
 *      + logo_error Feld im Response fuer Frontend-Diagnose.
 *      + Detaillierteres error_log bei fal.ai-Fehlern.
 * v1.0: Initial.
 *
 * Aufruf:
 *   $svc = new BrandingAutoGenService($webappId);
 *   $result = $svc->generate('Fitness', 'Anna Coaching');
 *
 * Defensive: Bei AI-Fehler fallback auf Default-Branding (kein Crash).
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

    /**
     * Hauptmethode. Liefert komplettes Branding-Set.
     * @return array{success:bool, logo_url:string, logo_error:?string, primary_color:string, secondary_color:string, accent_color:string, slogan:string}
     */
    public function generate(string $niche, string $communityName = ''): array
    {
        $niche = trim($niche);
        if ($niche === '') $niche = 'Online-Business';

        // 1. Text-Assets via AiService (Slogan + Farben als JSON)
        $text = $this->generateTextAssets($niche, $communityName);

        // 2. Logo via fal.ai mit Primaerfarbe als Hint
        $logo = $this->generateLogo($niche, $text['primary_color']);

        // 3. In webapps-Tabelle speichern
        $this->saveToWebapp(
            $text['primary_color'],
            $text['secondary_color'],
            $text['accent_color'],
            $text['slogan'],
            $logo['url']
        );

        return [
            'success'         => true,
            'logo_url'        => $logo['url'],
            'logo_error'      => $logo['error'],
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
            . 'Farben: harmonisch, modern, zur Nische passend, gut lesbar auf weissem Hintergrund.';

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($this->webappId, 'coaching');
            $result = $ai->chat(
                $systemPrompt,
                [['role' => 'user', 'content' => $userPrompt]],
                $model,
                $this->webappId,
                0.7,
                500
            );
            $content = $result['content'] ?? '';
            if (preg_match('/\{[\s\S]*\}/', $content, $m)) {
                $json = json_decode($m[0], true);
                if (is_array($json) && $this->validateAssets($json)) {
                    return $json;
                }
            }
            error_log("[BrandingAutoGen] Invalid AI-JSON: " . substr($content, 0, 200));
        } catch (\Throwable $e) {
            error_log("[BrandingAutoGen] AI-Fehler: " . $e->getMessage());
        }

        return $this->getFallbackBranding($niche);
    }

    private function validateAssets(array $json): bool
    {
        foreach (['primary_color', 'secondary_color', 'accent_color'] as $k) {
            if (empty($json[$k]) || !preg_match('/^#[0-9A-Fa-f]{6}$/', $json[$k])) {
                return false;
            }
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

    /**
     * Generiert Logo via fal.ai Flux schnell, laedt es lokal runter.
     * @return array{url:string, error:?string}
     */
    private function generateLogo(string $niche, string $primaryColor): array
    {
        $err = null;
        try {
            $apiKey = IntegrationKeyHelper::getKey('fal', $this->webappId);
            $fal = new FalAiService($apiKey, 30);

            $prompt = "Modern minimalist logo icon for online community in niche: {$niche}. "
                . "Use {$primaryColor} as dominant color. "
                . "Clean geometric symbol only, NO text, NO letters, NO words. "
                . "Centered, high contrast, suitable for circular avatar. "
                . "White or transparent background.";

            $res = $fal->generateImage($prompt, [
                'model' => 'fal-ai/flux/schnell',
                'size'  => 'square',
                'count' => 1,
            ]);

            if (empty($res['success'])) {
                $err = 'fal.ai: ' . ($res['error'] ?? 'unknown error');
                error_log("[BrandingAutoGen] Logo-API: " . $err);
            } elseif (empty($res['data']['images'][0]['url'])) {
                $err = 'fal.ai: kein Bild im Response';
                error_log("[BrandingAutoGen] Logo-API: " . $err . " - response keys: " . implode(',', array_keys((array)($res['data'] ?? []))));
            } else {
                $remoteUrl = (string)$res['data']['images'][0]['url'];
                $localPath = $this->downloadImage($remoteUrl);
                if ($localPath) {
                    return ['url' => $localPath, 'error' => null];
                }
                $err = 'Logo-Download fehlgeschlagen';
                error_log("[BrandingAutoGen] Download von {$remoteUrl} fehlgeschlagen");
            }
        } catch (\Throwable $e) {
            $err = $e->getMessage();
            error_log("[BrandingAutoGen] Logo-Fehler: " . $err);
        }
        return ['url' => '/assets/img/default-logo.png', 'error' => $err];
    }

    /** Laedt fal.ai-Bild lokal nach /uploads/{wid}/branding/ */
    private function downloadImage(string $url): ?string
    {
        try {
            $dir = "/home/glulando/htdocs/glulando.de/public/uploads/{$this->webappId}/branding";
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            $file = 'logo_' . time() . '_' . bin2hex(random_bytes(4)) . '.jpg';
            $local = "{$dir}/{$file}";

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 20,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $data = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($code !== 200 || empty($data) || strlen($data) < 500) {
                error_log("[BrandingAutoGen] Download HTTP {$code}, size=" . (is_string($data) ? strlen($data) : 0));
                return null;
            }
            file_put_contents($local, $data);
            return "/uploads/{$this->webappId}/branding/{$file}";
        } catch (\Throwable $e) {
            error_log("[BrandingAutoGen] downloadImage: " . $e->getMessage());
            return null;
        }
    }

    private function saveToWebapp(string $primary, string $secondary, string $accent, string $slogan, string $logoUrl): void
    {
        $this->db->query(
            "UPDATE webapps SET
                primary_color   = ?,
                secondary_color = ?,
                accent_color    = ?,
                welcome_message = ?,
                logo_url        = ?
             WHERE id = ?",
            [$primary, $secondary, $accent, $slogan, $logoUrl, $this->webappId]
        );
    }
}
