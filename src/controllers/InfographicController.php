<?php
/**
 * InfographicController v1.1
 * v1.1: FIX fal_ai → fal (korrekte DB-Slug)
 * v1.0: Gemini prompt + fal.ai Bild-Generierung
 *
 * POST /api/v1/admin/infographic/prompt
 * POST /api/v1/admin/infographic/generate
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\EncryptionService;

class InfographicController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;

    private const CREDITS_COST = 3;

    public function __construct()
    {
        $this->db      = Database::getInstance();
        $this->ai      = new AiService();
        $this->credits = new CreditService();
    }

    /** POST /admin/infographic/prompt — Gemini erstellt detaillierten Bild-Prompt */
    public function generatePrompt(array $params = []): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $input  = $this->json();

        $topic = trim($input['topic'] ?? '');
        $style = trim($input['style'] ?? 'modern flat infographic, clean design');
        if (empty($topic)) { Response::error('Thema fehlt.', 422); }

        if (!$this->credits->hasCredits($user->sub, $webapp->id, self::CREDITS_COST)) {
            Response::error('Nicht genug Credits (benoetigt: ' . self::CREDITS_COST . ').', 402);
        }

        $systemPrompt = "You are an expert visual designer. Create a precise English image prompt for fal.ai/flux that generates a professional infographic. Maximum 200 words. Reply ONLY with the prompt, no explanation.";
        $userMsg = "Create a fal.ai image prompt for an infographic about: \"{$topic}\"\nStyle: {$style}\n\nThe infographic should: be clearly structured, visually show key points, be readable, look professional.";

        try {
            $model  = $this->ai->resolveModel($webapp->id, 'content');
            $result = $this->ai->chat($systemPrompt, [['role' => 'user', 'content' => $userMsg]], $model, $webapp->id, 0.8);
            $prompt = trim($result['content']);
        } catch (\Exception $e) {
            Response::error('KI-Fehler: ' . $e->getMessage(), 502);
            return;
        }

        Response::success(['prompt' => $prompt, 'topic' => $topic]);
    }

    /** POST /admin/infographic/generate — fal.ai generiert Bild + Credits abziehen */
    public function generateImage(array $params = []): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $input  = $this->json();

        $prompt = trim($input['prompt'] ?? '');
        $topic  = trim($input['topic'] ?? 'Infografik');
        if (empty($prompt)) { Response::error('Prompt fehlt.', 422); }

        if (!$this->credits->hasCredits($user->sub, $webapp->id, self::CREDITS_COST)) {
            Response::error('Nicht genug Credits.', 402);
        }

        $falKey = $this->getFalKey($webapp->id);
        if (!$falKey) { Response::error('Kein fal.ai API-Key konfiguriert. Bitte unter Integrationen eintragen.', 400); }

        $payload = json_encode([
            'prompt'                 => $prompt,
            'image_size'             => 'landscape_16_9',
            'num_images'             => 1,
            'enable_safety_checker'  => false,
        ]);

        $ch = curl_init('https://fal.run/fal-ai/flux/schnell');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', "Authorization: Key $falKey"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err || $code >= 400) {
            $errMsg = $err ?: (json_decode($body, true)['detail'] ?? "HTTP $code");
            Response::error("fal.ai Fehler: $errMsg", 502);
            return;
        }

        $data     = json_decode($body, true);
        $imageUrl = $data['images'][0]['url'] ?? null;
        if (!$imageUrl) { Response::error('Kein Bild in der Antwort von fal.ai.', 502); }

        $this->credits->deduct($user->sub, $webapp->id, 'image_generation', "Infografik: " . mb_substr($topic, 0, 50));

        Response::success([
            'image_url'    => $imageUrl,
            'credits_used' => self::CREDITS_COST,
            'topic'        => $topic,
        ], 'Infografik erstellt.');
    }

    /** FIX v1.1: slug = 'fal' (nicht 'fal_ai') */
    private function getFalKey(int $webappId): ?string
    {
        $row = $this->db->queryOne(
            "SELECT wai.api_key_enc FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = 'fal' AND wai.active = 1 LIMIT 1",
            [$webappId]
        );
        if ($row && !empty($row->api_key_enc)) {
            try {
                $key = EncryptionService::getInstance()->decryptSafe($row->api_key_enc);
                if ($key) return $key;
            } catch (\Exception $e) {}
        }
        return getenv('FAL_API_KEY') ?: null;
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(object $user): object { $wid = $GLOBALS['webapp_id'] ?? null; if ($wid) { $w = $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status='active'", [$wid]); if ($w) return $w; } $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine WebApp.', 404); exit; } return $w; }
    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
