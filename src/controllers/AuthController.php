<?php
/**
 * glulando.de — Auth Controller
 * POST /register, POST /login, POST /logout, POST /refresh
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

        $user = $this->auth->getUserById($userId);

        // Tokens generieren
        $accessToken = $this->auth->createAccessToken($user);
        $refreshToken = $this->auth->createRefreshToken($userId);

        $this->setRefreshCookie($refreshToken);

        Response::success([
            'user'         => $this->sanitizeUser($user),
            'access_token' => $accessToken,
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

        Response::success([
            'user'         => $this->sanitizeUser($user),
            'access_token' => $accessToken,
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
        ];
    }
}
