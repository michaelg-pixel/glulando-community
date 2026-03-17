<?php

namespace Glulando\Controllers;

use Glulando\Services\PushService;
use Glulando\Core\Database;

class PushController
{
    private PushService $push;

    public function __construct()
    {
        $this->push = new PushService();
    }

    private function authUserId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user) {
            return (int)($user['id'] ?? $user->id ?? 0);
        }
        return (int)($_SESSION['user_id'] ?? 0);
    }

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

    public function subscribe(array $params = []): void
    {
        $userId   = $this->authUserId();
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

    public function unsubscribe(array $params = []): void
    {
        $userId = $this->authUserId();
        if (!$userId) {
            http_response_code(401);
            echo json_encode(['error' => 'Nicht eingeloggt']);
            return;
        }

        $data     = json_decode(file_get_contents('php://input'), true) ?? [];
        $endpoint = $data['endpoint'] ?? '';

        if (!$endpoint) {
            http_response_code(400);
            echo json_encode(['error' => 'Endpoint fehlt']);
            return;
        }

        $this->push->unsubscribe($userId, $endpoint);
        echo json_encode(['success' => true]);
    }

    public function testPush(array $params = []): void
    {
        $userId   = $this->authUserId();
        $webappId = $GLOBALS['webapp_id'] ?? 0;

        if (!$userId) {
            http_response_code(401);
            echo json_encode(['error' => 'Nicht eingeloggt']);
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        $payload = [
            'title' => $data['title'] ?? 'Test Push',
            'body'  => $data['body']  ?? 'Push-Benachrichtigung funktioniert!',
            'url'   => $data['url']   ?? '/',
            'icon'  => '/assets/img/icon-192.png',
        ];

        $result = $this->push->sendToUser($userId, $webappId, $payload);
        echo json_encode($result);
    }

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
            'body'  => $data['body']  ?? '',
            'url'   => $data['url']   ?? '/',
            'icon'  => '/assets/img/icon-192.png',
        ];

        $result = $this->push->sendToWebApp($webappId, $payload);
        echo json_encode($result);
    }

    public function stats(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        $db       = Database::getInstance();

        $rows  = $db->query(
            "SELECT COUNT(*) as cnt FROM push_subscriptions WHERE webapp_id = ?",
            [$webappId]
        );
        $row   = $rows[0] ?? null;
        $total = $row ? (is_array($row) ? (int)$row['cnt'] : (int)$row->cnt) : 0;

        echo json_encode(['subscribers' => $total]);
    }
}
