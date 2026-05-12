<?php
/**
 * glulando.de — Course Cover Generator Controller v1.0 (Mai 2026)
 *
 * Generiert Thumbnail-Cover für Videokurse direkt im Modal.
 * 2 Modi:
 *   - 'box'  → CourseBoxCoverService (3D-Produktbox, theme-aware, instant)
 *   - 'ai'   → AiCoverGeneratorService (Gemini/GPT-Image/Flux, ~30 Sek)
 *
 * Endpoint: POST /api/v1/admin/courses/cover-generate
 * Body:
 *   - mode: 'box' | 'ai'             (Pflicht)
 *   - title: string                   (Pflicht)
 *   - description?: string            (optional, als Kontext für AI / Subtitle für Box)
 *   - style?: string                  (nur ai: minimal|elegant|modern_tech|editorial|... random wenn leer)
 *   - topic?: string                  (nur ai: auto|business|fitness|... random wenn leer)
 *
 * Antwort:
 *   - { url: '/uploads/covers/...', mode: 'box'|'ai', style?: '...' }
 *
 * Gating: nur Admins mit video_courses Add-On.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiCoverGeneratorService;
use Glulando\Services\CourseBoxCoverService;
use Glulando\Services\FeatureService;

class CourseCoverGenController
{
    private Database $db;
    private FeatureService $features;
    private const FEATURE_KEY = 'video_courses';

    // Style-Liste für KI-Cover (für zufällige Auswahl wenn leer)
    private const AI_STYLES_RANDOM = ['minimal', 'editorial', 'modern_tech', 'elegant', 'vibrant', 'natural'];

    public function __construct()
    {
        $this->db       = Database::getInstance();
        $this->features = new FeatureService();
    }

    public function generate(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $in  = json_decode(file_get_contents('php://input'), true) ?: [];

        $mode  = (string)($in['mode'] ?? 'box');
        $title = trim((string)($in['title'] ?? ''));
        $desc  = trim((string)($in['description'] ?? ''));
        $style = trim((string)($in['style'] ?? ''));
        $topic = trim((string)($in['topic'] ?? 'auto'));

        if ($title === '') {
            Response::error('Titel erforderlich', 422);
            return;
        }
        if (!in_array($mode, ['box', 'ai'], true)) {
            Response::error('Ungültiger mode (box|ai)', 422);
            return;
        }

        try {
            if ($mode === 'box') {
                $result = CourseBoxCoverService::generate($title, $desc);
                if (empty($result['url'])) {
                    Response::error('3D-Box-Generierung fehlgeschlagen', 500);
                    return;
                }
                Response::success([
                    'url'   => $result['url'],
                    'mode'  => 'box',
                    'theme' => $result['theme'] ?? null,
                ]);
                return;
            }

            // mode === 'ai'
            if ($style === '') {
                $style = self::AI_STYLES_RANDOM[array_rand(self::AI_STYLES_RANDOM)];
            }
            $result = AiCoverGeneratorService::generate($wid, $title, $desc, $style, '', false, $topic);
            if (empty($result['success']) || empty($result['url'])) {
                Response::error('KI-Cover fehlgeschlagen: ' . ($result['error'] ?? 'unbekannt') . '. Hinterlege einen Gemini-, OpenAI- oder fal.ai-Key in den Integrations.', 500);
                return;
            }
            Response::success([
                'url'   => $result['url'],
                'mode'  => 'ai',
                'style' => $style,
            ]);
        } catch (\Throwable $e) {
            error_log('[CourseCoverGen] ' . $e->getMessage());
            Response::error('Cover-Generierung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Hilfs-Endpoint: Verfügbare KI-Stile + Topics zurückgeben.
     * GET /api/v1/admin/courses/cover-options
     */
    public function options(array $params): void
    {
        $this->requireFeature();
        Response::success([
            'styles' => AiCoverGeneratorService::styles(),
            'topics' => AiCoverGeneratorService::topics(),
        ]);
    }

    private function requireFeature(): void
    {
        if (!$this->features->hasPurchased($this->tid(), self::FEATURE_KEY)) {
            Response::error('Videokurs-Modul nicht aktiviert', 402);
            exit;
        }
    }

    private function wid(): int
    {
        $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $w;
    }

    private function tid(): int
    {
        $wid = $this->wid();
        $r = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$wid]);
        $t = (int)($r->tenant_id ?? 0);
        if ($t <= 0) { Response::error('Tenant-Kontext fehlt', 400); exit; }
        return $t;
    }
}
