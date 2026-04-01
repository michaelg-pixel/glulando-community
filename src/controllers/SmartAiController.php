<?php
/**
 * glulando.de — Smart AI Controller v1.1
 * v1.1: + Group Coaching RSVP (register, unregister, status)
 *
 * API: Lernpfad, Content-Rating, Funnel-Optimizer, GC-RSVP
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\LearningPathService;
use Glulando\Services\ContentRatingService;
use Glulando\Services\FunnelOptimizerService;
use Glulando\Services\GroupCoachingLiveService;

class SmartAiController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    // ═══ MEMBER: Lernpfad ═══

    public function learningPath(): void
    {
        [$user, $wid] = $this->memberAuth();
        Response::success(['next_step' => (new LearningPathService())->getNextStep($wid, (int)$user->sub)]);
    }

    public function fullLearningPath(): void
    {
        [$user, $wid] = $this->memberAuth();
        $this->checkCredits($wid, 1);
        $path = (new LearningPathService())->generatePath($wid, (int)$user->sub);
        if (!$path) { Response::error('Keine Kurse.', 404); return; }
        $this->deduct($wid, 1, 'learning_path');
        Response::success(array_merge($path, ['credits_used' => 1]));
    }

    public function progressOverview(): void
    {
        [$user, $wid] = $this->memberAuth();
        Response::success((new LearningPathService())->getProgressOverview($wid, (int)$user->sub));
    }

    // ═══ MEMBER: Group Coaching RSVP ═══

    public function gcRegister(array $params): void
    {
        [$user, $wid] = $this->memberAuth();
        $roomId = (int)($params['id'] ?? 0);
        if (!$roomId) { Response::error('ID fehlt.', 422); return; }
        $svc = new GroupCoachingLiveService();
        $result = $svc->register($roomId, (int)$user->sub);
        $result['success'] ? Response::success($result, 'Angemeldet!') : Response::error($result['error'] ?? 'Fehler', 400);
    }

    public function gcUnregister(array $params): void
    {
        [$user, $wid] = $this->memberAuth();
        $roomId = (int)($params['id'] ?? 0);
        if (!$roomId) { Response::error('ID fehlt.', 422); return; }
        $svc = new GroupCoachingLiveService();
        Response::success($svc->unregister($roomId, (int)$user->sub), 'Abgemeldet.');
    }

    public function gcRsvpStatus(array $params): void
    {
        [$user, $wid] = $this->memberAuth();
        $roomId = (int)($params['id'] ?? 0);
        $p = $this->db->queryOne("SELECT status FROM group_coaching_participants WHERE room_id = ? AND user_id = ?", [$roomId, $user->sub]);
        $count = $this->db->queryOne("SELECT COUNT(*) as c FROM group_coaching_participants WHERE room_id = ? AND status IN ('registered','active')", [$roomId]);
        $room = $this->db->queryOne("SELECT max_participants, status as room_status, scheduled_at FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        Response::success([
            'registered' => $p && in_array($p->status, ['registered', 'active']),
            'status' => $p->status ?? null,
            'participant_count' => (int)($count->c ?? 0),
            'max_participants' => (int)($room->max_participants ?? 0),
            'room_status' => $room->room_status ?? null,
            'scheduled_at' => $room->scheduled_at ?? null,
        ]);
    }

    // ═══ ADMIN: Content-Rating ═══

    public function rateContent(): void
    {
        [$user, $wid] = $this->adminAuth();
        $this->checkCredits($wid, 1);
        $result = (new ContentRatingService())->ratePost($wid, $this->input());
        if (!$result) { Response::error('Fehlgeschlagen.', 500); return; }
        $this->deduct($wid, 1, 'content_rating');
        Response::success(array_merge($result, ['credits_used' => 1]));
    }

    public function rateContentBatch(): void
    {
        [$user, $wid] = $this->adminAuth();
        $this->checkCredits($wid, 2);
        $results = (new ContentRatingService())->rateBatch($wid);
        $this->deduct($wid, 2, 'content_rating_batch');
        Response::success(['ratings' => $results, 'count' => count($results), 'credits_used' => 2]);
    }

    // ═══ ADMIN: Funnel-Optimizer ═══

    public function funnelOptimize(array $params): void
    {
        [$user, $wid] = $this->adminAuth();
        $fid = (int)($params['id'] ?? 0);
        if (!$fid) { Response::error('ID fehlt.', 422); return; }
        $this->checkCredits($wid, 2);
        $result = (new FunnelOptimizerService())->optimize($wid, $fid);
        if (!$result) { Response::error('Fehlgeschlagen.', 500); return; }
        $this->deduct($wid, 2, 'funnel_optimize');
        Response::success(array_merge($result, ['credits_used' => 2]));
    }

    public function funnelApplyFix(): void
    {
        [$user, $wid] = $this->adminAuth();
        $ok = (new FunnelOptimizerService())->applyFix($wid, $this->input());
        $ok ? Response::success(['applied' => true]) : Response::error('Fehlgeschlagen.', 400);
    }

    public function funnelReport(): void
    {
        [$user, $wid] = $this->adminAuth();
        Response::success(['funnels' => (new FunnelOptimizerService())->quickReport($wid)]);
    }

    // ═══ Helpers ═══

    private function memberAuth(): array
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if (!$wid) { Response::error('Keine WebApp.', 404); exit; }
        return [$u, $wid];
    }

    private function adminAuth(): array
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]);
        if (!$w) { Response::error('Keine WebApp.', 404); exit; }
        return [$u, (int)$w->id];
    }

    private function checkCredits(int $wid, int $min): void
    {
        $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        if (!$bal || (int)$bal->balance < $min) { Response::error("Credits ({$min}).", 402); exit; }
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
