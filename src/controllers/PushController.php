<?php

namespace Glulando\Controllers;

use Glulando\Services\PushService;

class PushController
{
    private PushService $push;

    public function __construct()
    {
        $this->push = new PushService();
    }

    /**
     * GET /api/push/vapid-key
     * Gibt den VAPID Public Key fuers Frontend zurueck
     */
    public function vapidKey(array $params = []): void
    {
        $key = $this->push->getPublicKey();
        if (!$key) {
            http_response_code(500);
            echo json_encode(['error' => 'VAPID nicht konfiguriert']);
            return;
        }
        echo json_encode(['publicKey' => $key]);
    }

    /**
     * POST /api/push/subscribe
     * Body: { endpoint, keys: { p256dh, auth } }
     */
    public function subscribe(array $params = []): void
    {
        $userId   = $_SESSION['user_id'] ?? 0;
        $webappId = $GLOBALS['webapp_id'] ?? 0;

        if (!$userId) {
            http_response_code(401);
            echo json_encode(['error' => 'Nicht eingeloggt']);
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $data['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';

        $ok = $this->push->subscribe($userId, $webappId, $data);
        echo json_encode(['success' => $ok]);
    }

    /**
     * POST /api/push/unsubscribe
     * Body: { endpoint }
     */
    public function unsubscribe(array $params = []): void
    {
        $userId = $_SESSION['user_id'] ?? 0;
        if (!$userId) {
            http_response_code(401);
            echo json_encode(['error' => 'Nicht eingeloggt']);
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $endpoint = $data['endpoint'] ?? '';

        if (!$endpoint) {
            http_response_code(400);
            echo json_encode(['error' => 'Endpoint fehlt']);
            return;
        }

        $this->push->unsubscribe($userId, $endpoint);
        echo json_encode(['success' => true]);
    }

    /**
     * POST /admin/api/push/test
     * Body: { title, body, url? }
     * Sendet Test-Push an den eingeloggten Admin
     */
    public function testPush(array $params = []): void
    {
        $userId   = $_SESSION['user_id'] ?? 0;
        $webappId = $GLOBALS['webapp_id'] ?? 0;

        if (!$userId) {
            http_response_code(401);
            echo json_encode(['error' => 'Nicht eingeloggt']);
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        $payload = [
            'title' => $data['title'] ?? 'Test Push',
            'body'  => $data['body'] ?? 'Push-Benachrichtigung funktioniert!',
            'url'   => $data['url'] ?? '/',
            'icon'  => '/assets/img/icon-192.png',
        ];

        $result = $this->push->sendToUser($userId, $webappId, $payload);
        echo json_encode($result);
    }

    /**
     * POST /admin/api/push/broadcast
     * Body: { title, body, url? }
     * Sendet Push an alle Members der WebApp
     */
    public function broadcast(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? 0;

        if (!$webappId) {
            http_response_code(400);
            echo json_encode(['error' => 'Keine WebApp']);
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        $payload = [
            'title' => $data['title'] ?? 'Neue Nachricht',
            'body'  => $data['body'] ?? '',
            'url'   => $data['url'] ?? '/',
            'icon'  => '/assets/img/icon-192.png',
        ];

        $result = $this->push->sendToWebApp($webappId, $payload);
        echo json_encode($result);
    }

    /**
     * GET /admin/api/push/stats
     * Zeigt Anzahl aktiver Subscriptions
     */
    public function stats(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        $db = \Glulando\Core\Database::getInstance();

        $total = $db->query(
            "SELECT COUNT(*) as cnt FROM push_subscriptions WHERE webapp_id = ?",
            [$webappId]
        );

        echo json_encode([
            'subscribers' => (int)($total[0]['cnt'] ?? 0),
        ]);
    }
}
