<?php
/**
 * glulando.de — Course Controller v6.0
 * v6.0: UMBAU auf course_modules + course_videos Tabellen
 *        Drip-Content (drip_type, drip_days) pro Modul
 *        Backward-compat: video_ids JSON wird parallel gepflegt
 * v5.5: + CourseRewardSync
 * v5.4: + ProductDeliveryService
 * v5.3: + MemberActivityHooks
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

    /* ═══════════════════════════════════════════════
     * INDEX — Alle Kurse listen
     * ═══════════════════════════════════════════════ */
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
            $cid = (int) $c->id;

            // Module + Videos aus relationalen Tabellen laden
            $moduleCount = (int) ($this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM course_modules WHERE course_id = ?", [$cid]
            )->cnt ?? 0);
            $videoCount = (int) ($this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM course_videos WHERE course_id = ?", [$cid]
            )->cnt ?? 0);

            // Fallback auf video_ids JSON wenn keine relationalen Daten
            if ($videoCount === 0) {
                $videoIds = json_decode($c->video_ids ?? '[]', true) ?: [];
                $videoCount = count($videoIds);
            }

            $completedCount = 0;
            if ($videoCount > 0) {
                $completed = $this->db->queryOne(
                    "SELECT COUNT(*) as cnt FROM course_progress WHERE user_id = ? AND course_id = ? AND completed = 1",
                    [$user->sub, $cid]
                );
                $completedCount = (int) $completed->cnt;
            }

            $hasAccess = $isAdmin || in_array($c->access_level, ['free', 'member']);
            if (!$hasAccess && in_array($cid, $unlockedCourseIds)) $hasAccess = true;
            if (!$hasAccess && in_array($cid, $enrolledCourseIds)) $hasAccess = true;

            $item = [
                'id' => $c->id, 'title' => $c->title, 'description' => $c->description,
                'thumbnail_url' => $c->thumbnail_url, 'access_level' => $c->access_level,
                'category' => $c->category ?? null, 'status' => $c->status,
                'video_count' => $videoCount, 'total_videos' => $videoCount,
                'module_count' => $moduleCount,
                'completed' => $completedCount,
                'progress_pct' => $videoCount > 0 ? round(($completedCount / $videoCount) * 100) : 0,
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

    /* ═══════════════════════════════════════════════
     * SHOW — Einzelnen Kurs mit Modulen + Videos
     * ═══════════════════════════════════════════════ */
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
            if ($delivery->hasAccess((int) $user->sub, $courseId, (int) $webapp->id)) $hasAccess = true;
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

        // ─── Module + Videos aus relationalen Tabellen laden ───
        $modules = $this->loadModulesRelational($courseId);
        $videos = [];
        $allLessons = [];

        if (!empty($modules)) {
            // Relationale Daten vorhanden
            foreach ($modules as $mod) {
                foreach ($mod['lessons'] as $l) {
                    $allLessons[] = $l;
                }
            }
        } else {
            // Fallback: video_ids JSON
            $videoIds = json_decode($course->video_ids ?? '[]', true) ?: [];
            $modules = [['id' => null, 'title' => 'Modul 1', 'description' => '', 'sort_order' => 0, 'drip_type' => 'immediate', 'drip_days' => 0, 'lessons' => []]];
            foreach ($videoIds as $i => $video) {
                $l = [
                    'id' => null,
                    'video_id' => is_array($video) ? ($video['id'] ?? "v{$i}") : "v{$i}",
                    'title' => is_array($video) ? ($video['title'] ?? "Lektion " . ($i + 1)) : "Lektion " . ($i + 1),
                    'video_url' => is_array($video) ? ($video['video_url'] ?? $video['url'] ?? '') : $video,
                    'is_free_preview' => is_array($video) ? ($video['is_free_preview'] ?? false) : false,
                    'summary' => is_array($video) ? ($video['summary'] ?? '') : '',
                    'transcript' => is_array($video) ? ($video['transcript'] ?? '') : '',
                    'sort_order' => $i,
                    'drip_days' => 0,
                ];
                $modules[0]['lessons'][] = $l;
                $allLessons[] = $l;
            }
        }

        // Drip-Freischaltung prüfen fuer Members
        $enrollment = null;
        if (!$isAdmin) {
            $enrollment = $this->db->queryOne(
                "SELECT created_at FROM course_enrollments WHERE user_id = ? AND course_id = ? AND webapp_id = ? LIMIT 1",
                [$user->sub, $courseId, $webapp->id]
            );
        }

        // Drip-Status pro Modul berechnen
        foreach ($modules as &$mod) {
            $mod['is_locked'] = false;
            $mod['unlock_info'] = null;
            if (!$isAdmin && $mod['drip_type'] !== 'immediate' && $mod['drip_days'] > 0) {
                $mod['is_locked'] = true; // Default: gesperrt
                if ($enrollment) {
                    $enrollDate = new \DateTime($enrollment->created_at);
                    $now = new \DateTime();

                    if ($mod['drip_type'] === 'days_after_enrollment') {
                        $unlockDate = clone $enrollDate;
                        $unlockDate->modify("+{$mod['drip_days']} days");
                        if ($now >= $unlockDate) {
                            $mod['is_locked'] = false;
                        } else {
                            $mod['unlock_info'] = 'Verfuegbar ab ' . $unlockDate->format('d.m.Y');
                        }
                    } elseif ($mod['drip_type'] === 'days_after_previous') {
                        // Vereinfacht: Tage nach Enrollment + kumulierte drip_days vorheriger Module
                        $mod['unlock_info'] = "Verfuegbar {$mod['drip_days']} Tage nach dem vorherigen Modul";
                    }
                } else {
                    $mod['unlock_info'] = "Verfuegbar {$mod['drip_days']} Tage nach Anmeldung";
                }
            }
        }
        unset($mod);

        // Progress laden
        $progressRows = $this->db->query(
            "SELECT video_id, progress_seconds, completed, completed_at FROM course_progress WHERE user_id = ? AND course_id = ?",
            [$user->sub, $courseId]
        );
        $progressMap = [];
        foreach ($progressRows as $p) {
            $progressMap[$p->video_id] = [
                'seconds' => (int) $p->progress_seconds,
                'completed' => (bool) $p->completed,
                'completed_at' => $p->completed_at
            ];
        }

        // Videos-Array fuer Compat
        $flatVideos = [];
        foreach ($allLessons as $i => $l) {
            $vid = $l['video_id'] ?? ('v' . $i);
            $progress = $progressMap[$vid] ?? ['seconds' => 0, 'completed' => false, 'completed_at' => null];
            $flatVideos[] = [
                'id' => $vid,
                'title' => $l['title'],
                'url' => $l['video_url'],
                'video_url' => $l['video_url'],
                'position' => $i + 1,
                'is_free_preview' => (bool) ($l['is_free_preview'] ?? false),
                'summary' => $l['summary'] ?? '',
                'transcript' => $l['transcript'] ?? '',
                'progress' => $progress,
            ];
        }

        $completedCount = count(array_filter($flatVideos, fn($v) => $v['progress']['completed']));

        // Background-Transkription triggern falls noetig
        $needsTranscribe = false;
        foreach ($allLessons as $l) {
            if (!empty($l['video_url']) && empty($l['transcript'])) { $needsTranscribe = true; break; }
        }
        if ($needsTranscribe) $this->triggerBackgroundTranscribe($courseId);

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
            'modules' => $modules,
            'videos' => $flatVideos,
            'total_videos' => count($flatVideos),
            'completed' => $completedCount,
            'progress_pct' => count($flatVideos) > 0 ? round(($completedCount / count($flatVideos)) * 100) : 0,
        ]);
    }

    /* ═══════════════════════════════════════════════
     * CREATE — Neuen Kurs mit Modulen erstellen
     * ═══════════════════════════════════════════════ */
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
            [
                $webapp->id, $title, $input['description'] ?? '', $input['thumbnail_url'] ?? null,
                json_encode($videoIds), $input['access_level'] ?? 'member', $input['category'] ?? null,
                $input['sort_order'] ?? 0, $input['status'] ?? 'draft', $points,
                !empty($input['price']) ? (float) $input['price'] : null,
                $input['payment_provider'] ?? 'none',
                $input['stripe_price_id'] ?? null, $input['digistore_product_id'] ?? null,
                $user->sub
            ]
        );

        // Module + Videos in relationale Tabellen speichern
        $this->saveModulesRelational((int) $courseId, $input['modules'] ?? []);

        CourseRewardSync::sync($webapp->id, (int) $courseId, $points, $title, $input['thumbnail_url'] ?? null);
        Response::success(['id' => $courseId, 'title' => $title], 'Kurs erstellt.', 201);
        $this->triggerBackgroundTranscribe((int) $courseId);
    }

    /* ═══════════════════════════════════════════════
     * UPDATE — Kurs + Module aktualisieren
     * ═══════════════════════════════════════════════ */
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

        if (!empty($fields)) {
            $values[] = $courseId;
            $this->db->execute("UPDATE courses SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        }

        // Module + Videos in relationale Tabellen synchronisieren
        if (isset($input['modules']) && is_array($input['modules'])) {
            $this->saveModulesRelational($courseId, $input['modules']);
        }

        $points = isset($input['gamification_points']) ? (int) $input['gamification_points'] : (int) $course->gamification_points;
        $title = $input['title'] ?? $course->title;
        $thumb = $input['thumbnail_url'] ?? $course->thumbnail_url;
        CourseRewardSync::sync($webapp->id, $courseId, $points, $title, $thumb);

        Response::success(null, 'Kurs aktualisiert.');
        $this->triggerBackgroundTranscribe($courseId);
    }

    /* ═══════════════════════════════════════════════
     * RELATIONAL MODULE SAVE / LOAD
     * ═══════════════════════════════════════════════ */

    /**
     * Module + Videos in course_modules / course_videos speichern
     * Strategie: Delete + Re-Insert (einfach + sicher)
     */
    private function saveModulesRelational(int $courseId, array $modules): void
    {
        if (empty($modules)) return;

        // Alte Eintraege loeschen
        $this->db->execute("DELETE FROM course_videos WHERE course_id = ?", [$courseId]);
        $this->db->execute("DELETE FROM course_modules WHERE course_id = ?", [$courseId]);

        foreach ($modules as $mi => $mod) {
            $modTitle = trim($mod['title'] ?? "Modul " . ($mi + 1));
            $modDesc = $mod['description'] ?? '';
            $dripType = $mod['drip_type'] ?? 'immediate';
            $dripDays = (int) ($mod['drip_days'] ?? 0);

            // Validiere drip_type
            if (!in_array($dripType, ['immediate', 'days_after_enrollment', 'days_after_previous', 'fixed_date'])) {
                $dripType = 'immediate';
            }
            if ($dripType === 'immediate') $dripDays = 0;

            $moduleId = $this->db->insert(
                "INSERT INTO course_modules (course_id, title, description, sort_order, drip_type, drip_days) VALUES (?, ?, ?, ?, ?, ?)",
                [$courseId, $modTitle, $modDesc, $mi, $dripType, $dripDays]
            );

            $lessons = $mod['lessons'] ?? [];
            foreach ($lessons as $li => $lesson) {
                $lesTitle = trim($lesson['title'] ?? "Lektion " . ($li + 1));
                $videoUrl = $lesson['video_url'] ?? '';
                $isFree = !empty($lesson['is_free_preview']) ? 1 : 0;
                $lesDripDays = (int) ($lesson['drip_days'] ?? 0);

                $this->db->insert(
                    "INSERT INTO course_videos (course_id, module_id, title, video_url, sort_order, is_free_preview, drip_days) VALUES (?, ?, ?, ?, ?, ?, ?)",
                    [$courseId, (int) $moduleId, $lesTitle, $videoUrl, $li, $isFree, $lesDripDays]
                );
            }
        }
    }

    /**
     * Module + Videos aus relationalen Tabellen laden
     * @return array Module mit verschachtelten Lessons
     */
    private function loadModulesRelational(int $courseId): array
    {
        $dbModules = $this->db->query(
            "SELECT * FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC",
            [$courseId]
        );

        if (empty($dbModules)) return [];

        $dbVideos = $this->db->query(
            "SELECT * FROM course_videos WHERE course_id = ? ORDER BY module_id ASC, sort_order ASC",
            [$courseId]
        );

        // Videos nach module_id gruppieren
        $videosByModule = [];
        foreach ($dbVideos as $v) {
            $mid = (int) $v->module_id;
            $videosByModule[$mid][] = $v;
        }

        $modules = [];
        foreach ($dbModules as $m) {
            $mid = (int) $m->id;
            $lessons = [];
            foreach (($videosByModule[$mid] ?? []) as $v) {
                $lessons[] = [
                    'id' => (int) $v->id,
                    'video_id' => 'cv' . $v->id, // Prefix damit unique
                    'title' => $v->title,
                    'description' => $v->description ?? '',
                    'video_url' => $v->video_url ?? '',
                    'thumbnail_url' => $v->thumbnail_url ?? '',
                    'is_free_preview' => (bool) ($v->is_free_preview ?? false),
                    'summary' => '', // TODO: aus Transkript-Tabelle wenn noetig
                    'transcript' => '',
                    'sort_order' => (int) ($v->sort_order ?? 0),
                    'drip_days' => (int) ($v->drip_days ?? 0),
                    'duration_seconds' => (int) ($v->duration_seconds ?? 0),
                ];
            }
            $modules[] = [
                'id' => $mid,
                'title' => $m->title,
                'description' => $m->description ?? '',
                'sort_order' => (int) ($m->sort_order ?? 0),
                'drip_type' => $m->drip_type ?? 'immediate',
                'drip_days' => (int) ($m->drip_days ?? 0),
                'lessons' => $lessons,
            ];
        }

        return $modules;
    }

    /* ═══════════════════════════════════════════════
     * PROGRESS
     * ═══════════════════════════════════════════════ */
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

        // Gesamtfortschritt berechnen (aus relationaler Tabelle oder JSON)
        $totalVideos = (int) ($this->db->queryOne("SELECT COUNT(*) as cnt FROM course_videos WHERE course_id = ?", [$courseId])->cnt ?? 0);
        if ($totalVideos === 0) {
            $course = $this->db->queryOne("SELECT video_ids FROM courses WHERE id = ?", [$courseId]);
            $totalVideos = count(json_decode($course->video_ids ?? '[]', true) ?: []);
        }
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
            // Relationale Videos zaehlen, Fallback JSON
            $relCount = (int) ($this->db->queryOne("SELECT COUNT(*) as cnt FROM course_videos WHERE course_id = ?", [$c->id])->cnt ?? 0);
            $totalVideos = $relCount > 0 ? $relCount : count(json_decode($c->video_ids ?? '[]', true) ?: []);
            $completed = (int) $c->completed_videos;
            return ['course_id' => $c->id, 'title' => $c->title, 'thumbnail_url' => $c->thumbnail_url,
                'total_videos' => $totalVideos, 'completed' => $completed,
                'progress_pct' => $totalVideos > 0 ? round(($completed / $totalVideos) * 100) : 0];
        }, $courses);
        Response::success(['courses' => $items, 'count' => count($items)]);
    }

    /* ═══════════════════════════════════════════════
     * DELETE / TOGGLE
     * ═══════════════════════════════════════════════ */
    public function delete(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $courseId = (int) ($params['id'] ?? 0);
        $course = $this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webapp->id]);
        if (!$course) Response::error('Kurs nicht gefunden.', 404);
        $this->db->execute("DELETE FROM course_videos WHERE course_id = ?", [$courseId]);
        $this->db->execute("DELETE FROM course_modules WHERE course_id = ?", [$courseId]);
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

    /* ═══════════════════════════════════════════════
     * HELPERS
     * ═══════════════════════════════════════════════ */
    private function triggerBackgroundTranscribe(int $courseId): void
    {
        $scriptPath = dirname(__DIR__, 2) . '/scripts/auto-transcribe.php';
        if (!file_exists($scriptPath)) return;
        $lockFile = sys_get_temp_dir() . "/gl_transcribe_{$courseId}.lock";
        if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 300) return;
        touch($lockFile);
        $php = PHP_BINARY ?: '/usr/bin/php8.5';
        $cmd = sprintf('%s %s %d >> /var/log/php8.5-fpm-errors.log 2>&1 &',
            escapeshellarg($php), escapeshellarg($scriptPath), $courseId);
        exec($cmd);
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
