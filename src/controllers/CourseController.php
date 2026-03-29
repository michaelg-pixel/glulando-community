<?php
/**
 * glulando.de — Course Controller v5.5
 * v5.5: + CourseRewardSync — auto-create reward when gamification_points set
 * v5.4: + ProductDeliveryService — Kurs-Zugang via Kauf (Enrollment-Check)
 * v5.3: + MemberActivityHooks — Kurs-Fortschritt als Memory speichern
 * v5.2: Background-Transkription via CLI exec (zuverlaessig)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MemberActivityHooks;
use Glulando\Services\ProductDeliveryService;
use Glulando\Services\CourseRewardSync;

class CourseController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin', 'customer_admin']);

        $courses = $isAdmin
            ? $this->db->query("SELECT * FROM courses WHERE webapp_id = ? ORDER BY sort_order ASC, created_at DESC", [$webapp->id])
            : $this->db->query("SELECT * FROM courses WHERE webapp_id = ? AND status = 'published' ORDER BY sort_order ASC, created_at DESC", [$webapp->id]);

        $unlockedCourseIds = [];
        $enrolledCourseIds = [];
        $courseRewards = [];
        if (!$isAdmin) {
            $redeemed = $this->db->query(
                "SELECT gr.reward_reference_id FROM gamification_redemptions grd
                 JOIN gamification_rewards gr ON gr.id = grd.reward_id
                 WHERE grd.user_id = ? AND grd.webapp_id = ? AND gr.reward_type = 'course'
                 AND gr.reward_reference_id IS NOT NULL", [$user->sub, $webapp->id]
            );
            foreach ($redeemed as $r) $unlockedCourseIds[] = (int) $r->reward_reference_id;
            $rewards = $this->db->query(
                "SELECT reward_reference_id, points_cost, title as reward_title, id as reward_id
                 FROM gamification_rewards WHERE webapp_id = ? AND reward_type = 'course' AND status = 'active'
                 AND reward_reference_id IS NOT NULL", [$webapp->id]
            );
            foreach ($rewards as $rw) $courseRewards[(int) $rw->reward_reference_id] = $rw;

            $delivery = new ProductDeliveryService();
            $enrolledCourseIds = $delivery->getEnrolledCourseIds((int) $user->sub, (int) $webapp->id);
        }

        // Member-Balance laden für Frontend
        $memberBalance = 0;
        if (!$isAdmin) {
            $bal = $this->db->queryOne(
                "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) as total
                 FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
                [$user->sub, $webapp->id]
            );
            $memberBalance = (int) $bal->total;
        }

        $items = [];
        foreach ($courses as $c) {
            $videoIds = json_decode($c->video_ids ?? '[]', true) ?: [];
            $totalVideos = count($videoIds);
            $completedCount = 0;
            if ($totalVideos > 0) {
                $completed = $this->db->queryOne("SELECT COUNT(*) as cnt FROM course_progress WHERE user_id = ? AND course_id = ? AND completed = 1", [$user->sub, $c->id]);
                $completedCount = (int) $completed->cnt;
            }
            $cid = (int) $c->id;
            $hasAccess = $isAdmin || in_array($c->access_level, ['free', 'member']);
            if (!$hasAccess && in_array($cid, $unlockedCourseIds)) $hasAccess = true;
            if (!$hasAccess && in_array($cid, $enrolledCourseIds)) $hasAccess = true;

            $item = [
                'id' => $c->id, 'title' => $c->title, 'description' => $c->description,
                'thumbnail_url' => $c->thumbnail_url, 'access_level' => $c->access_level,
                'category' => $c->category ?? null, 'status' => $c->status,
                'video_ids' => $videoIds, 'video_count' => $totalVideos, 'total_videos' => $totalVideos,
                'completed' => $completedCount,
                'progress_pct' => $totalVideos > 0 ? round(($completedCount / $totalVideos) * 100) : 0,
                'sort_order' => (int) ($c->sort_order ?? 0), 'created_at' => $c->created_at,
                'has_access' => $hasAccess,
                'unlocked_via_reward' => in_array($cid, $unlockedCourseIds),
                'unlocked_via_purchase' => in_array($cid, $enrolledCourseIds),
                'gamification_points' => (int) ($c->gamification_points ?? 0),
                'price' => $c->price ? (float) $c->price : null,
                'payment_provider' => $c->payment_provider ?? 'none',
                'stripe_price_id' => $c->stripe_price_id ?? null,
                'digistore_product_id' => $c->digistore_product_id ?? null,
            ];
            if (!$hasAccess && isset($courseRewards[$cid])) {
                $item['reward_points_cost'] = (int) $courseRewards[$cid]->points_cost;
                $item['reward_id'] = (int) $courseRewards[$cid]->reward_id;
            }
            $items[] = $item;
        }
        Response::success(['courses' => $items, 'count' => count($items), 'member_balance' => $memberBalance]);
    }

    public function show(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $courseId = (int) ($params['id'] ?? 0);

        $course = $this->db->queryOne("SELECT * FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webapp->id]);
        if (!$course) Response::error('Kurs nicht gefunden.', 404);

        $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin', 'customer_admin']);
        if (!$isAdmin && $course->status !== 'published') Response::error('Kurs nicht verfuegbar.', 403);

        $hasAccess = $isAdmin || in_array($course->access_level, ['free', 'member']);

        if (!$hasAccess) {
            $delivery = new ProductDeliveryService();
            if ($delivery->hasAccess((int) $user->sub, $courseId, (int) $webapp->id)) {
                $hasAccess = true;
            }
        }

        if (!$hasAccess) {
            $unlocked = $this->db->queryOne(
                "SELECT grd.id FROM gamification_redemptions grd JOIN gamification_rewards gr ON gr.id = grd.reward_id
                 WHERE grd.user_id = ? AND grd.webapp_id = ? AND gr.reward_type = 'course' AND gr.reward_reference_id = ?",
                [$user->sub, $webapp->id, $courseId]
            );
            if ($unlocked) $hasAccess = true;
        }
        if (!$hasAccess) {
            $reward = $this->db->queryOne("SELECT id, title, points_cost FROM gamification_rewards WHERE webapp_id = ? AND reward_type = 'course' AND reward_reference_id = ? AND status = 'active'", [$webapp->id, $courseId]);
            $bal = $this->db->queryOne(
                "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) as total
                 FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
                [$user->sub, $webapp->id]
            );
            Response::error('Kurs gesperrt.', 403, [
                'locked' => true,
                'reward' => $reward ? ['id' => $reward->id, 'title' => $reward->title, 'points_cost' => (int) $reward->points_cost] : null,
                'member_balance' => (int) $bal->total
            ]);
        }

        $videoIds = json_decode($course->video_ids ?? '[]', true) ?: [];

        $needsTranscribe = false;
        foreach ($videoIds as $v) {
            if (is_array($v) && !empty($v['video_url']) && empty($v['transcript'])) { $needsTranscribe = true; break; }
        }
        if ($needsTranscribe) {
            $this->triggerBackgroundTranscribe($courseId);
        }

        $progressRows = $this->db->query("SELECT video_id, progress_seconds, completed, completed_at FROM course_progress WHERE user_id = ? AND course_id = ?", [$user->sub, $courseId]);
        $progressMap = [];
        foreach ($progressRows as $p) $progressMap[$p->video_id] = ['seconds' => (int) $p->progress_seconds, 'completed' => (bool) $p->completed, 'completed_at' => $p->completed_at];

        $videos = [];
        foreach ($videoIds as $i => $video) {
            $videoId = is_array($video) ? ($video['id'] ?? "v{$i}") : "v{$i}";
            $videoUrl = is_array($video) ? ($video['video_url'] ?? $video['url'] ?? $video) : $video;
            $videoTitle = is_array($video) ? ($video['title'] ?? "Lektion " . ($i + 1)) : "Lektion " . ($i + 1);
            $isFreePreview = is_array($video) ? ($video['is_free_preview'] ?? false) : false;
            $progress = $progressMap[$videoId] ?? ['seconds' => 0, 'completed' => false, 'completed_at' => null];
            $videos[] = ['id' => $videoId, 'title' => $videoTitle, 'url' => $videoUrl, 'video_url' => $videoUrl, 'position' => $i + 1, 'is_free_preview' => (bool) $isFreePreview, 'progress' => $progress];
        }

        $completedCount = count(array_filter($videos, fn($v) => $v['progress']['completed']));
        Response::success([
            'course' => [
                'id' => $course->id, 'title' => $course->title, 'description' => $course->description,
                'thumbnail_url' => $course->thumbnail_url, 'access_level' => $course->access_level,
                'category' => $course->category ?? null, 'status' => $course->status,
                'created_at' => $course->created_at,
                'gamification_points' => (int) ($course->gamification_points ?? 0),
                'price' => $course->price ? (float) $course->price : null,
                'payment_provider' => $course->payment_provider ?? 'none',
                'stripe_price_id' => $course->stripe_price_id ?? null,
                'digistore_product_id' => $course->digistore_product_id ?? null,
            ],
            'videos' => $videos, 'total_videos' => count($videos),
            'completed' => $completedCount,
            'progress_pct' => count($videos) > 0 ? round(($completedCount / count($videos)) * 100) : 0,
        ]);
    }

    public function saveProgress(array $params): void
    {
        $user = $this->getAuthUser();
        $input = $this->getJsonInput();
        $courseId = (int) ($params['id'] ?? 0);
        $videoId = $input['video_id'] ?? '';
        $seconds = max(0, (int) ($input['seconds'] ?? 0));
        if (empty($videoId)) Response::error('video_id ist erforderlich.', 422);
        $existing = $this->db->queryOne("SELECT id FROM course_progress WHERE user_id = ? AND course_id = ? AND video_id = ?", [$user->sub, $courseId, $videoId]);
        if ($existing) $this->db->execute("UPDATE course_progress SET progress_seconds = ? WHERE id = ?", [$seconds, $existing->id]);
        else $this->db->insert("INSERT INTO course_progress (user_id, course_id, video_id, progress_seconds, completed) VALUES (?, ?, ?, ?, 0)", [$user->sub, $courseId, $videoId, $seconds]);
        Response::success(['video_id' => $videoId, 'seconds' => $seconds], 'Fortschritt gespeichert.');
    }

    public function completeVideo(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $courseId = (int) ($params['id'] ?? 0);
        $videoId = $input['video_id'] ?? '';
        if (empty($videoId)) Response::error('video_id ist erforderlich.', 422);
        $existing = $this->db->queryOne("SELECT id FROM course_progress WHERE user_id = ? AND course_id = ? AND video_id = ?", [$user->sub, $courseId, $videoId]);
        if ($existing) $this->db->execute("UPDATE course_progress SET completed = 1, completed_at = NOW() WHERE id = ?", [$existing->id]);
        else $this->db->insert("INSERT INTO course_progress (user_id, course_id, video_id, progress_seconds, completed, completed_at) VALUES (?, ?, ?, 0, 1, NOW())", [$user->sub, $courseId, $videoId]);
        $course = $this->db->queryOne("SELECT video_ids FROM courses WHERE id = ?", [$courseId]);
        $totalVideos = count(json_decode($course->video_ids ?? '[]', true) ?: []);
        $completedCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM course_progress WHERE user_id = ? AND course_id = ? AND completed = 1", [$user->sub, $courseId]);
        $pct = $totalVideos > 0 ? round(((int) $completedCount->cnt / $totalVideos) * 100) : 0;
        $allDone = (int) $completedCount->cnt >= $totalVideos;

        MemberActivityHooks::onVideoCompleted($user->sub, $webapp->id, $courseId);

        Response::success(['video_id' => $videoId, 'completed' => true, 'progress_pct' => $pct, 'course_done' => $allDone], $allDone ? '&#127881; Kurs abgeschlossen!' : 'Video abgeschlossen.');
    }

    public function myProgress(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $courses = $this->db->query(
            "SELECT c.id, c.title, c.thumbnail_url, c.video_ids,
                    COUNT(cp.id) as started_videos, SUM(CASE WHEN cp.completed = 1 THEN 1 ELSE 0 END) as completed_videos
             FROM courses c LEFT JOIN course_progress cp ON cp.course_id = c.id AND cp.user_id = ?
             WHERE c.webapp_id = ? AND c.status = 'published' GROUP BY c.id HAVING started_videos > 0
             ORDER BY MAX(cp.completed_at) DESC", [$user->sub, $webapp->id]
        );
        $items = array_map(function ($c) {
            $totalVideos = count(json_decode($c->video_ids ?? '[]', true) ?: []);
            $completed = (int) $c->completed_videos;
            return ['course_id' => $c->id, 'title' => $c->title, 'thumbnail_url' => $c->thumbnail_url,
                'total_videos' => $totalVideos, 'completed' => $completed,
                'progress_pct' => $totalVideos > 0 ? round(($completed / $totalVideos) * 100) : 0];
        }, $courses);
        Response::success(['courses' => $items, 'count' => count($items)]);
    }

    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $title = trim($input['title'] ?? '');
        if (empty($title)) Response::error('Titel ist erforderlich.', 422);
        $videoIds = $input['video_ids'] ?? [];
        if (!is_array($videoIds)) $videoIds = [];
        $points = (int) ($input['gamification_points'] ?? 0);
        $courseId = $this->db->insert(
            "INSERT INTO courses (webapp_id, title, description, thumbnail_url, video_ids, access_level, category, sort_order, status, gamification_points, price, payment_provider, stripe_price_id, digistore_product_id, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$webapp->id, $title, $input['description'] ?? '', $input['thumbnail_url'] ?? null, json_encode($videoIds), $input['access_level'] ?? 'member', $input['category'] ?? null, $input['sort_order'] ?? 0, $input['status'] ?? 'draft', $points, !empty($input['price']) ? (float) $input['price'] : null, $input['payment_provider'] ?? 'none', $input['stripe_price_id'] ?? null, $input['digistore_product_id'] ?? null, $user->sub]
        );

        // v5.5: Auto-Reward-Sync
        CourseRewardSync::sync($webapp->id, (int) $courseId, $points, $title, $input['thumbnail_url'] ?? null);

        Response::success(['id' => $courseId, 'title' => $title], 'Kurs erstellt.', 201);
        $this->triggerBackgroundTranscribe((int) $courseId);
    }

    public function update(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $courseId = (int) ($params['id'] ?? 0);
        $course = $this->db->queryOne("SELECT * FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webapp->id]);
        if (!$course) Response::error('Kurs nicht gefunden.', 404);
        $fields = []; $values = [];
        foreach (['title', 'description', 'thumbnail_url', 'access_level', 'category', 'status', 'payment_provider', 'stripe_price_id', 'digistore_product_id'] as $field) {
            if (array_key_exists($field, $input)) { $fields[] = "{$field} = ?"; $values[] = $input[$field]; }
        }
        if (isset($input['sort_order'])) { $fields[] = "sort_order = ?"; $values[] = (int) $input['sort_order']; }
        if (isset($input['gamification_points'])) { $fields[] = "gamification_points = ?"; $values[] = (int) $input['gamification_points']; }
        if (array_key_exists('price', $input)) { $fields[] = "price = ?"; $values[] = !empty($input['price']) ? (float) $input['price'] : null; }
        if (isset($input['video_ids']) && is_array($input['video_ids'])) { $fields[] = "video_ids = ?"; $values[] = json_encode($input['video_ids']); }
        if (empty($fields)) Response::error('Keine Aenderungen.', 422);
        $values[] = $courseId;
        $this->db->execute("UPDATE courses SET " . implode(', ', $fields) . " WHERE id = ?", $values);

        // v5.5: Auto-Reward-Sync
        $points = isset($input['gamification_points']) ? (int) $input['gamification_points'] : (int) $course->gamification_points;
        $title = $input['title'] ?? $course->title;
        $thumb = $input['thumbnail_url'] ?? $course->thumbnail_url;
        CourseRewardSync::sync($webapp->id, $courseId, $points, $title, $thumb);

        Response::success(null, 'Kurs aktualisiert.');
        $this->triggerBackgroundTranscribe($courseId);
    }

    private function triggerBackgroundTranscribe(int $courseId): void
    {
        $scriptPath = dirname(__DIR__, 2) . '/scripts/auto-transcribe.php';
        if (!file_exists($scriptPath)) {
            error_log("AutoTranscribe: Script nicht gefunden: $scriptPath");
            return;
        }
        $lockFile = sys_get_temp_dir() . "/gl_transcribe_{$courseId}.lock";
        if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 300) {
            return;
        }
        touch($lockFile);

        $php = PHP_BINARY ?: '/usr/bin/php8.5';
        $cmd = sprintf('%s %s %d >> /var/log/php8.5-fpm-errors.log 2>&1 &',
            escapeshellarg($php), escapeshellarg($scriptPath), $courseId);
        exec($cmd);
    }

    public function delete(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $courseId = (int) ($params['id'] ?? 0);
        $course = $this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webapp->id]);
        if (!$course) Response::error('Kurs nicht gefunden.', 404);
        $this->db->execute("DELETE FROM course_progress WHERE course_id = ?", [$courseId]);
        $this->db->execute("DELETE FROM course_enrollments WHERE course_id = ? AND webapp_id = ?", [$courseId, $webapp->id]);
        $this->db->execute("DELETE FROM courses WHERE id = ?", [$courseId]);
        Response::success(null, 'Kurs geloescht.');
    }

    public function togglePublish(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $courseId = (int) ($params['id'] ?? 0);
        $course = $this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webapp->id]);
        if (!$course) Response::error('Kurs nicht gefunden.', 404);
        $newStatus = ($input['status'] ?? '') === 'published' ? 'published' : 'draft';
        $this->db->execute("UPDATE courses SET status = ? WHERE id = ?", [$newStatus, $courseId]);
        Response::success(['status' => $newStatus], $newStatus === 'published' ? 'Kurs veroeffentlicht.' : 'Kurs zurueckgezogen.');
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if ($webappId) {
            $webapp = $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$webappId]);
            if ($webapp) return $webapp;
        }
        $webapp = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$webapp) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
