<?php
/**
 * glulando — Community List Controller v1.1
 * v1.1: Create erstellt Tenant mit allen Pflichtfeldern + owner_user_id
 * Admin sieht alle seine Communities + kann neue erstellen.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CommunityListController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/communities — Alle Communities des Admins */
    public function list(array $params = []): void
    {
        $user = $GLOBALS['auth_user'];

        // Admin: Alle Communities wo er Moderator/Owner ist
        // SuperAdmin: Alle aktiven Communities
        if (($user->role ?? '') === 'superadmin') {
            $communities = $this->db->query(
                "SELECT w.id, w.name, w.emoji, w.subdomain, w.logo_url, w.favicon_url,
                        w.primary_color, w.secondary_color, w.accent_color,
                        w.status, w.created_at,
                        (SELECT COUNT(*) FROM user_community_memberships ucm
                         WHERE ucm.webapp_id = w.id AND ucm.role = 'member') as member_count,
                        (SELECT COALESCE(wc.balance, 0) FROM webapp_credits wc
                         WHERE wc.webapp_id = w.id LIMIT 1) as credit_balance,
                        (SELECT MAX(crm.created_at) FROM chat_room_messages crm
                         JOIN chat_rooms cr ON cr.id = crm.room_id
                         WHERE cr.webapp_id = w.id) as last_activity_at
                 FROM webapps w
                 WHERE w.status = 'active'
                 ORDER BY w.id ASC"
            );
        } else {
            $communities = $this->db->query(
                "SELECT w.id, w.name, w.emoji, w.subdomain, w.logo_url, w.favicon_url,
                        w.primary_color, w.secondary_color, w.accent_color,
                        w.status, w.created_at,
                        (SELECT COUNT(*) FROM user_community_memberships ucm
                         WHERE ucm.webapp_id = w.id AND ucm.role = 'member') as member_count,
                        (SELECT COALESCE(wc.balance, 0) FROM webapp_credits wc
                         WHERE wc.webapp_id = w.id LIMIT 1) as credit_balance,
                        (SELECT MAX(crm.created_at) FROM chat_room_messages crm
                         JOIN chat_rooms cr ON cr.id = crm.room_id
                         WHERE cr.webapp_id = w.id) as last_activity_at
                 FROM webapps w
                 JOIN user_community_memberships ucm ON ucm.webapp_id = w.id
                 WHERE ucm.user_id = ? AND ucm.role = 'moderator'
                 ORDER BY w.id ASC",
                [$user->id]
            );
        }

        Response::success(['communities' => $communities]);
    }

    /** POST /admin/communities — Neue Community erstellen */
    public function create(array $params = []): void
    {
        $user = $GLOBALS['auth_user'];
        $d = json_decode(file_get_contents('php://input'), true);

        $name = trim($d['name'] ?? '');
        $subdomain = trim($d['subdomain'] ?? '');
        $emoji = trim($d['emoji'] ?? '');

        if (empty($name) || empty($subdomain)) {
            Response::error('Name und Subdomain erforderlich.', 422);
            return;
        }

        // Subdomain validieren
        $subdomain = strtolower(preg_replace('/[^a-z0-9\-]/', '', $subdomain));
        if (strlen($subdomain) < 3) {
            Response::error('Subdomain muss min. 3 Zeichen haben.', 422);
            return;
        }

        // Subdomain-Duplikat pruefen
        $exists = $this->db->queryOne(
            "SELECT id FROM webapps WHERE subdomain = ?", [$subdomain]);
        if ($exists) {
            Response::error('Subdomain bereits vergeben.', 409);
            return;
        }

        // Neuen Tenant erstellen (jede Community = eigener Tenant)
        $tenantId = $this->db->insert(
            "INSERT INTO tenants (owner_user_id, name, subdomain, status, plan, created_at)
             VALUES (?, ?, ?, 'active', 'starter', NOW())",
            [$user->id, $name, $subdomain]
        );

        // Webapp erstellen
        $webappId = $this->db->insert(
            "INSERT INTO webapps (tenant_id, name, emoji, subdomain, logo_url, favicon_url,
                                  primary_color, secondary_color, accent_color,
                                  status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW())",
            [
                $tenantId, $name, $emoji ?: null, $subdomain,
                $d['logo_url'] ?? null, $d['favicon_url'] ?? null,
                $d['primary_color'] ?? '#0d9488',
                $d['secondary_color'] ?? '#64748b',
                $d['accent_color'] ?? '#f59e0b',
            ]
        );

        // Admin als Moderator eintragen
        $this->db->insert(
            "INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at)
             VALUES (?, ?, 'moderator', NOW())",
            [$user->id, $webappId]
        );

        // Credits-Konto anlegen
        $this->db->execute(
            "INSERT IGNORE INTO webapp_credits (webapp_id, balance) VALUES (?, 0)",
            [$webappId]
        );

        Response::success([
            'webapp_id' => $webappId,
            'subdomain' => $subdomain . '.glulando.de',
        ], 'Community erstellt!', 201);
    }

    /** GET /admin/communities/{id} — Einzelne Community Details */
    public function detail(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);

        $community = $this->db->queryOne(
            "SELECT w.*,
                    (SELECT COUNT(*) FROM user_community_memberships ucm
                     WHERE ucm.webapp_id = w.id) as member_count,
                    (SELECT COALESCE(wc.balance, 0) FROM webapp_credits wc
                     WHERE wc.webapp_id = w.id LIMIT 1) as credit_balance
             FROM webapps w WHERE w.id = ?",
            [$id]
        );

        if (!$community) {
            Response::error('Community nicht gefunden.', 404);
            return;
        }

        Response::success(['community' => $community]);
    }
}
