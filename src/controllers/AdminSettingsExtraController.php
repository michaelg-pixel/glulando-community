<?php
/**
 * glulando.de — Admin Settings Extra Controller
 * Credit-Preise + Benachrichtigungen fuer Settings-Tabs
 * 
 * Endpoints:
 * GET  /admin/settings/credits       → Preise + Pakete laden
 * PATCH /admin/settings/credits      → Preise speichern
 * GET  /admin/settings/notifications → Benachrichtigungen laden
 * PATCH /admin/settings/notifications → Benachrichtigungen speichern
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminSettingsExtraController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ─── Credit-Preise ──────────────────────────────────────

    public function getCreditSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $webapp = $this->db->query(
            "SELECT credit_price_per_unit, free_credits_on_signup FROM webapps WHERE id = ?",
            [$webappId]
        );

        $packages = $this->db->query(
            "SELECT * FROM credit_packages WHERE (webapp_id = ? OR webapp_id IS NULL) AND active = 1 ORDER BY sort_order ASC",
            [$webappId]
        );

        $costs = $this->db->query(
            "SELECT feature_key, category, credits_required, description FROM credit_costs WHERE active = 1 ORDER BY category, feature_key"
        );

        Response::success([
            'pricing' => [
                'credit_price_per_unit'  => (float) ($webapp[0]->credit_price_per_unit ?? 0.15),
                'free_credits_on_signup' => (int) ($webapp[0]->free_credits_on_signup ?? 10),
            ],
            'packages' => $packages,
            'costs'    => $costs,
        ]);
    }

    public function updateCreditSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $updates = [];
        $params  = [];

        if (isset($data['credit_price_per_unit'])) {
            $price = max(0.01, (float) $data['credit_price_per_unit']);
            $updates[] = "credit_price_per_unit = ?";
            $params[]  = $price;
        }
        if (isset($data['free_credits_on_signup'])) {
            $free = max(0, (int) $data['free_credits_on_signup']);
            $updates[] = "free_credits_on_signup = ?";
            $params[]  = $free;
        }

        if (empty($updates)) {
            Response::error('Keine Aenderungen.', 422);
            return;
        }

        $params[] = $webappId;
        $this->db->query(
            "UPDATE webapps SET " . implode(', ', $updates) . " WHERE id = ?",
            $params
        );

        Response::success(['message' => 'Credit-Preise aktualisiert.']);
    }

    // ─── Benachrichtigungen ─────────────────────────────────

    public function getNotificationSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $webapp = $this->db->query(
            "SELECT notify_new_member, notify_new_ticket, notify_low_credits, notify_weekly_report FROM webapps WHERE id = ?",
            [$webappId]
        );

        $w = $webapp[0] ?? null;

        Response::success([
            'notifications' => [
                'notify_new_member'    => (bool) ($w->notify_new_member ?? true),
                'notify_new_ticket'    => (bool) ($w->notify_new_ticket ?? true),
                'notify_low_credits'   => (bool) ($w->notify_low_credits ?? true),
                'notify_weekly_report' => (bool) ($w->notify_weekly_report ?? false),
            ],
        ]);
    }

    public function updateNotificationSettings(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $allowed = ['notify_new_member', 'notify_new_ticket', 'notify_low_credits', 'notify_weekly_report'];
        $updates = [];
        $params  = [];

        foreach ($allowed as $field) {
            if (isset($data[$field])) {
                $updates[] = "{$field} = ?";
                $params[]  = (int) (bool) $data[$field];
            }
        }

        if (empty($updates)) {
            Response::error('Keine Aenderungen.', 422);
            return;
        }

        $params[] = $webappId;
        $this->db->query(
            "UPDATE webapps SET " . implode(', ', $updates) . " WHERE id = ?",
            $params
        );

        Response::success(['message' => 'Benachrichtigungen aktualisiert.']);
    }
}
