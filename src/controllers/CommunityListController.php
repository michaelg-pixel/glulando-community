<?php
/**
 * glulando — Community List Controller v1.3
 * v1.3: Komplett vereinfachte Query, robustes Create mit Membership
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

    /** GET /admin/communities */
    public function list(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) {
            Response::error('Nicht authentifiziert.', 401);
            return;
        }

        $userId = (int)($user->id ?? 0);
        $role = $user->role ?? '';
        $tenantId = (int)($user->tenant_id ?? 0);

        try {
            if ($role === 'superadmin') {
                // SuperAdmin: Alle aktiven
                $communities = $this->db->query(
                    "SELECT id, name, emoji, subdomain, logo_url,
                            primary_color, secondary_color, accent_color, status
                     FROM webapps WHERE status = 'active' ORDER BY id ASC"
                );
            } else {
                // Admin: Ueber tenant_id (direkt, kein JOIN auf memberships)
                $communities = $this->db->query(
                    "SELECT id, name, emoji, subdomain, logo_url,
                            primary_color, secondary_color, accent_color, status
                     FROM webapps WHERE tenant_id = ? ORDER BY id ASC",
                    [$tenantId]
                );
            }

            // Member-Count separat anfuegen
            foreach ($communities as &$c) {
                $cnt = $this->db->queryOne(
                    "SELECT COUNT(*) as cnt FROM user_community_memberships WHERE webapp_id = ?",
                    [$c->id]
                );
                $c->member_count = (int)($cnt->cnt ?? 0);

                $bal = $this->db->queryOne(
                    "SELECT balance FROM webapp_credits WHERE webapp_id = ?",
                    [$c->id]
                );
                $c->credit_balance = (int)($bal->balance ?? 0);
            }

            Response::success(['communities' => $communities ?: []]);
        } catch (\Throwable $e) {
            Response::error('DB-Fehler: ' . $e->getMessage(), 500);
        }
    }

    /** POST /admin/communities */
    public function create(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) {
            Response::error('Nicht authentifiziert.', 401);
            return;
        }

        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $name = trim($d['name'] ?? '');
        $subdomain = trim($d['subdomain'] ?? '');
        $emoji = trim($d['emoji'] ?? '');

        if (empty($name) || empty($subdomain)) {
            Response::error('Name und Subdomain erforderlich.', 422);
            return;
        }

        $subdomain = strtolower(preg_replace('/[^a-z0-9\-]/', '', $subdomain));
        if (strlen($subdomain) < 3) {
            Response::error('Subdomain muss min. 3 Zeichen haben.', 422);
            return;
        }

        // Duplikat-Check: webapps UND tenants pruefen
        $exists = $this->db->queryOne(
            "SELECT id FROM webapps WHERE subdomain = ?", [$subdomain]);
        if ($exists) {
            Response::error('Subdomain "' . $subdomain . '" bereits vergeben (webapp #' . $exists->id . ').', 409);
            return;
        }

        $userId = (int)$user->id;

        try {
            // Tenant erstellen
            $tenantId = $this->db->insert(
                "INSERT INTO tenants (owner_user_id, name, subdomain, status, plan, created_at)
                 VALUES (?, ?, ?, 'active', 'starter', NOW())",
                [$userId, $name, $subdomain]
            );

            // Webapp erstellen
            $webappId = $this->db->insert(
                "INSERT INTO webapps (tenant_id, name, emoji, subdomain, logo_url,
                                      primary_color, secondary_color, accent_color,
                                      status, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW())",
                [
                    $tenantId, $name, $emoji ?: null, $subdomain,
                    $d['logo_url'] ?? null,
                    $d['primary_color'] ?? '#0d9488',
                    $d['secondary_color'] ?? '#64748b',
                    $d['accent_color'] ?? '#f59e0b',
                ]
            );

            // Membership — KRITISCH: das fehlte vorher
            $this->db->insert(
                "INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at)
                 VALUES (?, ?, 'moderator', NOW())",
                [$userId, $webappId]
            );

            // Credits-Konto
            $this->db->execute(
                "INSERT IGNORE INTO webapp_credits (webapp_id, balance) VALUES (?, 0)",
                [$webappId]
            );

            Response::success([
                'webapp_id' => $webappId,
                'tenant_id' => $tenantId,
                'subdomain' => $subdomain . '.glulando.de',
            ], 'Community erstellt!', 201);

        } catch (\Throwable $e) {
            Response::error('Erstellung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /** GET /admin/communities/{id} */
    public function detail(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);

        $community = $this->db->queryOne(
            "SELECT * FROM webapps WHERE id = ?", [$id]);

        if (!$community) {
            Response::error('Community nicht gefunden.', 404);
            return;
        }

        Response::success(['community' => $community]);
    }
}
