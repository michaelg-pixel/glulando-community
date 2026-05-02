<?php
/**
 * glulando.de — Auth Middleware v2.1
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
