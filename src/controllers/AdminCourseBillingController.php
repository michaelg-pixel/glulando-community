<?php
/**
 * glulando.de - AdminCourseBillingController v1.0
 *
 * Dedizierter Endpoint zum Setzen von billing_type (one_time/monthly/
 * yearly/lifetime) fuer Kurse und Bundles - ohne den grossen
 * AdminCourseController anzufassen.
 *
 * Endpoints:
 *   GET  /api/v1/admin/courses/{id}/billing   -> aktuelle Billing-Settings
 *   POST /api/v1/admin/courses/{id}/billing   -> billing_type setzen
 *   GET  /api/v1/admin/bundles/{id}/billing   -> aktuelle Billing-Settings
 *   POST /api/v1/admin/bundles/{id}/billing   -> billing_type setzen
 *
 * Body: { billing_type: 'monthly', billing_period_days: 30 }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminCourseBillingController
{
    private const TYPES = ['one_time', 'monthly', 'yearly', 'lifetime'];
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getCourseBilling(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        $row = $this->db->queryOne(
            "SELECT id, title, billing_type, billing_period_days, price, digistore_product_id
             FROM courses WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$row) { Response::error('Kurs nicht gefunden', 404); return; }
        Response::success([
            'id'                   => (int)$row->id,
            'title'                => $row->title,
            'billing_type'         => $row->billing_type ?: 'one_time',
            'billing_period_days'  => $row->billing_period_days ? (int)$row->billing_period_days : null,
            'price'                => $row->price !== null ? (float)$row->price : null,
            'digistore_product_id' => $row->digistore_product_id ?: '',
            'allowed_types'        => self::TYPES,
        ]);
    }

    public function setCourseBilling(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$id, $wid])) {
            Response::error('Kurs nicht gefunden', 404);
            return;
        }
        [$type, $days] = $this->parseInput();
        $this->db->execute(
            "UPDATE courses SET billing_type = ?, billing_period_days = ? WHERE id = ?",
            [$type, $days, $id]
        );
        Response::success(['billing_type' => $type, 'billing_period_days' => $days], 'Abrechnung aktualisiert');
    }

    public function getBundleBilling(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        $row = $this->db->queryOne(
            "SELECT id, name AS title, billing_type, bundle_price, digistore_product_id
             FROM course_bundles WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$row) { Response::error('Bundle nicht gefunden', 404); return; }
        Response::success([
            'id'                   => (int)$row->id,
            'title'                => $row->title,
            'billing_type'         => $row->billing_type ?: 'one_time',
            'price'                => $row->bundle_price !== null ? (float)$row->bundle_price : null,
            'digistore_product_id' => $row->digistore_product_id ?: '',
            'allowed_types'        => self::TYPES,
        ]);
    }

    public function setBundleBilling(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$this->db->queryOne("SELECT id FROM course_bundles WHERE id = ? AND webapp_id = ?", [$id, $wid])) {
            Response::error('Bundle nicht gefunden', 404);
            return;
        }
        [$type, ] = $this->parseInput();
        $this->db->execute(
            "UPDATE course_bundles SET billing_type = ? WHERE id = ?",
            [$type, $id]
        );
        Response::success(['billing_type' => $type], 'Abrechnung aktualisiert');
    }

    private function parseInput(): array
    {
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $type = strtolower(trim((string)($in['billing_type'] ?? 'one_time')));
        if (!in_array($type, self::TYPES, true)) {
            Response::error('Ungueltiger billing_type. Erlaubt: ' . implode(', ', self::TYPES), 422);
            exit;
        }
        $days = isset($in['billing_period_days']) && (int)$in['billing_period_days'] > 0
            ? (int)$in['billing_period_days']
            : null;
        return [$type, $days];
    }

    private function wid(): int
    {
        $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $w;
    }
}
