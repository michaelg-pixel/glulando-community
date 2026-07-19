<?php
/**
 * glulando.de — FakeMemberImageService v2.2
 * v2.2 (2026-07-19): CLI/Cron-Fix — $_SERVER['DOCUMENT_ROOT'] ist im Cron leer,
 *      ImageService-Fallback wuerde still scheitern. Vor dem Fallback-Aufruf
 *      wird DOCUMENT_ROOT auf den bekannten public-Pfad gesetzt, falls leer.
 * v2.1 (2026-07-19): + Provider-Fallback ohne fal.ai-Key. Hat der Tenant keinen
 *      fal-Key, wird statt einem harten Abbruch die zentrale ImageService-
 *      Fallback-Chain genutzt (fal -> OpenAI -> Gemini, inkl. EU-KI-VO-
 *      Metadaten-Tag). Tenants mit nur Gemini-Key bekommen so ebenfalls
 *      Post-Bilder. Toggle/Quote/Topic/Credits unveraendert.
 * v2.0: Country-aware — länderspezifische Bildthemen + Kontext im Prompt
 * v1.0: KI-Bilder via fal.ai Flux für Fake Member Posts
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberImageService
{
    private const PUBLIC_ROOT = '/home/glulando/htdocs/glulando.de/public';

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Decide if this post should get an image, and generate one if yes.
     * v2.0: Uses member country for culturally appropriate images.
     * v2.1: Works without fal key via ImageService fallback chain.
     */
    public function maybeGenerateImage(int $wid, string $postContent, object $member): ?array
    {
        $cfg = $this->db->queryOne("SELECT fake_members_ai_images FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        if (!$cfg || !$cfg->fake_members_ai_images) return null;

        $falKey = IntegrationKeyHelper::getKeySafe('fal', $wid);

        if (rand(1, 100) > 25) return null;

        /** v2.0: Country-aware topic matching */
        $country = $member->country ?? 'DE';
        $topics = FakeMemberLangPatch::imageTopics($country);
        $lower = mb_strtolower($postContent);
        $fits = false;
        foreach ($topics as $topic) {
            if (str_contains($lower, $topic)) { $fits = true; break; }
        }
        if (!$fits) return null;

        $credits = new CreditService();
        $cost = $credits->getCost('fake_member_image', $wid) ?: 2;
        if (!$credits->webappHasCredits($wid, $cost)) return null;

        /** v2.0: Country context in image prompt */
        $prompt = $this->buildImagePrompt($postContent, $member, $country);

        try {
            $localPath = null;

            if (!empty($falKey)) {
                // Primary: fal.ai Flux schnell (guenstigster Provider)
                $fal = new FalAiService($falKey, 30);
                $result = $fal->generateImage($prompt, [
                    'model' => 'fal-ai/flux/schnell',
                    'size' => 'landscape_4_3',
                    'count' => 1,
                ]);
                if ($result['success'] && !empty($result['data']['images'][0]['url'])) {
                    $localPath = $this->downloadImage($result['data']['images'][0]['url'], $wid);
                } else {
                    error_log("[FMImage] fal.ai failed: " . ($result['error'] ?? 'no image'));
                }
            }

            // v2.1: Fallback-Chain (fal -> OpenAI -> Gemini) via ImageService,
            // wenn kein fal-Key vorhanden oder fal fehlgeschlagen. Nutzt
            // AiKeyResolver (Tenant-Keys) + EU-KI-VO-Metadaten-Tag.
            if (!$localPath) {
                // v2.2: ImageService nutzt DOCUMENT_ROOT — im CLI/Cron leer.
                if (empty($_SERVER['DOCUMENT_ROOT'])) {
                    $_SERVER['DOCUMENT_ROOT'] = self::PUBLIC_ROOT;
                }
                $img = new ImageService();
                $localPath = $img->generate($wid, $prompt, 'landscape_4_3', false);
                if (!$localPath) {
                    error_log("[FMImage] Fallback-Chain failed: " . $img->lastError);
                    return null;
                }
            }

            $credits->deductWebapp($wid, 'fake_member_image', "KI-Bild: {$member->display_name} ({$country})");
            return ['media_url' => $localPath, 'media_type' => 'image'];

        } catch (\Throwable $e) {
            error_log("[FMImage] Error: " . $e->getMessage());
            return null;
        }
    }

    /** v2.0: Country-aware image prompt */
    private function buildImagePrompt(string $postContent, object $member, string $country): string
    {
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

        $culturalHint = FakeMemberLangPatch::imageContextHint($country);

        return "Photo-realistic image for a social media community post about: \"{$snippet}\". "
            . "Style: {$style}. "
            . "Setting: {$culturalHint} "
            . "No text overlay, no watermarks, no faces, no hands. "
            . "Clean composition, natural lighting, suitable for online business community. "
            . "High quality, modern aesthetic.";
    }

    private function downloadImage(string $url, int $wid): ?string
    {
        try {
            $uploadDir = self::PUBLIC_ROOT . "/uploads/{$wid}";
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
