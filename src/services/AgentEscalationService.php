<?php
/**
 * glulando.de — Agent Escalation Service v1.1
 * v1.1: + escalatePostQuestion() — Eskalation von Plattform-Fragen im Feed an Admin
 * v1.0: Eskalation von KI-Bubble zu menschlichem Coach (coaching_messages)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AgentEscalationService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Eskalation aus Coaching-Session erstellen.
     */
    public function escalate(int $userId, int $webappId, int $sessionId, string $reason, string $contextSummary = ''): int
    {
        $existing = $this->db->queryOne(
            "SELECT id FROM agent_escalations WHERE user_id = ? AND webapp_id = ? AND status IN ('pending','notified')
             ORDER BY created_at DESC LIMIT 1",
            [$userId, $webappId]
        );
        if ($existing) return (int) $existing->id;

        $messages = $this->db->query(
            "SELECT content, is_ai_generated, sentiment, created_at
             FROM coaching_messages WHERE session_id = ? ORDER BY created_at DESC LIMIT 10",
            [$sessionId]
        );
        $msgArray = array_map(fn($m) => [
            'role'      => $m->is_ai_generated ? 'coach_ai' : 'member',
            'text'      => mb_substr($m->content, 0, 300),
            'sentiment' => $m->sentiment,
            'at'        => $m->created_at,
        ], $messages);

        if (!$contextSummary) {
            $contextSummary = $this->buildAutoContext($userId, $webappId, $reason);
        }

        $id = $this->db->insert(
            "INSERT INTO agent_escalations (webapp_id, user_id, session_id, reason, context_summary, last_messages, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())",
            [$webappId, $userId, $sessionId, $reason, $contextSummary, json_encode($msgArray, JSON_UNESCAPED_UNICODE)]
        );

        $this->notifyAdmin($id, $webappId, $userId, $reason);
        return $id;
    }

    /**
     * v1.1: Eskalation aus Community-Feed (Plattform-Frage an Admin).
     * Wird aufgerufen wenn ein Member eine platform_meta-Frage stellt und kein
     * Fake-Experte passend antworten kann — stattdessen soll der echte Coach
     * persoenlich antworten.
     *
     * Duplikat-Schutz: max 1 offene Eskalation pro Post.
     */
    public function escalatePostQuestion(int $webappId, int $postId, ?int $commentId, int $askerUserId, string $questionSnippet): int
    {
        // Offene Eskalation fuer diesen Post bereits vorhanden?
        $existing = $this->db->queryOne(
            "SELECT id FROM agent_escalations WHERE webapp_id = ? AND post_id = ? AND status IN ('pending','notified','in_progress') LIMIT 1",
            [$webappId, $postId]
        );
        if ($existing) return (int) $existing->id;

        $user = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$askerUserId]);
        $name = $user->name ?? 'Ein Member';
        $snippet = mb_substr(preg_replace('/\s+/', ' ', trim($questionSnippet)), 0, 240);
        $contextSummary = "{$name} hat eine Plattform-Frage gestellt, die der KI-Experte nicht verlaesslich beantworten konnte.\n\nFrage: \"{$snippet}\"";

        $id = $this->db->insert(
            "INSERT INTO agent_escalations (webapp_id, user_id, session_id, post_id, comment_id, reason, context_summary, last_messages, status, created_at)
             VALUES (?, ?, NULL, ?, ?, 'platform_question', ?, NULL, 'pending', NOW())",
            [$webappId, $askerUserId, $postId, $commentId, $contextSummary]
        );

        $this->notifyAdminForPost($id, $webappId, $askerUserId, $postId, $snippet);
        return $id;
    }

    private function buildAutoContext(int $userId, int $wid, string $reason): string
    {
        $user = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$userId]);
        $name = $user->name ?? 'Member';

        return match ($reason) {
            'low_confidence'     => "{$name}: KI konnte die Frage nicht sicher beantworten.",
            'user_requested'     => "{$name} moechte mit dem echten Coach sprechen.",
            'sentiment_critical' => "{$name} zeigt Anzeichen von Ueberforderung/Frustration.",
            'repeated_failure'   => "{$name}: Mehrere unbefriedigende KI-Antworten hintereinander.",
            'platform_question'  => "{$name}: Plattform-Frage \u{2014} bitte persoenlich antworten.",
            default              => "{$name}: Eskalation ausgeloest.",
        };
    }

    private function notifyAdmin(int $escalationId, int $wid, int $userId, string $reason): void
    {
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return;

        $user = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$userId]);
        $name = $user->name ?? 'Ein Member';

        $reasonText = match ($reason) {
            'user_requested'     => 'moechte persoenlich sprechen',
            'sentiment_critical' => 'braucht Unterstuetzung',
            'low_confidence'     => 'KI konnte nicht helfen',
            'repeated_failure'   => 'ist unzufrieden mit KI-Antworten',
            default              => 'braucht Hilfe',
        };

        try {
            $push = new PushService();
            $push->send($adminId, $wid, "{$name} {$reasonText}", "Eskalation \u{2014} bitte antworten", '/admin/escalations');
        } catch (\Throwable $e) {
            error_log("Escalation push failed: " . $e->getMessage());
        }

        $this->db->execute(
            "UPDATE agent_escalations SET status = 'notified', admin_notified_at = NOW() WHERE id = ?",
            [$escalationId]
        );
    }

    /**
     * v1.1: Push-Notify fuer Post-Eskalation. Link fuehrt direkt zum Post.
     */
    private function notifyAdminForPost(int $escalationId, int $wid, int $userId, int $postId, string $snippet): void
    {
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return;

        $user = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$userId]);
        $name = $user->name ?? 'Ein Member';

        $title = "{$name} fragt zur Plattform";
        $body  = mb_substr($snippet, 0, 120);
        $link  = "/post/{$postId}";

        try {
            $push = new PushService();
            $push->send($adminId, $wid, $title, $body, $link);
        } catch (\Throwable $e) {
            error_log("Escalation (post) push failed: " . $e->getMessage());
        }

        $this->db->execute(
            "UPDATE agent_escalations SET status = 'notified', admin_notified_at = NOW() WHERE id = ?",
            [$escalationId]
        );
    }

    /**
     * Korrekter Admin-Lookup (vorher: user_id-Feld in webapps das nicht existiert).
     */
    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1",
            [$wid]
        );
        if ($a) return (int) $a->id;
        $t = $this->db->queryOne(
            "SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?",
            [$wid]
        );
        return $t ? (int) $t->owner_user_id : null;
    }

    // ── Prüf-Logik (Coaching-Sessions) ──

    public function shouldEscalate(int $userId, int $wid, int $sessionId, string $sentiment, float $sentimentScore): ?string
    {
        if ($sentiment === 'overwhelmed' && $sentimentScore >= 2.5) {
            return 'sentiment_critical';
        }
        $recent = $this->db->query(
            "SELECT sentiment FROM coaching_messages WHERE session_id = ? AND is_ai_generated = 0
             ORDER BY created_at DESC LIMIT 3",
            [$sessionId]
        );
        $neg = array_filter($recent, fn($r) => in_array($r->sentiment, ['frustrated', 'overwhelmed']));
        if (count($recent) >= 3 && count($neg) >= 3) {
            return 'repeated_failure';
        }
        return null;
    }

    public static function isUserRequesting(string $message): bool
    {
        $lower = mb_strtolower($message);
        $triggers = [
            'echten coach', 'echter coach', 'mit mensch', 'mensch reden',
            'persoenlich sprechen', 'persoenliche hilfe', 'richtiger coach',
            'nicht die ki', 'kein bot', 'echte person', 'support',
            'will mit jemand reden', 'brauche hilfe von',
        ];
        foreach ($triggers as $t) {
            if (mb_strpos($lower, $t) !== false) return true;
        }
        return false;
    }

    // ── Admin-API ──

    public function getOpen(int $wid): array
    {
        return $this->db->query(
            "SELECT e.*, u.name as member_name, u.email as member_email
             FROM agent_escalations e
             JOIN users u ON u.id = e.user_id
             WHERE e.webapp_id = ? AND e.status IN ('pending','notified','in_progress')
             ORDER BY e.created_at DESC",
            [$wid]
        );
    }

    public function getDetail(int $id, int $wid): ?object
    {
        return $this->db->queryOne(
            "SELECT e.*, u.name as member_name, u.email as member_email
             FROM agent_escalations e JOIN users u ON u.id = e.user_id
             WHERE e.id = ? AND e.webapp_id = ?",
            [$id, $wid]
        );
    }

    public function respond(int $id, int $wid, int $adminId, string $message, int $sessionId): void
    {
        $this->db->insert(
            "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, is_ai_generated, created_at)
             VALUES (?, ?, ?, 'text', 0, NOW())",
            [$sessionId, $adminId, $message]
        );
        $this->db->execute(
            "UPDATE agent_escalations SET status = 'in_progress', admin_responded_at = NOW() WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
    }

    public function updateStatus(int $id, int $wid, string $status): void
    {
        $this->db->execute(
            "UPDATE agent_escalations SET status = ? WHERE id = ? AND webapp_id = ?",
            [$status, $id, $wid]
        );
    }
}
