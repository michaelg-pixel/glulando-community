<?php
/**
 * Refund Routes - R\u{00fc}ckgabe-Flow f\u{00fc}r Kurse
 * Member + Admin Endpoints
 */

use Glulando\Services\RefundService;

// --- MEMBER ROUTES ---

// R\u{00fc}ckgabe starten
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

    // Swap-Optionen mitliefern
    if ($result['success']) {
        $result['swap_options'] = $svc->getSwapOptions(
            $_SESSION['webapp_id'], $courseId, $_SESSION['user_id']
        );
    }

    jsonResponse($result);
});

// Kurs behalten (Retention erfolgreich)
$router->post('/api/member/refund/{id}/keep', function(array $params = []) {
    requireAuth();
    $id = (int)($params['id'] ?? 0);
    $svc = new RefundService($GLOBALS['db']);
    jsonResponse($svc->keepCourse($id));
});

// Swap akzeptieren
$router->post('/api/member/refund/{id}/swap', function(array $params = []) {
    requireAuth();
    $id = (int)($params['id'] ?? 0);
    $svc = new RefundService($GLOBALS['db']);
    jsonResponse($svc->acceptSwap($id));
});

// Endg\u{00fc}ltige R\u{00fc}ckgabe best\u{00e4}tigen
$router->post('/api/member/refund/{id}/confirm', function(array $params = []) {
    requireAuth();
    $id = (int)($params['id'] ?? 0);
    $svc = new RefundService($GLOBALS['db']);
    jsonResponse($svc->executeRefund($id, 'user'));
});

// Aktive Anfrage pr\u{00fc}fen
$router->get('/api/member/refund/check/{courseId}', function(array $params = []) {
    requireAuth();
    $courseId = (int)($params['courseId'] ?? 0);
    $svc = new RefundService($GLOBALS['db']);
    $request = $svc->getActiveRequest($_SESSION['webapp_id'], $_SESSION['user_id'], $courseId);
    jsonResponse(['success' => true, 'request' => $request]);
});

// --- ADMIN ROUTES ---

// Alle Refund-Anfragen auflisten
$router->get('/api/admin/refunds', function() {
    requireAdmin();
    $status = $_GET['status'] ?? '';
    $svc = new RefundService($GLOBALS['db']);
    jsonResponse(['success' => true, 'requests' => $svc->listRequests($_SESSION['webapp_id'], $status)]);
});

// Admin: Swap anbieten
$router->post('/api/admin/refund/{id}/offer-swap', function(array $params = []) {
    requireAdmin();
    $id = (int)($params['id'] ?? 0);
    $data = json_decode(file_get_contents('php://input'), true);
    $swapCourseId = (int)($data['swap_course_id'] ?? 0);
    $svc = new RefundService($GLOBALS['db']);
    jsonResponse($svc->offerSwap($id, $swapCourseId));
});

// Admin: Refund manuell durchf\u{00fc}hren
$router->post('/api/admin/refund/{id}/execute', function(array $params = []) {
    requireAdmin();
    $id = (int)($params['id'] ?? 0);
    $svc = new RefundService($GLOBALS['db']);
    jsonResponse($svc->executeRefund($id, 'admin'));
});
