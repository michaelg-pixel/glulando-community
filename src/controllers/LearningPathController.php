<?php
/**
 * glulando.de — LearningPathController v1.0
 * AI-kuratierte Lernpfade: Listing, Detail, Kauf, Dashboard-Widget
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class LearningPathController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /api/learning-paths — Alle Lernpfade des Members */
    public function index(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid($user);
        $paths = $this->db->query(
            "SELECT lp.*, COUNT(li.id) as video_count,
                    SUM(CASE WHEN li.completed = 1 THEN 1 ELSE 0 END) as completed_count
             FROM ai_learning_paths lp
             LEFT JOIN ai_learning_path_items li ON li.learning_path_id = lp.id
             WHERE lp.webapp_id = ? AND lp.user_id = ? AND lp.status IN ('proposed','purchased')
             GROUP BY lp.id ORDER BY lp.created_at DESC",
            [$wid, $user->sub]
        );
        $items = [];
        foreach ($paths as $p) {
            $vc = (int)$p->video_count; $cc = (int)$p->completed_count;
            $items[] = [
                'id' => (int)$p->id, 'title' => $p->title,
                'description' => $p->description,
                'status' => $p->status, 'price_cents' => (int)$p->price_cents,
                'video_count' => $vc, 'completed' => $cc,
                'progress_pct' => $vc > 0 ? round($cc / $vc * 100) : 0,
                'trigger_type' => $p->trigger_type,
                'created_at' => $p->created_at,
                'purchased_at' => $p->purchased_at,
            ];
        }
        Response::success(['paths' => $items, 'count' => count($items)]);
    }

    /** GET /api/learning-paths/:id — Detail mit Videos */
    public function show(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid($user);
        $id = (int)($params['id'] ?? 0);
        $path = $this->db->queryOne(
            "SELECT * FROM ai_learning_paths WHERE id = ? AND webapp_id = ? AND user_id = ?",
            [$id, $wid, $user->sub]
        );
        if (!$path) Response::error('Lernpfad nicht gefunden.', 404);

        $items = $this->db->query(
            "SELECT li.*, cv.title as video_title, cv.video_url, cv.thumbnail_url,
                    cv.duration_seconds, cv.summary, c.title as course_title, c.id as course_id
             FROM ai_learning_path_items li
             JOIN course_videos cv ON cv.id = li.video_id
             JOIN courses c ON c.id = li.course_id
             WHERE li.learning_path_id = ?
             ORDER BY li.sort_order ASC",
            [$id]
        );
        $videos = [];
        foreach ($items as $i) {
            $videos[] = [
                'id' => (int)$i->id, 'video_id' => (int)$i->video_id,
                'title' => $i->video_title, 'video_url' => $i->video_url,
                'thumbnail_url' => $i->thumbnail_url,
                'duration_seconds' => (int)$i->duration_seconds,
                'summary' => $i->summary, 'course_title' => $i->course_title,
                'course_id' => (int)$i->course_id,
                'relevance_reason' => $i->relevance_reason,
                'completed' => (bool)$i->completed, 'sort_order' => (int)$i->sort_order,
            ];
        }
        $cc = count(array_filter($videos, fn($v) => $v['completed']));
        Response::success([
            'path' => [
                'id' => (int)$path->id, 'title' => $path->title,
                'description' => $path->description, 'status' => $path->status,
                'price_cents' => (int)$path->price_cents,
                'trigger_type' => $path->trigger_type,
                'video_count' => count($videos), 'completed' => $cc,
                'progress_pct' => count($videos) > 0 ? round($cc / count($videos) * 100) : 0,
            ],
            'videos' => $videos,
        ]);
    }

    /** POST /api/learning-paths/:id/purchase — Kauf/Freischaltung */
    public function purchase(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid($user);
        $id = (int)($params['id'] ?? 0);
        $path = $this->db->queryOne(
            "SELECT * FROM ai_learning_paths WHERE id = ? AND webapp_id = ? AND user_id = ? AND status = 'proposed'",
            [$id, $wid, $user->sub]
        );
        if (!$path) Response::error('Lernpfad nicht verf\u00fcgbar.', 404);

        if ((int)$path->price_cents === 0) {
            $this->db->execute(
                "UPDATE ai_learning_paths SET status = 'purchased', purchased_at = NOW() WHERE id = ?", [$id]
            );
            Response::success(['purchased' => true], 'Lernpfad freigeschaltet!');
            return;
        }
        // TODO: Stripe Checkout Session erstellen
        Response::success([
            'requires_payment' => true,
            'price_cents' => (int)$path->price_cents,
            'path_id' => $id,
        ], 'Zahlung erforderlich.');
    }

    /** POST /api/learning-paths/:id/complete-video — Video als erledigt markieren */
    public function completeVideo(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid($user);
        $id = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $videoId = (int)($input['video_id'] ?? 0);

        $path = $this->db->queryOne(
            "SELECT id FROM ai_learning_paths WHERE id = ? AND webapp_id = ? AND user_id = ? AND status = 'purchased'",
            [$id, $wid, $user->sub]
        );
        if (!$path) Response::error('Lernpfad nicht gefunden.', 404);

        $this->db->execute(
            "UPDATE ai_learning_path_items SET completed = 1, completed_at = NOW() WHERE learning_path_id = ? AND video_id = ?",
            [$id, $videoId]
        );
        $stats = $this->db->queryOne(
            "SELECT COUNT(*) as total, SUM(completed) as done FROM ai_learning_path_items WHERE learning_path_id = ?", [$id]
        );
        $pct = (int)$stats->total > 0 ? round((int)$stats->done / (int)$stats->total * 100) : 0;
        Response::success(['progress_pct' => $pct, 'all_done' => $pct >= 100]);
    }

    /** GET /api/learning-paths/next-step — Dashboard Widget: n\u00e4chster Schritt */
    public function nextStep(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid($user);

        // 1) Aktiver gekaufter Lernpfad mit unfertigen Videos
        $active = $this->db->queryOne(
            "SELECT lp.id, lp.title, li.video_id, cv.title as video_title,
                    cv.thumbnail_url, cv.video_url, c.title as course_title
             FROM ai_learning_paths lp
             JOIN ai_learning_path_items li ON li.learning_path_id = lp.id AND li.completed = 0
             JOIN course_videos cv ON cv.id = li.video_id
             JOIN courses c ON c.id = li.course_id
             WHERE lp.webapp_id = ? AND lp.user_id = ? AND lp.status = 'purchased'
             ORDER BY lp.created_at DESC, li.sort_order ASC LIMIT 1",
            [$wid, $user->sub]
        );
        if ($active) {
            Response::success([
                'type' => 'learning_path',
                'path_id' => (int)$active->id, 'path_title' => $active->title,
                'video_id' => (int)$active->video_id,
                'video_title' => $active->video_title,
                'thumbnail_url' => $active->thumbnail_url,
                'course_title' => $active->course_title,
            ]);
            return;
        }

        // 2) Vorgeschlagener Lernpfad (noch nicht gekauft)
        $proposed = $this->db->queryOne(
            "SELECT id, title, description, price_cents FROM ai_learning_paths
             WHERE webapp_id = ? AND user_id = ? AND status = 'proposed'
             ORDER BY created_at DESC LIMIT 1",
            [$wid, $user->sub]
        );
        if ($proposed) {
            Response::success([
                'type' => 'proposed_path',
                'path_id' => (int)$proposed->id, 'path_title' => $proposed->title,
                'description' => $proposed->description,
                'price_cents' => (int)$proposed->price_cents,
            ]);
            return;
        }

        // 3) Fallback: LearningPathService
        $svc = new \Glulando\Services\LearningPathService();
        $next = $svc->getNextStep($wid, $user->sub);
        Response::success($next ? array_merge(['type' => 'course_step'], $next) : null);
    }

    /** GET /api/learning-paths/settings — Admin: Bundle-Settings */
    public function getSettings(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid($user);
        $s = $this->db->queryOne("SELECT * FROM ai_bundle_settings WHERE webapp_id = ?", [$wid]);
        if (!$s) {
            $this->db->insert("INSERT INTO ai_bundle_settings (webapp_id) VALUES (?)", [$wid]);
            $s = $this->db->queryOne("SELECT * FROM ai_bundle_settings WHERE webapp_id = ?", [$wid]);
        }
        Response::success(['settings' => $s]);
    }

    /** POST /api/learning-paths/settings — Admin: Bundle-Settings speichern */
    public function saveSettings(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $this->db->execute(
            "INSERT INTO ai_bundle_settings (webapp_id, enabled, price_per_video_cents, bundle_discount_pct, min_price_cents, max_price_cents, auto_approve)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE enabled=VALUES(enabled), price_per_video_cents=VALUES(price_per_video_cents),
             bundle_discount_pct=VALUES(bundle_discount_pct), min_price_cents=VALUES(min_price_cents),
             max_price_cents=VALUES(max_price_cents), auto_approve=VALUES(auto_approve)",
            [$wid, (int)($input['enabled'] ?? 1), (int)($input['price_per_video_cents'] ?? 500),
             (int)($input['bundle_discount_pct'] ?? 15), (int)($input['min_price_cents'] ?? 900),
             (int)($input['max_price_cents'] ?? 4900), (int)($input['auto_approve'] ?? 1)]
        );
        Response::success(null, 'Einstellungen gespeichert.');
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function wid(object $user): int
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if ($wid) return (int)$wid;
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        return (int)$w->id;
    }
}
