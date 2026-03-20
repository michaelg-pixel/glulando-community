<?php
/**
 * FunnelSplitTestController v1.0
 * A/B Split-Test: Config, Ergebnisse, Winner-Auswahl, public Hit-Tracking
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class FunnelSplitTestController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ensureTables();
    }

    /** GET /admin/funnels/{id}/split-tests/{stepId} */
    public function get(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $stepId = (int)($params['stepId'] ?? 0);

        $cfg = $this->db->queryOne(
            "SELECT * FROM funnel_split_tests WHERE funnel_id = ? AND step_id = ?",
            [$funnel->id, $stepId]
        );

        if (!$cfg) {
            Response::success(['config' => null, 'results' => $this->emptyResults()]);
            return;
        }

        Response::success([
            'config' => [
                'variant_a_title' => $cfg->variant_a_title,
                'variant_b_title' => $cfg->variant_b_title,
                'traffic_split_a' => (int)$cfg->traffic_split_a,
                'status'          => $cfg->status,
                'winner'          => $cfg->winner,
            ],
            'results' => $this->getResults((int)$cfg->id),
        ]);
    }

    /** POST /admin/funnels/{id}/split-tests/{stepId} — create or update */
    public function save(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $stepId = (int)($params['stepId'] ?? 0);
        $body   = json_decode(file_get_contents('php://input'), true) ?? [];

        $varA   = substr(trim($body['variant_a_title'] ?? 'Variante A'), 0, 100);
        $varB   = substr(trim($body['variant_b_title'] ?? 'Variante B'), 0, 100);
        $splitA = max(10, min(90, (int)($body['traffic_split_a'] ?? 50)));

        $existing = $this->db->queryOne(
            "SELECT id FROM funnel_split_tests WHERE funnel_id = ? AND step_id = ?",
            [$funnel->id, $stepId]
        );

        if ($existing) {
            $this->db->execute(
                "UPDATE funnel_split_tests SET variant_a_title=?,variant_b_title=?,traffic_split_a=?,traffic_split_b=? WHERE id=?",
                [$varA, $varB, $splitA, 100 - $splitA, $existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO funnel_split_tests
                 (funnel_id,step_id,webapp_id,variant_a_title,variant_b_title,traffic_split_a,traffic_split_b)
                 VALUES (?,?,?,?,?,?,?)",
                [$funnel->id, $stepId, $GLOBALS['webapp_id'] ?? 0, $varA, $varB, $splitA, 100 - $splitA]
            );
        }

        Response::success([], 'Gespeichert.');
    }

    /** POST /admin/funnels/{id}/split-tests/{stepId}/winner */
    public function setWinner(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $stepId = (int)($params['stepId'] ?? 0);
        $body   = json_decode(file_get_contents('php://input'), true) ?? [];
        $winner = in_array($body['winner'] ?? '', ['a', 'b']) ? $body['winner'] : null;

        if (!$winner) { Response::error('Ungültiger Winner.', 400); return; }

        $this->db->execute(
            "UPDATE funnel_split_tests SET winner=?,status='finished' WHERE funnel_id=? AND step_id=?",
            [$winner, $funnel->id, $stepId]
        );

        Response::success([], 'Winner gesetzt.');
    }

    /** POST /api/v1/funnel-split-hit — public visitor tracking */
    public function recordHit(array $params = []): void
    {
        $body    = json_decode(file_get_contents('php://input'), true) ?? [];
        $splitId = (int)($body['split_test_id'] ?? 0);
        $variant = in_array($body['variant'] ?? '', ['a', 'b']) ? $body['variant'] : null;

        if (!$splitId || !$variant) { Response::success(['ok' => false]); return; }

        $hash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $this->db->execute(
            "INSERT IGNORE INTO funnel_split_test_hits (split_test_id, variant, user_hash) VALUES (?,?,?)",
            [$splitId, $variant, $hash]
        );
        Response::success(['ok' => true, 'variant' => $variant]);
    }

    /** POST /api/v1/funnel-split-convert — public conversion tracking */
    public function recordConversion(array $params = []): void
    {
        $body    = json_decode(file_get_contents('php://input'), true) ?? [];
        $splitId = (int)($body['split_test_id'] ?? 0);
        $variant = in_array($body['variant'] ?? '', ['a', 'b']) ? $body['variant'] : null;

        if (!$splitId || !$variant) { Response::success(['ok' => false]); return; }

        $hash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $this->db->execute(
            "UPDATE funnel_split_test_hits SET converted=1 WHERE split_test_id=? AND variant=? AND user_hash=?",
            [$splitId, $variant, $hash]
        );
        Response::success(['ok' => true]);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function getResults(int $splitId): array
    {
        $out = [];
        foreach (['a', 'b'] as $v) {
            $r = $this->db->queryOne(
                "SELECT COUNT(*) as views, SUM(converted) as conversions
                 FROM funnel_split_test_hits WHERE split_test_id=? AND variant=?",
                [$splitId, $v]
            );
            $out[$v] = ['views' => (int)($r->views ?? 0), 'conversions' => (int)($r->conversions ?? 0)];
        }
        return $out;
    }

    private function emptyResults(): array
    {
        return ['a' => ['views' => 0, 'conversions' => 0], 'b' => ['views' => 0, 'conversions' => 0]];
    }

    private function ensureTables(): void
    {
        $this->db->execute("
            CREATE TABLE IF NOT EXISTS funnel_split_tests (
                id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                funnel_id       INT UNSIGNED NOT NULL,
                step_id         INT UNSIGNED NOT NULL,
                webapp_id       INT UNSIGNED NOT NULL DEFAULT 0,
                variant_a_title VARCHAR(100) DEFAULT 'Variante A',
                variant_b_title VARCHAR(100) DEFAULT 'Variante B',
                traffic_split_a INT DEFAULT 50,
                traffic_split_b INT DEFAULT 50,
                winner          ENUM('none','a','b') DEFAULT 'none',
                status          ENUM('running','paused','finished') DEFAULT 'running',
                created_at      DATETIME DEFAULT NOW(),
                UNIQUE KEY uk_step (funnel_id, step_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $this->db->execute("
            CREATE TABLE IF NOT EXISTS funnel_split_test_hits (
                id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                split_test_id INT UNSIGNED NOT NULL,
                variant      ENUM('a','b') NOT NULL,
                user_hash    VARCHAR(64) NOT NULL,
                converted    TINYINT DEFAULT 0,
                hit_at       DATETIME DEFAULT NOW(),
                UNIQUE KEY uk_user (split_test_id, user_hash, variant),
                INDEX idx_split (split_test_id, variant)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    private function loadFunnel(array $params): object
    {
        $id = (int)($params['id'] ?? 0);
        $w  = $this->webapp();
        $f  = $this->db->queryOne("SELECT * FROM funnels WHERE id=? AND webapp_id=?", [$id, $w->id]);
        if (!$f) { Response::error('Funnel nicht gefunden.', 404); exit; }
        return $f;
    }

    private function user(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function webapp(): object
    {
        $u = $this->user();
        $w = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1",
            [$u->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $w;
    }
}
