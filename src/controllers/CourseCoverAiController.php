<?php
/**
 * glulando.de — Course Cover AI Controller v3.0
 * v3.0: + topic-Parameter + /cover-topics Endpoint
 * v2.0: + transparent + url_small
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiCoverGeneratorService;
use Glulando\Services\CourseBoxCoverService;

class CourseCoverAiController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /admin/courses/{id}/generate-cover-ai */
    public function generate(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        if ($wid <= 0) { Response::error('Keine aktive WebApp.', 400); return; }

        $courseId = (int)($params['id'] ?? 0);
        if ($courseId <= 0) { Response::error('Ungueltige Kurs-ID.', 422); return; }

        $course = $this->db->queryOne(
            "SELECT id, title, description FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $style       = trim((string)($input['style'] ?? 'modern_tech'));
        $topic       = trim((string)($input['topic'] ?? 'auto'));
        $extraPrompt = trim((string)($input['extra_prompt'] ?? ''));
        $customTitle = trim((string)($input['custom_title'] ?? ''));
        $customDesc  = trim((string)($input['custom_description'] ?? ''));
        $transparent = !empty($input['transparent']);

        $title = $customTitle !== '' ? $customTitle : ($course->title ?? '');
        $desc  = $customDesc  !== '' ? $customDesc  : ($course->description ?? '');
        if ($title === '') { Response::error('Kurs-Titel fehlt.', 422); return; }

        $result = AiCoverGeneratorService::generate($wid, $title, $desc, $style, $extraPrompt, $transparent, $topic);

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
                    'thumbnail_url' => $url, 'url_small' => $url,
                    'transparent' => false, 'fallback' => true, 'reason' => $reason,
                ], 'GD-Cover erstellt (KI nicht verfuegbar).');
                return;
            } catch (\Throwable $e) { Response::error('Fehler: ' . $e->getMessage(), 500); return; }
        }

        $this->db->execute("UPDATE courses SET thumbnail_url = ? WHERE id = ?", [$result['url'], $courseId]);

        Response::success([
            'thumbnail_url' => $result['url'],
            'url_small'     => $result['url_small'] ?? $result['url'],
            'transparent'   => $result['transparent'] ?? false,
            'style'         => $style,
            'topic'         => $topic,
            'fallback'      => false,
        ], 'KI-Cover generiert!');
    }

    /** GET /admin/courses/cover-styles — Stile + Themen */
    public function styles(array $params = []): void
    {
        Response::success([
            'styles' => AiCoverGeneratorService::styles(),
            'topics' => AiCoverGeneratorService::topics(),
        ]);
    }
}
