<?php
/**
 * glulando.de — Comment Feedback Controller v1.0
 * Task 4 (Minimal): Daumen-runter unter Fake-Experten-Kommentaren.
 * - Nur der Post-/Comment-Autor darf voten
 * - Nur "down" wird exponiert (up bleibt fuer spaetere Erweiterung)
 * - Pure Logging, kein Auto-Hide
 * - Duplikat-Schutz via UNIQUE(comment_id, user_id)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CommentFeedbackController
{
    private Database $db;

    private const VALID_VOTES = ['down','up'];

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * POST /api/comments/{id}/feedback
     * Body: { "vote": "down", "reason": "..." }
     */
    public function submit(array $params): void
    {
        $user = $this->auth();
        $commentId = (int)($params['id'] ?? 0);
        if ($commentId <= 0) { Response::error('Ungueltige Kommentar-ID.', 422); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $vote = strtolower(trim((string)($input['vote'] ?? 'down')));
        if (!in_array($vote, self::VALID_VOTES, true)) { Response::error('Ungueltiges Vote.', 422); return; }

        $reason = isset($input['reason']) ? mb_substr(trim((string)$input['reason']), 0, 255) : null;

        // Kommentar + Post laden
        $c = $this->db->queryOne(
            "SELECT c.id, c.post_id, c.user_id as author_id, c.fake_member_id, c.parent_id,
                    p.webapp_id, p.user_id as post_author_id,
                    pc.user_id as parent_comment_author_id
             FROM comments c
             JOIN posts p ON p.id = c.post_id
             LEFT JOIN comments pc ON pc.id = c.parent_id
             WHERE c.id = ?",
            [$commentId]
        );
        if (!$c) { Response::error('Kommentar nicht gefunden.', 404); return; }

        // Nur Fake-Experten-Kommentare bewertbar (Sinn des Features)
        if (empty($c->fake_member_id)) {
            Response::error('Nur KI-Experten-Kommentare koennen bewertet werden.', 403);
            return;
        }

        // Berechtigung: Voter muss Post-Author ODER Autor des Parent-Kommentars sein.
        // (Wenn Experte auf Member-Kommentar geantwortet hat, darf der Member voten.
        //  Wenn Experte den Post direkt kommentiert hat, darf der Post-Autor voten.)
        $allowedUserIds = array_filter([
            (int)$c->post_author_id,
            (int)($c->parent_comment_author_id ?? 0),
        ]);
        if (!in_array((int)$user->sub, $allowedUserIds, true)) {
            Response::error('Nur der Fragesteller darf bewerten.', 403);
            return;
        }

        // Insert oder Update (UNIQUE verhindert Duplikate)
        try {
            $this->db->insert(
                "INSERT INTO comment_feedback (comment_id, user_id, webapp_id, fake_member_id, vote, reason, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE vote = VALUES(vote), reason = VALUES(reason), created_at = NOW()",
                [$commentId, (int)$user->sub, (int)$c->webapp_id, (int)$c->fake_member_id, $vote, $reason]
            );
        } catch (\Throwable $e) {
            error_log("[CommentFeedback] " . $e->getMessage());
            Response::error('Feedback konnte nicht gespeichert werden.', 500);
            return;
        }

        Response::success(['saved' => true, 'vote' => $vote], 'Feedback gespeichert.');
    }

    /**
     * GET /api/comments/{id}/feedback-status
     * Liefert: ob aktueller User bereits voted hat + Gesamt-Down-Count.
     */
    public function status(array $params): void
    {
        $user = $this->auth();
        $commentId = (int)($params['id'] ?? 0);
        if ($commentId <= 0) { Response::error('Ungueltige Kommentar-ID.', 422); return; }

        $own = $this->db->queryOne(
            "SELECT vote FROM comment_feedback WHERE comment_id = ? AND user_id = ? LIMIT 1",
            [$commentId, (int)$user->sub]
        );
        $totals = $this->db->queryOne(
            "SELECT
               SUM(CASE WHEN vote = 'down' THEN 1 ELSE 0 END) as down_count,
               SUM(CASE WHEN vote = 'up'   THEN 1 ELSE 0 END) as up_count
             FROM comment_feedback WHERE comment_id = ?",
            [$commentId]
        );

        Response::success([
            'your_vote'  => $own->vote ?? null,
            'down_count' => (int)($totals->down_count ?? 0),
            'up_count'   => (int)($totals->up_count ?? 0),
        ]);
    }

    /**
     * GET /api/superadmin/comment-feedback/overview
     * Uebersicht fuer SuperAdmin: welche Fake-Experten haben die meisten
     * Daumen-runter in den letzten 30 Tagen.
     */
    public function superAdminOverview(): void
    {
        $user = $this->auth();
        if (($user->role ?? '') !== 'superadmin') {
            Response::error('Nur SuperAdmin.', 403); return;
        }

        $byExpert = $this->db->query(
            "SELECT fm.id as fake_member_id, fm.display_name, fm.specialty, fm.webapp_id,
                    COUNT(cf.id) as down_count,
                    MAX(cf.created_at) as last_vote
             FROM comment_feedback cf
             JOIN fake_community_members fm ON fm.id = cf.fake_member_id
             WHERE cf.vote = 'down' AND cf.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY fm.id
             ORDER BY down_count DESC
             LIMIT 50"
        );

        $recentVotes = $this->db->query(
            "SELECT cf.id, cf.comment_id, cf.webapp_id, cf.vote, cf.reason, cf.created_at,
                    LEFT(c.content, 200) as comment_snippet,
                    fm.display_name as expert_name, fm.specialty,
                    u.name as voter_name
             FROM comment_feedback cf
             JOIN comments c ON c.id = cf.comment_id
             LEFT JOIN fake_community_members fm ON fm.id = cf.fake_member_id
             LEFT JOIN users u ON u.id = cf.user_id
             WHERE cf.vote = 'down'
             ORDER BY cf.created_at DESC
             LIMIT 30"
        );

        Response::success([
            'top_downvoted_experts' => $byExpert,
            'recent_downvotes'      => $recentVotes,
        ]);
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
