<?php
/**
 * ContentGeneratorV2Controller v1.0
 * API-Endpoints fuer die V2 Content-Pipeline (6-Step-System).
 *
 * Endpunkte:
 *   POST /api/content-v2/course/structure   — Kurs-Struktur generieren
 *   POST /api/content-v2/course/lesson      — Lektion generieren
 *   POST /api/content-v2/course/render      — Finalize + Render starten
 *   POST /api/content-v2/webinar/structure  — Webinar-Struktur generieren
 *   POST /api/content-v2/webinar/section    — Webinar-Abschnitt generieren
 *   POST /api/content-v2/webinar/render     — Finalize + Render starten
 *   POST /api/content-v2/preview/action     — Preview-Aktion (approve/regenerate/etc.)
 *   GET  /api/content-v2/preview/{id}       — Preview-Status abrufen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CourseGeneratorV2;
use Glulando\Services\WebinarGeneratorV2;

class ContentGeneratorV2Controller
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    //  KURS
    // ═══════════════════════════════════════════════════════════

    public function courseStructure(): void
    {
        $user = $this->requireAuth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->getInput();

        if (empty($input['topic'])) {
            Response::error('Thema ist erforderlich.', 422);
            return;
        }

        $gen = new CourseGeneratorV2($wid, (int)$user->id);
        $result = $gen->generateStructure($input);

        Response::success($result);
    }

    public function courseLesson(): void
    {
        $user = $this->requireAuth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->getInput();

        $previewId = (int)($input['preview_id'] ?? 0);
        $stepIndex = (int)($input['step_index'] ?? 0);

        if (!$previewId) {
            Response::error('preview_id erforderlich.', 422);
            return;
        }

        $gen = new CourseGeneratorV2($wid, (int)$user->id);
        $result = $gen->generateLesson($previewId, $stepIndex, $input);

        Response::success($result);
    }

    public function courseRender(): void
    {
        $user = $this->requireAuth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->getInput();

        $previewId = (int)($input['preview_id'] ?? 0);
        if (!$previewId) {
            Response::error('preview_id erforderlich.', 422);
            return;
        }

        $gen = new CourseGeneratorV2($wid, (int)$user->id);
        $result = $gen->finalizeAndRender($previewId, $input['render_config'] ?? []);

        Response::success($result);
    }

    // ═══════════════════════════════════════════════════════════
    //  WEBINAR
    // ═══════════════════════════════════════════════════════════

    public function webinarStructure(): void
    {
        $user = $this->requireAuth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->getInput();

        if (empty($input['topic'])) {
            Response::error('Thema ist erforderlich.', 422);
            return;
        }

        $gen = new WebinarGeneratorV2($wid, (int)$user->id);
        $result = $gen->generateStructure($input);

        Response::success($result);
    }

    public function webinarSection(): void
    {
        $user = $this->requireAuth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->getInput();

        $previewId = (int)($input['preview_id'] ?? 0);
        if (!$previewId) {
            Response::error('preview_id erforderlich.', 422);
            return;
        }

        $gen = new WebinarGeneratorV2($wid, (int)$user->id);
        $result = $gen->generateSection($previewId, $input);

        Response::success($result);
    }

    public function webinarRender(): void
    {
        $user = $this->requireAuth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->getInput();

        $previewId = (int)($input['preview_id'] ?? 0);
        $webinarId = (int)($input['webinar_id'] ?? 0);

        if (!$previewId || !$webinarId) {
            Response::error('preview_id und webinar_id erforderlich.', 422);
            return;
        }

        $gen = new WebinarGeneratorV2($wid, (int)$user->id);
        $result = $gen->finalizeAndRender($previewId, $webinarId);

        Response::success($result);
    }

    // ═══════════════════════════════════════════════════════════
    //  PREVIEW (gemeinsam fuer Kurs + Webinar)
    // ═══════════════════════════════════════════════════════════

    public function previewAction(): void
    {
        $user = $this->requireAuth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = $this->getInput();

        $previewId = (int)($input['preview_id'] ?? 0);
        $action = $input['action'] ?? '';
        $type = $input['content_type'] ?? 'course';

        if (!$previewId || !$action) {
            Response::error('preview_id und action erforderlich.', 422);
            return;
        }

        if ($type === 'webinar') {
            $gen = new WebinarGeneratorV2($wid, (int)$user->id);
        } else {
            $gen = new CourseGeneratorV2($wid, (int)$user->id);
        }

        $result = $gen->previewAction($previewId, $action, $input['params'] ?? []);
        Response::success($result);
    }

    public function previewState(array $params): void
    {
        $this->requireAuth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $previewId = (int)($params['id'] ?? 0);

        if (!$previewId) {
            Response::error('Preview-ID erforderlich.', 422);
            return;
        }

        $gen = new CourseGeneratorV2($wid, 0);
        $state = $gen->getPreviewState($previewId);

        if (!$state) {
            Response::error('Preview nicht gefunden.', 404);
            return;
        }

        Response::success($state);
    }

    // ═══════════════════════════════════════════════════════════

    private function getInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }

    private function requireAuth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
