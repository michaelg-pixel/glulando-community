<?php
/**
 * glulando.de — Course Controller v4.5
 * v4.5: + Auto-Sync mit product_catalog via ProductCatalogSyncService
 *       (Kurs erstellen/updaten/loeschen → Catalog-Eintrag wird automatisch
 *        erstellt/aktualisiert/deaktiviert; KI-Anreicherung laeuft im Cron)
 * v4.4: description wird an CourseRewardSync uebergeben
 *       (Reward zeigt jetzt die Kurs-Beschreibung statt generischen Text)
 * v4.3: Auto-Sync mit gamification_rewards via CourseRewardSync
 *       (Kurs mit Punkten → erscheint automatisch unter Rewards einlösbar)
 * v4.2: show() try-catch + Error-Logging + video_ids stripped (nur URL/Title)
 *       Verhindert stille 500-Fehler bei grossen Transcript-Payloads
 * v4.1: FIX show() — Response unter 'course' key + modules laden
 * v4.0: Komplett neu aufgebaut nach Merge-Verlust
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CourseRewardSync;
use Glulando\Services\ProductCatalogSyncService;

class CourseController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ========== INDEX (Admin + Member) ==========

    public function index(array $params = []): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $isAdmin = in_array($user->role ?? '', ['admin', 'superadmin', 'customer_admin']);

        if ($isAdmin) {
            $courses = $this->db->query(
                "SELECT c.*, (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) AS video_count
                 FROM courses c WHERE c.webapp_id = ? ORDER BY c.sort_order ASC, c.created_at DESC",
                [$webapp->id]
            );
        } else {
            $courses = $this->db->query(
                "SELECT c.*, (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) AS video_count
                 FROM courses c WHERE c.webapp_id = ? AND c.status = 'published' ORDER BY c.sort_order ASC",
                [$webapp->id]
            );
        }

        $items = array_map(fn($c) => $this->formatCourse($c, $isAdmin), $courses ?: []);
        Response::success(['courses' => $items, 'count' => count($items)]);
    }

    // ========== SHOW ==========

    public function show(array $params = []): void
    {
        try {
            $user    = $this->getAuthUser();
            $webapp  = $this->getWebApp($user);
            $courseId = (int)($params['id'] ?? 0);
            $isAdmin = in_array($user->role ?? '', ['admin', 'superadmin', 'customer_admin']);

            $course = $this->db->queryOne(
                "SELECT c.*, (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) AS video_count
                 FROM courses c WHERE c.id = ? AND c.webapp_id = ?",
                [$courseId, $webapp->id]
            );
            if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

            $videos = $this->db->query(
                "SELECT id, course_id, module_id, title, description, video_url, thumbnail_url,
                        duration_seconds, sort_order, is_free_preview, drip_days,
                        subtitle_vtt_url, summary
                 FROM course_videos WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
                [$courseId]
            );

            $progress = [];
            if (!$isAdmin) {
                $rows = $this->db->query(
                    "SELECT video_id, completed, progress_percent, last_position
                     FROM course_progress WHERE course_id = ? AND user_id = ?",
                    [$courseId, $user->sub]
                );
                foreach ($rows ?: [] as $r) {
                    $progress[$r->video_id] = [
                        'completed' => (bool)$r->completed,
                        'progress'  => (int)$r->progress_percent,
                        'position'  => (int)$r->last_position,
                    ];
                }
            }

            $videoList = array_map(fn($v) => [
                'id'               => $v->id,
                'title'            => $v->title ?? '',
                'description'      => $v->description ?? '',
                'video_url'        => $v->video_url ?? '',
                'thumbnail_url'    => $v->thumbnail_url ?? null,
                'duration_seconds' => (int)($v->duration_seconds ?? 0),
                'sort_order'       => (int)($v->sort_order ?? 0),
                'is_free_preview'  => (bool)($v->is_free_preview ?? false),
                'subtitle_vtt_url' => $v->subtitle_vtt_url ?? null,
                'summary'          => $v->summary ?? null,
                'module_id'        => $v->module_id ?? null,
                'drip_days'        => (int)($v->drip_days ?? 0),
                'progress'         => $progress[$v->id] ?? null,
            ], $videos ?: []);

            $courseData = $this->formatCourse($course, $isAdmin);

            $modules = [];
            $moduleRows = $this->db->query(
                "SELECT id, title, description, sort_order, drip_type, drip_days
                 FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC",
                [$courseId]
            );
            foreach ($moduleRows ?: [] as $m) {
                $lessons = array_values(array_filter(
                    $videoList,
                    fn($v) => (int)($v['module_id'] ?? 0) === (int)$m->id
                ));
                $modules[] = [
                    'id'          => $m->id,
                    'title'       => $m->title ?? '',
                    'description' => $m->description ?? '',
                    'sort_order'  => (int)($m->sort_order ?? 0),
                    'drip_type'   => $m->drip_type ?? 'immediate',
                    'drip_days'   => (int)($m->drip_days ?? 0),
                    'lessons'     => $lessons,
                ];
            }

            $rawIds = [];
            try {
                $decoded = json_decode($course->video_ids ?? '[]', true);
                if (is_array($decoded)) {
                    $rawIds = array_map(fn($v) => [
                        'title'           => $v['title'] ?? '',
                        'video_url'       => $v['video_url'] ?? '',
                        'module_title'    => $v['module_title'] ?? '',
                        'is_free_preview' => (bool)($v['is_free_preview'] ?? false),
                    ], $decoded);
                }
            } catch (\Throwable $e) {
                error_log('[CourseController::show] video_ids decode error: ' . $e->getMessage());
            }

            Response::success([
                'course'    => $courseData,
                'videos'    => $videoList,
                'modules'   => $modules,
                'video_ids' => $rawIds,
            ]);

        } catch (\Throwable $e) {
            error_log('[CourseController::show] EXCEPTION id=' . ($params['id'] ?? '?') . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            Response::error('Kurs konnte nicht geladen werden.', 500);
        }
    }

    // ========== CREATE ==========

    public function create(array $params = []): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $title = trim($input['title'] ?? '');
        if (empty($title)) { Response::error('Titel ist erforderlich.', 422); return; }

        $videoIds = $input['video_ids'] ?? [];
        if (!is_array($videoIds)) $videoIds = [];
        $points = (int)($input['gamification_points'] ?? 0);
        $thumbnail = $input['thumbnail_url'] ?? null;
        $status = $input['status'] ?? 'draft';
        $description = $input['description'] ?? '';

        $courseId = $this->db->insert(
            "INSERT INTO courses (webapp_id, title, description, thumbnail_url, video_ids, access_level, category, sort_order, status, gamification_points, price, payment_provider, stripe_price_id, digistore_product_id, lemonsqueezy_variant_id, razorpay_plan_id, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$webapp->id, $title, $description, $thumbnail,
             json_encode($videoIds), $input['access_level'] ?? 'member', $input['category'] ?? null,
             $input['sort_order'] ?? 0, $status, $points,
             !empty($input['price']) ? (float)$input['price'] : null,
             $input['payment_provider'] ?? 'none', $input['stripe_price_id'] ?? null,
             $input['digistore_product_id'] ?? null, $input['lemonsqueezy_variant_id'] ?? null,
             $input['razorpay_plan_id'] ?? null, $user->sub]
        );

        $this->saveVideosRelational((int)$courseId, $videoIds);

        if (empty(trim($thumbnail ?? ''))) {
            try { \Glulando\Services\CourseBoxCoverService::generateForCourse((int)$courseId); }
            catch (\Exception $e) { error_log("Auto-cover: " . $e->getMessage()); }
        }

        // Auto-Sync: Reward + Catalog
        $this->syncReward((int)$courseId, $webapp->id, $points, $title, $thumbnail, $status, $description);
        $this->syncCatalog((int)$courseId);

        Response::success(['id' => $courseId, 'title' => $title], 'Kurs erstellt.', 201);
    }

    // ========== UPDATE ==========

    public function update(array $params = []): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $courseId = (int)($params['id'] ?? 0);

        $course = $this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webapp->id]);
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

        $allowed = ['title','description','thumbnail_url','access_level','category','sort_order','status',
                     'gamification_points','price','payment_provider','stripe_price_id',
                     'digistore_product_id','lemonsqueezy_variant_id','razorpay_plan_id',
                     'niche','target_audience','course_goal','free_preview_count'];
        $fields = []; $values = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $input)) { $fields[] = "{$f} = ?"; $values[] = $input[$f]; }
        }
        if (array_key_exists('video_ids', $input)) {
            $vids = is_array($input['video_ids']) ? $input['video_ids'] : [];
            $fields[] = "video_ids = ?";
            $values[] = json_encode($vids);
            $this->saveVideosRelational($courseId, $vids);
        }

        if (!empty($fields)) {
            $values[] = $courseId;
            $this->db->execute("UPDATE courses SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        }

        $fresh = $this->db->queryOne(
            "SELECT title, description, gamification_points, thumbnail_url, status FROM courses WHERE id = ?",
            [$courseId]
        );
        if ($fresh) {
            $this->syncReward(
                $courseId, $webapp->id,
                (int)($fresh->gamification_points ?? 0),
                $fresh->title ?? '',
                $fresh->thumbnail_url ?? null,
                $fresh->status ?? 'draft',
                $fresh->description ?? ''
            );
        }
        $this->syncCatalog($courseId);

        Response::success(null, 'Kurs aktualisiert.');
    }

    // ========== DELETE ==========

    public function delete(array $params = []): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $courseId = (int)($params['id'] ?? 0);
        $course = $this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webapp->id]);
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

        // Reward + Catalog deaktivieren BEVOR Kurs geloescht wird
        $this->syncReward($courseId, $webapp->id, 0, '', null, 'draft', '');
        try { (new ProductCatalogSyncService())->unsyncCourse($courseId, (int)$webapp->id); }
        catch (\Throwable $e) { error_log('[CourseController::delete] Catalog unsync: ' . $e->getMessage()); }

        $this->db->execute("DELETE FROM course_videos WHERE course_id = ?", [$courseId]);
        $this->db->execute("DELETE FROM course_progress WHERE course_id = ?", [$courseId]);
        $this->db->execute("DELETE FROM courses WHERE id = ?", [$courseId]);
        Response::success(null, 'Kurs geloescht.');
    }

    // ========== MEMBER: Progress ==========

    public function saveProgress(array $params = []): void
    {
        $user = $this->getAuthUser();
        $input = $this->getJsonInput();
        $courseId = (int)($params['id'] ?? 0);
        $videoId = (int)($input['video_id'] ?? 0);
        $position = (int)($input['position'] ?? 0);
        $percent = min(100, max(0, (int)($input['progress_percent'] ?? 0)));
        if (!$videoId) { Response::error('video_id fehlt.', 422); return; }

        $this->db->execute(
            "INSERT INTO course_progress (course_id, user_id, video_id, last_position, progress_percent, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE last_position = VALUES(last_position), progress_percent = VALUES(progress_percent), updated_at = NOW()",
            [$courseId, $user->sub, $videoId, $position, $percent]
        );
        Response::success(['saved' => true]);
    }

    public function completeVideo(array $params = []): void
    {
        $user = $this->getAuthUser();
        $input = $this->getJsonInput();
        $courseId = (int)($params['id'] ?? 0);
        $videoId = (int)($input['video_id'] ?? 0);
        if (!$videoId) { Response::error('video_id fehlt.', 422); return; }

        $this->db->execute(
            "INSERT INTO course_progress (course_id, user_id, video_id, completed, progress_percent, updated_at)
             VALUES (?, ?, ?, 1, 100, NOW())
             ON DUPLICATE KEY UPDATE completed = 1, progress_percent = 100, updated_at = NOW()",
            [$courseId, $user->sub, $videoId]
        );
        Response::success(['completed' => true]);
    }

    public function myProgress(array $params = []): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $rows = $this->db->query(
            "SELECT cp.course_id, c.title, COUNT(cp.id) as watched, SUM(cp.completed) as done,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as total
             FROM course_progress cp JOIN courses c ON c.id = cp.course_id
             WHERE cp.user_id = ? AND c.webapp_id = ? GROUP BY cp.course_id",
            [$user->sub, $webapp->id]
        );
        Response::success(['progress' => $rows ?: []]);
    }

    // ========== HELPERS ==========

    private function syncReward(int $courseId, int $webappId, int $points, string $title, ?string $thumbnail, string $status, string $description = ''): void
    {
        try {
            $effectivePoints = ($points > 0 && $status === 'published') ? $points : 0;
            CourseRewardSync::sync($webappId, $courseId, $effectivePoints, $title, $thumbnail, $description);
        } catch (\Throwable $e) {
            error_log('[CourseController::syncReward] ' . $e->getMessage());
        }
    }

    /**
     * Auto-Sync mit product_catalog. KI-Felder werden im Cron befuellt
     * (siehe ProductCatalogSyncService::enrichPending()).
     */
    private function syncCatalog(int $courseId): void
    {
        try { (new ProductCatalogSyncService())->syncCourse($courseId); }
        catch (\Throwable $e) { error_log('[CourseController::syncCatalog] ' . $e->getMessage()); }
    }

    private function saveVideosRelational(int $courseId, array $videos): void
    {
        if (empty($videos)) return;
        foreach ($videos as $i => $v) {
            if (is_string($v)) $v = ['title' => "Lektion " . ($i + 1), 'video_url' => $v];
            if (!is_array($v) || empty($v['video_url'] ?? '')) continue;
            $existing = null;
            if (!empty($v['id'])) {
                $existing = $this->db->queryOne("SELECT id FROM course_videos WHERE id = ? AND course_id = ?", [$v['id'], $courseId]);
            }
            if ($existing) {
                $this->db->execute(
                    "UPDATE course_videos SET title = ?, video_url = ?, description = ?, is_free_preview = ?, sort_order = ? WHERE id = ?",
                    [$v['title'] ?? '', $v['video_url'] ?? '', $v['description'] ?? '', (int)($v['is_free_preview'] ?? 0), $i, $existing->id]
                );
            } else {
                $this->db->insert(
                    "INSERT INTO course_videos (course_id, title, video_url, description, is_free_preview, sort_order, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, NOW())",
                    [$courseId, $v['title'] ?? "Lektion " . ($i + 1), $v['video_url'] ?? '', $v['description'] ?? '', (int)($v['is_free_preview'] ?? 0), $i]
                );
            }
        }
    }

    private function formatCourse(object $c, bool $admin = false): array
    {
        $data = [
            'id'          => $c->id,
            'title'       => $c->title ?? '',
            'description' => $c->description ?? '',
            'thumbnail_url' => $c->thumbnail_url ?? null,
            'access_level'  => $c->access_level ?? 'member',
            'category'      => $c->category ?? null,
            'status'        => $c->status ?? 'draft',
            'video_count'   => (int)($c->video_count ?? 0),
            'sort_order'    => (int)($c->sort_order ?? 0),
            'created_at'    => $c->created_at ?? null,
        ];
        if ($admin) {
            $data['gamification_points'] = (int)($c->gamification_points ?? 0);
            $data['price']               = isset($c->price) && $c->price ? (float)$c->price : null;
            $data['payment_provider']    = $c->payment_provider ?? 'none';
            $data['stripe_price_id']     = $c->stripe_price_id ?? null;
            $data['digistore_product_id'] = $c->digistore_product_id ?? null;
            $data['generation_status']   = $c->generation_status ?? 'draft';
            $data['niche']               = $c->niche ?? null;
            $data['target_audience']     = $c->target_audience ?? null;
        }
        return $data;
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function getWebApp(object $user): object
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if ($wid) {
            $w = $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$wid]);
            if ($w) return $w;
        }
        $w = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $w;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
