<?php
/**
 * glulando.de — Push Controller v2.0
 * v2.0: Absolute URLs in push payloads for cross-subdomain navigation
 * v1.x: Basic push with image + actions support
 */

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
        if ($user) return (int)($user->sub ?? $user->id ?? 0);
        return 0;
    }

    private function resolveIcon(int $webappId): string
    {
        $db = Database::getInstance();
        $row = $db->query("SELECT push_icon_url FROM webapps WHERE id = ? LIMIT 1", [$webappId]);
        if (!empty($row)) {
            $url = is_array($row[0]) ? ($row[0]['push_icon_url'] ?? '') : ($row[0]->push_icon_url ?? '');
            if ($url !== '' && $url !== null) return $url;
        }
        return '/assets/img/icon-192.png';
    }

    /**
     * Resolve base URL for a webapp (absolute https://subdomain.glulando.de)
     */
    private function resolveBaseUrl(int $webappId): string
    {
        if (!$webappId) return 'https://glulando.de';
        $db = Database::getInstance();
        $wa = $db->queryOne("SELECT subdomain FROM webapps WHERE id = ? LIMIT 1", [$webappId]);
        if ($wa && !empty($wa->subdomain)) {
            return 'https://' . $wa->subdomain . '.glulando.de';
        }
        return 'https://glulando.de';
    }

    /**
     * Make a URL absolute using webapp's base URL
     */
    private function makeAbsolute(string $url, int $webappId): string
    {
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }
        return $this->resolveBaseUrl($webappId) . $url;
    }

    /**
     * Build push payload — all URLs are made absolute
     */
    private function buildPayload(array $data, array $defaults = [], int $webappId = 0): array
    {
        $iconFallback = $webappId ? $this->resolveIcon($webappId) : '/assets/img/icon-192.png';

        $rawUrl = $data['url'] ?? ($defaults['url'] ?? '/');
        $payload = [
            'title' => $data['title'] ?? ($defaults['title'] ?? 'Neue Nachricht'),
            'body'  => $data['body']  ?? ($defaults['body'] ?? ''),
            'url'   => $this->makeAbsolute($rawUrl, $webappId),
            'icon'  => $data['icon']  ?? $iconFallback,
        ];

        if (!empty($data['image'])) $payload['image'] = $data['image'];
        if (!empty($data['tag'])) $payload['tag'] = $data['tag'];

        if (!empty($data['actions']) && is_array($data['actions'])) {
            $payload['actions'] = array_slice($data['actions'], 0, 2);
        }

        if (!empty($data['actionUrls']) && is_array($data['actionUrls'])) {
            $absUrls = [];
            foreach ($data['actionUrls'] as $k => $v) {
                $absUrls[$k] = $this->makeAbsolute($v, $webappId);
            }
            $payload['actionUrls'] = $absUrls;
        }

        return $payload;
    }

    public function vapidKey(array $params = []): void
    {
        $key = $this->push->getPublicKey();
        if (!$key) { http_response_code(500); echo json_encode(['error' => 'VAPID nicht konfiguriert']); return; }
        echo json_encode(['publicKey' => $key]);
    }

    public function subscribe(array $params = []): void
    {
        $userId   = $this->authUserId();
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        if (!$userId) { http_response_code(401); echo json_encode(['error' => 'Nicht eingeloggt']); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $data['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $ok = $this->push->subscribe($userId, $webappId, $data);
        echo json_encode(['success' => $ok]);
    }

    public function unsubscribe(array $params = []): void
    {
        $userId = $this->authUserId();
        if (!$userId) { http_response_code(401); echo json_encode(['error' => 'Nicht eingeloggt']); return; }

        $data     = json_decode(file_get_contents('php://input'), true) ?? [];
        $endpoint = $data['endpoint'] ?? '';
        if (!$endpoint) { http_response_code(400); echo json_encode(['error' => 'Endpoint fehlt']); return; }

        $this->push->unsubscribe($userId, $endpoint);
        echo json_encode(['success' => true]);
    }

    public function testPush(array $params = []): void
    {
        $userId   = $this->authUserId();
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        if (!$userId) { http_response_code(401); echo json_encode(['error' => 'Nicht eingeloggt']); return; }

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
        if (!$webappId) { http_response_code(400); echo json_encode(['error' => 'Keine WebApp']); return; }

        $data    = json_decode(file_get_contents('php://input'), true) ?? [];
        $payload = $this->buildPayload($data, [], $webappId);

        $result = $this->push->sendToWebApp($webappId, $payload);
        echo json_encode($result);
    }

    public function stats(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        $db       = Database::getInstance();
        $rows  = $db->query("SELECT COUNT(*) as cnt FROM push_subscriptions WHERE webapp_id = ?", [$webappId]);
        $row   = $rows[0] ?? null;
        $total = $row ? (is_array($row) ? (int)$row['cnt'] : (int)$row->cnt) : 0;
        echo json_encode(['subscribers' => $total]);
    }

    public function inviteNotify(array $params = []): void
    {
        $senderId = $this->authUserId();
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$senderId || !$webappId) { http_response_code(401); echo json_encode(['error' => 'Nicht autorisiert']); return; }

        $data       = json_decode(file_get_contents('php://input'), true) ?? [];
        $targetId   = (int)($data['user_id']     ?? 0);
        $roomName   = trim($data['room_name']    ?? 'Gruppe');
        $inviteLink = trim($data['invite_link']  ?? '/dashboard');
        $senderName = trim($data['sender_name']  ?? 'Jemand');

        if (!$targetId || $targetId === $senderId) { http_response_code(400); echo json_encode(['error' => 'Ungueltige user_id']); return; }

        $db  = Database::getInstance();
        $tid = (int)(($GLOBALS['auth_user']->tid ?? 0));
        $ok  = $db->queryOne("SELECT id FROM users WHERE id = ? AND tenant_id = ?", [$targetId, $tid]);
        if (!$ok) { http_response_code(404); echo json_encode(['error' => 'Benutzer nicht gefunden']); return; }

        $payload = $this->buildPayload([
            'title'      => $senderName . ' laedt dich ein',
            'body'       => 'Du wurdest in die Gruppe "' . $roomName . '" eingeladen!',
            'url'        => $inviteLink,
            'tag'        => 'group-invite-' . $targetId,
            'actions'    => [['action' => 'join', 'title' => 'Beitreten']],
            'actionUrls' => ['join' => $inviteLink],
        ], [], $webappId);

        $result = $this->push->sendToUser($targetId, $webappId, $payload);
        echo json_encode($result);
    }
}
