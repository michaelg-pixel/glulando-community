<?php
/**
 * glulando.de — Push Controller v3.3 (Lite)
 * v3.3: + rewardOptin() — Member erhaelt EINMALIG Punkte (Earn-Rule
 *       'push_enabled', is_once) fuer das Aktivieren von Push. Anti-Farming:
 *       nur wenn serverseitig eine aktive push_subscriptions-Zeile existiert.
 * v3.2: Free-Tageslimit-Fallback fuer manuelle Broadcasts von 1 auf 3 angehoben
 *       (FREE_PUSH_PER_DAY=3). Nicht-Kaeufer duerfen jetzt 3 Broadcasts/Tag.
 *       Override via platform_settings 'lite_free_push_per_day' weiterhin moeglich
 *       (aktuell auf 3 gesetzt).
 * v3.1: FIX — makeAbsolute() prüfte case-sensitiv auf 'http://'/'https://'.
 *       Eingaben wie 'HTTPS://eBay.de' (Großschreibung / führende Leerzeichen)
 *       rutschten durch -> wurden als relativ behandelt -> Base-URL wurde
 *       vorangeklebt (community.glulando.deHTTPS://eBay.de). Jetzt: trim +
 *       case-insensitive Protokoll-Check + Schema-Lowercase. Relative Pfade
 *       bekommen sicher einen führenden Slash.
 * v3.0: Free-Tageslimit fuer manuelle Broadcasts von 3 auf 1 gesenkt
 *       (FREE_PUSH_PER_DAY=1). Nicht-Kaeufer duerfen nur noch 1 Broadcast/Tag.
 *       Erst der Kauf des Upsells 'unlimited_push_notifications' hebt das Limit
 *       auf (FeatureService::hasPurchased). Override via platform_settings
 *       'lite_free_push_per_day' weiterhin moeglich.
 * v2.9: broadcast() liest optional 'segment' (all|active|inactive|ghost) und
 *       sendet via PushService::sendToSegment. 'all' = unveraendert sendToWebApp.
 * v2.8: broadcast() Entitlement-Gate. Nicht-Kaeufer des Upgrades
 *       'unlimited_push_notifications' (DS24 676607) duerfen pro Tag nur
 *       lite_free_push_per_day Broadcasts senden (platform_settings, Default 3).
 *       Kaeufer (FeatureService::hasPurchased) senden unbegrenzt. Limit-Antwort:
 *       HTTP 200 {sent:0,failed:0,blocked:true,upgrade_required:true,...}.
 * v2.7: generateImage uebergibt $watermark=true an ImageService — Push-Bilder
 *       bekommen jetzt automatisch das Roboter-Badge "KI generiert".
 * v2.6: generateImage gibt $imgService->lastError an Frontend zurueck (Diagnose).
 * v2.5: broadcast() respektiert User-Push-Preferences via trigger 'admin_pushes'.
 * v2.4: + push_send_log Tracking + analytics() + trackOpen/trackClick
 * v2.3: + DSGVO consent_log bei Push-Subscribe
 * v2.2: + subscriberCount endpoint for social proof
 * v2.1: + generateImage endpoint for AI push images
 * v2.0: Absolute URLs in push payloads for cross-subdomain navigation
 */

namespace Glulando\Controllers;

use Glulando\Services\PushService;
use Glulando\Services\ImageService;
use Glulando\Services\FeatureService;
use Glulando\Services\GamificationService;
use Glulando\Core\Database;
use Glulando\Core\Response;

class PushController
{
    private PushService $push;

    /** DS24-Upgrade-Feature fuer unbegrenzte Push-Nachrichten */
    private const UNLIMITED_FEATURE = 'unlimited_push_notifications';
    /** Default-Tageslimit fuer Nicht-Kaeufer (ueberschreibbar via platform_settings) */
    private const FREE_PUSH_PER_DAY = 3;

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

    private function resolveTenantId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $tid = (int)($u->tid ?? 0);
        if ($tid > 0) return $tid;
        $uid = $this->authUserId();
        if ($uid > 0) {
            $row = Database::getInstance()->queryOne("SELECT tenant_id FROM users WHERE id = ?", [$uid]);
            if ($row) return (int)$row->tenant_id;
        }
        return 0;
    }

    /**
     * v2.8: Prueft, ob der Tenant das Broadcast-Tageslimit erreicht hat.
     * Gibt null zurueck wenn erlaubt, sonst ein Block-Array fuer die JSON-Antwort.
     */
    private function broadcastLimitBlock(int $webappId): ?array
    {
        $tenantId = $this->resolveTenantId();

        // Upgrade gekauft / freigeschaltet -> unbegrenzt (deckt SuperAdmin + Flag + Purchase ab)
        if ($tenantId > 0 && (new FeatureService())->hasPurchased($tenantId, self::UNLIMITED_FEATURE)) {
            return null;
        }

        $db = Database::getInstance();
        $limRow = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'lite_free_push_per_day' LIMIT 1");
        $limit = ($limRow && $limRow->value !== '' && $limRow->value !== null)
            ? max(0, (int)$limRow->value)
            : self::FREE_PUSH_PER_DAY;

        $used = (int)($db->queryOne(
            "SELECT COUNT(*) AS c FROM push_send_log
             WHERE webapp_id = ? AND target_type = 'broadcast' AND created_at >= CURDATE()",
            [$webappId]
        )->c ?? 0);

        if ($used < $limit) return null;

        $checkout = null;
        $feat = $db->queryOne(
            "SELECT digistore_product_id FROM platform_features WHERE feature_key = ? LIMIT 1",
            [self::UNLIMITED_FEATURE]
        );
        if ($feat && !empty($feat->digistore_product_id)) {
            $checkout = "https://www.digistore24.com/product/{$feat->digistore_product_id}";
        }

        return [
            'sent'             => 0,
            'failed'           => 0,
            'blocked'          => true,
            'upgrade_required' => true,
            'feature'          => self::UNLIMITED_FEATURE,
            'limit'            => $limit,
            'used'             => $used,
            'message'          => "Tageslimit erreicht ({$used}/{$limit} heute). Schalte unbegrenzte Push-Nachrichten frei.",
            'upgrade_url'      => $checkout,
        ];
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
     * v3.1: Macht eine eingegebene Ziel-URL absolut.
     * - trimmt Whitespace
     * - erkennt externe http(s)-URLs case-insensitiv und normalisiert das Schema klein
     *   (verhindert dass 'HTTPS://...' faelschlich als relativer Pfad gilt)
     * - relative Pfade bekommen einen fuehrenden Slash + Base-URL des Tenants
     */
    private function makeAbsolute(string $url, int $webappId): string
    {
        $url = trim($url);
        if ($url === '') return $this->resolveBaseUrl($webappId) . '/';

        // Externe absolute URL (case-insensitive), Schema klein schreiben
        if (preg_match('#^\s*(https?)://#i', $url, $m)) {
            return strtolower($m[1]) . '://' . substr($url, strlen($m[0]));
        }

        // Relativer Pfad -> fuehrenden Slash sicherstellen
        if ($url[0] !== '/') $url = '/' . $url;
        return $this->resolveBaseUrl($webappId) . $url;
    }

    private function buildPayload(array $data, array $defaults = [], int $webappId = 0, int $sendLogId = 0): array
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
            foreach ($data['actionUrls'] as $k => $v) $absUrls[$k] = $this->makeAbsolute($v, $webappId);
            $payload['actionUrls'] = $absUrls;
        }
        if ($sendLogId > 0) $payload['send_log_id'] = $sendLogId;
        return $payload;
    }

    private function logSendStart(int $webappId, int $userId, string $target, array $payload): int
    {
        try {
            $db = Database::getInstance();
            return (int)$db->insert(
                "INSERT INTO push_send_log (webapp_id, sender_user_id, target_type, title, body, url, image_url, source) VALUES (?, ?, ?, ?, ?, ?, ?, 'manual')",
                [$webappId, $userId, $target, mb_substr($payload['title'] ?? '', 0, 250), $payload['body'] ?? '', $payload['url'] ?? '', $payload['image'] ?? null]
            );
        } catch (\Throwable $e) {
            error_log('[PushController] logSendStart failed: ' . $e->getMessage());
            return 0;
        }
    }

    private function logSendComplete(int $logId, array $result): void
    {
        if ($logId <= 0) return;
        try {
            $db = Database::getInstance();
            $db->insert(
                "UPDATE push_send_log SET sent_count = ?, failed_count = ? WHERE id = ?",
                [(int)($result['sent'] ?? 0), (int)($result['failed'] ?? 0), $logId]
            );
        } catch (\Throwable $e) {
            error_log('[PushController] logSendComplete failed: ' . $e->getMessage());
        }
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
        if ($ok) {
            try {
                $db = Database::getInstance();
                $tenantId = $GLOBALS['auth_user']->tid ?? null;
                if (!$tenantId) {
                    $u = $db->queryOne("SELECT tenant_id FROM users WHERE id = ?", [$userId]);
                    $tenantId = $u ? $u->tenant_id : null;
                }
                $ip = $_SERVER['REMOTE_ADDR'] ?? null;
                $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
                $existing = $db->queryOne("SELECT id FROM consent_log WHERE user_id = ? AND consent_type = 'push' AND action = 'accepted'", [$userId]);
                if (!$existing) {
                    $db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'push', '1.0', 'accepted', ?, ?)", [$userId, $tenantId, $ip, $ua]);
                }
            } catch (\Exception $e) { error_log("[PushController] Consent log failed: " . $e->getMessage()); }
        }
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
        $payload = $this->buildPayload($data, ['title' => 'Test Push', 'body' => 'Push-Benachrichtigung funktioniert!'], $webappId);
        $logId = $this->logSendStart($webappId, $userId, 'self', $payload);
        if ($logId) $payload['send_log_id'] = $logId;
        $result = $this->push->sendToUser($userId, $webappId, $payload);
        $this->logSendComplete($logId, $result);
        $result['send_log_id'] = $logId;
        echo json_encode($result);
    }

    public function broadcast(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        $userId   = $this->authUserId();
        if (!$webappId) { http_response_code(400); echo json_encode(['error' => 'Keine WebApp']); return; }

        // v2.8: Entitlement-Gate — Tageslimit fuer Nicht-Kaeufer
        $block = $this->broadcastLimitBlock((int)$webappId);
        if ($block !== null) { echo json_encode($block); return; }

        $data    = json_decode(file_get_contents('php://input'), true) ?? [];
        $payload = $this->buildPayload($data, [], $webappId);

        // v2.9: optionales Member-Segment
        $segment = $data['segment'] ?? 'all';
        if (!in_array($segment, ['all', 'active', 'inactive', 'ghost'], true)) $segment = 'all';

        $logId = $this->logSendStart($webappId, $userId, 'broadcast', $payload);
        if ($logId) $payload['send_log_id'] = $logId;

        $result = ($segment === 'all')
            ? $this->push->sendToWebApp($webappId, $payload, 'admin_pushes')
            : $this->push->sendToSegment($webappId, $payload, 'admin_pushes', $segment);

        $this->logSendComplete($logId, $result);
        $result['send_log_id'] = $logId;
        echo json_encode($result);
    }

    public function stats(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        $db = Database::getInstance();
        $rows = $db->query("SELECT COUNT(*) as cnt FROM push_subscriptions WHERE webapp_id = ?", [$webappId]);
        $row = $rows[0] ?? null;
        $total = $row ? (is_array($row) ? (int)$row['cnt'] : (int)$row->cnt) : 0;
        echo json_encode(['subscribers' => $total]);
    }

    public function subscriberCount(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? 0;
        $db = Database::getInstance();
        $rows = $db->query("SELECT COUNT(*) as cnt FROM push_subscriptions WHERE webapp_id = ?", [$webappId]);
        $row = $rows[0] ?? null;
        $total = $row ? (is_array($row) ? (int)$row['cnt'] : (int)$row->cnt) : 0;
        echo json_encode(['count' => $total]);
    }

    public function analytics(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp', 400); return; }
        $db = Database::getInstance();

        $subs = $db->queryOne("SELECT COUNT(*) c FROM push_subscriptions WHERE webapp_id = ?", [$webappId]);
        $subscribers = $subs ? (int)($subs->c ?? $subs['c'] ?? 0) : 0;

        $totals = $db->queryOne(
            "SELECT 
                COUNT(*) total,
                COALESCE(SUM(sent_count),0) sent,
                COALESCE(SUM(failed_count),0) failed,
                COALESCE(SUM(delivered_count),0) delivered,
                COALESCE(SUM(clicked_count),0) clicked,
                COALESCE(SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN sent_count ELSE 0 END),0) sent7d,
                COALESCE(SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN clicked_count ELSE 0 END),0) clicked7d
             FROM push_send_log WHERE webapp_id = ?", [$webappId]
        );

        $recent = $db->query(
            "SELECT id, title, body, url, image_url, target_type, sent_count, failed_count, delivered_count, clicked_count, source, created_at
             FROM push_send_log WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 15", [$webappId]
        );

        $top = $db->query(
            "SELECT id, title, body, sent_count, clicked_count, created_at,
                    CASE WHEN sent_count > 0 THEN ROUND(clicked_count * 100.0 / sent_count, 1) ELSE 0 END ctr
             FROM push_send_log
             WHERE webapp_id = ? AND sent_count >= 1
             ORDER BY (clicked_count * 1000 / GREATEST(sent_count,1)) DESC, clicked_count DESC
             LIMIT 5", [$webappId]
        );

        $trend = $db->query(
            "SELECT DATE(created_at) d, SUM(sent_count) sent, SUM(clicked_count) clicked
             FROM push_send_log
             WHERE webapp_id = ? AND created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
             GROUP BY DATE(created_at) ORDER BY d ASC", [$webappId]
        );

        $sent = (int)($totals->sent ?? 0);
        $clicked = (int)($totals->clicked ?? 0);
        $delivered = (int)($totals->delivered ?? 0);
        $ctr = $sent > 0 ? round($clicked * 100 / $sent, 1) : 0;
        $deliveryRate = $sent > 0 ? round($delivered * 100 / $sent, 1) : 0;

        Response::success([
            'subscribers' => $subscribers,
            'totals' => [
                'campaigns' => (int)($totals->total ?? 0),
                'sent' => $sent,
                'failed' => (int)($totals->failed ?? 0),
                'delivered' => $delivered,
                'clicked' => $clicked,
                'ctr' => $ctr,
                'delivery_rate' => $deliveryRate,
                'sent_7d' => (int)($totals->sent7d ?? 0),
                'clicked_7d' => (int)($totals->clicked7d ?? 0),
            ],
            'recent' => $recent,
            'top' => $top,
            'trend' => $trend,
        ]);
    }

    public function trackOpen(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { http_response_code(400); echo json_encode(['ok' => false]); return; }
        try {
            $db = Database::getInstance();
            $db->insert("UPDATE push_send_log SET delivered_count = delivered_count + 1 WHERE id = ?", [$id]);
        } catch (\Throwable $e) { error_log('[PushController] trackOpen: ' . $e->getMessage()); }
        echo json_encode(['ok' => true]);
    }

    public function trackClick(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { http_response_code(400); echo json_encode(['ok' => false]); return; }
        try {
            $db = Database::getInstance();
            $db->insert("UPDATE push_send_log SET clicked_count = clicked_count + 1 WHERE id = ?", [$id]);
        } catch (\Throwable $e) { error_log('[PushController] trackClick: ' . $e->getMessage()); }
        echo json_encode(['ok' => true]);
    }

    public function generateImage(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp', 400); return; }
        $data  = json_decode(file_get_contents('php://input'), true) ?? [];
        $title = trim($data['title'] ?? '');
        $body  = trim($data['body']  ?? '');
        if (!$title && !$body) { Response::error('Titel oder Nachricht eingeben.', 422); return; }
        $context = $title . ($body ? ' — ' . $body : '');
        $prompt = "Eye-catching notification banner image for: {$context}. Modern, vibrant, clean design with subtle gradients. No text in the image.";
        try {
            $imgService = new ImageService();
            // watermark=true -> Roboter-Badge "KI generiert" unten rechts (EU AI Act Art. 50)
            $url = $imgService->generate($webappId, $prompt, 'landscape_16_9', true);
            if (!$url) {
                $diag = $imgService->lastError ?: 'Unbekannter Fehler';
                Response::error('KI-Bild: ' . $diag, 500);
                return;
            }
            Response::success(['url' => $url], 'Bild generiert');
        } catch (\Throwable $e) {
            error_log('[PushController] generateImage error: ' . $e->getMessage());
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /api/v1/push/reward-optin
     * Vergibt EINMALIG Punkte, wenn der Member Push-Benachrichtigungen
     * aktiviert hat. Anti-Farming: Punkte werden nur vergeben, wenn
     * serverseitig eine aktive Subscription in push_subscriptions existiert.
     * Doppelvergabe verhindert die Earn-Rule 'push_enabled' (is_once=1).
     * Antwort: { awarded: bool, points: int, already: bool }
     */
    public function rewardOptin(array $params = []): void
    {
        $userId   = $this->authUserId();
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$userId) { http_response_code(401); echo json_encode(['error' => 'Nicht eingeloggt']); return; }
        if (!$webappId) { http_response_code(400); echo json_encode(['error' => 'Keine WebApp']); return; }

        $db = Database::getInstance();

        // Anti-Farming: aktive Subscription muss existieren
        $hasSub = $db->queryOne(
            "SELECT id FROM push_subscriptions WHERE user_id = ? AND webapp_id = ? LIMIT 1",
            [$userId, $webappId]
        );
        if (!$hasSub) {
            echo json_encode(['awarded' => false, 'points' => 0, 'already' => false, 'reason' => 'no_subscription']);
            return;
        }

        try {
            $result = (new GamificationService())->award($webappId, $userId, 'push_enabled');
        } catch (\Throwable $e) {
            error_log('[PushController] rewardOptin award failed: ' . $e->getMessage());
            $result = null;
        }

        if ($result) {
            echo json_encode(['awarded' => true, 'points' => (int)$result['points'], 'already' => false]);
        } else {
            // award()==null -> bereits vergeben (is_once) oder Regel fehlt
            echo json_encode(['awarded' => false, 'points' => 0, 'already' => true]);
        }
    }

    public function inviteNotify(array $params = []): void
    {
        $senderId = $this->authUserId();
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$senderId || !$webappId) { http_response_code(401); echo json_encode(['error' => 'Nicht autorisiert']); return; }
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $targetId   = (int)($data['user_id'] ?? 0);
        $roomName   = trim($data['room_name'] ?? 'Gruppe');
        $inviteLink = trim($data['invite_link'] ?? '/dashboard');
        $senderName = trim($data['sender_name'] ?? 'Jemand');
        if (!$targetId || $targetId === $senderId) { http_response_code(400); echo json_encode(['error' => 'Ungueltige user_id']); return; }
        $db = Database::getInstance();
        $tid = (int)(($GLOBALS['auth_user']->tid ?? 0));
        $ok = $db->queryOne("SELECT id FROM users WHERE id = ? AND tenant_id = ?", [$targetId, $tid]);
        if (!$ok) { http_response_code(404); echo json_encode(['error' => 'Benutzer nicht gefunden']); return; }
        $payload = $this->buildPayload([
            'title' => $senderName . ' laedt dich ein',
            'body' => 'Du wurdest in die Gruppe "' . $roomName . '" eingeladen!',
            'url' => $inviteLink, 'tag' => 'group-invite-' . $targetId,
            'actions' => [['action' => 'join', 'title' => 'Beitreten']],
            'actionUrls' => ['join' => $inviteLink],
        ], [], $webappId);
        $result = $this->push->sendToUser($targetId, $webappId, $payload);
        echo json_encode($result);
    }
}
