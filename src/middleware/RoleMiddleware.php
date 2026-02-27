<?php
/**
 * glulando.de — Role Middleware
 * Prüft ob der User die nötige Rolle hat
 */

namespace Glulando\Middleware;

use Glulando\Core\Response;

class RoleMiddleware
{
    private array $allowedRoles;

    public function __construct(string ...$roles)
    {
        $this->allowedRoles = $roles;
    }

    public function handle(array &$params): bool
    {
        $user = $GLOBALS['auth_user'] ?? null;

        if (!$user || !in_array($user->role, $this->allowedRoles)) {
            Response::error('Zugriff verweigert', 403);
            return false;
        }

        return true;
    }

    // Factory methods für häufige Rollen-Checks
    public static function admin(): self
    {
        return new self('superadmin', 'admin');
    }

    public static function superadmin(): self
    {
        return new self('superadmin');
    }

    public static function member(): self
    {
        return new self('superadmin', 'admin', 'member');
    }
}
