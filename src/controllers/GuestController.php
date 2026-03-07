<?php
/**
 * glulando.de — Guest Controller v1.0
 * Erstellt temporären Read-Only Zugang für Besucher
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Core\Response;

class GuestController
{
    private Database $db;
    private Auth $auth;

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->auth = new Auth();
    }

    /**
     * POST /api/v1/auth/guest
     * Erstellt Guest-Session: findet/erstellt Guest-User, gibt JWT zurück
     */
    public function enter(array $params = []): void
    {
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);

        if (!$webapp) {
            Response::error('Community nicht gefunden.', 404);
            return;
        }

        $tenantId = (int) $webapp->tenant_id;
        $guestEmail = 'guest@tenant-' . $tenantId . '.glulando.internal';

        // Guest-User finden oder erstellen
        $guest = $this->db->queryOne(
            "SELECT id, tenant_id, role, name, first_name FROM users WHERE email = ? AND tenant_id = ?",
            [$guestEmail, $tenantId]
        );

        if (!$guest) {
            $this->db->insert(
                "INSERT INTO users (tenant_id, email, name, first_name, role, access_level, status) VALUES (?, ?, 'Gast', 'Gast', 'free', 'free', 'active')",
                [$tenantId, $guestEmail]
            );
            $guestId = (int) $this->db->lastInsertId();
            $guest = (object) [
                'id'        => $guestId,
                'tenant_id' => $tenantId,
                'role'      => 'free',
                'name'      => 'Gast',
                'first_name'=> 'Gast',
            ];
        }

        // JWT mit kurzer Laufzeit (1h)
        $token = $this->auth->createAccessToken($guest);

        // Webapp-Info für Frontend
        $webappInfo = $this->db->queryOne(
            "SELECT id, name, subdomain, primary_color, logo_url FROM webapps WHERE id = ?",
            [$webapp->id]
        );

        Response::success([
            'access_token' => $token,
            'user' => [
                'id'         => $guest->id,
                'name'       => 'Gast',
                'first_name' => 'Gast',
                'email'      => '',
                'role'       => 'member',
                'is_guest'   => true,
            ],
            'webapp' => $webappInfo ? [
                'id'       => $webappInfo->id,
                'name'     => $webappInfo->name,
                'color'    => $webappInfo->primary_color,
                'logo_url' => $webappInfo->logo_url,
            ] : null,
        ], 'Gastmodus aktiviert.');
    }
}
