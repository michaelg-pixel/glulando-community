<?php
/**
 * FunnelStepStatsController v1.0
 * Live-Tracking: Wie viele User befinden sich gerade an welchem Funnel-Step?
 * KI ueberwacht Drop-offs im Hintergrund.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class FunnelStepStatsController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ensureTable();
    }

    /**
     * POST /api/v1/funnel-step-track
     * Oeffentlicher Endpunkt — wird von Landing Pages aufgerufen.
     * Body: { step_id, funnel_id, webapp_id }
     */
    public function trackPublic(array $params = []): void
    {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $stepId  = (int)($body['step_id']  ?? 0);
        $funnelId = (int)($body['funnel_id'] ?? 0);
        $webappId = (int)($body['webapp_id'] ?? $GLOBALS['webapp_id'] ?? 0);

        if (!$stepId || !$funnelId) {
            Response::success(['ok' => false]);
            return;
        }

        // Sicherheits-Check: Step muss zum Funnel und Webapp gehoeren
        $valid = $this->db->queryOne(
            "SELECT fs.id FROM funnel_steps fs
             JOIN funnels f ON f.id = fs.funnel_id
             WHERE fs.id = ? AND fs.funnel_id = ? AND f.webapp_id = ?",
            [$stepId, $funnelId, $webappId]
        );
        if (!$valid) {
            Response::success(['ok' => false]);
            return;
        }

        $userId = $GLOBALS['auth_user']->sub ?? null;
        $hash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . ($_SERVER['HTTP_USER_AGENT'] ?? ''));

        $this->db->execute(
            "INSERT INTO funnel_step_views (funnel_id, step_id, webapp_id, user_id, user_hash, visited_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$funnelId, $stepId, $webappId, $userId, $hash]
        );

        Response::success(['ok' => true]);
    }

    /**
     * GET /admin/funnels/{id}/steps/live
     * Live-Stats: Views pro Step (1h, 24h) + KI-Drop-off-Insight
     */
    public function liveStats(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);

        $steps = $this->db->query(
            "SELECT id, title, step_type, canvas_x, canvas_y FROM funnel_steps WHERE funnel_id = ? ORDER BY id",
            [$funnel->id]
        );

        $stats = [];
        foreach ($steps as $s) {
            $h1 = $this->db->queryOne(
                "SELECT COUNT(DISTINCT user_hash) as cnt FROM funnel_step_views
                 WHERE step_id = ? AND visited_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)",
                [$s->id]
            );
            $h24 = $this->db->queryOne(
                "SELECT COUNT(DISTINCT user_hash) as cnt FROM funnel_step_views
                 WHERE step_id = ? AND visited_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)",
                [$s->id]
            );
            $total = $this->db->queryOne(
                "SELECT COUNT(DISTINCT user_hash) as cnt FROM funnel_step_views WHERE step_id = ?",
                [$s->id]
            );
            $stats[] = [
                'step_id'  => $s->id,
                'title'    => $s->title,
                'type'     => $s->step_type,
                'active_1h'  => (int)($h1->cnt ?? 0),
                'active_24h' => (int)($h24->cnt ?? 0),
                'total'      => (int)($total->cnt ?? 0),
            ];
        }

        $insight = $this->calcInsight($stats);

        Response::success([
            'funnel_id' => $funnel->id,
            'steps'     => $stats,
            'insight'   => $insight,
        ]);
    }

    // ─── KI Drop-off Insight (ohne AI-API, regelbasiert) ─────────────────────

    private function calcInsight(array $steps): array
    {
        if (count($steps) < 2) {
            return ['type' => 'info', 'message' => 'Noch zu wenig Daten fuer Analyse.'];
        }

        $maxViews = max(array_column($steps, 'active_24h')) ?: 0;
        if ($maxViews === 0) {
            return ['type' => 'info', 'message' => 'Noch keine Besucher in den letzten 24h.'];
        }

        // Groessten Drop-off finden
        $worstDrop = null;
        $worstRatio = 1.0;
        for ($i = 1; $i < count($steps); $i++) {
            $prev = $steps[$i - 1]['active_24h'];
            $curr = $steps[$i]['active_24h'];
            if ($prev > 0) {
                $ratio = $curr / $prev;
                if ($ratio < $worstRatio) {
                    $worstRatio = $ratio;
                    $worstDrop = ['from' => $steps[$i-1]['title'], 'to' => $steps[$i]['title'], 'ratio' => $ratio];
                }
            }
        }

        if ($worstDrop && $worstRatio < 0.5) {
            $pct = round((1 - $worstRatio) * 100);
            return [
                'type'    => 'warning',
                'message' => "&#9888; Drop-off: {$pct}% der User verlassen den Funnel zwischen \"{$worstDrop['from']}\" und \"{$worstDrop['to']}\". KI empfiehlt: E-Mail-Sequenz oder Retargeting pruefen.",
                'drop_from' => $worstDrop['from'],
                'drop_to'   => $worstDrop['to'],
                'drop_pct'  => $pct,
            ];
        }

        if ($worstDrop && $worstRatio < 0.8) {
            $pct = round((1 - $worstRatio) * 100);
            return [
                'type'    => 'info',
                'message' => "Leichter Drop-off ({$pct}%) zwischen \"{$worstDrop['from']}\" und \"{$worstDrop['to']}\". Funnel laeuft stabil.",
            ];
        }

        return [
            'type'    => 'success',
            'message' => 'Funnel laeuft gut — kein kritischer Drop-off in den letzten 24h.',
        ];
    }

    // ─── Tabelle auto-erstellen ───────────────────────────────────────────────

    private function ensureTable(): void
    {
        $this->db->execute("
            CREATE TABLE IF NOT EXISTS funnel_step_views (
                id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                funnel_id  INT UNSIGNED NOT NULL,
                step_id    INT UNSIGNED NOT NULL,
                webapp_id  INT UNSIGNED NOT NULL,
                user_id    INT UNSIGNED NULL,
                user_hash  VARCHAR(64) NOT NULL,
                visited_at DATETIME NOT NULL,
                INDEX idx_step_time (step_id, visited_at),
                INDEX idx_funnel    (funnel_id, webapp_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function loadFunnel(array $params): object
    {
        $id = (int)($params['id'] ?? 0);
        $webapp = $this->webapp();
        $f = $this->db->queryOne(
            "SELECT * FROM funnels WHERE id = ? AND webapp_id = ?",
            [$id, $webapp->id]
        );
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
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$u->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $w;
    }
}
