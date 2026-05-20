<?php
/**
 * glulando.de — WpPluginPromoteController v1.0 (20.05.2026)
 *
 * Admin-Endpoints fuer KI-Experten-Plugin-Promo:
 *   GET  /admin/wp-plugins/available         — Liste verfuegbarer Plugins
 *   POST /admin/wp-plugins/{id}/generate-post — Generiert Post-Draft
 *
 * Rate-Limit: max. 5 Draft-Generierungen pro Webapp pro Stunde
 * (verhindert AI-Spam wenn Admin versehentlich Loop triggert).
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

        // Rate-Limit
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

    private function getWebappId(): int
    {
        $uid = $_SESSION['user_id'] ?? null;
        if (!$uid) return 0;
        $row = $this->db->queryOne(
            "SELECT webapp_id FROM users WHERE id = ? LIMIT 1",
            [(int)$uid]
        );
        return $row ? (int)$row->webapp_id : 0;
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
