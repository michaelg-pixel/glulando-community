<?php
/**
 * glulando.de — Agent Escalation Service v1.0
 * Eskalation von KI-Bubble zu menschlichem Coach.
 * Automatisch bei: low confidence, overwhelmed sentiment, User-Request.
 * Admin wird per Push benachrichtigt + Chat-Verlauf uebergeben.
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
     * Eskalation erstellen.
     * @param string $reason low_confidence|user_requested|sentiment_critical|repeated_failure
     */
    public function escalate(int $userId, int $webappId, int $sessionId, string $reason, string $contextSummary = ''): int
    {
        // Offene Eskalation schon vorhanden?
        $existing = $this->db->queryOne(
            "SELECT id FROM agent_escalations WHERE user_id = ? AND webapp_id = ? AND status IN ('pending','notified')
             ORDER BY created_at DESC LIMIT 1",
            [$userId, $webappId]
        );
        if ($existing) return (int) $existing->id;

        // Letzte 10 Messages laden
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

        // Auto-Kontext wenn leer
        if (!$contextSummary) {
            $contextSummary = $this->buildAutoContext($userId, $webappId, $reason);
        }

        $id = $this->db->insert(
            "INSERT INTO agent_escalations (webapp_id, user_id, session_id, reason, context_summary, last_messages, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())",
            [$webappId, $userId, $sessionId, $reason, $contextSummary, json_encode($msgArray, JSON_UNESCAPED_UNICODE)]
        );

        // Admin benachrichtigen
        $this->notifyAdmin($id, $webappId, $userId, $reason);

        return $id;
    }

    /**
     * Automatischen Kontext zusammenbauen.
     */
    private function buildAutoContext(int $userId, int $wid, string $reason): string
    {
        $user = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$userId]);
        $name = $user->name ?? 'Member';

        return match ($reason) {
            'low_confidence'     => "{$name}: KI konnte die Frage nicht sicher beantworten.",
            'user_requested'     => "{$name} moechte mit dem echten Coach sprechen.",
            'sentiment_critical' => "{$name} zeigt Anzeichen von Ueberforderung/Frustration.",
            'repeated_failure'   => "{$name}: Mehrere unbefriedigende KI-Antworten hintereinander.",
            default              => "{$name}: Eskalation ausgeloest.",
        };
    }

    /**
     * Admin per Push benachrichtigen.
     */
    private function notifyAdmin(int $escalationId, int $wid, int $userId, string $reason): void
    {
        // Admin der WebApp finden
        $admin = $this->db->queryOne(
            "SELECT user_id FROM webapps WHERE id = ?", [$wid]
        );
        if (!$admin) return;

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
            $push->send($admin->user_id, $wid, "{$name} {$reasonText}", "Eskalation — bitte antworten", '/admin/escalations');
        } catch (\Throwable $e) {
            error_log("Escalation push failed: " . $e->getMessage());
        }

        $this->db->execute(
            "UPDATE agent_escalations SET status = 'notified', admin_notified_at = NOW() WHERE id = ?",
            [$escalationId]
        );
    }

    // ── Prüf-Logik: Soll eskaliert werden? ──

    /**
     * Pruefen ob automatische Eskalation noetig.
     */
    public function shouldEscalate(int $userId, int $wid, int $sessionId, string $sentiment, float $sentimentScore): ?string
    {
        // 1. Sentiment kritisch?
        if ($sentiment === 'overwhelmed' && $sentimentScore >= 2.5) {
            return 'sentiment_critical';
        }

        // 2. Letzte 3 Nachrichten alle negativ?
        $recent = $this->db->query(
            "SELECT sentiment FROM coaching_messages WHERE session_id = ? AND is_ai_generated = 0
             ORDER BY created_at DESC LIMIT 3",
            [$sessionId]
        );
        $neg = array_filter($recent, fn($r) => in_array($r->sentiment, ['frustrated', 'overwhelmed']));
        if (count($recent) >= 3 && count($neg) >= 3) {
            return 'repeated_failure';
        }

        return null; // Keine Eskalation noetig
    }

    /**
     * User-Text auf expliziten Eskalations-Wunsch pruefen.
     */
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
        // Admin-Nachricht im Chat speichern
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
