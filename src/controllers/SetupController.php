<?php
/**
 * SetupController v2.0 — DS24 Post-Purchase Setup (Lite §14)
 * v2.0: start() + status() jetzt echt implementiert via ProvisioningService.
 *       Schritt 4b foundation: DB-Setup synchron, Branding/Experts/Affiliate/Posts kommen 4c+4d.
 *
 * GET  /setup?token=...           → render setup form
 * POST /api/v1/setup/start        → trigger provisioning
 * GET  /api/v1/setup/status/{id}  → polling status
 * GET  /api/v1/setup/check-subdomain?subdomain=... → backup alias
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ProvisioningService;

class SetupController
{
    private Database $db;
    private ProvisioningService $provisioning;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->provisioning = new ProvisioningService();
    }

    /**
     * GET /setup — Setup-Form rendern.
     */
    public function show(array $params): void
    {
        $viewPath = dirname(__DIR__, 2) . '/public/views/setup.php';
        if (!is_file($viewPath)) {
            Response::error('Setup-View nicht gefunden.', 500);
            return;
        }
        header('Content-Type: text/html; charset=utf-8');
        include $viewPath;
        exit;
    }

    /**
     * POST /api/v1/setup/start — Provisioning starten.
     */
    public function start(array $params): void
    {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $token = trim($body['token'] ?? '');

        if (!$token) {
            Response::error('Setup-Token fehlt.', 422);
            return;
        }

        $pendingPurchase = $this->provisioning->validateToken($token);
        if (!$pendingPurchase) {
            Response::error(
                'Setup-Link ungültig oder abgelaufen. Bitte verwende den Link aus deiner Bestätigungs-Mail.',
                403
            );
            return;
        }

        try {
            $result = $this->provisioning->provision($pendingPurchase, $body);
            Response::success(['job_id' => $result['job_uuid']], 'Provisioning gestartet');
        } catch (\Throwable $e) {
            error_log('[Setup] Provision-Fehler: ' . $e->getMessage());
            Response::error($e->getMessage(), 422);
        }
    }

    /**
     * GET /api/v1/setup/status/{jobId} — Provisioning-Status für Frontend-Polling.
     */
    public function status(array $params): void
    {
        $jobUuid = $params['jobId'] ?? '';
        if (!$jobUuid) {
            Response::error('Job-ID fehlt.', 422);
            return;
        }

        $status = $this->provisioning->getJobStatus($jobUuid);
        if (!$status) {
            Response::error('Job nicht gefunden.', 404);
            return;
        }

        Response::success($status);
    }

    /**
     * GET /api/v1/setup/check-subdomain?subdomain=... — Convenience-Alias.
     * Setup-Form ruft direkt /api/v1/auth/check-subdomain auf, daher hier nur als Backup.
     */
    public function checkSubdomain(array $params): void
    {
        $sub = strtolower(trim($_GET['subdomain'] ?? ''));
        if (!preg_match('/^[a-z0-9\-]{3,32}$/', $sub)) {
            Response::success(['available' => false, 'reason' => 'invalid_format']);
            return;
        }
        $reserved = ['www','app','api','admin','community','mail','blog','support',
                     'help','docs','status','setup','login','register','superadmin'];
        if (in_array($sub, $reserved, true)) {
            Response::success(['available' => false, 'reason' => 'reserved']);
            return;
        }
        $exists = $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ? LIMIT 1", [$sub]);
        Response::success(['available' => !$exists]);
    }
}
