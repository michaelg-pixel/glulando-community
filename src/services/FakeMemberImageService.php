<?php
/**
 * glulando.de — FakeMemberImageService v1.0
 * Generates KI images for fake member posts via fal.ai Flux.
 * Only runs if admin has enabled fake_members_ai_images + fal.ai key exists.
 * ~25% of posts get an image — only when the topic fits.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberImageService
{
    private Database $db;

    /** Topics that benefit from images */
    private const IMAGE_TOPICS = [
        'erfolg','ergebnis','vorher','nachher','screenshot','tool','workspace',
        'setup','workflow','dashboard','erfahrung','meilenstein','challenge',
        'motivation','tipp','anleitung','behind the scenes','arbeitsplatz',
        'routine','morgen','abend','strategie','content','social media',
        'instagram','youtube','video','grafik','design','canva','laptop',
        'buero','homeoffice','kaffee','natur','sport','fitness','essen',
        'reise','team','community','feier','gewinn','umsatz','wachstum'
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Decide if this post should get an image, and generate one if yes.
     * Returns ['media_url' => '/uploads/...', 'media_type' => 'image'] or null.
     */
    public function maybeGenerateImage(int $wid, string $postContent, object $member): ?array
    {
        // Check if feature is enabled
        $cfg = $this->db->queryOne("SELECT fake_members_ai_images FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        if (!$cfg || !$cfg->fake_members_ai_images) return null;

        // Check if fal.ai key exists
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $wid);
        if (empty($falKey)) return null;

        // ~25% chance for an image (not every post)
        if (rand(1, 100) > 25) return null;

        // Check if topic fits an image
        $lower = mb_strtolower($postContent);
        $fits = false;
        foreach (self::IMAGE_TOPICS as $topic) {
            if (str_contains($lower, $topic)) { $fits = true; break; }
        }
        if (!$fits) return null;

        // Check credits
        $credits = new CreditService();
        $cost = $credits->getCost('fake_member_image', $wid) ?: 2;
        if (!$credits->webappHasCredits($wid, $cost)) return null;

        // Generate image prompt from post content
        $prompt = $this->buildImagePrompt($postContent, $member);

        try {
            $fal = new FalAiService($falKey, 30);
            $result = $fal->generateImage($prompt, [
                'model' => 'fal-ai/flux/schnell',
                'size' => 'landscape_4_3',
                'count' => 1,
            ]);

            if (!$result['success'] || empty($result['data']['images'][0]['url'])) {
                error_log("[FMImage] fal.ai failed: " . ($result['error'] ?? 'no image'));
                return null;
            }

            $imageUrl = $result['data']['images'][0]['url'];

            // Download image to server
            $localPath = $this->downloadImage($imageUrl, $wid);
            if (!$localPath) return null;

            // Deduct credits
            $credits->deductWebapp($wid, 'fake_member_image', "KI-Bild: {$member->display_name}");

            return ['media_url' => $localPath, 'media_type' => 'image'];

        } catch (\Throwable $e) {
            error_log("[FMImage] Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Build a clean image prompt from post content + member persona
     */
    private function buildImagePrompt(string $postContent, object $member): string
    {
        // Extract key theme (first 100 chars is enough for context)
        $snippet = mb_substr(strip_tags($postContent), 0, 100);

        $style = match ($member->persona_type) {
            'expert' => 'professional workspace, clean desk, modern tech setup',
            'motivator' => 'bright, uplifting, sunrise or nature, positive energy',
            'newbie' => 'cozy home office, laptop, coffee, learning atmosphere',
            'storyteller' => 'warm, personal, lifestyle photo style',
            'questioner' => 'thoughtful, books, notebook, brainstorming',
            'challenger' => 'bold, contrasting colors, dynamic composition',
            default => 'modern, clean, professional'
        };

        return "Photo-realistic image for a social media community post about: \"{$snippet}\". "
            . "Style: {$style}. "
            . "No text overlay, no watermarks, no faces, no hands. "
            . "Clean composition, natural lighting, suitable for online business community. "
            . "High quality, modern aesthetic.";
    }

    /**
     * Download remote image to local server
     */
    private function downloadImage(string $url, int $wid): ?string
    {
        try {
            $uploadDir = "/home/glulando/htdocs/glulando.de/public/uploads/{$wid}";
            if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);

            $filename = 'fm_' . time() . '_' . bin2hex(random_bytes(4)) . '.jpg';
            $localFile = "{$uploadDir}/{$filename}";

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $data = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode !== 200 || empty($data) || strlen($data) < 1000) return null;

            file_put_contents($localFile, $data);
            return "/uploads/{$wid}/{$filename}";

        } catch (\Throwable $e) {
            error_log("[FMImage] Download failed: " . $e->getMessage());
            return null;
        }
    }
}
