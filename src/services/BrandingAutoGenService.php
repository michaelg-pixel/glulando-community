<?php
/**
 * glulando.de — BrandingAutoGenService v1.2
 * v1.2 03.05.2026: Logo-Generation komplett entfernt (fal.ai unzuverlaessig).
 *      Service generiert jetzt NUR Farben + Slogan via AiService.
 *      Logo-Upload bleibt manuell durch Admin.
 *      Gewinn: keine externen Bild-API-Abhaengigkeiten, kein Download, kein Storage.
 * v1.1: + Lokaler Download des fal.ai-Logos, size:square, logo_error.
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
     * Hauptmethode. Liefert Farben + Slogan.
     * @return array{success:bool, primary_color:string, secondary_color:string, accent_color:string, slogan:string}
     */
    public function generate(string $niche, string $communityName = ''): array
    {
        $niche = trim($niche);
        if ($niche === '') $niche = 'Online-Business';

        $text = $this->generateTextAssets($niche, $communityName);

        $this->saveToWebapp(
            $text['primary_color'],
            $text['secondary_color'],
            $text['accent_color'],
            $text['slogan']
        );

        return [
            'success'         => true,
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

    /** v1.2: logo_url wird NICHT mehr ueberschrieben (manuell durch Admin). */
    private function saveToWebapp(string $primary, string $secondary, string $accent, string $slogan): void
    {
        $this->db->query(
            "UPDATE webapps SET
                primary_color   = ?,
                secondary_color = ?,
                accent_color    = ?,
                welcome_message = ?
             WHERE id = ?",
            [$primary, $secondary, $accent, $slogan, $this->webappId]
        );
    }
}
