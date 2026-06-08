<?php
/**
 * glulando.de — SuperAdmin Billing Bulk v1.0
 *
 * Bulk-Loeschen von Finance-Eintraegen (audit_log) im SuperAdmin.
 * Eigenstaendiger Controller, damit der grosse BillingController unangetastet
 * bleibt. Sicherheit identisch zu BillingController::deleteTransaction:
 * nur Zeilen mit action='digistore24_ipn' ODER action LIKE 'stripe_%'.
 *
 * Endpoint: POST /api/v1/superadmin/billing/transactions/bulk-delete
 * Body:     { "ids": [12, 34, 56] }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminBillingBulkController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function bulkDelete(): void
    {
        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $ids  = $data['ids'] ?? [];

        if (!is_array($ids) || count($ids) === 0) {
            Response::error('Keine IDs uebergeben.', 422);
            return;
        }

        // Auf gueltige positive Integer reduzieren + deduplizieren
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($v) => $v > 0)));
        if (count($ids) === 0) {
            Response::error('Keine gueltigen IDs.', 422);
            return;
        }

        // Limit zur Sicherheit (verhindert Riesen-IN-Listen)
        if (count($ids) > 1000) {
            Response::error('Zu viele Eintraege auf einmal (max. 1000).', 422);
            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        // Nur loeschbare Finance-Zeilen ermitteln (gleiche Whitelist wie Einzel-Delete)
        $deletableRows = $this->db->query(
            "SELECT id FROM audit_log
             WHERE id IN ({$placeholders})
               AND (action = 'digistore24_ipn' OR action LIKE 'stripe_%')",
            $ids
        );

        $deletableIds = array_map(fn($r) => (int)$r->id, $deletableRows);
        if (count($deletableIds) === 0) {
            Response::error('Keine loeschbaren Transaktionen gefunden.', 404);
            return;
        }

        $delPlaceholders = implode(',', array_fill(0, count($deletableIds), '?'));
        $this->db->execute(
            "DELETE FROM audit_log WHERE id IN ({$delPlaceholders})",
            $deletableIds
        );

        $adminId = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address)
             VALUES (?, 'revenue_tx_bulk_deleted', 'audit_log', 0, ?, ?)",
            [$adminId, json_encode(['deleted_ids' => $deletableIds, 'count' => count($deletableIds)]), $_SERVER['REMOTE_ADDR'] ?? '']
        );

        Response::success([
            'deleted'       => count($deletableIds),
            'deleted_ids'   => $deletableIds,
            'requested'     => count($ids),
        ]);
    }
}
