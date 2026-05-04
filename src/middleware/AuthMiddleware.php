<?php
/**
 * glulando.de — Auth Middleware v2.2
 * v2.2 04.05.2026: ContextSwitch nur auf Admin-App-Hosts. Auf Tenant-Subdomains
 *       gilt die von TenantMiddleware aufgeloeste webapp_id — verhindert,
 *       dass ein Admin mit active_webapp_id=X auf der Subdomain von Y die
 *       Settings/API-Keys von X sieht.
 * v2.1: + Query-Token-Fallback (nur GET) — ermoeglicht window.open mit ?token=xxx
 *       fuer HTML-Endpoints wie DSGVO-Audit-PDF
 * v2.0: Admin-Context-Switch — active_webapp_id ueberschreibt webapp_id
 * Validates JWT and injects user context
 */

namespace Glulando\Middleware;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Core\Response;

class AuthMiddleware
{
    private Auth $auth;

    public function __construct()
    {
        $this->auth = new Auth();
    }

    public function handle(array &$params): bool
    {
        $token = $this->extractToken();

        if (!$token) {
            Response::error('Nicht autorisiert', 401);
            return false;
        }

        $payload = $this->auth->validateAccessToken($token);

        if (!$payload) {
            Response::error('Token abgelaufen oder ungültig', 401);
            return false;
        }

        $GLOBALS['auth_user'] = $payload;
        $params['_user'] = $payload;

        $this->applyContextSwitch($payload);

        return true;
    }

    private function applyContextSwitch($payload): void
    {
        $role = $payload->role ?? (is_array($payload) ? ($payload['role'] ?? '') : '');
        if (!in_array($role, ['admin', 'superadmin'])) return;

        // v2.2: Override nur auf Admin-App-Hosts. Auf Tenant-Subdomains
        //       (z.B. meinecommunity.glulando.de) bleibt webapp_id wie von
        //       TenantMiddleware aus der URL aufgeloest — sonst kommt es zu
        //       Tenant-Isolation-Bruch (fremde Settings/API-Keys sichtbar).
        if (!$this->isAdminAppHost()) return;

        $userId = $payload->id ?? $payload->sub ?? (is_array($payload) ? ($payload['id'] ?? $payload['sub'] ?? 0) : 0);
        if (!$userId) return;

        try {
            $db = Database::getInstance();
            $user = $db->queryOne(
                "SELECT active_webapp_id FROM users WHERE id = ?",
                [(int)$userId]
            );

            if (!$user || empty($user->active_webapp_id)) return;

            $overrideId = (int)$user->active_webapp_id;

            $webapp = $db->queryOne(
                "SELECT id, status FROM webapps WHERE id = ? AND status = 'active'",
                [$overrideId]
            );
            if (!$webapp) return;

            if ($role !== 'superadmin') {
                $access = $db->queryOne(
                    "SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ? AND role = 'moderator'",
                    [(int)$userId, $overrideId]
                );
                if (!$access) return;
            }

            $GLOBALS['webapp_id'] = $overrideId;

        } catch (\Throwable $e) {
            error_log('ContextSwitch error: ' . $e->getMessage());
        }
    }

    /**
     * v2.2: Erkennt, ob der aktuelle Host die Admin-App ist.
     * Admin-App-Hosts: glulando.de, www/app/admin.glulando.de, localhost.
     * Alle anderen Hosts (Tenant-Subdomains, Custom-Domains) sind keine Admin-App.
     */
    private function isAdminAppHost(): bool
    {
        $host = strtolower(trim($_SERVER['HTTP_HOST'] ?? ''));
        if (str_contains($host, ':')) {
            $host = explode(':', $host)[0];
        }
        if ($host === '' || $host === 'localhost' || $host === '127.0.0.1' || $host === 'glulando.de') {
            return true;
        }
        return (bool)preg_match('/^(www|app|admin)\.glulando\.de$/', $host);
    }

    private function extractToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            return $m[1];
        }

        // v2.1: Query-Token-Fallback nur fuer GET (HTML-Endpoints wie PDF-Export
        //       koennen keine Authorization-Header setzen ueber window.open)
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && !empty($_GET['token'])) {
            return (string)$_GET['token'];
        }

        return null;
    }
}
