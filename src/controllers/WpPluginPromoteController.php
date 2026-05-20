<?php
/**
 * glulando.de — WpPluginPromoteController v1.1 (20.05.2026)
 *
 * v1.1 Bugfix:
 *   - getWebappId() liest jetzt aus $GLOBALS['auth_user'] (JWT) statt $_SESSION.
 *     Die Plattform nutzt JWT via AuthMiddleware, NIEMALS Sessions.
 *   - users hat KEINE webapp_id, nur tenant_id. Webapp wird via
 *     $GLOBALS['webapp_id'] (ContextSwitch) ODER tenants->webapps abgeleitet.
 *
 * Admin-Endpoints fuer KI-Experten-Plugin-Promo:
 *   GET  /admin/wp-plugins/available
 *   POST /admin/wp-plugins/{id}/generate-post
 *
 * Rate-Limit: max. 5 Draft-Generierungen pro Webapp pro Stunde.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WpPluginPromoteService;

class WpPluginPromoteController
{
    private Database $db;
    private WpPluginPromoteService $svc;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->svc = new WpPluginPromoteService();
    }

    public function available(): void
    {
        Response::success(['plugins' => $this->svc->listAvailablePlugins($this->getWebappId())]);
    }

    public function generatePost(array $params): void
    {
        @set_time_limit(120);

        $pluginId = (int)($params['id'] ?? 0);
        if (!$pluginId) { Response::error('Plugin-ID fehlt', 400); return; }

        $webappId = $this->getWebappId();
        if (!$webappId) { Response::error('Keine Community gefunden', 400); return; }

        if ($this->isRateLimited($webappId)) {
            Response::error('Limit erreicht (max. 5 Generierungen/h). Bitte spaeter erneut.', 429);
            return;
        }

        $data = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
        $expertId = isset($data['expert_id']) ? (int)$data['expert_id'] : null;
        $spaceId  = isset($data['space_id']) ? (int)$data['space_id'] : null;

        $result = $this->svc->createDraft($webappId, $pluginId, $expertId ?: null, $spaceId ?: null);

        if (!$result['success']) {
            Response::error($result['error'] ?? 'Generierung fehlgeschlagen', 400);
            return;
        }

        $this->logGeneration($webappId);
        Response::success($result);
    }

    /**
     * v1.1: Reihenfolge der Webapp-Aufloesung:
     *   1. $GLOBALS['webapp_id'] (ContextSwitch durch AuthMiddleware gesetzt)
     *   2. Erste aktive Webapp des Tenant-Owners
     */
    private function getWebappId(): int
    {
        if (!empty($GLOBALS['webapp_id'])) {
            return (int)$GLOBALS['webapp_id'];
        }

        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) return 0;

        $userId = $this->extractUserId($authUser);
        if (!$userId) return 0;

        // Tenant-Owner -> erste Webapp
        $row = $this->db->queryOne(
            "SELECT w.id
               FROM users u
               JOIN tenants t ON t.owner_user_id = u.id
               JOIN webapps w ON w.tenant_id = t.id
              WHERE u.id = ? AND w.status = 'active'
           ORDER BY w.id ASC LIMIT 1",
            [$userId]
        );
        if ($row) return (int)$row->id;

        // Fallback: User ist Moderator irgendeiner Webapp
        $row = $this->db->queryOne(
            "SELECT webapp_id FROM user_community_memberships
              WHERE user_id = ? AND role IN ('moderator','admin')
           ORDER BY id ASC LIMIT 1",
            [$userId]
        );
        return $row ? (int)$row->webapp_id : 0;
    }

    private function extractUserId($payload): int
    {
        if (is_object($payload)) {
            return (int)($payload->id ?? $payload->sub ?? 0);
        }
        if (is_array($payload)) {
            return (int)($payload['id'] ?? $payload['sub'] ?? 0);
        }
        return 0;
    }

    private function isRateLimited(int $webappId): bool
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM mail_rate_limits
              WHERE scope = 'tenant' AND scope_value = ?
                AND action = 'wp_plugin_promote'
                AND occurred_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [(string)$webappId]
        );
        return $row && (int)$row->c >= 5;
    }

    private function logGeneration(int $webappId): void
    {
        try {
            $this->db->insert(
                "INSERT INTO mail_rate_limits (scope, scope_value, action, webapp_id, occurred_at)
                 VALUES ('tenant', ?, 'wp_plugin_promote', ?, NOW())",
                [(string)$webappId, $webappId]
            );
        } catch (\Throwable $e) {
            error_log('[WpPluginPromote] Rate-Log Fehler: ' . $e->getMessage());
        }
    }
}
