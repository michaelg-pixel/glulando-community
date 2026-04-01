<?php
/**
 * glulando.de — Smart AI Controller v1.0
 * API fuer: KI-Lernpfad, Content-Rating, Funnel-Optimizer
 * (Accountability laeuft via Cron, braucht keinen API-Endpoint)
 *
 * GET  /api/v1/member/learning-path         — Naechster Lernschritt
 * POST /api/v1/member/learning-path/full     — Kompletter KI-Lernpfad (1 Cr)
 * GET  /api/v1/member/progress-overview      — Fortschritts-Dashboard
 * POST /api/v1/admin/rate-content            — Post/Caption bewerten (1 Cr)
 * POST /api/v1/admin/rate-content/batch      — Alle Entwuerfe bewerten (2 Cr)
 * POST /api/v1/admin/funnel-optimize/{id}    — Funnel optimieren (2 Cr)
 * POST /api/v1/admin/funnel-optimize/apply   — Fix anwenden
 * GET  /api/v1/admin/funnel-report           — Quick-Report aller Funnels
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\LearningPathService;
use Glulando\Services\ContentRatingService;
use Glulando\Services\FunnelOptimizerService;

class SmartAiController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    // ═══ MEMBER: Lernpfad ═══

    public function learningPath(): void
    {
        [$user, $wid] = $this->memberAuth();
        $svc = new LearningPathService();
        $next = $svc->getNextStep($wid, (int)$user->sub);
        Response::success(['next_step' => $next]);
    }

    public function fullLearningPath(): void
    {
        [$user, $wid] = $this->memberAuth();
        $this->checkCredits($wid, 1);
        $svc = new LearningPathService();
        $path = $svc->generatePath($wid, (int)$user->sub);
        if (!$path) { Response::error('Keine Kurse verfuegbar.', 404); return; }
        $this->deduct($wid, 1, 'learning_path');
        Response::success(array_merge($path, ['credits_used' => 1]));
    }

    public function progressOverview(): void
    {
        [$user, $wid] = $this->memberAuth();
        $svc = new LearningPathService();
        Response::success($svc->getProgressOverview($wid, (int)$user->sub));
    }

    // ═══ ADMIN: Content-Rating ═══

    public function rateContent(): void
    {
        [$user, $wid] = $this->adminAuth();
        $this->checkCredits($wid, 1);
        $svc = new ContentRatingService();
        $result = $svc->ratePost($wid, $this->input());
        if (!$result) { Response::error('Bewertung fehlgeschlagen.', 500); return; }
        $this->deduct($wid, 1, 'content_rating');
        Response::success(array_merge($result, ['credits_used' => 1]));
    }

    public function rateContentBatch(): void
    {
        [$user, $wid] = $this->adminAuth();
        $this->checkCredits($wid, 2);
        $svc = new ContentRatingService();
        $results = $svc->rateBatch($wid);
        $this->deduct($wid, 2, 'content_rating_batch');
        Response::success(['ratings' => $results, 'count' => count($results), 'credits_used' => 2]);
    }

    // ═══ ADMIN: Funnel-Optimizer ═══

    public function funnelOptimize(array $params): void
    {
        [$user, $wid] = $this->adminAuth();
        $funnelId = (int)($params['id'] ?? 0);
        if (!$funnelId) { Response::error('Funnel-ID fehlt.', 422); return; }
        $this->checkCredits($wid, 2);
        $svc = new FunnelOptimizerService();
        $result = $svc->optimize($wid, $funnelId);
        if (!$result) { Response::error('Optimierung fehlgeschlagen.', 500); return; }
        $this->deduct($wid, 2, 'funnel_optimize');
        Response::success(array_merge($result, ['credits_used' => 2]));
    }

    public function funnelApplyFix(): void
    {
        [$user, $wid] = $this->adminAuth();
        $svc = new FunnelOptimizerService();
        $ok = $svc->applyFix($wid, $this->input());
        $ok ? Response::success(['applied' => true], 'Fix angewendet!') : Response::error('Fix konnte nicht angewendet werden.', 400);
    }

    public function funnelReport(): void
    {
        [$user, $wid] = $this->adminAuth();
        $svc = new FunnelOptimizerService();
        Response::success(['funnels' => $svc->quickReport($wid)]);
    }

    // ═══ Helpers ═══

    private function memberAuth(): array
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if (!$wid) { Response::error('Keine WebApp.', 404); exit; }
        return [$u, $wid];
    }

    private function adminAuth(): array
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]);
        if (!$w) { Response::error('Keine WebApp.', 404); exit; }
        return [$u, (int)$w->id];
    }

    private function checkCredits(int $wid, int $min): void
    {
        $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        if (!$bal || (int)$bal->balance < $min) { Response::error("Nicht genug Credits ({$min}).", 402); exit; }
    }

    private function deduct(int $wid, int $amount, string $key): void
    {
        try {
            $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
            if ($bal && (int)$bal->balance >= $amount) {
                $this->db->execute("UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?", [$amount, $wid]);
                $this->db->insert("INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())", [$wid, -$amount, $key, (int)$bal->balance - $amount]);
            }
        } catch (\Exception $e) {}
    }

    private function input(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
