<?php
/**
 * glulando.de — LiteChatHistoryController v1.0 (08.05.2026)
 *
 * Ergaenzt LiteChatController um History- und Delete-Endpoints fuer den
 * Admin-Home-Chat (/admin/home).
 *
 * Tabelle: chat_messages mit agent_key='lite_admin_home'
 * Routes (siehe routes-bubble-lite.php):
 *   GET    /api/v1/bubble/history?limit=60
 *   DELETE /api/v1/bubble/chat
 *   DELETE /api/v1/bubble/chat/message/{id}
 *
 * Sicherheit: Es werden ausschliesslich Datensaetze des authentifizierten
 * Users innerhalb seiner aktiven webapp_id zurueckgegeben/geloescht.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class LiteChatHistoryController
{
    private const AGENT_KEY = 'lite_admin_home';
    private const MAX_LIMIT = 200;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /api/v1/bubble/history?limit=60 */
    public function history(array $params): void
    {
        [$userId, $wid] = $this->ctx();
        if ($wid <= 0) { Response::success(['messages' => []]); return; }

        $limit = (int) ($_GET['limit'] ?? 60);
        if ($limit < 1) $limit = 60;
        if ($limit > self::MAX_LIMIT) $limit = self::MAX_LIMIT;

        // DESC + LIMIT, dann reverse → liefert chronologisch aufsteigend
        $rows = $this->db->query(
            "SELECT id, role, content, model, created_at
             FROM chat_messages
             WHERE webapp_id = ? AND user_id = ? AND agent_key = ?
             ORDER BY id DESC
             LIMIT $limit",
            [$wid, $userId, self::AGENT_KEY]
        );
        $rows = array_reverse($rows);

        $messages = [];
        foreach ($rows as $r) {
            $messages[] = [
                'id'         => (int) $r->id,
                'role'       => $r->role,
                'content'    => (string) $r->content,
                'model'      => $r->model,
                'created_at' => $r->created_at,
            ];
        }

        Response::success(['messages' => $messages]);
    }

    /** DELETE /api/v1/bubble/chat */
    public function deleteAll(array $params): void
    {
        [$userId, $wid] = $this->ctx();
        if ($wid <= 0) { Response::success(['ok' => true, 'deleted' => 0]); return; }

        $deleted = $this->db->execute(
            "DELETE FROM chat_messages
             WHERE webapp_id = ? AND user_id = ? AND agent_key = ?",
            [$wid, $userId, self::AGENT_KEY]
        );

        Response::success(['ok' => true, 'deleted' => (int) $deleted]);
    }

    /** DELETE /api/v1/bubble/chat/message/{id} */
    public function deleteMessage(array $params): void
    {
        [$userId, $wid] = $this->ctx();
        $id = (int) ($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ungueltige ID', 422); return; }
        if ($wid <= 0) { Response::error('Keine aktive Community', 422); return; }

        $deleted = $this->db->execute(
            "DELETE FROM chat_messages
             WHERE id = ? AND webapp_id = ? AND user_id = ? AND agent_key = ?",
            [$id, $wid, $userId, self::AGENT_KEY]
        );

        if ($deleted < 1) { Response::error('Nicht gefunden', 404); return; }
        Response::success(['ok' => true]);
    }

    /**
     * Liefert [userId, webappId] des authentifizierten Users.
     * Bricht Request mit 401 ab wenn nicht eingeloggt.
     *
     * @return array{0:int,1:int}
     */
    private function ctx(): array
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht authentifiziert', 401); exit; }

        $userId = (int) ($auth->sub ?? 0);
        if ($userId <= 0) { Response::error('Ungueltiger Token', 401); exit; }

        $u = $this->db->queryOne(
            "SELECT active_webapp_id FROM users WHERE id = ?",
            [$userId]
        );
        $wid = (int) ($u->active_webapp_id ?? 0);

        // Fallback: erste aktive Webapp (analog LiteChatController::resolveContext)
        if ($wid <= 0) {
            $w = $this->db->queryOne(
                "SELECT id FROM webapps WHERE status='active' ORDER BY id ASC LIMIT 1"
            );
            $wid = (int) ($w->id ?? 0);
        }

        return [$userId, $wid];
    }
}
