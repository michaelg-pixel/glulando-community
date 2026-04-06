<?php
/**
 * glulando.de \u{2014} Refund Routes v1.0
 * 3-Stufen R\u{00fc}ckgabe-Flow: Retention \u{2192} Swap \u{2192} Refund
 */

use Glulando\Services\RefundService;

return function ($router) {

    // --- MEMBER: R\u{00fc}ckgabe starten ---
    $router->post('/api/member/refund/request', function() {
        requireAuth();
        $data = json_decode(file_get_contents('php://input'), true);
        $courseId = (int)($data['course_id'] ?? 0);
        $reason = trim($data['reason'] ?? '');

        if (!$courseId) {
            jsonResponse(['success' => false, 'error' => 'Kurs-ID fehlt.'], 400);
        }

        $svc = new RefundService($GLOBALS['db']);
        $result = $svc->requestRefund($_SESSION['webapp_id'], $_SESSION['user_id'], $courseId, $reason);

        if ($result['success']) {
            $result['swap_options'] = $svc->getSwapOptions(
                $_SESSION['webapp_id'], $courseId, $_SESSION['user_id']
            );
        }

        jsonResponse($result);
    });

    // --- MEMBER: Kurs behalten ---
    $router->post('/api/member/refund/{id}/keep', function(array $params = []) {
        requireAuth();
        $svc = new RefundService($GLOBALS['db']);
        jsonResponse($svc->keepCourse((int)($params['id'] ?? 0)));
    });

    // --- MEMBER: Swap akzeptieren ---
    $router->post('/api/member/refund/{id}/swap', function(array $params = []) {
        requireAuth();
        $svc = new RefundService($GLOBALS['db']);
        jsonResponse($svc->acceptSwap((int)($params['id'] ?? 0)));
    });

    // --- MEMBER: Endg\u{00fc}ltige R\u{00fc}ckgabe ---
    $router->post('/api/member/refund/{id}/confirm', function(array $params = []) {
        requireAuth();
        $svc = new RefundService($GLOBALS['db']);
        jsonResponse($svc->executeRefund((int)($params['id'] ?? 0), 'user'));
    });

    // --- MEMBER: Offene Anfrage pr\u{00fc}fen ---
    $router->get('/api/member/refund/check/{courseId}', function(array $params = []) {
        requireAuth();
        $svc = new RefundService($GLOBALS['db']);
        $request = $svc->getActiveRequest(
            $_SESSION['webapp_id'], $_SESSION['user_id'], (int)($params['courseId'] ?? 0)
        );
        jsonResponse(['success' => true, 'request' => $request]);
    });

    // --- ADMIN: Alle Anfragen ---
    $router->get('/api/admin/refunds', function() {
        requireAdmin();
        $svc = new RefundService($GLOBALS['db']);
        jsonResponse(['success' => true, 'requests' => $svc->listRequests(
            $_SESSION['webapp_id'], $_GET['status'] ?? ''
        )]);
    });

    // --- ADMIN: Swap anbieten ---
    $router->post('/api/admin/refund/{id}/offer-swap', function(array $params = []) {
        requireAdmin();
        $data = json_decode(file_get_contents('php://input'), true);
        $svc = new RefundService($GLOBALS['db']);
        jsonResponse($svc->offerSwap((int)($params['id'] ?? 0), (int)($data['swap_course_id'] ?? 0)));
    });

    // --- ADMIN: Refund manuell ---
    $router->post('/api/admin/refund/{id}/execute', function(array $params = []) {
        requireAdmin();
        $svc = new RefundService($GLOBALS['db']);
        jsonResponse($svc->executeRefund((int)($params['id'] ?? 0), 'admin'));
    });

    // --- Statische Routes VOR Wildcards! ---
};
