<?php
/**
 * TutorialVideoController
 * SuperAdmin kann pro Admin-Seite ein Tutorial-Video (Vimeo/Bunny) hinterlegen.
 * Admins sehen das Video als ausklappbares Banner – Members sehen es NICHT.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Core\Auth;

class TutorialVideoController
{
    // Alle definierten Admin-Seiten (für Dropdown im SuperAdmin-UI)
    private static array $ADMIN_PAGES = [
        '/admin'            => 'Admin Dashboard',
        '/admin/members'    => 'Mitglieder',
        '/admin/courses'    => 'Kurse',
        '/admin/webinars'   => 'Webinare',
        '/admin/vsls'       => 'VSLs',
        '/admin/analytics'  => 'Analytics',
        '/admin/support'    => 'Support',
        '/admin/domains'    => 'Domains',
        '/admin/legal'      => 'Legal/DSGVO',
        '/admin/booking'    => 'Booking',
        '/admin/settings'   => 'Einstellungen',
        '/admin/credits'    => 'Credits (Marge)',
        '/admin/integrations' => 'Integrationen',
        '/admin/group-coaching' => 'Gruppen-Coaching',
        '/admin/quizzes'    => 'Quizzes',
        '/admin/assets'     => 'Asset-Center',
        '/admin/rag'        => 'Wissensdatenbank (RAG)',
    ];

    // ── SuperAdmin: alle Videos + Seiten-Katalog ────────────────────────────
    public function index(): void
    {
        $db = Database::getInstance();
        $rows = $db->query(
            "SELECT * FROM superadmin_tutorial_videos ORDER BY page_key ASC"
        );

        // Index für schnellen Lookup
        $byPage = [];
        foreach ($rows as $r) {
            $byPage[$r->page_key] = $r;
        }

        // Alle Seiten mit Status ausgeben
        $pages = [];
        foreach (self::$ADMIN_PAGES as $key => $label) {
            $v = $byPage[$key] ?? null;
            $pages[] = [
                'page_key'    => $key,
                'page_label'  => $label,
                'has_video'   => $v !== null,
                'video'       => $v ? [
                    'id'          => (int)$v->id,
                    'video_type'  => $v->video_type,
                    'video_url'   => $v->video_url,
                    'video_id'    => $v->video_id,
                    'title'       => $v->title,
                    'description' => $v->description,
                    'is_active'   => (bool)$v->is_active,
                    'updated_at'  => $v->updated_at,
                ] : null,
            ];
        }

        Response::success(['pages' => $pages]);
    }

    // ── SuperAdmin: Video speichern/aktualisieren ───────────────────────────
    public function upsert(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);

        $pageKey    = trim($data['page_key'] ?? '');
        $videoType  = $data['video_type'] ?? 'vimeo';
        $videoUrl   = trim($data['video_url'] ?? '');
        $title      = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        $isActive   = isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1;

        if (!$pageKey || !isset(self::$ADMIN_PAGES[$pageKey])) {
            Response::error('Ungültige Seite', 400);
            return;
        }
        if (!in_array($videoType, ['vimeo', 'bunny'], true)) {
            Response::error('Ungültiger Video-Typ', 400);
            return;
        }
        if (!$videoUrl) {
            Response::error('Video-URL fehlt', 400);
            return;
        }

        // Video-ID aus URL extrahieren
        $videoId = $this->extractVideoId($videoType, $videoUrl);
        if (!$videoId) {
            Response::error('Konnte keine Video-ID aus der URL extrahieren', 400);
            return;
        }

        $db = Database::getInstance();
        $existing = $db->queryOne(
            "SELECT id FROM superadmin_tutorial_videos WHERE page_key = ?",
            [$pageKey]
        );

        if ($existing) {
            $db->execute(
                "UPDATE superadmin_tutorial_videos
                 SET video_type=?, video_url=?, video_id=?, title=?, description=?, is_active=?, updated_at=NOW()
                 WHERE page_key=?",
                [$videoType, $videoUrl, $videoId, $title ?: null, $description ?: null, $isActive, $pageKey]
            );
            $id = (int)$existing->id;
        } else {
            $db->execute(
                "INSERT INTO superadmin_tutorial_videos
                 (page_key, page_label, video_type, video_url, video_id, title, description, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$pageKey, self::$ADMIN_PAGES[$pageKey], $videoType, $videoUrl, $videoId,
                 $title ?: null, $description ?: null, $isActive]
            );
            $id = (int)$db->lastInsertId();
        }

        Response::success(['id' => $id, 'video_id' => $videoId, 'message' => 'Tutorial-Video gespeichert']);
    }

    // ── SuperAdmin: Video löschen ────────────────────────────────────────────
    public function delete(array $params): void
    {
        $pageKey = urldecode($params['page_key'] ?? '');
        if (!$pageKey) {
            Response::error('page_key fehlt', 400);
            return;
        }

        $db = Database::getInstance();
        $db->execute(
            "DELETE FROM superadmin_tutorial_videos WHERE page_key = ?",
            [$pageKey]
        );

        Response::success(['message' => 'Video gelöscht']);
    }

    // ── SuperAdmin: Aktivierung umschalten ──────────────────────────────────
    public function toggle(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) {
            Response::error('ID fehlt', 400);
            return;
        }

        $db = Database::getInstance();
        $db->execute(
            "UPDATE superadmin_tutorial_videos SET is_active = 1 - is_active WHERE id = ?",
            [$id]
        );

        Response::success(['message' => 'Status geändert']);
    }

    // ── Admin+SuperAdmin: Video für aktuelle Seite laden ────────────────────
    public function getForPage(): void
    {
        $pageKey = trim($_GET['page'] ?? '');
        if (!$pageKey) {
            Response::success(['video' => null]);
            return;
        }

        // Nur admin + superadmin dürfen sehen
        $user = Auth::getUser();
        if (!$user || !in_array($user->role, ['admin', 'superadmin'], true)) {
            Response::success(['video' => null]);
            return;
        }

        $db = Database::getInstance();
        $v = $db->queryOne(
            "SELECT * FROM superadmin_tutorial_videos WHERE page_key = ? AND is_active = 1",
            [$pageKey]
        );

        if (!$v) {
            Response::success(['video' => null]);
            return;
        }

        Response::success([
            'video' => [
                'id'          => (int)$v->id,
                'page_key'    => $v->page_key,
                'video_type'  => $v->video_type,
                'video_url'   => $v->video_url,
                'video_id'    => $v->video_id,
                'title'       => $v->title,
                'description' => $v->description,
            ],
        ]);
    }

    // ── Hilfsfunktion: Video-ID extrahieren ─────────────────────────────────
    private function extractVideoId(string $type, string $url): ?string
    {
        if ($type === 'vimeo') {
            // https://vimeo.com/123456789 oder https://player.vimeo.com/video/123456789
            if (preg_match('#(?:vimeo\.com/(?:video/)?|player\.vimeo\.com/video/)(\d+)#', $url, $m)) {
                return $m[1];
            }
            // Fallback: reine Zahl
            if (preg_match('/^\d+$/', $url)) {
                return $url;
            }
        } elseif ($type === 'bunny') {
            // https://iframe.mediadelivery.net/embed/LIBRARY_ID/VIDEO_GUID
            // https://video.bunnycdn.com/play/LIBRARY_ID/VIDEO_GUID
            if (preg_match('#(?:embed|play)/(\d+)/([a-f0-9\-]+)#i', $url, $m)) {
                return $m[1] . '/' . $m[2];
            }
            // Fallback: als-is
            if (strlen($url) < 200) {
                return $url;
            }
        }
        return null;
    }
}
