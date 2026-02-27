<?php
/**
 * glulando.de — Auth Middleware
 * Validates JWT and injects user context
 */

namespace Glulando\Middleware;

use Glulando\Core\Auth;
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

        // Inject user context into global state
        $GLOBALS['auth_user'] = $payload;
        $params['_user'] = $payload;

        return true;
    }

    private function extractToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            return $m[1];
        }

        return null;
    }
}
