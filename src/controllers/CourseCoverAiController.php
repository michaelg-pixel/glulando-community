<?php
/**
 * glulando.de — Course Cover AI Controller v1.0
 * Generiert foto-realistische Produktbox-Cover via KI (fal.ai Flux / DALL-E)
 * Admin kann Thema, Stil und Extra-Prompt frei waehlen — wie bei ChatGPT/Gemini.
 *
 * Endpoint: POST /api/v1/admin/courses/{id}/generate-cover-ai
 * Body JSON: { "style": "modern_tech", "extra_prompt": "freier Text", "theme": "optional" }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiCoverGeneratorService;
use Glulando\Services\CourseBoxCoverService;

class CourseCoverAiController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /admin/courses/{id}/generate-cover-ai */
    public function generate(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        if (!$wid)  { Response::error('Keine aktive WebApp.', 400); return; }

        $courseId = (int)($params['id'] ?? 0);
        if ($courseId <= 0) { Response::error('Ungueltige Kurs-ID.', 422); return; }

        $course = $this->db->queryOne(
            "SELECT id, title, description FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $style       = trim((string)($input['style'] ?? 'modern_tech'));
        $extraPrompt = trim((string)($input['extra_prompt'] ?? ''));
        // Optional: Admin kann den Titel/Thema ueberschreiben (z.B. fuer rein visuelle Tests)
        $customTitle = trim((string)($input['custom_title'] ?? ''));
        $customDesc  = trim((string)($input['custom_description'] ?? ''));

        $title = $customTitle !== '' ? $customTitle : ($course->title ?? '');
        $desc  = $customDesc  !== '' ? $customDesc  : ($course->description ?? '');

        if ($title === '') { Response::error('Kurs-Titel fehlt.', 422); return; }

        // KI generieren
        $result = AiCoverGeneratorService::generate($wid, $title, $desc, $style, $extraPrompt);

        // Fallback auf GD-Box wenn KI nicht verfuegbar
        if (empty($result['success']) || empty($result['url'])) {
            $reason = $result['error'] ?? 'KI-Generierung fehlgeschlagen';
            error_log('[CourseCoverAi] Fallback auf GD: ' . $reason);

            if (!function_exists('imagecreatetruecolor')) {
                Response::error('KI nicht verfuegbar und PHP GD fehlt: ' . $reason, 500);
                return;
            }
            try {
                $fallback = CourseBoxCoverService::generate($title, mb_substr($desc, 0, 120));
                $url = $fallback['url'] ?? null;
                if (!$url) { Response::error('Cover-Fehler (Fallback): kein URL.', 500); return; }
                $this->db->execute("UPDATE courses SET thumbnail_url = ? WHERE id = ?", [$url, $courseId]);
                Response::success([
                    'thumbnail_url' => $url,
                    'fallback'      => true,
                    'reason'        => $reason,
                ], 'GD-Cover erstellt (KI war nicht verfuegbar).');
                return;
            } catch (\Throwable $e) {
                Response::error('Fehler: ' . $e->getMessage(), 500);
                return;
            }
        }

        // Erfolg — speichern
        $this->db->execute("UPDATE courses SET thumbnail_url = ? WHERE id = ?", [$result['url'], $courseId]);

        Response::success([
            'thumbnail_url' => $result['url'],
            'style'         => $style,
            'fallback'      => false,
        ], 'KI-Cover generiert!');
    }

    /** GET /admin/courses/cover-styles — Liefert verfuegbare Stil-Presets */
    public function styles(array $params = []): void
    {
        Response::success(['styles' => AiCoverGeneratorService::styles()]);
    }
}
