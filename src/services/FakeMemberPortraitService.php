<?php
/**
 * FakeMemberPortraitService v1.0
 * Generiert realistische, ethnisch passende Profilbilder via fal.ai Flux.
 * Nutzt country-spezifische Prompts fuer authentische Portraits.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberPortraitService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Portrait generieren fuer einen Fake Member.
     * Gibt lokalen Pfad zurueck oder null bei Fehler.
     */
    public function generate(int $wid, string $name, string $gender, string $country, string $persona = 'motivator'): ?string
    {
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $wid);
        if (empty($falKey)) return null;

        $credits = new CreditService();
        $cost = $credits->getCost('fake_member_image', $wid) ?: 2;
        if (!$credits->webappHasCredits($wid, $cost)) return null;

        $prompt = $this->buildPrompt($gender, $country, $persona);

        try {
            $fal = new FalAiService($falKey, 20);
            $result = $fal->generateImage($prompt, [
                'model' => 'fal-ai/flux/schnell',
                'size' => 'square',
                'count' => 1,
                'negative_prompt' => 'cartoon, anime, illustration, drawing, painting, 3d render, deformed, ugly, blurry, watermark, text, logo, multiple people, sunglasses, mask',
            ]);

            if (!$result['success'] || empty($result['data']['images'][0]['url'])) {
                error_log("[FMPortrait] fal.ai failed: " . ($result['error'] ?? 'no image'));
                return null;
            }

            $localPath = $this->download($result['data']['images'][0]['url'], $wid);
            if (!$localPath) return null;

            $credits->deductWebapp($wid, 'fake_member_image', "KI-Portrait: {$name} ({$country})");
            return $localPath;

        } catch (\Throwable $e) {
            error_log("[FMPortrait] Error: " . $e->getMessage());
            return null;
        }
    }

    /** Country-aware Portrait-Prompt */
    private function buildPrompt(string $gender, string $country, string $persona): string
    {
        $g = $gender === 'female' ? 'woman' : 'man';
        $age = $this->randomAge();
        $ethnicity = $this->ethnicityHint($country);
        $style = $this->styleHint($persona);
        $look = $this->randomLook($gender);

        return "Professional headshot portrait photo of a {$age} {$ethnicity} {$g}. "
            . "{$look} "
            . "Expression: {$style}. "
            . "Background: soft blurred neutral. "
            . "Lighting: natural soft studio light, catchlight in eyes. "
            . "Camera: 85mm portrait lens, shallow depth of field, eye level. "
            . "Photo-realistic, high quality, sharp focus on face. "
            . "Suitable for professional social media profile picture.";
    }

    /** Ethnizitaet passend zum Land — respektvoll und divers */
    private function ethnicityHint(string $country): string
    {
        return match ($country) {
            'DE','AT','CH' => $this->pick(['European', 'Central European', 'German-looking']),
            'US' => $this->pick(['American', 'African-American', 'Hispanic American', 'Asian-American', 'European-American', 'mixed-race American']),
            'UK' => $this->pick(['British', 'British South Asian', 'British African', 'British European']),
            'IN' => $this->pick(['Indian', 'South Asian', 'North Indian', 'South Indian']),
            'AU' => $this->pick(['Australian', 'Australian European', 'Australian Asian', 'Indigenous Australian']),
            'CA' => $this->pick(['Canadian', 'Canadian Asian', 'Canadian European', 'Canadian Indigenous', 'Canadian African']),
            'BR' => $this->pick(['Brazilian', 'Afro-Brazilian', 'mixed-race Brazilian', 'Brazilian European']),
            'PH' => $this->pick(['Filipino', 'Southeast Asian']),
            'NG' => $this->pick(['Nigerian', 'West African', 'African']),
            'ZA' => $this->pick(['South African', 'South African Black', 'South African Coloured', 'South African white']),
            'MX' => $this->pick(['Mexican', 'Latin American', 'mestizo']),
            'ES' => $this->pick(['Spanish', 'Southern European', 'Mediterranean']),
            'FR' => $this->pick(['French', 'French African', 'French North African', 'French European']),
            'IT' => $this->pick(['Italian', 'Southern European', 'Mediterranean']),
            'JP' => $this->pick(['Japanese', 'East Asian']),
            'KR' => $this->pick(['Korean', 'East Asian']),
            'AE' => $this->pick(['Arab', 'Emirati', 'South Asian expatriate', 'Middle Eastern']),
            'ID' => $this->pick(['Indonesian', 'Southeast Asian', 'Javanese']),
            default => 'person',
        };
    }

    /** Ausdruck passend zur Persona */
    private function styleHint(string $persona): string
    {
        return match ($persona) {
            'motivator' => $this->pick(['warm genuine smile', 'confident friendly smile', 'approachable happy']),
            'expert' => $this->pick(['confident calm', 'thoughtful professional', 'composed intelligent']),
            'questioner' => $this->pick(['curious thoughtful', 'interested engaged', 'friendly questioning']),
            'newbie' => $this->pick(['enthusiastic smile', 'bright eager', 'youthful energetic']),
            'storyteller' => $this->pick(['warm expressive', 'engaging animated', 'friendly open']),
            'challenger' => $this->pick(['confident direct', 'bold assured', 'sharp determined']),
            default => 'natural friendly',
        };
    }

    /** Zufaelliges Alter (realistisch verteilt) */
    private function randomAge(): string
    {
        $r = rand(1, 100);
        if ($r <= 15) return 'young (early 20s)';
        if ($r <= 40) return 'late 20s';
        if ($r <= 65) return 'early 30s';
        if ($r <= 80) return 'mid 30s to early 40s';
        if ($r <= 92) return '40s';
        return 'early 50s';
    }

    /** Zufaelliges Aussehen fuer Varianz */
    private function randomLook(string $gender): string
    {
        if ($gender === 'female') {
            $hair = $this->pick(['long dark hair', 'short brown hair', 'curly black hair', 'straight auburn hair', 'shoulder-length hair', 'natural curly hair', 'ponytail', 'bob haircut']);
            $wear = $this->pick(['casual top', 'professional blouse', 'simple sweater', 'plain t-shirt', 'casual blazer']);
        } else {
            $hair = $this->pick(['short dark hair', 'short brown hair', 'neat beard and short hair', 'clean shaven with styled hair', 'slightly longer hair', 'buzz cut', 'curly short hair']);
            $wear = $this->pick(['casual shirt', 'professional button-up', 'simple t-shirt', 'casual blazer', 'polo shirt', 'hoodie']);
        }
        return "Hair: {$hair}. Wearing: {$wear}.";
    }

    private function pick(array $options): string { return $options[array_rand($options)]; }

    private function download(string $url, int $wid): ?string
    {
        try {
            $dir = "/home/glulando/htdocs/glulando.de/public/uploads/{$wid}/portraits";
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            $file = 'portrait_' . time() . '_' . bin2hex(random_bytes(4)) . '.jpg';
            $local = "{$dir}/{$file}";
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => true, CURLOPT_SSL_VERIFYPEER => true]);
            $data = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code !== 200 || empty($data) || strlen($data) < 1000) return null;
            file_put_contents($local, $data);
            return "/uploads/{$wid}/portraits/{$file}";
        } catch (\Throwable $e) {
            error_log("[FMPortrait] Download: " . $e->getMessage());
            return null;
        }
    }
}
