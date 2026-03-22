<?php
/**
 * glulando — Bubble Intelligence Routes v1.0
 * Routes fuer: Feedback, Analytics, Knowledge Gaps, Cache Stats, Guard Stats, Scheduled Messages.
 */

use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {

    // ── MEMBER: Feedback ──
    $router->group('/api/v1/bubble', function ($r) {
        $r->post('/feedback', function () {
            $user = $GLOBALS['auth_user'] ?? null;
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$user || !$wid) return \Glulando\Core\Response::error('Nicht autorisiert.', 401);

            $input = json_decode(file_get_contents('php://input'), true) ?: [];
            $rating = $input['rating'] ?? '';
            if (!in_array($rating, ['up', 'down'])) return \Glulando\Core\Response::error('Rating: up oder down.', 422);

            $pipeline = new \Glulando\Services\BubblePipeline();
            $pipeline->handleFeedback($wid, $user->sub, $rating, $input);

            \Glulando\Core\Response::success(null, 'Danke fuer dein Feedback!');
        });

        // Scheduled Messages des Users
        $r->get('/reminders', function () {
            $user = $GLOBALS['auth_user'] ?? null;
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$user || !$wid) return \Glulando\Core\Response::error('Nicht autorisiert.', 401);

            $db = \Glulando\Core\Database::getInstance();
            $reminders = $db->query(
                "SELECT id, message, scheduled_at, status, sent_at FROM bubble_scheduled_messages
                 WHERE user_id = ? AND webapp_id = ? AND status IN ('pending','sent')
                 ORDER BY scheduled_at DESC LIMIT 20",
                [$user->sub, $wid]
            );
            \Glulando\Core\Response::success(['reminders' => $reminders]);
        });

        $r->delete('/reminders/{id}', function ($params) {
            $user = $GLOBALS['auth_user'] ?? null;
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$user || !$wid) return \Glulando\Core\Response::error('Nicht autorisiert.', 401);

            $db = \Glulando\Core\Database::getInstance();
            $db->execute(
                "UPDATE bubble_scheduled_messages SET status = 'cancelled' WHERE id = ? AND user_id = ? AND webapp_id = ? AND status = 'pending'",
                [(int) ($params['id'] ?? 0), $user->sub, $wid]
            );
            \Glulando\Core\Response::success(null, 'Erinnerung abgesagt.');
        });
    }, [new AuthMiddleware()]);

    // ── ADMIN: Analytics + Feedback + Gaps + Cache + Guard ──
    $router->group('/api/v1/admin/bubble', function ($r) {

        $r->get('/analytics', function () {
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$wid) return \Glulando\Core\Response::error('Keine WebApp.', 404);

            $svc = new \Glulando\Services\ConversationAnalyticsService();
            \Glulando\Core\Response::success($svc->getDashboard($wid, 30));
        });

        $r->get('/feedback-stats', function () {
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$wid) return \Glulando\Core\Response::error('Keine WebApp.', 404);

            $svc = new \Glulando\Services\BubbleFeedbackService();
            \Glulando\Core\Response::success($svc->getStats($wid, 30));
        });

        $r->get('/knowledge-gaps', function () {
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$wid) return \Glulando\Core\Response::error('Keine WebApp.', 404);

            $svc = new \Glulando\Services\BubbleFeedbackService();
            $gaps = $svc->getKnowledgeGaps($wid, 20);
            \Glulando\Core\Response::success(['gaps' => $gaps]);
        });

        $r->patch('/knowledge-gaps/{id}', function ($params) {
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$wid) return \Glulando\Core\Response::error('Keine WebApp.', 404);

            $input = json_decode(file_get_contents('php://input'), true) ?: [];
            $svc = new \Glulando\Services\BubbleFeedbackService();
            $svc->resolveGap((int) ($params['id'] ?? 0), $input['status'] ?? 'dismissed');
            \Glulando\Core\Response::success(null, 'Gap aktualisiert.');
        });

        $r->get('/cache-stats', function () {
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$wid) return \Glulando\Core\Response::error('Keine WebApp.', 404);

            $svc = new \Glulando\Services\SemanticCacheService();
            \Glulando\Core\Response::success($svc->getStats($wid));
        });

        $r->delete('/cache', function () {
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$wid) return \Glulando\Core\Response::error('Keine WebApp.', 404);

            $svc = new \Glulando\Services\SemanticCacheService();
            $count = $svc->invalidateByRag($wid);
            \Glulando\Core\Response::success(['cleared' => $count], 'Cache geleert.');
        });

        $r->get('/guard-stats', function () {
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$wid) return \Glulando\Core\Response::error('Keine WebApp.', 404);

            $svc = new \Glulando\Services\BubbleGuardService();
            \Glulando\Core\Response::success($svc->getGuardStats($wid, 30));
        });

        $r->get('/worst-responses', function () {
            $wid = $GLOBALS['webapp_id'] ?? null;
            if (!$wid) return \Glulando\Core\Response::error('Keine WebApp.', 404);

            $svc = new \Glulando\Services\BubbleFeedbackService();
            $worst = $svc->getWorstResponses($wid, 10);
            \Glulando\Core\Response::success(['responses' => $worst]);
        });

    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
