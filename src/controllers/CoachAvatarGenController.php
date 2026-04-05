<?php
/**
 * glulando.de — Coach Avatar Generator Controller v1.0
 * 
 * KI-generiertes Profilbild f\u00fcr Coach/Admin
 * - Generiert via fal.ai Flux (professionelles Portrait)
 * - Speichert lokal + setzt als coach_avatar_url
 * - Synct zu users.avatar_url f\u00fcr Community-Posts
 * - Optional: auf alle Communities des Admins anwenden
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ImageService;
use Glulando\Services\CreditService;

class CoachAvatarGenController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /api/v1/admin/coach-profile/generate-avatar
     * Body: { description, style, gender, apply_all }
     */
    public function generate(array $params = []): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert.', 401); return; }

        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $description = trim($input['description'] ?? '');
        $style = $input['style'] ?? 'professional';
        $gender = $input['gender'] ?? 'neutral';
        $applyAll = (bool) ($input['apply_all'] ?? false);

        // Credit-Check
        try {
            $credits = new CreditService();
            $cost = $credits->getCost('ai_image', $wid);
            if (!$credits->webappHasCredits($wid, $cost)) {
                Response::error('Nicht genug Credits f\u00fcr KI-Bildgenerierung.', 402);
                return;
            }
        } catch (\Throwable $e) {
            // Kein Credit-System konfiguriert — weiter
        }

        // Prompt bauen
        $prompt = $this->buildAvatarPrompt($description, $style, $gender);

        // Bild generieren
        $imgService = new ImageService();
        $avatarUrl = $imgService->generate($wid, $prompt, 'square_hd');

        if (!$avatarUrl) {
            Response::error('Avatar konnte nicht generiert werden. Bitte pr\u00fcfe deine API-Keys.', 500);
            return;
        }

        // Credits abziehen
        try {
            $credits = new CreditService();
            $credits->deductWebapp($wid, 'ai_image', 'KI-Avatar generiert');
        } catch (\Throwable $e) {}

        // Coach-Avatar in webapps speichern
        $this->db->execute(
            "UPDATE webapps SET coach_avatar_url = ? WHERE id = ?",
            [$avatarUrl, $wid]
        );

        // Sync zu users.avatar_url (damit es in Community-Posts erscheint)
        $userId = $auth->id ?? $auth->sub ?? null;
        if ($userId) {
            $this->db->execute(
                "UPDATE users SET avatar_url = ? WHERE id = ?",
                [$avatarUrl, $userId]
            );
        }

        // Optional: auf alle Communities des Admins anwenden
        $appliedCount = 0;
        if ($applyAll && $userId) {
            $user = $this->db->queryOne("SELECT tenant_id FROM users WHERE id = ?", [$userId]);
            if ($user) {
                $webapps = $this->db->query(
                    "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' AND id != ?",
                    [$user->tenant_id, $wid]
                );
                foreach ($webapps as $wa) {
                    $this->db->execute(
                        "UPDATE webapps SET coach_avatar_url = ? WHERE id = ?",
                        [$avatarUrl, $wa->id]
                    );
                    $appliedCount++;
                }
            }
        }

        Response::success([
            'avatar_url'    => $avatarUrl,
            'applied_count' => $appliedCount + 1,
            'apply_all'     => $applyAll,
        ], 'KI-Avatar generiert!');
    }

    /**
     * GET /api/v1/admin/coach-profile/avatar-styles
     * Gibt verf\u00fcgbare Styles/Presets zur\u00fcck
     */
    public function styles(array $params = []): void
    {
        Response::success([
            'styles' => [
                ['id' => 'professional', 'label' => 'Business / Professionell', 'icon' => "\xF0\x9F\x92\xBC"],
                ['id' => 'coaching',     'label' => 'Coach / Motivierend',      'icon' => "\xF0\x9F\x8F\x86"],
                ['id' => 'creative',     'label' => 'Kreativ / K\u00fcnstlerisch',  'icon' => "\xF0\x9F\x8E\xA8"],
                ['id' => 'fitness',      'label' => 'Fitness / Sportlich',      'icon' => "\xF0\x9F\x92\xAA"],
                ['id' => 'wellness',     'label' => 'Wellness / Entspannt',     'icon' => "\xF0\x9F\xA7\x98"],
                ['id' => 'tech',         'label' => 'Tech / Modern',            'icon' => "\xF0\x9F\x92\xBB"],
                ['id' => 'elegant',      'label' => 'Elegant / Luxuri\u00f6s',      'icon' => "\xE2\x9C\xA8"],
                ['id' => 'nature',       'label' => 'Natur / Outdoor',          'icon' => "\xF0\x9F\x8C\xBF"],
            ],
            'genders' => [
                ['id' => 'male',    'label' => 'M\u00e4nnlich'],
                ['id' => 'female',  'label' => 'Weiblich'],
                ['id' => 'neutral', 'label' => 'Neutral'],
            ],
        ]);
    }

    private function buildAvatarPrompt(string $desc, string $style, string $gender): string
    {
        $genderMap = [
            'male'    => 'a confident male professional',
            'female'  => 'a confident female professional',
            'neutral' => 'a confident professional person',
        ];
        $person = $genderMap[$gender] ?? $genderMap['neutral'];

        $styleMap = [
            'professional' => 'in a modern office, wearing business attire, clean corporate backdrop',
            'coaching'     => 'in a bright motivational setting, warm smile, approachable and inspiring',
            'creative'     => 'in a creative studio, artistic vibe, colorful but sophisticated background',
            'fitness'      => 'in an athletic setting, sporty outfit, energetic and healthy appearance',
            'wellness'     => 'in a serene spa-like environment, calm expression, soft natural tones',
            'tech'         => 'in a modern tech workspace, minimal design, futuristic clean aesthetic',
            'elegant'      => 'in a luxury setting, premium styling, sophisticated and polished look',
            'nature'       => 'in a beautiful outdoor setting, natural light, warm earth tones',
        ];
        $styleDesc = $styleMap[$style] ?? $styleMap['professional'];

        $extra = $desc ? " Additional details: {$desc}." : '';

        return "Hyper-realistic professional headshot portrait of {$person}, {$styleDesc}. "
             . "Perfect studio lighting, sharp focus on face, shallow depth of field, "
             . "high-end professional photography quality, suitable as profile picture for online coaching platform. "
             . "Clean composition, centered framing, warm color grading.{$extra} "
             . "No text, no watermarks, no logos.";
    }
}
