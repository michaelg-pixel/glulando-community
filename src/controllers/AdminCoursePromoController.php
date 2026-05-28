<?php
/**
 * glulando.de — Admin Course Promo Controller v1.2
 * v1.2: FIX promoteCourse/promoteBundle landeten im ersten Space (oft QA/Event)
 *       und waren dort im Hauptfeed unsichtbar. Ohne expliziten space_id jetzt
 *       space_id=NULL (Hauptfeed) — identisch zum KI-Experten-Post.
 * v1.1: + promoteCourseByExpert / promoteBundleByExpert
 *       (KI-Experte erstellt organischen Empfehlungs-Post)
 * v1.0: Promote als Admin-Post
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;
use Glulando\Services\KiExpertCoursePromoService;

class AdminCoursePromoController
{
    private Database $db;
    private FeatureService $features;
    private const FEATURE_KEY = 'video_courses';

    public function __construct()
    {
        $this->db       = Database::getInstance();
        $this->features = new FeatureService();
    }

    // ─────────────────────────────────────────────
    // Admin-Post (eigene Identitaet)
    // ─────────────────────────────────────────────
    public function promoteCourse(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $uid = $this->uid();
        $id  = (int)($params['id'] ?? 0);

        $course = $this->db->queryOne(
            "SELECT id, title, slug, sales_headline, description, sales_bullets,
                    thumbnail_url, price, status
             FROM courses WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }
        if ($course->status !== 'published') {
            Response::error('Bitte erst den Kurs veroeffentlichen, dann promoten.', 422);
            return;
        }

        $in = $this->json();
        $content = trim((string)($in['content'] ?? ''))
            ?: $this->buildDefaultContent((string)$course->sales_headline, (string)$course->description, $course->sales_bullets);
        $spaceId = isset($in['space_id']) ? (int)$in['space_id'] : null;

        $postId = $this->createPost($wid, $uid, $content, 'course', (int)$course->id, $spaceId, (string)($course->thumbnail_url ?? ''));
        Response::success(['post_id' => $postId, 'slug' => $course->slug], 'Kurs als Feed-Post veroeffentlicht', 201);
    }

    public function promoteBundle(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $uid = $this->uid();
        $id  = (int)($params['id'] ?? 0);

        $bundle = $this->db->queryOne(
            "SELECT id, name AS title, slug, description, bundle_price AS price, active
             FROM course_bundles WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$bundle) { Response::error('Bundle nicht gefunden', 404); return; }
        if ((int)$bundle->active !== 1) {
            Response::error('Bitte erst das Bundle aktivieren, dann promoten.', 422);
            return;
        }

        $in = $this->json();
        $content = trim((string)($in['content'] ?? ''))
            ?: $this->buildDefaultContent((string)$bundle->title, (string)$bundle->description, null);
        $spaceId = isset($in['space_id']) ? (int)$in['space_id'] : null;

        $postId = $this->createPost($wid, $uid, $content, 'course_bundle', (int)$bundle->id, $spaceId, '');
        Response::success(['post_id' => $postId, 'slug' => $bundle->slug], 'Bundle als Feed-Post veroeffentlicht', 201);
    }

    // ─────────────────────────────────────────────
    // KI-Experte-Post (v1.1)
    // ─────────────────────────────────────────────
    public function promoteCourseByExpert(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);

        $course = $this->db->queryOne(
            "SELECT id, status FROM courses WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }
        if ($course->status !== 'published') {
            Response::error('Bitte erst den Kurs veroeffentlichen.', 422);
            return;
        }

        $svc = new KiExpertCoursePromoService();
        $res = $svc->promoteCourse($wid, (int)$course->id);
        if (isset($res['error'])) { Response::error($res['error'], 422); return; }
        Response::success($res, "KI-Experte \"{$res['expert_name']}\" hat den Kurs empfohlen", 201);
    }

    public function promoteBundleByExpert(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);

        $bundle = $this->db->queryOne(
            "SELECT id, active FROM course_bundles WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$bundle) { Response::error('Bundle nicht gefunden', 404); return; }
        if ((int)$bundle->active !== 1) {
            Response::error('Bitte erst das Bundle aktivieren.', 422);
            return;
        }

        $svc = new KiExpertCoursePromoService();
        $res = $svc->promoteBundle($wid, (int)$bundle->id);
        if (isset($res['error'])) { Response::error($res['error'], 422); return; }
        Response::success($res, "KI-Experte \"{$res['expert_name']}\" hat das Bundle empfohlen", 201);
    }

    // ─────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────
    private function createPost(int $wid, int $uid, string $content, string $linkedType, int $linkedId, ?int $spaceId, string $imageUrl): int
    {
        // Expliziter Space wird validiert. Ohne Space => Hauptfeed (space_id NULL),
        // identisch zum KI-Experten-Post. NICHT mehr blind den ersten Space waehlen
        // (war oft QA/Event und im Hauptfeed unsichtbar).
        if ($spaceId !== null) {
            $check = $this->db->queryOne(
                "SELECT id FROM community_spaces WHERE id = ? AND webapp_id = ?",
                [$spaceId, $wid]
            );
            if (!$check) { Response::error('Space nicht gefunden', 422); exit; }
        }

        return (int)$this->db->insert(
            "INSERT INTO posts
                (webapp_id, space_id, user_id, content, media_url, media_type, image_url,
                 linked_type, linked_id, is_ai_generated, moderation_status, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, NULL, 'none', ?, ?, ?, 0, 'approved', NOW(), NOW())",
            [$wid, $spaceId, $uid, $content, ($imageUrl ?: null), $linkedType, $linkedId]
        );
    }

    private function buildDefaultContent(string $headline, string $description, $bulletsJson): string
    {
        $parts = [];
        if ($headline !== '') $parts[] = $headline;
        if ($description !== '') {
            $short = mb_substr($description, 0, 200);
            if (mb_strlen($description) > 200) $short .= '...';
            $parts[] = $short;
        }
        $bullets = null;
        if (is_string($bulletsJson)) $bullets = json_decode($bulletsJson, true);
        elseif (is_array($bulletsJson)) $bullets = $bulletsJson;
        if (is_array($bullets) && !empty($bullets)) {
            $parts[] = "\nDas erwartet dich:";
            foreach (array_slice($bullets, 0, 5) as $b) {
                $parts[] = '✓ ' . trim((string)$b);
            }
        }
        return trim(implode("\n", $parts)) ?: 'Schau dir den neuen Kurs an!';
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
        $r = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$this->wid()]);
        $t = (int)($r->tenant_id ?? 0);
        if ($t <= 0) { Response::error('Tenant-Kontext fehlt', 400); exit; }
        return $t;
    }

    private function uid(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $id = $u->id ?? $u->sub ?? (is_array($u) ? ($u['id'] ?? $u['sub'] ?? 0) : 0);
        $id = (int)$id;
        if ($id <= 0) { Response::error('Auth fehlt', 401); exit; }
        return $id;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
