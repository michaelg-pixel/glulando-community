<?php
/**
 * glulando.de — SuperAdmin Billing Extension v1.0
 *
 * Read-only Endpoints fuer Plans & Billing Tabs:
 *   - DS24 Produkt-Mapping
 *   - IPN-Logs (audit_log + pending_purchases.raw_ipn)
 *   - Refund-Disputes (refund_requests + feature_purchases.status='refunded')
 *
 * Schreibende Operationen folgen in v2.x.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminBillingExtController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ════════════════════════════════════════════
    // 1. DS24 PRODUKT-MAPPING
    // ════════════════════════════════════════════
    public function productMappings(): void
    {
        $rows = $this->db->query(
            "SELECT m.id, m.webapp_id, m.product_id, m.digistore_product_id, m.label,
                    m.plan, m.billing_type, m.access_level, m.active, m.created_at,
                    w.name AS webapp_name
             FROM digistore_product_mappings m
             LEFT JOIN webapps w ON w.id = m.webapp_id
             ORDER BY m.active DESC, m.id DESC"
        );

        $platformSettings = $this->db->query(
            "SELECT `key`, `value` FROM platform_settings
             WHERE `key` LIKE 'digistore_product_%'"
        );
        $settingsList = [];
        foreach ($platformSettings as $s) {
            $settingsList[] = ['key' => $s->key, 'product_id' => $s->value];
        }

        Response::success([
            'mappings'         => $rows,
            'platform_settings'=> $settingsList,
            'count'            => count($rows),
        ]);
    }

    // ════════════════════════════════════════════
    // 2. IPN-LOGS (kombiniert)
    // ════════════════════════════════════════════
    public function ipnLogs(): void
    {
        $limit  = max(1, min(200, (int)($_GET['limit'] ?? 100)));
        $event  = trim((string)($_GET['event'] ?? ''));

        $where  = "(action = 'digistore24_ipn' OR action = 'platform_ds24_ipn')";
        $params = [];
        if ($event !== '') {
            $where .= " AND JSON_UNQUOTE(JSON_EXTRACT(new_value, '$.event')) = ?";
            $params[] = $event;
        }

        $auditRows = $this->db->query(
            "SELECT id, created_at, action, new_value, old_value, ip_address
             FROM audit_log
             WHERE {$where}
             ORDER BY id DESC
             LIMIT {$limit}",
            $params
        );

        $logs = [];
        foreach ($auditRows as $r) {
            $payload = $this->decodeJson($r->new_value);
            $logs[] = [
                'id'         => (int)$r->id,
                'source'     => $r->action,
                'event'      => (string)($payload['event'] ?? ''),
                'order_id'   => (string)($payload['order_id'] ?? ''),
                'product_id' => (string)($payload['product_id'] ?? ''),
                'email'      => (string)($payload['email'] ?? ''),
                'amount'     => (float)($payload['amount_brutto']
                                     ?? $payload['billing_amount']
                                     ?? $payload['amount'] ?? 0),
                'currency'   => (string)($payload['currency'] ?? 'EUR'),
                'created_at' => $r->created_at,
                'ip'         => $r->ip_address,
                'dedup_key'  => $r->old_value,
            ];
        }

        // Plus pending_purchases (eigene IPN-Quelle, noch nicht aktiviert)
        $pendingRows = $this->db->query(
            "SELECT id, setup_token, digistore_order_id, digistore_product_id,
                    buyer_email, amount_eur, plan_key, used_at, expires_at,
                    is_test, created_at
             FROM pending_purchases
             ORDER BY id DESC
             LIMIT 50"
        );

        $pending = [];
        foreach ($pendingRows as $p) {
            $pending[] = [
                'id'         => (int)$p->id,
                'order_id'   => (string)($p->digistore_order_id ?? ''),
                'product_id' => (string)($p->digistore_product_id ?? ''),
                'email'      => (string)$p->buyer_email,
                'amount'     => (float)$p->amount_eur,
                'plan'       => (string)$p->plan_key,
                'used_at'    => $p->used_at,
                'expires_at' => $p->expires_at,
                'is_test'    => (bool)$p->is_test,
                'created_at' => $p->created_at,
            ];
        }

        $stats = $this->db->queryOne(
            "SELECT
                SUM(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(new_value,'$.event'))='payment' THEN 1 ELSE 0 END) AS payments,
                SUM(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(new_value,'$.event'))='refund' THEN 1 ELSE 0 END) AS refunds,
                SUM(CASE WHEN JSON_UNQUOTE(JSON_EXTRACT(new_value,'$.event'))='subscription_payment' THEN 1 ELSE 0 END) AS subs,
                COUNT(*) AS total
             FROM audit_log
             WHERE (action='digistore24_ipn' OR action='platform_ds24_ipn')"
        );

        Response::success([
            'logs'    => $logs,
            'pending' => $pending,
            'stats'   => [
                'total_ipn'       => (int)($stats->total ?? 0),
                'payments'        => (int)($stats->payments ?? 0),
                'refunds'         => (int)($stats->refunds ?? 0),
                'subscription'    => (int)($stats->subs ?? 0),
                'pending_unused'  => (int)$this->db->queryOne(
                    "SELECT COUNT(*) AS c FROM pending_purchases WHERE used_at IS NULL"
                )->c,
            ],
        ]);
    }

    // ════════════════════════════════════════════
    // 3. REFUND-DISPUTES
    // ════════════════════════════════════════════
    public function refundDisputes(): void
    {
        // Course-Refunds (User-initiiert ueber Lite-Flow)
        $courseRefunds = $this->db->query(
            "SELECT r.id, r.webapp_id, r.user_id, r.course_id, r.status, r.reason,
                    r.refund_credits, r.resolved_by, r.resolved_at, r.created_at,
                    u.email AS user_email, u.first_name, u.last_name,
                    w.name AS webapp_name
             FROM refund_requests r
             LEFT JOIN users u ON u.id = r.user_id
             LEFT JOIN webapps w ON w.id = r.webapp_id
             ORDER BY r.id DESC
             LIMIT 100"
        );

        // Plattform-Feature-Refunds (DS24 IPN event=refund)
        $featureRefunds = $this->db->query(
            "SELECT id, webapp_id, tenant_id, feature_key, digistore_order_id,
                    digistore_product_id, amount_eur, status, refunded_at,
                    grace_until, purchased_at, pending_email
             FROM feature_purchases
             WHERE status = 'refunded'
             ORDER BY refunded_at DESC
             LIMIT 100"
        );

        $stats = $this->db->queryOne(
            "SELECT
                (SELECT COUNT(*) FROM refund_requests) AS course_total,
                (SELECT COUNT(*) FROM refund_requests WHERE status='requested') AS course_open,
                (SELECT COUNT(*) FROM refund_requests WHERE status='refunded') AS course_done,
                (SELECT COUNT(*) FROM feature_purchases WHERE status='refunded') AS feature_refunds,
                (SELECT COUNT(*) FROM feature_purchases WHERE status='refunded' AND grace_until > NOW()) AS in_grace"
        );

        Response::success([
            'course_refunds'  => $courseRefunds,
            'feature_refunds' => $featureRefunds,
            'stats'           => [
                'course_total'   => (int)($stats->course_total ?? 0),
                'course_open'    => (int)($stats->course_open ?? 0),
                'course_done'    => (int)($stats->course_done ?? 0),
                'feature_refunds'=> (int)($stats->feature_refunds ?? 0),
                'in_grace'       => (int)($stats->in_grace ?? 0),
            ],
        ]);
    }

    // ════════════════════════════════════════════
    // HELPERS
    // ════════════════════════════════════════════
    private function decodeJson($raw): array
    {
        if (is_array($raw))  return $raw;
        if (is_object($raw)) return (array)$raw;
        if (is_string($raw) && $raw !== '') {
            $d = json_decode($raw, true);
            return is_array($d) ? $d : [];
        }
        return [];
    }
}
