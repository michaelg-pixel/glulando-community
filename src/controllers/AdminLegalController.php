<?php
/**
 * glulando — Admin Legal Download Controller v1.0
 *
 * Stellt Admin-relevante Rechtsdokumente zum Download bereit:
 * - AVV (Auftragsverarbeitungsvertrag) als PDF
 * - Signierungs-Nachweis aus `contracts`-Tabelle (Datum, IP, Version)
 *
 * Routes:
 *   GET  /api/v1/admin/legal/avv-pdf      Redirect auf statische PDF-URL
 *   GET  /api/v1/admin/legal/status       Signierungs-Status (contracts + tos_accepted_at)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminLegalController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Liefert die Signierungs-Historie des aktuellen Admin-Tenants.
     * Zeigt welche Vertraege akzeptiert wurden, wann, mit welcher Version und IP.
     */
    public function status(array $params = []): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert.', 401); return; }
        $user = $this->db->queryOne("SELECT tenant_id FROM users WHERE id = ?", [$auth->sub]);
        if (!$user) { Response::error('User nicht gefunden.', 404); return; }
        $tenantId = (int) $user->tenant_id;

        $tenant = $this->db->queryOne("SELECT id, name, tos_accepted_at, tos_version, contract_signed_at, contract_pdf_url FROM tenants WHERE id = ?", [$tenantId]);
        $contracts = $this->db->query("SELECT id, type, version, signed_at, ip_address, pdf_url, created_at FROM contracts WHERE tenant_id = ? ORDER BY created_at DESC", [$tenantId]);

        // Consent-Log Einträge für AVV
        $avvConsent = $this->db->queryOne("SELECT created_at, ip_address, version FROM consent_log WHERE tenant_id = ? AND consent_type = 'avv' ORDER BY id DESC LIMIT 1", [$tenantId]);

        Response::success([
            'tenant' => [
                'id' => $tenant->id ?? null,
                'name' => $tenant->name ?? null,
                'tos_accepted_at' => $tenant->tos_accepted_at ?? null,
                'tos_version' => $tenant->tos_version ?? null,
                'contract_signed_at' => $tenant->contract_signed_at ?? null,
            ],
            'contracts' => $contracts,
            'avv_consent' => $avvConsent,
            'downloads' => [
                'avv_pdf' => '/assets/legal/avv-v1.0.pdf',
                'avv_text' => '/api/v1/legal/avv',
            ],
        ]);
    }

    /**
     * Liefert die AVV-PDF direkt aus (Stream) — verhindert, dass ein User der
     * nicht eingeloggt ist, die URL rausfindet. Die PDF liegt trotzdem statisch
     * unter /assets/legal/avv-v1.0.pdf und ist via Admin-UI verlinkt.
     */
    public function avvPdf(array $params = []): void
    {
        $path = __DIR__ . '/../../public/assets/legal/avv-v1.0.pdf';
        if (!file_exists($path)) { Response::error('AVV-PDF nicht gefunden.', 404); return; }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="AVV-Glulando-Art28-DSGVO.pdf"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;
    }
}
