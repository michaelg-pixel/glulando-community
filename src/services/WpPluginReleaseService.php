<?php
/**
 * glulando.de — WpPluginReleaseService v1.0 (20.05.2026)
 *
 * Plugin-Release-Workflow (SuperAdmin):
 *   1. current_version + changelog in wp_plugins schreiben
 *   2. Push-Notification an alle aktiven Lizenz-Inhaber (mit registriertem User)
 *   3. Auto-Feed-Post im Plugin-Q&A-Space (support_space_id) mit Changelog
 *
 * Edge-Cases:
 *   - Wenn Plugin kein support_space_id hat -> kein Feed-Post (Push aber schon)
 *   - Wenn Lizenz keinen registrierten User hat (nur Email) -> kein Push
 *   - Bundle-Plugins werden nicht released (nur Items)
 *
 * Push-Trigger: 'admin_pushes' (vom User abschaltbar via Push-Preferences).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginReleaseService
{
    private const PLATFORM_WEBAPP_ID = 1;
    private const RELEASE_USER_ID    = 1; // Michael (SuperAdmin)

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Released eine neue Plugin-Version.
     *
     * @param int    $pluginId
     * @param string $version    z.B. "1.2.0"
     * @param string $changelog  Markdown/Plaintext
     * @return array { success, version, push, post, error? }
     */
    public function release(int $pluginId, string $version, string $changelog): array
    {
        $version   = trim($version);
        $changelog = trim($changelog);

        if ($pluginId <= 0 || $version === '') {
            return ['success' => false, 'error' => 'pluginId und version erforderlich'];
        }
        if (!preg_match('/^\d+\.\d+(\.\d+)?(-[a-zA-Z0-9.]+)?$/', $version)) {
            return ['success' => false, 'error' => 'Version-Format ungueltig (Beispiel: 1.2.0)'];
        }
        if (mb_strlen($changelog) > 5000) {
            return ['success' => false, 'error' => 'Changelog max 5000 Zeichen'];
        }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, is_bundle, support_space_id, current_version
               FROM wp_plugins WHERE id = ?",
            [$pluginId]
        );
        if (!$plugin) return ['success' => false, 'error' => 'Plugin nicht gefunden'];
        if ((int)($plugin->is_bundle ?? 0) === 1) {
            return ['success' => false, 'error' => 'Bundles haben keine eigene Version'];
        }

        // 1. wp_plugins update
        $this->db->execute(
            "UPDATE wp_plugins
                SET current_version = ?, changelog = ?, version_released_at = NOW()
              WHERE id = ?",
            [$version, $changelog !== '' ? $changelog : null, $pluginId]
        );

        $pluginName = (string)$plugin->name;

        // 2. Push an aktive Lizenz-Inhaber
        $pushResult = $this->sendPushNotifications($pluginId, $pluginName, $version, (string)$plugin->slug);

        // 3. Auto-Feed-Post im Q&A-Space
        $postResult = $this->createFeedPost(
            (int)($plugin->support_space_id ?? 0),
            $pluginName,
            $version,
            $changelog,
            (string)$plugin->slug
        );

        error_log("[WpPluginRelease] {$plugin->slug} v{$version}: push={$pushResult['sent']}/{$pushResult['total']}, post=" . ($postResult['post_id'] ?? 'no'));

        return [
            'success' => true,
            'version' => $version,
            'push'    => $pushResult,
            'post'    => $postResult,
        ];
    }

    private function sendPushNotifications(int $pluginId, string $pluginName,
                                            string $version, string $slug): array
    {
        // Distinkte User mit aktiver Lizenz (egal welcher Plan, ausser Trial)
        $users = $this->db->query(
            "SELECT DISTINCT user_id
               FROM wp_plugin_licenses
              WHERE plugin_id = ?
                AND status = 'active'
                AND plan != 'trial'
                AND user_id IS NOT NULL",
            [$pluginId]
        );
        if (empty($users)) {
            return ['sent' => 0, 'failed' => 0, 'total' => 0, 'reason' => 'keine_registrierten_user'];
        }

        $payload = [
            'title' => 'Plugin-Update verf\u{00fc}gbar',
            'body'  => "{$pluginName} v{$version} ist jetzt verf\u{00fc}gbar.",
            'icon'  => '/assets/img/icon-192.png',
            'url'   => 'https://glulando.de/plugin/' . $slug,
            'tag'   => 'wp-plugin-release-' . $pluginId,
        ];

        $sent = 0; $failed = 0;
        try {
            $push = new PushService();
            foreach ($users as $u) {
                $uid = (int)$u->user_id;
                if ($uid <= 0) continue;

                // Erste Subscription des Users (egal welche webapp_id)
                $sub = $this->db->queryOne(
                    "SELECT webapp_id FROM push_subscriptions
                      WHERE user_id = ? ORDER BY id DESC LIMIT 1",
                    [$uid]
                );
                if (!$sub) { $failed++; continue; }

                $result = $push->sendToUser($uid, (int)$sub->webapp_id, $payload, 'admin_pushes');
                $sent   += ($result['sent']   ?? 0);
                $failed += ($result['failed'] ?? 0);
            }
        } catch (\Throwable $e) {
            error_log("[WpPluginRelease] Push-Fehler: " . $e->getMessage());
            return ['sent' => $sent, 'failed' => $failed, 'total' => count($users), 'error' => 'push_service_error'];
        }

        return ['sent' => $sent, 'failed' => $failed, 'total' => count($users)];
    }

    private function createFeedPost(int $spaceId, string $pluginName, string $version,
                                     string $changelog, string $slug): array
    {
        if ($spaceId <= 0) {
            return ['post_id' => null, 'reason' => 'kein_support_space'];
        }

        // Space-Existenz pruefen (status active, in webapp_id=1)
        $space = $this->db->queryOne(
            "SELECT id FROM community_spaces
              WHERE id = ? AND webapp_id = ?
                AND status = 'active'
                AND (is_archived = 0 OR is_archived IS NULL) LIMIT 1",
            [$spaceId, self::PLATFORM_WEBAPP_ID]
        );
        if (!$space) {
            return ['post_id' => null, 'reason' => 'space_nicht_verfuegbar'];
        }

        $content = $this->buildPostContent($pluginName, $version, $changelog, $slug);

        try {
            $postId = $this->db->insert(
                "INSERT INTO posts
                    (webapp_id, space_id, user_id, content, media_type,
                     is_ai_generated, moderation_status, is_pinned, created_at)
                 VALUES (?, ?, ?, ?, 'none', 0, 'approved', 0, NOW())",
                [self::PLATFORM_WEBAPP_ID, $spaceId, self::RELEASE_USER_ID, $content]
            );
            return ['post_id' => (int)$postId, 'space_id' => $spaceId];
        } catch (\Throwable $e) {
            error_log("[WpPluginRelease] Feed-Post-Fehler: " . $e->getMessage());
            return ['post_id' => null, 'reason' => 'db_error'];
        }
    }

    private function buildPostContent(string $pluginName, string $version,
                                       string $changelog, string $slug): string
    {
        $header = "\u{1F389} {$pluginName} v{$version} ist da!\n\n";
        if ($changelog !== '') {
            $header .= "Was ist neu:\n{$changelog}\n\n";
        }
        $header .= "Plugin in WordPress aktualisieren oder neueste ZIP herunterladen: https://glulando.de/plugin/{$slug}";
        // Max 4000 Zeichen (posts.content TEXT, aber UI-Limit)
        return mb_substr($header, 0, 4000);
    }
}
