<?php
/**
 * glulando.de — SuperAdmin Partner Controller v1.1
 *
 * v1.1 Bugfixes:
 *   - update(): Notes speichert NULL bei leerem Wert (statt "")
 *   - update(): commission_rate prueft is_numeric (statt NaN->0 Silent-Fail)
 *
 * Verwaltung der Affiliate-Partner (Preregistrations von /partner)
 *
 * Endpoints:
 *   GET    /api/v1/superadmin/partners              Liste mit Filter + Pagination
 *   GET    /api/v1/superadmin/partners/stats        Kennzahlen
 *   GET    /api/v1/superadmin/partners/{id}         Detail inkl. User-Agent
 *   PATCH  /api/v1/superadmin/partners/{id}         Status / Commission / Notes
 *   DELETE /api/v1/superadmin/partners/{id}         Harte Loeschung (DSGVO)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminPartnerController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(): void
    {
        $status = $_GET['status'] ?? null;
        $search = trim($_GET['q'] ?? '');
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $limit  = 50;
        $offset = ($page - 1) * $limit;

        $where  = [];
        $params = [];

        if ($status && in_array($status, ['active', 'suspended'], true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        if ($search !== '') {
            $where[] = '(name LIKE ? OR email LIKE ? OR digistore_id LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like; $params[] = $like; $params[] = $like;
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $rows = $this->db->query(
            "SELECT id, name, email, digistore_id, promo_link, ip_address, user_agent,
                    status, commission_rate, consent_at, created_at,
                    total_clicks, total_signups, notes
               FROM affiliate_preregistrations
               {$whereSql}
               ORDER BY created_at DESC
               LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        $total = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM affiliate_preregistrations {$whereSql}",
            $params
        );

        Response::success([
            'partners'   => $rows,
            'pagination' => [
                'page'  => $page,
                'limit' => $limit,
                'total' => (int)($total->cnt ?? 0),
            ],
        ]);
    }

    public function stats(): void
    {
        $s = $this->db->queryOne(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status='active'    THEN 1 ELSE 0 END) AS active,
                    SUM(CASE WHEN status='suspended' THEN 1 ELSE 0 END) AS suspended,
                    SUM(total_clicks)  AS total_clicks,
                    SUM(total_signups) AS total_signups,
                    AVG(commission_rate) AS avg_rate
               FROM affiliate_preregistrations"
        );

        Response::success([
            'total'         => (int)($s->total ?? 0),
            'active'        => (int)($s->active ?? 0),
            'suspended'     => (int)($s->suspended ?? 0),
            'total_clicks'  => (int)($s->total_clicks ?? 0),
            'total_signups' => (int)($s->total_signups ?? 0),
            'avg_rate'      => round((float)($s->avg_rate ?? 30), 2),
        ]);
    }

    public function show(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $row = $this->db->queryOne(
            "SELECT * FROM affiliate_preregistrations WHERE id = ?",
            [$id]
        );
        if (!$row) { Response::error('Partner nicht gefunden.', 404); return; }
        Response::success(['partner' => $row]);
    }

    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        $existing = $this->db->queryOne(
            "SELECT id FROM affiliate_preregistrations WHERE id = ?",
            [$id]
        );
        if (!$existing) { Response::error('Partner nicht gefunden.', 404); return; }

        $updates = [];
        $vals = [];

        if (isset($data['status']) && in_array($data['status'], ['active', 'suspended'], true)) {
            $updates[] = 'status = ?';
            $vals[] = $data['status'];
        }

        // v1.1: is_numeric-Check verhindert NaN->0 Silent-Fail
        if (array_key_exists('commission_rate', $data)) {
            if (!is_numeric($data['commission_rate'])) {
                Response::error('Commission-Rate muss eine Zahl sein.', 422);
                return;
            }
            $rate = (float)$data['commission_rate'];
            if ($rate < 0 || $rate > 100) {
                Response::error('Commission-Rate muss zwischen 0 und 100 liegen.', 422);
                return;
            }
            $updates[] = 'commission_rate = ?';
            $vals[] = round($rate, 2);
        }

        // v1.1: Leerer String wird zu NULL statt "" gespeichert
        if (array_key_exists('notes', $data)) {
            $n = $data['notes'];
            $clean = (is_string($n) && trim($n) !== '') ? substr($n, 0, 2000) : null;
            $updates[] = 'notes = ?';
            $vals[] = $clean;
        }

        if (!$updates) {
            Response::error('Keine Aenderungen.', 422);
            return;
        }

        $vals[] = $id;
        $this->db->execute(
            "UPDATE affiliate_preregistrations SET " . implode(', ', $updates) . " WHERE id = ?",
            $vals
        );

        Response::success(['message' => 'Partner aktualisiert.']);
    }

    public function destroy(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $existing = $this->db->queryOne(
            "SELECT id FROM affiliate_preregistrations WHERE id = ?",
            [$id]
        );
        if (!$existing) { Response::error('Partner nicht gefunden.', 404); return; }

        $this->db->execute("DELETE FROM affiliate_preregistrations WHERE id = ?", [$id]);
        Response::success(['message' => 'Partner geloescht.']);
    }
}
