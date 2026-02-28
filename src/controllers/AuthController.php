<?php
/**
 * glulando.de — Auth Controller
 * Angepasst an echte DB-Schemas.
 * 
 * FIX 28.02.2026:
 * - refresh() akzeptiert Cookie UND POST-Body
 * - register() akzeptiert first_name/last_name
 * - sanitizeUser() liefert first_name/last_name
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Core\Response;

class AuthController
{
    private Auth $auth;
    private Database $db;

    public function __construct()
    {
        $this->auth = new Auth();
        $this->db = Database::getInstance();
    }

    /**
     * POST /api/v1/auth/register
     */
    public function register(array $params): void
    {
        $input = $this->getJsonInput();

        // Erlaube sowohl "name" als auch "first_name"/"last_name"
        $firstName = trim($input['first_name'] ?? '');
        $lastName = trim($input['last_name'] ?? '');
        $name = trim($input['name'] ?? '');

        // Wenn first_name/last_name gegeben, daraus name bauen
        if ($firstName && !$name) {
            $name = trim($firstName . ' ' . $lastName);
        }
        // Wenn nur name gegeben, daraus first/last splitten
        if ($name && !$firstName) {
            $parts = explode(' ', $name, 2);
            $firstName = $parts[0];
            $lastName = $parts[1] ?? '';
        }

        $errors = [];
        if (empty($input['email']))    $errors[] = 'E-Mail ist erforderlich';
        if (empty($input['password'])) $errors[] = 'Passwort ist erforderlich';
        if (empty($name))              $errors[] = 'Name ist erforderlich';

        if (!empty($input['email']) && !filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Ungültige E-Mail-Adresse';
        }
        if (!empty($input['password']) && strlen($input['password']) < 8) {
            $errors[] = 'Passwort muss mindestens 8 Zeichen lang sein';
        }
        if ($errors) {
            Response::error('Validierungsfehler', 422, $errors);
        }

        // Tenant ermitteln
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);
        if (!$webapp) {
            Response::error('WebApp nicht gefunden', 404);
        }

        // Duplikat-Check
        $existing = $this->auth->getUserByEmail($input['email'], $webapp->tenant_id);
        if ($existing) {
            Response::error('Diese E-Mail ist bereits registriert', 409);
        }

        // User anlegen
        $userId = $this->db->insert(
            "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, email_verified_at, created_at) 
             VALUES (?, ?, ?, ?, ?, ?, 'free', 'free', 'active', NOW(), NOW())",
            [
                $webapp->tenant_id,
                strtolower(trim($input['email'])),
                $this->auth->hashPassword($input['password']),
                $name,
                $firstName,
                $lastName,
            ]
        );

        // Intent-Profil
        $this->db->insert(
            "INSERT INTO user_intent_profiles (user_id, intent, detected_via) VALUES (?, 'explorer', 'registration')",
            [$userId]
        );

        // Signup Credits (10 Gratis)
        $this->db->insert(
            "INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used)
             VALUES (?, ?, 10, 0, 0)
             ON DUPLICATE KEY UPDATE balance = balance + 10",
            [$userId, $webapp->id]
        );

        $this->db->insert(
            "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, balance_after, created_at)
             VALUES (?, ?, 10, 'launch_bonus', 'Willkommens-Bonus: 10 Gratis-Credits', 10, NOW())",
            [$userId, $webapp->id]
        );

        $user = $this->auth->getUserById($userId);
        $accessToken = $this->auth->createAccessToken($user);
        $refreshToken = $this->auth->createRefreshToken($userId);
        $this->setRefreshCookie($refreshToken);

        Response::success([
            'user'         => $this->sanitizeUser($user),
            'access_token' => $accessToken,
            'credits'      => 10,
        ], 'Registrierung erfolgreich', 201);
    }

    /**
     * POST /api/v1/auth/login
     */
    public function login(array $params): void
    {
        $input = $this->getJsonInput();

        if (empty($input['email']) || empty($input['password'])) {
            Response::error('E-Mail und Passwort sind erforderlich', 422);
        }

        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);
        if (!$webapp) {
            Response::error('WebApp nicht gefunden', 404);
        }

        $user = $this->auth->getUserByEmail($input['email'], $webapp->tenant_id);
        if (!$user || !$this->auth->verifyPassword($input['password'], $user->password)) {
            Response::error('Ungültige Anmeldedaten', 401);
        }

        $this->db->execute("UPDATE users SET last_login_at = NOW() WHERE id = ?", [$user->id]);

        $accessToken = $this->auth->createAccessToken($user);
        $refreshToken = $this->auth->createRefreshToken($user->id);
        $this->setRefreshCookie($refreshToken);

        $credits = $this->db->queryOne(
            "SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$user->id, $webapp->id]
        );

        Response::success([
            'user'         => $this->sanitizeUser($user),
            'access_token' => $accessToken,
            'credits'      => (int) ($credits->balance ?? 0),
        ], 'Login erfolgreich');
    }

    /**
     * POST /api/v1/auth/logout
     */
    public function logout(array $params): void
    {
        $refreshToken = $_COOKIE['gl_refresh'] ?? null;
        if ($refreshToken) {
            $this->auth->revokeRefreshToken($refreshToken);
        }

        setcookie('gl_refresh', '', [
            'expires' => time() - 3600, 'path' => '/api/v1/auth',
            'httponly' => true, 'secure' => true, 'samesite' => 'Lax',
        ]);

        Response::success(null, 'Logout erfolgreich');
    }

    /**
     * POST /api/v1/auth/refresh
     * 
     * Akzeptiert Refresh-Token aus:
     * 1. HttpOnly Cookie "gl_refresh" (bevorzugt)
     * 2. POST-Body { "refresh_token": "..." } (Fallback)
     */
    public function refresh(array $params): void
    {
        // 1. Cookie (bevorzugt, sicherer)
        $refreshToken = $_COOKIE['gl_refresh'] ?? null;

        // 2. Fallback: POST-Body
        if (!$refreshToken) {
            $input = $this->getJsonInput();
            $refreshToken = $input['refresh_token'] ?? null;
        }

        if (!$refreshToken) {
            Response::error('Kein Refresh-Token vorhanden', 401);
        }

        $tokenRecord = $this->auth->validateRefreshToken($refreshToken);
        if (!$tokenRecord) {
            Response::error('Refresh-Token ungültig oder abgelaufen', 401);
        }

        $this->auth->revokeRefreshToken($refreshToken);
        $user = $this->auth->getUserById($tokenRecord->user_id);
        if (!$user) {
            Response::error('Benutzer nicht gefunden', 404);
        }

        $newAccessToken = $this->auth->createAccessToken($user);
        $newRefreshToken = $this->auth->createRefreshToken($user->id);
        $this->setRefreshCookie($newRefreshToken);

        Response::success([
            'user'          => $this->sanitizeUser($user),
            'access_token'  => $newAccessToken,
            'refresh_token' => $newRefreshToken, // Auch im Body zurückgeben für localStorage-Sync
        ], 'Token erneuert');
    }

    /**
     * GET /api/v1/users/me
     */
    public function me(array $params): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) Response::error('Nicht autorisiert', 401);

        $user = $this->auth->getUserById($authUser->sub);
        if (!$user) Response::error('Benutzer nicht gefunden', 404);

        // Tenant
        $tenant = $this->db->queryOne(
            "SELECT id, name, subdomain, plan, status, primary_color, logo_url, dark_mode_default
             FROM tenants WHERE id = ?",
            [$user->tenant_id]
        );

        // WebApp
        $webapp = $this->db->queryOne(
            "SELECT id, name, subdomain, niche, logo_url, primary_color, status
             FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
            [$user->tenant_id]
        );

        // Credits
        $credits = $this->db->queryOne(
            "SELECT balance, total_purchased, total_used
             FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$user->id, $webapp->id ?? 0]
        );

        // Intent
        $intent = $this->db->queryOne(
            "SELECT intent, niche, experience_level, monthly_goal_eur,
                    onboarding_completed, onboarding_step, onboarding_answers,
                    first_quick_win_at, first_quick_win_type
             FROM user_intent_profiles WHERE user_id = ?",
            [$user->id]
        );

        // Feature Flags
        $flags = [];
        if ($webapp) {
            $flagRows = $this->db->query(
                "SELECT feature, enabled FROM feature_flags WHERE webapp_id = ?",
                [$webapp->id]
            );
            foreach ($flagRows as $f) {
                $flags[$f->feature] = (bool) $f->enabled;
            }
        }

        Response::success([
            'user'    => $this->sanitizeUser($user),
            'tenant'  => $tenant ? [
                'id'             => $tenant->id,
                'name'           => $tenant->name,
                'subdomain'      => $tenant->subdomain,
                'plan'           => $tenant->plan,
                'status'         => $tenant->status,
                'primary_color'  => $tenant->primary_color,
                'logo_url'       => $tenant->logo_url,
                'dark_mode'      => (bool) ($tenant->dark_mode_default ?? false),
            ] : null,
            'webapp'  => $webapp ? [
                'id'        => $webapp->id,
                'name'      => $webapp->name,
                'subdomain' => $webapp->subdomain,
                'niche'     => $webapp->niche,
            ] : null,
            'credits' => [
                'balance'         => (int) ($credits->balance ?? 0),
                'total_purchased' => (int) ($credits->total_purchased ?? 0),
                'total_used'      => (int) ($credits->total_used ?? 0),
            ],
            'intent'  => $intent ? [
                'type'              => $intent->intent,
                'niche'             => $intent->niche,
                'level'             => $intent->experience_level,
                'monthly_goal'      => $intent->monthly_goal_eur,
                'onboarding_done'   => (bool) $intent->onboarding_completed,
                'onboarding_step'   => (int) $intent->onboarding_step,
                'first_quick_win'   => $intent->first_quick_win_at ? true : false,
            ] : null,
            'features' => $flags,
        ]);
    }

    /**
     * PATCH /api/v1/users/me
     */
    public function updateMe(array $params): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) Response::error('Nicht autorisiert', 401);

        $input = $this->getJsonInput();
        $updates = [];
        $values = [];

        if (isset($input['name']) && !empty(trim($input['name']))) {
            $updates[] = 'name = ?';
            $values[] = trim($input['name']);
        }
        if (isset($input['first_name'])) {
            $updates[] = 'first_name = ?';
            $values[] = trim($input['first_name']);
            // Auch name synchron halten
            $lastName = $input['last_name'] ?? '';
            if (!isset($input['name'])) {
                $updates[] = 'name = ?';
                $values[] = trim($input['first_name'] . ' ' . $lastName);
            }
        }
        if (isset($input['last_name'])) {
            $updates[] = 'last_name = ?';
            $values[] = trim($input['last_name']);
        }
        if (isset($input['avatar_url'])) {
            $updates[] = 'avatar_url = ?';
            $values[] = $input['avatar_url'];
        }
        if (isset($input['dark_mode'])) {
            $updates[] = 'dark_mode = ?';
            $values[] = $input['dark_mode'] ? 1 : 0;
        }

        // Passwort-Änderung
        if (!empty($input['new_password'])) {
            if (empty($input['current_password'])) {
                Response::error('Aktuelles Passwort ist erforderlich', 422);
            }
            $user = $this->auth->getUserById($authUser->sub);
            if (!$this->auth->verifyPassword($input['current_password'], $user->password)) {
                Response::error('Aktuelles Passwort ist falsch', 422);
            }
            if (strlen($input['new_password']) < 8) {
                Response::error('Neues Passwort muss mindestens 8 Zeichen lang sein', 422);
            }
            $updates[] = 'password = ?';
            $values[] = $this->auth->hashPassword($input['new_password']);
        }

        if (empty($updates)) {
            Response::error('Keine Änderungen angegeben', 422);
        }

        $values[] = $authUser->sub;
        $this->db->execute(
            "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?",
            $values
        );

        $user = $this->auth->getUserById($authUser->sub);
        Response::success(['user' => $this->sanitizeUser($user)], 'Profil aktualisiert');
    }

    // ─── Helpers ────────────────────────────────────────────

    private function getJsonInput(): array
    {
        $raw = file_get_contents('php://input');
        return json_decode($raw, true) ?: [];
    }

    private function setRefreshCookie(string $token): void
    {
        $config = require __DIR__ . '/../config/auth.php';
        setcookie('gl_refresh', $token, [
            'expires'  => time() + $config['jwt']['refresh_ttl'],
            'path'     => $config['cookie']['path'],
            'httponly'  => $config['cookie']['httponly'],
            'secure'   => $config['cookie']['secure'],
            'samesite' => $config['cookie']['samesite'],
        ]);
    }

    private function sanitizeUser(object $user): array
    {
        return [
            'id'           => $user->id,
            'name'         => $user->name,
            'first_name'   => $user->first_name ?? null,
            'last_name'    => $user->last_name ?? null,
            'email'        => $user->email,
            'role'         => $user->role,
            'access_level' => $user->access_level,
            'status'       => $user->status ?? 'active',
            'avatar_url'   => $user->avatar_url ?? null,
            'dark_mode'    => (bool) ($user->dark_mode ?? false),
            'created_at'   => $user->created_at,
        ];
    }
}
