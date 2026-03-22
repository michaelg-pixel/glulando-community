<?php
/**
 * glulando — Bubble Enhanced Features Routes v1.1
 * v1.1: BubbleCreditGuard statt CreditService direkt (hasEnough/consume Fix)
 * Routes fuer: Habits, Escalations, Weekly Reports, Vision, Context, Preview
 */

use Glulando\Controllers\HabitController;
use Glulando\Controllers\EscalationController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {

    // ── MEMBER: Habits ──
    $router->group('/api/v1/member', function ($r) {
        $r->get('/habits', [HabitController::class, 'index']);
        $r->post('/habits', [HabitController::class, 'create']);
        $r->patch('/habits/{id}', [HabitController::class, 'update']);
        $r->delete('/habits/{id}', [HabitController::class, 'destroy']);
        $r->post('/habits/{id}/checkin', [HabitController::class, 'checkIn']);
        $r->get('/habits/{id}/stats', [HabitController::class, 'stats']);
        $r->get('/habits/{id}/checkins', [HabitController::class, 'checkins']);
    }, [new AuthMiddleware()]);

    // ── MEMBER: Agent Context ──
    $router->group('/api/v1/agent', function ($r) {
        $r->post('/context', function () {
            $user = $GLOBALS['auth_user'] ?? null;
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$user || !$wid) return \Glulando\Core\Response::error('Nicht autorisiert.', 401);

            $input = json_decode(file_get_contents('php://input'), true) ?: [];
            $key = $input['context_key'] ?? '';
            $value = $input['context_value'] ?? [];

            if (!$key || !is_array($value)) return \Glulando\Core\Response::error('context_key + context_value erforderlich.', 422);

            $service = new \Glulando\Services\AgentContextStackService();
            if (in_array($key, ['current_page', 'video_position', 'editor_state'])) {
                $service->pushFeatureContext($user->sub, $wid, array_merge($value, ['route' => $value['route'] ?? '']));
            } else {
                $session = new \Glulando\Services\SessionContextService();
                $session->set($user->sub, $wid, $key, $value, 7200);
            }

            \Glulando\Core\Response::success(null, 'ok');
        });

        $r->get('/chat/history', function () {
            $user = $GLOBALS['auth_user'] ?? null;
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$user || !$wid) return \Glulando\Core\Response::error('Nicht autorisiert.', 401);

            $mem = new \Glulando\Services\AgentMemoryService();
            $recent = $mem->getRecentMessages($user->sub, $wid, 50);
            \Glulando\Core\Response::success(['messages' => $recent]);
        });

        $r->delete('/chat/history', function () {
            $user = $GLOBALS['auth_user'] ?? null;
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$user || !$wid) return \Glulando\Core\Response::error('Nicht autorisiert.', 401);

            $mem = new \Glulando\Services\AgentMemoryService();
            $count = $mem->deleteUserHistory($user->sub, $wid);
            \Glulando\Core\Response::success(['deleted' => $count], 'Chat-Verlauf geloescht.');
        });

        // Agent Vision (Bild-Upload) — mit BubbleCreditGuard
        $r->post('/chat/image', function () {
            $user = $GLOBALS['auth_user'] ?? null;
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$user || !$wid) return \Glulando\Core\Response::error('Nicht autorisiert.', 401);

            $vision = new \Glulando\Services\AgentVisionService();

            $file = $_FILES['image'] ?? null;
            if (!$file) return \Glulando\Core\Response::error('Kein Bild erhalten.', 422);

            $upload = $vision->uploadImage($file, $wid);
            if (!$upload['success']) return \Glulando\Core\Response::error($upload['error'], 422);

            // Credit-Check via BubbleCreditGuard
            $guard = new \Glulando\Services\BubbleCreditGuard();
            if (!$guard->hasEnough($wid, 'bubble_vision_analyze')) {
                return \Glulando\Core\Response::error('Nicht genug Credits fuer Bildanalyse.', 402);
            }

            // Coach-Name laden
            $db = \Glulando\Core\Database::getInstance();
            $webapp = $db->queryOne("SELECT bubble_coach_name, name FROM webapps WHERE id = ?", [$wid]);
            $coachName = $webapp->bubble_coach_name ?? $webapp->name ?? 'Coach';

            // RAG-Kontext
            $ragContext = '';
            try {
                $rag = new \Glulando\Services\RagService();
                $ragContext = $rag->searchForPrompt($wid, $_POST['message'] ?? 'Bild analysieren', 3);
            } catch (\Throwable $e) {}

            $result = $vision->analyzeImage($upload['path'], $_POST['message'] ?? '', $wid, $coachName, $ragContext);

            if ($result['success']) {
                // Credits abziehen via Guard
                $guard->consume($wid, 'bubble_vision_analyze', 'Bubble Bild-Analyse');

                // Message speichern
                $mem = new \Glulando\Services\AgentMemoryService();
                $admin = $db->queryOne("SELECT user_id FROM webapps WHERE id = ?", [$wid]);
                $sessionId = $mem->getOrCreateBubbleSession($user->sub, $wid, $admin->user_id ?? 0);
                $mem->saveMessage($sessionId, $user->sub, '[Bild] ' . ($_POST['message'] ?? ''), false);
                $mem->saveMessage($sessionId, $admin->user_id ?? 0, $result['response'], true);

                \Glulando\Core\Response::success(['response' => $result['response']]);
            } else {
                \Glulando\Core\Response::error($result['error'] ?? 'Analyse fehlgeschlagen.', 502);
            }
        });
    }, [new AuthMiddleware()]);

    // ── ADMIN: Escalations ──
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/escalations', [EscalationController::class, 'index']);
        $r->get('/escalations/stats', [EscalationController::class, 'stats']);
        $r->get('/escalations/{id}', [EscalationController::class, 'detail']);
        $r->post('/escalations/{id}/respond', [EscalationController::class, 'respond']);
        $r->patch('/escalations/{id}/status', [EscalationController::class, 'updateStatus']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // ── ADMIN: Weekly Reports ──
    $router->group('/api/v1/admin/reports', function ($r) {
        $r->get('/weekly', function () {
            $user = $GLOBALS['auth_user'] ?? null;
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$user || !$wid) return \Glulando\Core\Response::error('Nicht autorisiert.', 401);

            $service = new \Glulando\Services\WeeklyReportService();
            $reports = $service->getReports($wid, 12);
            \Glulando\Core\Response::success(['reports' => $reports]);
        });

        $r->get('/weekly/{week}', function ($params) {
            $wid = $GLOBALS['webapp_id'] ?? null;
            $service = new \Glulando\Services\WeeklyReportService();
            $report = $service->getByWeek($wid, $params['week'] ?? '');
            if (!$report) return \Glulando\Core\Response::error('Report nicht gefunden.', 404);
            \Glulando\Core\Response::success(['report' => $report]);
        });

        $r->patch('/weekly/{id}', function ($params) {
            $wid = $GLOBALS['webapp_id'] ?? null;
            $service = new \Glulando\Services\WeeklyReportService();
            $service->markRead((int)($params['id'] ?? 0), $wid);
            \Glulando\Core\Response::success(null, 'Gelesen.');
        });
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // ── ADMIN: Bubble Preview ──
    $router->group('/api/v1/admin/bubble', function ($r) {
        $r->post('/preview-session', function () {
            $user = $GLOBALS['auth_user'] ?? null;
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$user || !$wid) return \Glulando\Core\Response::error('Nicht autorisiert.', 401);

            $mem = new \Glulando\Services\AgentMemoryService();
            $sessionId = $mem->getOrCreateBubbleSession($user->sub, $wid, $user->sub);
            \Glulando\Core\Response::success(['session_id' => $sessionId]);
        });

        $r->delete('/preview-data', function () {
            $user = $GLOBALS['auth_user'] ?? null;
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$user || !$wid) return \Glulando\Core\Response::error('Nicht autorisiert.', 401);

            $db = \Glulando\Core\Database::getInstance();
            $db->execute(
                "DELETE cm FROM coaching_messages cm
                 JOIN coaching_sessions cs ON cs.id = cm.session_id
                 WHERE cs.webapp_id = ? AND cs.session_type = 'bubble' AND cm.is_test_mode = 1",
                [$wid]
            );
            \Glulando\Core\Response::success(null, 'Test-Daten geloescht.');
        });
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
