<?php

namespace Glulando\Services;

use Glulando\Core\Database;
use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

class PushService
{
    private Database $db;
    private ?WebPush $webPush = null;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * VAPID-Auth aus platform_settings laden + WebPush initialisieren
     */
    private function getWebPush(): WebPush
    {
        if ($this->webPush) {
            return $this->webPush;
        }

        $rows = $this->db->query(
            "SELECT `key`, `value` FROM platform_settings WHERE `key` IN ('vapid_public_key','vapid_private_key','vapid_subject')"
        );
        $settings = [];
        foreach ($rows as $r) {
            $settings[$r['key']] = $r['value'];
        }

        if (empty($settings['vapid_public_key']) || empty($settings['vapid_private_key'])) {
            throw new \RuntimeException('VAPID Keys nicht konfiguriert. Bitte scripts/generate-vapid-keys.php ausfuehren.');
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

    /**
     * VAPID Public Key fuer Frontend
     */
    public function getPublicKey(): string
    {
        $row = $this->db->query(
            "SELECT `value` FROM platform_settings WHERE `key` = 'vapid_public_key' LIMIT 1"
        );
        return $row[0]['value'] ?? '';
    }

    /**
     * Subscription speichern
     */
    public function subscribe(int $userId, int $webappId, array $data): bool
    {
        $endpoint = $data['endpoint'] ?? '';
        $p256dh   = $data['keys']['p256dh'] ?? '';
        $auth     = $data['keys']['auth'] ?? '';
        $ua       = $data['user_agent'] ?? '';

        if (!$endpoint || !$p256dh || !$auth) {
            return false;
        }

        $this->db->query(
            "INSERT INTO push_subscriptions (user_id, webapp_id, endpoint, p256dh, auth, user_agent)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE p256dh = VALUES(p256dh), auth = VALUES(auth), user_agent = VALUES(user_agent)",
            [$userId, $webappId, $endpoint, $p256dh, $auth, $ua]
        );
        return true;
    }

    /**
     * Subscription loeschen
     */
    public function unsubscribe(int $userId, string $endpoint): bool
    {
        $this->db->query(
            "DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint = ?",
            [$userId, $endpoint]
        );
        return true;
    }

    /**
     * Push an einen einzelnen User senden
     */
    public function sendToUser(int $userId, int $webappId, array $payload): array
    {
        $subs = $this->db->query(
            "SELECT * FROM push_subscriptions WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        return $this->sendToSubscriptions($subs, $payload);
    }

    /**
     * Push an alle Members einer WebApp
     */
    public function sendToWebApp(int $webappId, array $payload): array
    {
        $subs = $this->db->query(
            "SELECT * FROM push_subscriptions WHERE webapp_id = ?",
            [$webappId]
        );
        return $this->sendToSubscriptions($subs, $payload);
    }

    /**
     * Intern: Subscriptions durchgehen und senden
     */
    private function sendToSubscriptions(array $subs, array $payload): array
    {
        if (empty($subs)) {
            return ['sent' => 0, 'failed' => 0, 'errors' => []];
        }

        $wp = $this->getWebPush();
        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);

        foreach ($subs as $sub) {
            $subscription = Subscription::create([
                'endpoint' => $sub['endpoint'],
                'publicKey' => $sub['p256dh'],
                'authToken' => $sub['auth'],
            ]);
            $wp->queueNotification($subscription, $jsonPayload);
        }

        $sent = 0;
        $failed = 0;
        $errors = [];

        foreach ($wp->flush() as $report) {
            if ($report->isSuccess()) {
                $sent++;
            } else {
                $failed++;
                $endpoint = $report->getEndpoint();
                // Abgelaufene Subscriptions entfernen
                if ($report->isSubscriptionExpired()) {
                    $this->db->query(
                        "DELETE FROM push_subscriptions WHERE endpoint = ?",
                        [$endpoint]
                    );
                }
                $errors[] = $report->getReason();
            }
        }

        return ['sent' => $sent, 'failed' => $failed, 'errors' => $errors];
    }
}
