<?php
/**
 * glulando.de — BrandingAutoGenService v1.0
 * Generiert beim Onboarding automatisch:
 *   - Logo (fal.ai Flux schnell, square_hd)
 *   - Slogan (AiService → welcome_message)
 *   - 3-Farb-Palette (primary/secondary/accent)
 * Speichert direkt in webapps-Tabelle.
 *
 * Aufruf:
 *   $svc = new BrandingAutoGenService($webappId);
 *   $result = $svc->generate('Fitness', 'Anna Coaching');
 *
 * Defensive: Bei AI-Fehler fallback auf Default-Branding (kein Crash).
 * Logo-URL: fal.ai-CDN wird direkt gespeichert (MVP). Spaeter: lokaler Download.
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
     * @return array{success:bool, logo_url:string, primary_color:string, secondary_color:string, accent_color:string, slogan:string}
     */
    public function generate(string $niche, string $communityName = ''): array
    {
        $niche = trim($niche);
        if ($niche === '') $niche = 'Online-Business';

        // 1. Text-Assets via AiService (Slogan + Farben als JSON)
        $text = $this->generateTextAssets($niche, $communityName);

        // 2. Logo via fal.ai mit Primaerfarbe als Hint
        $logoUrl = $this->generateLogo($niche, $text['primary_color']);

        // 3. In webapps-Tabelle speichern
        $this->saveToWebapp(
            $text['primary_color'],
            $text['secondary_color'],
            $text['accent_color'],
            $text['slogan'],
            $logoUrl
        );

        return [
            'success'         => true,
            'logo_url'        => $logoUrl,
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
            // JSON-Block aus Antwort extrahieren (LLMs setzen manchmal ```json drum)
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

    private function generateLogo(string $niche, string $primaryColor): string
    {
        try {
            $apiKey = IntegrationKeyHelper::getKey('fal', $this->webappId);
            $fal = new FalAiService($apiKey);

            $prompt = "Modern minimalist logo icon for an online community in the niche: {$niche}. "
                . "Use {$primaryColor} as dominant color. "
                . "Clean geometric symbol only, NO text, NO letters, NO words. "
                . "Centered composition, high contrast, suitable for circular avatar. "
                . "White or transparent background.";

            $res = $fal->generateImage($prompt, [
                'model' => 'fal-ai/flux/schnell',
                'size'  => 'square_hd',
                'count' => 1,
            ]);

            if (!empty($res['success']) && !empty($res['data']['images'][0]['url'])) {
                return (string)$res['data']['images'][0]['url'];
            }
            error_log("[BrandingAutoGen] Logo-Generation lieferte kein Bild zurueck.");
        } catch (\Throwable $e) {
            error_log("[BrandingAutoGen] Logo-Fehler: " . $e->getMessage());
        }
        return '/assets/img/default-logo.png';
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
