<?php
/**
 * SetupController v1.0 — DS24 Post-Purchase Setup (Lite §14)
 *
 * GET  /setup?token=...           → render setup form
 * POST /api/v1/setup/start        → trigger provisioning (Stub bis Schritt 4b)
 * GET  /api/v1/setup/status/{id}  → polling status (Stub bis Schritt 4b)
 *
 * Folge-Schritte:
 *  4b: ProvisioningController + Job-Worker (DB, Branding, Experten, Affiliate, Posts)
 *  4e: BillingController IPN-Hook erzeugt setup_token in pending_purchases
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SetupController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /setup — Render Setup-Form.
     * Token-Validierung erfolgt im Backend; UI zeigt Form auch ohne valides Token,
     * Submit schlägt dann fehl (kein Leak ob Token existiert).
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
     * POST /api/v1/setup/start — Provisioning starten (STUB).
     * Wird in Schritt 4b durch echte Provisioning-Pipeline ersetzt.
     */
    public function start(array $params): void
    {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $token = trim($body['token'] ?? '');

        if (!$token) {
            Response::error('Token fehlt.', 422);
            return;
        }

        // TODO 4b: Token gegen pending_purchases validieren, Job anlegen, Async-Pipeline starten.
        Response::error(
            'Provisioning-Pipeline wird in Schritt 4b implementiert. (Setup-Page funktioniert, Backend folgt.)',
            501
        );
    }

    /**
     * GET /api/v1/setup/status/{jobId} — Provisioning-Status (STUB).
     */
    public function status(array $params): void
    {
        $jobId = $params['jobId'] ?? '';
        if (!$jobId) {
            Response::error('Job-ID fehlt.', 422);
            return;
        }
        // TODO 4b: Aus provisioning_jobs lesen.
        Response::error('Status-Endpoint wird in Schritt 4b implementiert.', 501);
    }

    /**
     * GET /api/v1/setup/check-subdomain?subdomain=... — Convenience-Alias
     * auf bestehenden AuthController::checkSubdomain. Setup-Form ruft direkt
     * /api/v1/auth/check-subdomain auf, daher hier nur als Backup-Route.
     */
    public function checkSubdomain(array $params): void
    {
        $sub = strtolower(trim($_GET['subdomain'] ?? ''));
        if (!preg_match('/^[a-z0-9\-]{3,32}$/', $sub)) {
            Response::success(['available' => false, 'reason' => 'invalid_format']);
            return;
        }
        $reserved = ['www','app','api','admin','community','mail','blog','www','support','help','docs','status','setup','login','register'];
        if (in_array($sub, $reserved, true)) {
            Response::success(['available' => false, 'reason' => 'reserved']);
            return;
        }
        $exists = $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ? LIMIT 1", [$sub]);
        Response::success(['available' => !$exists]);
    }
}
