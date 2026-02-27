<?php
/**
 * glulando.de — Auth Controller
 * POST /register, POST /login, POST /logout, POST /refresh
 * GET  /users/me, PATCH /users/me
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

        // Validierung
        $errors = [];
        if (empty($input['email']))    $errors[] = 'E-Mail ist erforderlich';
        if (empty($input['password'])) $errors[] = 'Passwort ist erforderlich';
        if (empty($input['name']))     $errors[] = 'Name ist erforderlich';

        if (!empty($input['email']) && !filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Ungültige E-Mail-Adresse';
        }

        if (!empty($input['password']) && strlen($input['password']) < 8) {
            $errors[] = 'Passwort muss mindestens 8 Zeichen lang sein';
        }

        if ($errors) {
            Response::error('Validierungsfehler', 422, $errors);
        }

        // Tenant ermitteln (über Host-Header)
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);

        if (!$webapp) {
            Response::error('WebApp nicht gefunden', 404);
        }

        // Prüfe ob Email bereits existiert
        $existing = $this->auth->getUserByEmail($input['email'], $webapp->tenant_id);
        if ($existing) {
            Response::error('Diese E-Mail ist bereits registriert', 409);
        }

        // User anlegen
        $userId = $this->db->insert(
            "INSERT INTO users (tenant_id, email, password, name, role, access_level, created_at) 
             VALUES (?, ?, ?, ?, 'free', 'free', NOW())",
            [
                $webapp->tenant_id,
                strtolower(trim($input['email'])),
                $this->auth->hashPassword($input['password']),
                trim($input['name']),
            ]
        );

        // User Intent Profil anlegen
        $this->db->insert(
            "INSERT INTO user_intent_profiles (user_id, detected_via) VALUES (?, 'registration')",
            [$userId]
        );

        // Signup Credits vergeben (10 Free Credits)
        $this->db->execute(
            "INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used, signup_bonus_granted)
             VALUES (?, ?, 10, 0, 0, TRUE)
             ON DUPLICATE KEY UPDATE balance = balance + 10, signup_bonus_granted = TRUE",
            [$userId, $webapp->id]
        );

        // Credit-Transaktion loggen
        $this->db->insert(
            "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, created_at)
             VALUES (?, ?, 10, 'bonus', 'Willkommens-Bonus: 10 Gratis-Credits', NOW())",
            [$userId, $webapp->id]
        );

        $user = $this->auth->getUserById($userId);

        // Tokens generieren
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

        // Tenant ermitteln
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);

        if (!$webapp) {
            Response::error('WebApp nicht gefunden', 404);
        }

        $user = $this->auth->getUserByEmail($input['email'], $webapp->tenant_id);

        if (!$user || !$this->auth->verifyPassword($input['password'], $user->password)) {
            Response::error('Ungültige Anmeldedaten', 401);
        }

        // Last Login aktualisieren
        $this->db->execute(
            "UPDATE users SET last_login_at = NOW() WHERE id = ?",
            [$user->id]
        );

        // Tokens generieren
        $accessToken = $this->auth->createAccessToken($user);
        $refreshToken = $this->auth->createRefreshToken($user->id);

        $this->setRefreshCookie($refreshToken);

        // Credits laden
        $credits = $this->db->queryOne(
            "SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$user->id, $webapp->id]
        );

        Response::success([
            'user'         => $this->sanitizeUser($user),
            'access_token' => $accessToken,
            'credits'      => $credits->balance ?? 0,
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

        // Cookie löschen
        setcookie('gl_refresh', '', [
            'expires'  => time() - 3600,
            'path'     => '/api/v1/auth',
            'httponly'  => true,
            'secure'   => true,
            'samesite' => 'Lax',
        ]);

        Response::success(null, 'Logout erfolgreich');
    }

    /**
     * POST /api/v1/auth/refresh
     */
    public function refresh(array $params): void
    {
        $refreshToken = $_COOKIE['gl_refresh'] ?? null;

        if (!$refreshToken) {
            Response::error('Kein Refresh-Token vorhanden', 401);
        }

        $tokenRecord = $this->auth->validateRefreshToken($refreshToken);

        if (!$tokenRecord) {
            Response::error('Refresh-Token ungültig oder abgelaufen', 401);
        }

        // Alten Token revoken (Rotation)
        $this->auth->revokeRefreshToken($refreshToken);

        $user = $this->auth->getUserById($tokenRecord->user_id);

        if (!$user) {
            Response::error('Benutzer nicht gefunden', 404);
        }

        // Neue Tokens generieren
        $newAccessToken = $this->auth->createAccessToken($user);
        $newRefreshToken = $this->auth->createRefreshToken($user->id);

        $this->setRefreshCookie($newRefreshToken);

        Response::success([
            'user'         => $this->sanitizeUser($user),
            'access_token' => $newAccessToken,
        ], 'Token erneuert');
    }

    /**
     * GET /api/v1/users/me
     * Gibt den aktuellen User mit Tenant- und Credit-Infos zurück
     */
    public function me(array $params): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;

        if (!$authUser) {
            Response::error('Nicht autorisiert', 401);
        }

        $user = $this->auth->getUserById($authUser->sub);

        if (!$user) {
            Response::error('Benutzer nicht gefunden', 404);
        }

        // Tenant-Info laden
        $tenant = $this->db->queryOne(
            "SELECT id, name, subdomain, plan, status, primary_color, logo_url, dark_mode_default
             FROM tenants WHERE id = ?",
            [$user->tenant_id]
        );

        // WebApp-Info laden
        $webapp = $this->db->queryOne(
            "SELECT id, name, subdomain, niche, logo_url, primary_color, status
             FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
            [$user->tenant_id]
        );

        // Credits laden
        $credits = $this->db->queryOne(
            "SELECT balance, total_purchased, total_used
             FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$user->id, $webapp->id ?? 0]
        );

        // Intent-Profil laden
        $intent = $this->db->queryOne(
            "SELECT business_idea, detected_niche, detected_level, onboarding_answers,
                    first_quick_win_at, first_quick_win_type
             FROM user_intent_profiles WHERE user_id = ?",
            [$user->id]
        );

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
                'dark_mode'      => (bool) $tenant->dark_mode_default,
            ] : null,
            'webapp'  => $webapp ? [
                'id'            => $webapp->id,
                'name'          => $webapp->name,
                'subdomain'     => $webapp->subdomain,
                'niche'         => $webapp->niche,
            ] : null,
            'credits' => [
                'balance'         => (int) ($credits->balance ?? 0),
                'total_purchased' => (int) ($credits->total_purchased ?? 0),
                'total_used'      => (int) ($credits->total_used ?? 0),
            ],
            'intent'  => $intent ? [
                'business_idea'     => $intent->business_idea,
                'niche'             => $intent->detected_niche,
                'level'             => $intent->detected_level,
                'onboarding_done'   => !empty($intent->onboarding_answers),
                'first_quick_win'   => $intent->first_quick_win_at ? true : false,
            ] : null,
        ]);
    }

    /**
     * PATCH /api/v1/users/me
     * Profil aktualisieren (Name, Avatar, Dark Mode, Passwort)
     */
    public function updateMe(array $params): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;

        if (!$authUser) {
            Response::error('Nicht autorisiert', 401);
        }

        $input = $this->getJsonInput();
        $updates = [];
        $values = [];

        // Erlaubte Felder
        if (isset($input['name']) && !empty(trim($input['name']))) {
            $updates[] = 'name = ?';
            $values[] = trim($input['name']);
        }

        if (isset($input['avatar_url'])) {
            $updates[] = 'avatar_url = ?';
            $values[] = $input['avatar_url'];
        }

        if (isset($input['dark_mode'])) {
            $updates[] = 'dark_mode = ?';
            $values[] = $input['dark_mode'] ? 1 : 0;
        }

        // Passwort-Änderung (benötigt altes Passwort)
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

        // Aktualisiertes Profil zurückgeben
        $user = $this->auth->getUserById($authUser->sub);

        Response::success([
            'user' => $this->sanitizeUser($user),
        ], 'Profil aktualisiert');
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
            'email'        => $user->email,
            'role'         => $user->role,
            'access_level' => $user->access_level,
            'avatar_url'   => $user->avatar_url,
            'dark_mode'    => (bool) $user->dark_mode,
            'created_at'   => $user->created_at,
        ];
    }
}
