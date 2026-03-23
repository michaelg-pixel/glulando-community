<?php
/**
 * KiAutoTaskController v1.0
 * Endpoints: list, approve (einzeln), approveAll, reject, execute
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\PushService;

class KiAutoTaskController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/ki-tasks — Alle pending Tasks */
    public function list(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $tasks = $this->db->query(
            "SELECT t.*, u.name as target_name, u.first_name as target_first_name, u.email as target_email
             FROM ki_auto_tasks t
             LEFT JOIN users u ON u.id = t.target_user_id
             WHERE t.webapp_id = ? AND t.status IN ('pending','approved','executing')
             ORDER BY t.priority ASC, t.created_at DESC
             LIMIT 50", [$wid]
        );

        $result = array_map(function($t) {
            return [
                'id'          => (int)$t->id,
                'type'        => $t->task_type,
                'priority'    => (int)$t->priority,
                'title'       => $t->title,
                'description' => $t->description,
                'status'      => $t->status,
                'target_user' => $t->target_user_id ? [
                    'id'    => (int)$t->target_user_id,
                    'name'  => $t->target_first_name ?? ($t->target_name ?? $t->target_email ?? '?'),
                ] : null,
                'payload'     => json_decode($t->payload ?: '{}', true),
                'created_at'  => $t->created_at,
            ];
        }, $tasks ?: []);

        Response::success(['tasks' => $result, 'pending_count' => count(array_filter($result, fn($t) => $t['status'] === 'pending'))]);
    }

    /** POST /admin/ki-tasks/{id}/approve — Einzeln bestaetigen + sofort ausfuehren */
    public function approve(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        $id  = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('Task-ID fehlt.', 422); return; }

        $task = $this->db->queryOne(
            "SELECT * FROM ki_auto_tasks WHERE id = ? AND webapp_id = ? AND status = 'pending'", [$id, $wid]
        );
        if (!$task) { Response::error('Task nicht gefunden oder bereits verarbeitet.', 404); return; }

        $this->db->execute("UPDATE ki_auto_tasks SET status = 'executing', approved_at = NOW() WHERE id = ?", [$id]);

        $result = $this->executeTask($task);

        $newStatus = $result['success'] ? 'done' : 'failed';
        $this->db->execute(
            "UPDATE ki_auto_tasks SET status = ?, result_text = ?, executed_at = NOW() WHERE id = ?",
            [$newStatus, $result['message'] ?? '', $id]
        );

        Response::success(['task_id' => $id, 'status' => $newStatus, 'result' => $result['message']]);
    }

    /** POST /admin/ki-tasks/approve-all — Alle pending bestaetigen + ausfuehren */
    public function approveAll(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        $tasks = $this->db->query(
            "SELECT * FROM ki_auto_tasks WHERE webapp_id = ? AND status = 'pending' ORDER BY priority ASC", [$wid]
        );

        $results = [];
        foreach ($tasks as $task) {
            $this->db->execute("UPDATE ki_auto_tasks SET status = 'executing', approved_at = NOW() WHERE id = ?", [$task->id]);
            $result = $this->executeTask($task);
            $newStatus = $result['success'] ? 'done' : 'failed';
            $this->db->execute(
                "UPDATE ki_auto_tasks SET status = ?, result_text = ?, executed_at = NOW() WHERE id = ?",
                [$newStatus, $result['message'] ?? '', $task->id]
            );
            $results[] = ['id' => (int)$task->id, 'title' => $task->title, 'status' => $newStatus];
        }

        Response::success(['executed' => count($results), 'results' => $results]);
    }

    /** POST /admin/ki-tasks/{id}/reject */
    public function reject(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        $id  = (int)($params['id'] ?? 0);
        $this->db->execute(
            "UPDATE ki_auto_tasks SET status = 'rejected' WHERE id = ? AND webapp_id = ? AND status = 'pending'", [$id, $wid]
        );
        Response::success(['task_id' => $id, 'status' => 'rejected']);
    }

    /** GET /admin/ki-tasks/history — Erledigte Tasks */
    public function history(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        $tasks = $this->db->query(
            "SELECT id, task_type, title, status, result_text, executed_at, created_at
             FROM ki_auto_tasks WHERE webapp_id = ? AND status IN ('done','failed','rejected')
             ORDER BY created_at DESC LIMIT 30", [$wid]
        );
        Response::success(['tasks' => $tasks ?: []]);
    }

    /* ── Task-Executor ───────────────────────────────────────── */

    private function executeTask(object $task): array
    {
        $payload = json_decode($task->payload ?: '{}', true);
        $wid     = (int)$task->webapp_id;

        try {
            switch ($task->task_type) {
                case 'push_inactive':
                case 'push_welcome':
                    return $this->executePush($wid, (int)$task->target_user_id, $payload);

                case 'create_post':
                    return $this->executeCreatePost($wid, $payload);

                case 'send_email':
                    return $this->executeEmail($wid, (int)$task->target_user_id, $payload);

                case 'admin_alert':
                    return ['success' => true, 'message' => 'Admin-Alert: ' . ($payload['alert_type'] ?? 'info')];

                default:
                    return ['success' => false, 'message' => 'Unbekannter Task-Typ: ' . $task->task_type];
            }
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Fehler: ' . $e->getMessage()];
        }
    }

    private function executePush(int $wid, int $userId, array $payload): array
    {
        if (!$userId) return ['success' => false, 'message' => 'Kein Ziel-User'];
        $title = $payload['push_title'] ?? 'Nachricht';
        $body  = $payload['push_body'] ?? '';
        $url   = $payload['push_url'] ?? '/dashboard';

        $push = new PushService();
        $sent = $push->sendToUser($userId, $wid, $title, $body, $url);

        return $sent
            ? ['success' => true, 'message' => "Push gesendet an User #{$userId}: {$body}"]
            : ['success' => false, 'message' => "Push fehlgeschlagen — User hat keine Push-Subscription."];
    }

    private function executeCreatePost(int $wid, array $payload): array
    {
        $text    = $payload['post_text'] ?? '';
        $spaceId = (int)($payload['space_id'] ?? 0);
        if (empty($text)) return ['success' => false, 'message' => 'Kein Post-Text'];

        // Admin-User der WebApp als Autor
        $admin = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
        );
        $authorId = (int)($admin->id ?? 0);
        if (!$authorId) return ['success' => false, 'message' => 'Kein Admin gefunden'];

        if (!$spaceId) {
            $space = $this->db->queryOne("SELECT id FROM community_spaces WHERE webapp_id = ? ORDER BY id LIMIT 1", [$wid]);
            $spaceId = (int)($space->id ?? 0);
        }

        $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, space_id, content, type, created_at)
             VALUES (?, ?, ?, ?, 'text', NOW())",
            [$wid, $authorId, $spaceId ?: null, $text]
        );

        return ['success' => true, 'message' => "Post erstellt in Space #{$spaceId}: " . mb_substr($text, 0, 80) . '...'];
    }

    private function executeEmail(int $wid, int $userId, array $payload): array
    {
        // Placeholder — MailService Integration
        return ['success' => true, 'message' => 'E-Mail vorbereitet (Feature in Entwicklung)'];
    }
}
