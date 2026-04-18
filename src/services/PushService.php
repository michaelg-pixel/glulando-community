<?php
/**
 * glulando.de — PushService v2.3
 * v2.3: Zentrale Umlaut-Normalisierung via GermanUmlautFixer — ALLE Push-Services
 *        profitieren ohne Einzel-Patches (SmartPushService, ContentNotificationService,
 *        CommunityPushService, LaunchPushScheduler, MicroContentService etc.)
 * v2.2: FIX — ON DUPLICATE KEY auch user_id + webapp_id updaten
 * v2.1: Auto-inject webapp push_icon_url into payloads missing 'icon'
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

class PushService
{
    private Database $db;
    private ?WebPush $webPush = null;
    private static array $iconCache = [];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function getWebPush(): WebPush
    {
        if ($this->webPush) return $this->webPush;

        $rows = $this->db->query(
            "SELECT `key`, `value` FROM platform_settings WHERE `key` IN ('vapid_public_key','vapid_private_key','vapid_subject')"
        );
        $settings = [];
        foreach ($rows as $r) {
            $key = is_array($r) ? $r['key'] : $r->key;
            $val = is_array($r) ? $r['value'] : $r->value;
            $settings[$key] = $val;
        }

        if (empty($settings['vapid_public_key']) || empty($settings['vapid_private_key'])) {
            throw new \RuntimeException('VAPID Keys nicht konfiguriert.');
        }

        $this->webPush = new WebPush([
            'VAPID' => [
                'subject'    => $settings['vapid_subject'] ?? 'mailto:info@glulando.de',
                'publicKey'  => $settings['vapid_public_key'],
                'privateKey' => $settings['vapid_private_key'],
            ],
        ]);
        $this->webPush->setAutomaticPadding(false);
        return $this->webPush;
    }

    private function resolveIcon(int $webappId): string
    {
        if (isset(self::$iconCache[$webappId])) return self::$iconCache[$webappId];

        $row = $this->db->query(
            "SELECT push_icon_url FROM webapps WHERE id = ? LIMIT 1",
            [$webappId]
        );
        $url = '';
        if (!empty($row)) {
            $url = is_object($row[0]) ? ($row[0]->push_icon_url ?? '') : ($row[0]['push_icon_url'] ?? '');
        }
        $icon = ($url !== '' && $url !== null) ? $url : '/assets/img/icon-192.png';
        self::$iconCache[$webappId] = $icon;
        return $icon;
    }

    private function injectIcon(int $webappId, array $payload): array
    {
        if (empty($payload['icon']) || $payload['icon'] === '/assets/img/icon-192.png') {
            $payload['icon'] = $this->resolveIcon($webappId);
        }
        return $payload;
    }

    /**
     * v2.3: Normalisiert deutsche Umlaute in user-sichtbaren Feldern.
     * Nur title, body, und actions[*].title werden angefasst — data/url/icon bleiben unberuehrt.
     */
    private function normalizeUmlauts(array $payload): array
    {
        if (isset($payload['title']) && is_string($payload['title'])) {
            $payload['title'] = GermanUmlautFixer::fix($payload['title']);
        }
        if (isset($payload['body']) && is_string($payload['body'])) {
            $payload['body'] = GermanUmlautFixer::fix($payload['body']);
        }
        if (isset($payload['actions']) && is_array($payload['actions'])) {
            foreach ($payload['actions'] as $i => $action) {
                if (isset($action['title']) && is_string($action['title'])) {
                    $payload['actions'][$i]['title'] = GermanUmlautFixer::fix($action['title']);
                }
            }
        }
        return $payload;
    }

    public function getPublicKey(): string
    {
        $rows = $this->db->query(
            "SELECT `value` FROM platform_settings WHERE `key` = 'vapid_public_key' LIMIT 1"
        );
        if (empty($rows)) return '';
        $r = $rows[0];
        return is_array($r) ? ($r['value'] ?? '') : ($r->value ?? '');
    }

    public function subscribe(int $userId, int $webappId, array $data): bool
    {
        $endpoint = $data['endpoint'] ?? '';
        $p256dh   = $data['keys']['p256dh'] ?? '';
        $auth     = $data['keys']['auth'] ?? '';
        $ua       = $data['user_agent'] ?? '';

        if (!$endpoint || !$p256dh || !$auth) return false;

        $this->db->execute(
            "INSERT INTO push_subscriptions (user_id, webapp_id, endpoint, p256dh, auth, user_agent)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), webapp_id = VALUES(webapp_id),
                 p256dh = VALUES(p256dh), auth = VALUES(auth), user_agent = VALUES(user_agent)",
            [$userId, $webappId, $endpoint, $p256dh, $auth, $ua]
        );
        return true;
    }

    public function unsubscribe(int $userId, string $endpoint): bool
    {
        $this->db->execute(
            "DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint = ?",
            [$userId, $endpoint]
        );
        return true;
    }

    public function sendToUser(int $userId, int $webappId, array $payload): array
    {
        $payload = $this->injectIcon($webappId, $payload);
        $payload = $this->normalizeUmlauts($payload);  // v2.3
        $subs = $this->db->query(
            "SELECT * FROM push_subscriptions WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        return $this->sendToSubscriptions($subs, $payload);
    }

    public function sendToWebApp(int $webappId, array $payload): array
    {
        $payload = $this->injectIcon($webappId, $payload);
        $payload = $this->normalizeUmlauts($payload);  // v2.3
        $subs = $this->db->query(
            "SELECT * FROM push_subscriptions WHERE webapp_id = ?",
            [$webappId]
        );
        return $this->sendToSubscriptions($subs, $payload);
    }

    private function sendToSubscriptions(array $subs, array $payload): array
    {
        if (empty($subs)) return ['sent' => 0, 'failed' => 0, 'errors' => []];

        $wp          = $this->getWebPush();
        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);

        foreach ($subs as $sub) {
            $endpoint = is_array($sub) ? $sub['endpoint'] : $sub->endpoint;
            $p256dh   = is_array($sub) ? $sub['p256dh']   : $sub->p256dh;
            $auth     = is_array($sub) ? $sub['auth']      : $sub->auth;

            $subscription = Subscription::create([
                'endpoint'  => $endpoint,
                'publicKey' => $p256dh,
                'authToken' => $auth,
            ]);
            $wp->queueNotification($subscription, $jsonPayload);
        }

        $sent = 0; $failed = 0; $errors = [];

        foreach ($wp->flush() as $report) {
            if ($report->isSuccess()) {
                $sent++;
            } else {
                $failed++;
                if ($report->isSubscriptionExpired()) {
                    $this->db->execute(
                        "DELETE FROM push_subscriptions WHERE endpoint = ?",
                        [$report->getEndpoint()]
                    );
                }
                $errors[] = $report->getReason();
            }
        }

        return ['sent' => $sent, 'failed' => $failed, 'errors' => $errors];
    }
}
