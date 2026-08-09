<?php
/**
 * glulando — Admin AI-Coach Multi-Community Controller v1.0 (09.08.2026)
 *
 * Erlaubt dem Admin, den KI-Coach PRO Community zu konfigurieren.
 * Bisher schrieb /admin/settings/ai immer nur in die aktive Community.
 *
 * GET   /admin/settings/ai-coach?webapp_id=X
 * PATCH /admin/settings/ai-coach?webapp_id=X
 *
 * Speicher: webapp_ai_settings (agent_name/agent_persona/base_prompt)
 *           webapp_settings.community_admin_name
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminAiCoachMultiController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function userId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if ($u) {
            if (!empty($u->id))  return (int) $u->id;
            if (!empty($u->sub)) return (int) $u->sub;
        }
        return (int) ($GLOBALS['auth_user_id'] ?? 0);
    }

    private function role(int $uid): string
    {
        if ($uid <= 0) return '';
        $r = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$uid]);
        return $r ? (string) ($r->role ?? '') : '';
    }

    /** Communities, die der User verwalten darf */
    private function communities(int $uid, string $role): array
    {
        if ($role === 'superadmin') {
            return $this->db->query(
                "SELECT id, name, emoji, subdomain FROM webapps WHERE status = 'active' ORDER BY id ASC"
            ) ?: [];
        }
        if ($uid <= 0) return [];
        return $this->db->query(
            "SELECT w.id, w.name, w.emoji, w.subdomain
               FROM webapps w
               JOIN user_community_memberships ucm ON ucm.webapp_id = w.id
              WHERE ucm.user_id = ? AND ucm.role = 'moderator' AND w.status = 'active'
              ORDER BY w.id ASC",
            [$uid]
        ) ?: [];
    }

    private function ids(array $list): array
    {
        return array_map(static fn($c) => (int) $c->id, $list);
    }

    /** Prioritaet: gewuenschte ID -> aktiver Kontext -> erste erlaubte */
    private function resolveWid(array $list, int $requested): int
    {
        $ids = $this->ids($list);
        if ($requested > 0 && in_array($requested, $ids, true)) return $requested;
        $ctx = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($ctx > 0 && in_array($ctx, $ids, true)) return $ctx;
        return $ids[0] ?? 0;
    }

    public function get(array $params = []): void
    {
        $uid  = $this->userId();
        $role = $this->role($uid);
        $list = $this->communities($uid, $role);
        $wid  = $this->resolveWid($list, (int) ($_GET['webapp_id'] ?? 0));

        if ($wid <= 0) { Response::error('Keine Community gefunden.', 404); return; }

        $s = $this->db->queryOne(
            "SELECT agent_name, agent_persona, base_prompt FROM webapp_ai_settings WHERE webapp_id = ?",
            [$wid]
        );
        $an = $this->db->queryOne(
            "SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'community_admin_name'",
            [$wid]
        );

        Response::success([
            'webapp_id'   => $wid,
            'communities' => $list,
            'ai_settings' => [
                'agent_name'           => (string) ($s->agent_name ?? 'KI-Coach'),
                'agent_persona'        => (string) ($s->agent_persona ?? ''),
                'base_prompt'          => (string) ($s->base_prompt ?? ''),
                'community_admin_name' => (string) ($an->setting_value ?? ''),
            ],
        ]);
    }

    public function update(array $params = []): void
    {
        $uid  = $this->userId();
        $role = $this->role($uid);
        $list = $this->communities($uid, $role);

        $d   = json_decode(file_get_contents('php://input'), true) ?: [];
        $req = (int) ($_GET['webapp_id'] ?? ($d['webapp_id'] ?? 0));

        if ($req > 0 && !in_array($req, $this->ids($list), true)) {
            Response::error('Kein Zugriff auf diese Community.', 403);
            return;
        }

        $wid = $this->resolveWid($list, $req);
        if ($wid <= 0) { Response::error('Keine Community gefunden.', 404); return; }

        $name    = mb_substr(trim((string) ($d['agent_name'] ?? '')), 0, 100);
        $persona = trim((string) ($d['agent_persona'] ?? ''));
        $prompt  = trim((string) ($d['base_prompt'] ?? ''));
        $admin   = mb_substr(trim((string) ($d['community_admin_name'] ?? '')), 0, 100);
        if ($name === '') $name = 'KI-Coach';

        try {
            $this->db->execute(
                "INSERT INTO webapp_ai_settings (webapp_id, agent_name, agent_persona, base_prompt, created_at, updated_at)
                 VALUES (?, ?, ?, ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE
                    agent_name    = VALUES(agent_name),
                    agent_persona = VALUES(agent_persona),
                    base_prompt   = VALUES(base_prompt),
                    updated_at    = NOW()",
                [$wid, $name, $persona, $prompt]
            );
            $this->db->execute(
                "INSERT INTO webapp_settings (webapp_id, setting_key, setting_value, created_at, updated_at)
                 VALUES (?, 'community_admin_name', ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE
                    setting_value = VALUES(setting_value),
                    updated_at    = NOW()",
                [$wid, $admin]
            );
        } catch (\Throwable $e) {
            Response::error('Speichern fehlgeschlagen: ' . $e->getMessage(), 500);
            return;
        }

        Response::success(['webapp_id' => $wid], 'KI-Coach gespeichert.');
    }
}
