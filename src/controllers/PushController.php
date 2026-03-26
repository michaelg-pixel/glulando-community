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
            return (int)($user->sub ?? $user->id ?? 0);
        }
        return 0;
    }

    /**
     * Resolve push icon for current webapp (admin-uploaded or fallback)
     */
    private function resolveIcon(int $webappId): string
    {
        $db = Database::getInstance();
        $row = $db->query(
            "SELECT push_icon_url FROM webapps WHERE id = ? LIMIT 1",
            [$webappId]
        );
        if (!empty($row)) {
            $url = is_array($row[0]) ? ($row[0]['push_icon_url'] ?? '') : ($row[0]->push_icon_url ?? '');
            if ($url !== '' && $url !== null) return $url;
        }
        return '/assets/img/icon-192.png';
    }

    /**
     * Build push payload from request data with image + actions support
     */
    private function buildPayload(array $data, array $defaults = [], int $webappId = 0): array
    {
        $iconFallback = $webappId ? $this->resolveIcon($webappId) : '/assets/img/icon-192.png';

        $payload = [
            'title' => $data['title'] ?? ($defaults['title'] ?? 'Neue Nachricht'),
            'body'  => $data['body']  ?? ($defaults['body'] ?? ''),
            'url'   => $data['url']   ?? ($defaults['url'] ?? '/'),
            'icon'  => $data['icon']  ?? $iconFallback,
        ];

        // Grosses Bild (URL zu JPG/PNG, ideal 1350x900px / 2:1)
        if (!empty($data['image'])) {
            $payload['image'] = $data['image'];
        }

        // Action-Buttons: [{action: "view", title: "Ansehen"}, ...]
        if (!empty($data['actions']) && is_array($data['actions'])) {
            $payload['actions'] = array_slice($data['actions'], 0, 2);
        }

        // URLs pro Action: {"view": "/courses/5", "later": "/dashboard"}
        if (!empty($data['actionUrls']) && is_array($data['actionUrls'])) {
            $payload['actionUrls'] = $data['actionUrls'];
        }

        // Tag fuer Gruppierung (gleicher Tag = ersetzt vorherige)
        if (!empty($data['tag'])) {
            $payload['tag'] = $data['tag'];
        }

        return $payload;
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

        $data    = json_decode(file_get_contents('php://input'), true) ?? [];
        $payload = $this->buildPayload($data, [
            'title' => 'Test Push',
            'body'  => 'Push-Benachrichtigung funktioniert!',
        ], $webappId);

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

        $data    = json_decode(file_get_contents('php://input'), true) ?? [];
        $payload = $this->buildPayload($data, [], $webappId);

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
