<?php
/**
 * glulando.de — Auth Controller
 * 
 * UPDATE 03.03.2026:
 * - signupAdmin() erstellt Tenant + WebApp + Admin-User in einem Schritt
 * - checkSubdomain() prüft Verfügbarkeit live
 *
 * UPDATE 02.03.2026:
 * - register() sendet Welcome-E-Mail via Mailjet
 * - register() synct Member zu Admin-Autoresponder
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;
use Glulando\Services\AutoresponderService;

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

        $firstName = trim($input['first_name'] ?? '');
        $lastName = trim($input['last_name'] ?? '');
        $name = trim($input['name'] ?? '');

        if ($firstName && !$name) {
            $name = trim($firstName . ' ' . $lastName);
        }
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

        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);
        if (!$webapp) {
            Response::error('WebApp nicht gefunden', 404);
        }

        $existing = $this->auth->getUserByEmail($input['email'], $webapp->tenant_id);
        if ($existing) {
            Response::error('Diese E-Mail ist bereits registriert', 409);
        }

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

        $this->db->insert(
            "INSERT INTO user_intent_profiles (user_id, intent, detected_via) VALUES (?, 'explorer', 'registration')",
            [$userId]
        );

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

        try {
            $mailService = new MailService();
            $mailService->sendWelcome(
                strtolower(trim($input['email'])),
                $firstName ?: $name,
                10,
                $webapp->id
            );
        } catch (\Exception $e) {
            error_log("Welcome email failed for user {$userId}: " . $e->getMessage());
        }

        try {
            $autoresponder = new AutoresponderService();
            $autoresponder->subscribe($webapp->id, strtolower(trim($input['email'])), $firstName ?: $name);
        } catch (\Exception $e) {
            error_log("Autoresponder sync failed for user {$userId}: " . $e->getMessage());
        }

        $user = $this->auth->getUserById($userId);
        $accessToken = $this->auth->createAccessToken($user);
        $refreshToken = $this->auth->createRefreshToken($userId);
        $this->setRefreshCookie($refreshToken);

        Response::success([
            'user'          => $this->sanitizeUser($user),
            'access_token'  => $accessToken,
            'refresh_token' => $refreshToken,
            'credits'       => 10,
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

        $rememberMe = !empty($input['remember_me']);
        $config = require __DIR__ . '/../config/auth.php';
        $refreshTtl = $rememberMe ? $config['jwt']['remember_me_ttl'] : $config['jwt']['refresh_ttl'];

        $accessToken = $this->auth->createAccessToken($user);
        $refreshToken = $this->auth->createRefreshTokenWithTtl($user->id, $refreshTtl);
        $this->setRefreshCookie($refreshToken, $refreshTtl);

        $credits = $this->db->queryOne(
            "SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$user->id, $webapp->id]
        );

        Response::success([
            'user'          => $this->sanitizeUser($user),
            'access_token'  => $accessToken,
            'refresh_token' => $refreshToken,
            'remember_me'   => $rememberMe,
            'credits'       => (int) ($credits->balance ?? 0),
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
     */
    public function refresh(array $params): void
    {
        $refreshToken = $_COOKIE['gl_refresh'] ?? null;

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

        $originalExpiry = strtotime($tokenRecord->expires_at);
        $remainingTtl = max($originalExpiry - time(), 604800);

        $newAccessToken = $this->auth->createAccessToken($user);
        $newRefreshToken = $this->auth->createRefreshTokenWithTtl($user->id, $remainingTtl);
        $this->setRefreshCookie($newRefreshToken, $remainingTtl);

        Response::success([
            'user'          => $this->sanitizeUser($user),
            'access_token'  => $newAccessToken,
            'refresh_token' => $newRefreshToken,
        ], 'Token erneuert');
    }

    /**
     * POST /api/v1/auth/forgot-password
     */
    public function forgotPassword(array $params): void
    {
        $input = $this->getJsonInput();

        if (empty($input['email'])) {
            Response::error('E-Mail ist erforderlich', 422);
        }

        $email = strtolower(trim($input['email']));

        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);
        if (!$webapp) {
            Response::success(null, 'Falls ein Konto mit dieser E-Mail existiert, wurde ein Link zum Zurücksetzen gesendet.');
        }

        $user = $this->auth->getUserByEmail($email, $webapp->tenant_id);

        if (!$user) {
            Response::success(null, 'Falls ein Konto mit dieser E-Mail existiert, wurde ein Link zum Zurücksetzen gesendet.');
        }

        $config = require __DIR__ . '/../config/auth.php';
        $resetConfig = $config['password_reset'] ?? ['ttl' => 3600, 'rate_limit' => 3, 'rate_window' => 3600];

        $recentRequests = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM password_resets 
             WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)",
            [$user->id, $resetConfig['rate_window']]
        );

        if ($recentRequests && $recentRequests->cnt >= $resetConfig['rate_limit']) {
            Response::error('Zu viele Anfragen. Bitte versuche es später erneut.', 429);
        }

        $token = bin2hex(random_bytes(32));
        $hashedToken = hash('sha256', $token);
        $expiresAt = date('Y-m-d H:i:s', time() + $resetConfig['ttl']);

        $this->db->execute(
            "UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL",
            [$user->id]
        );

        $this->db->insert(
            "INSERT INTO password_resets (user_id, tenant_id, token, expires_at) VALUES (?, ?, ?, ?)",
            [$user->id, $webapp->tenant_id, $hashedToken, $expiresAt]
        );

        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $baseUrl = $protocol . '://' . $host;
        $resetUrl = $baseUrl . '/reset-password?token=' . $token . '&email=' . urlencode($email);

        $mailService = new MailService();
        $sent = $mailService->sendPasswordReset(
            $email,
            $user->first_name ?: $user->name ?: $email,
            $resetUrl,
            $webapp->id ?? null
        );

        if (!$sent && $mailService->isConfigured()) {
            $userName = $user->first_name ?: $user->name ?: 'Nutzer';
            $html = $this->buildResetEmailHtml($userName, $resetUrl);
            $mailService->send($email, $userName, 'Passwort zurücksetzen — glulando', $html);
        }

        error_log("Password reset requested for user {$user->id} ({$email})");

        Response::success(null, 'Falls ein Konto mit dieser E-Mail existiert, wurde ein Link zum Zurücksetzen gesendet.');
    }

    /**
     * POST /api/v1/auth/reset-password
     */
    public function resetPassword(array $params): void
    {
        $input = $this->getJsonInput();

        $errors = [];
        if (empty($input['token']))    $errors[] = 'Token ist erforderlich';
        if (empty($input['email']))    $errors[] = 'E-Mail ist erforderlich';
        if (empty($input['password'])) $errors[] = 'Neues Passwort ist erforderlich';
        if (!empty($input['password']) && strlen($input['password']) < 8) {
            $errors[] = 'Passwort muss mindestens 8 Zeichen lang sein';
        }
        if (!empty($input['password']) && !empty($input['password_confirmation']) 
            && $input['password'] !== $input['password_confirmation']) {
            $errors[] = 'Passwörter stimmen nicht überein';
        }
        if ($errors) {
            Response::error('Validierungsfehler', 422, $errors);
        }

        $hashedToken = hash('sha256', $input['token']);
        $email = strtolower(trim($input['email']));

        $resetRecord = $this->db->queryOne(
            "SELECT pr.*, u.email as user_email 
             FROM password_resets pr 
             JOIN users u ON u.id = pr.user_id 
             WHERE pr.token = ? AND u.email = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()",
            [$hashedToken, $email]
        );

        if (!$resetRecord) {
            Response::error('Ungültiger oder abgelaufener Link. Bitte fordere einen neuen an.', 400);
        }

        $newPasswordHash = $this->auth->hashPassword($input['password']);
        $this->db->execute("UPDATE users SET password = ? WHERE id = ?", [$newPasswordHash, $resetRecord->user_id]);
        $this->db->execute("UPDATE password_resets SET used_at = NOW() WHERE id = ?", [$resetRecord->id]);
        $this->auth->revokeAllUserTokens($resetRecord->user_id);

        error_log("Password reset completed for user {$resetRecord->user_id}");

        Response::success(null, 'Passwort erfolgreich zurückgesetzt. Du kannst dich jetzt anmelden.');
    }

    /**
     * GET /api/v1/auth/check-subdomain?subdomain=xyz
     * Prüft ob eine Subdomain verfügbar ist
     */
    public function checkSubdomain(array $params): void
    {
        $subdomain = strtolower(trim($_GET['subdomain'] ?? ''));

        if (strlen($subdomain) < 3 || strlen($subdomain) > 30) {
            Response::success(['available' => false, 'reason' => 'Länge: 3-30 Zeichen']);
            return;
        }

        if (!preg_match('/^[a-z0-9][a-z0-9-]*[a-z0-9]$/', $subdomain)) {
            Response::success(['available' => false, 'reason' => 'Nur Kleinbuchstaben, Zahlen und Bindestriche']);
            return;
        }

        $reserved = ['www','api','app','admin','mail','ftp','bridge','community','platform','test','demo','staging','blog','docs','help','support','status'];
        if (in_array($subdomain, $reserved)) {
            Response::success(['available' => false, 'reason' => 'Reserviert']);
            return;
        }

        $existsTenant = $this->db->queryOne("SELECT id FROM tenants WHERE subdomain = ?", [$subdomain]);
        $existsWebapp = $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$subdomain]);

        if ($existsTenant || $existsWebapp) {
            Response::success(['available' => false, 'reason' => 'Bereits vergeben']);
            return;
        }

        Response::success(['available' => true, 'subdomain' => $subdomain]);
    }

    /**
     * POST /api/v1/auth/signup-admin
     * Erstellt Tenant + WebApp + Admin-User in einem Schritt
     */
    public function signupAdmin(array $params): void
    {
        $input = $this->getJsonInput();

        $firstName = trim($input['first_name'] ?? '');
        $lastName = trim($input['last_name'] ?? '');
        $name = trim($firstName . ' ' . $lastName);
        $email = strtolower(trim($input['email'] ?? ''));
        $password = $input['password'] ?? '';
        $communityName = trim($input['community_name'] ?? '');
        $subdomain = strtolower(trim($input['subdomain'] ?? ''));
        $niche = trim($input['niche'] ?? '');
        $plan = $input['plan'] ?? 'starter';

        // Validierung
        $errors = [];
        if (empty($firstName))      $errors[] = 'Vorname ist erforderlich';
        if (empty($email))          $errors[] = 'E-Mail ist erforderlich';
        if (empty($password))       $errors[] = 'Passwort ist erforderlich';
        if (empty($communityName))  $errors[] = 'Community-Name ist erforderlich';
        if (empty($subdomain))      $errors[] = 'Subdomain ist erforderlich';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Ungültige E-Mail';
        if (strlen($password) < 8)  $errors[] = 'Passwort: mind. 8 Zeichen';
        if (strlen($subdomain) < 3 || strlen($subdomain) > 30) $errors[] = 'Subdomain: 3-30 Zeichen';
        if (!preg_match('/^[a-z0-9][a-z0-9-]*[a-z0-9]$/', $subdomain)) $errors[] = 'Subdomain: nur a-z, 0-9, Bindestriche';
        if (!in_array($plan, ['starter', 'professional', 'enterprise'])) $errors[] = 'Ungültiger Plan';
        if (empty($input['tos_accepted'])) $errors[] = 'AGB müssen akzeptiert werden';
        if ($errors) {
            Response::error('Validierungsfehler', 422, $errors);
        }

        // Subdomain + E-Mail Verfügbarkeit
        $existsSub = $this->db->queryOne("SELECT id FROM tenants WHERE subdomain = ?", [$subdomain]);
        $existsSub2 = $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$subdomain]);
        if ($existsSub || $existsSub2) {
            Response::error('Diese Subdomain ist bereits vergeben', 409);
        }

        // E-Mail global prüfen (Admin darf nicht doppelt)
        $existsEmail = $this->db->queryOne(
            "SELECT id FROM users WHERE email = ? AND role = 'admin'",
            [$email]
        );
        if ($existsEmail) {
            Response::error('Diese E-Mail ist bereits als Admin registriert', 409);
        }

        // 1. Tenant erstellen
        $tenantId = $this->db->insert(
            "INSERT INTO tenants (name, subdomain, plan, plan_billing, status, primary_color, tos_accepted_at, tos_version, created_at)
             VALUES (?, ?, ?, 'monthly', 'active', '#1E40AF', NOW(), '1.0', NOW())",
            [$communityName, $subdomain, $plan]
        );

        // 2. WebApp erstellen
        $webappId = $this->db->insert(
            "INSERT INTO webapps (tenant_id, name, subdomain, description, niche, primary_color, status, billing_plan, billing_type, created_at)
             VALUES (?, ?, ?, ?, ?, '#1E40AF', 'active', ?, 'monthly', NOW())",
            [$tenantId, $communityName, $subdomain, 'Community von ' . $name, $niche, $plan]
        );

        // 3. Tenant owner_user_id wird nach User-Erstellung gesetzt
        $userId = $this->db->insert(
            "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, email_verified_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'admin', 'premium', 'active', NOW(), NOW())",
            [$tenantId, $email, $this->auth->hashPassword($password), $name, $firstName, $lastName]
        );

        // 4. Tenant owner setzen
        $this->db->execute("UPDATE tenants SET owner_user_id = ? WHERE id = ?", [$userId, $tenantId]);

        // 5. Intent-Profil
        $this->db->insert(
            "INSERT INTO user_intent_profiles (user_id, intent, niche, detected_via) VALUES (?, 'business_builder', ?, 'registration')",
            [$userId, $niche]
        );

        // 6. Signup-Credits
        $signupCredits = 50;
        $setting = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'signup_credits'");
        if ($setting) $signupCredits = (int) $setting->value;

        $this->db->insert(
            "INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used) VALUES (?, ?, ?, 0, 0)",
            [$userId, $webappId, $signupCredits]
        );
        $this->db->insert(
            "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, balance_after, created_at)
             VALUES (?, ?, ?, 'signup_bonus', 'Admin Signup-Bonus', ?, NOW())",
            [$userId, $webappId, $signupCredits, $signupCredits]
        );

        // 7. Standard Feature-Flags
        $defaultFeatures = ['community','courses','ai_coach','support','credits','webinars','vsls','booking','contentflow','crm'];
        foreach ($defaultFeatures as $feature) {
            $this->db->insert(
                "INSERT IGNORE INTO feature_flags (webapp_id, feature, enabled) VALUES (?, ?, 1)",
                [$webappId, $feature]
            );
        }

        // 8. Audit-Log
        $this->db->insert(
            "INSERT INTO audit_log (user_id, action, entity_type, entity_id, new_value, created_at)
             VALUES (?, 'admin_signup', 'tenant', ?, ?, NOW())",
            [$userId, $tenantId, json_encode(['subdomain' => $subdomain, 'plan' => $plan])]
        );

        // 9. Welcome-Mail
        try {
            $mailService = new MailService();
            $mailService->sendWelcome($email, $firstName ?: $name, $signupCredits, $webappId);
        } catch (\Exception $e) {
            error_log("Admin welcome email failed: " . $e->getMessage());
        }

        // 10. Token generieren
        $user = $this->auth->getUserById($userId);
        $accessToken = $this->auth->createAccessToken($user);
        $refreshToken = $this->auth->createRefreshToken($userId);
        $this->setRefreshCookie($refreshToken);

        Response::success([
            'user'          => $this->sanitizeUser($user),
            'access_token'  => $accessToken,
            'refresh_token' => $refreshToken,
            'subdomain'     => $subdomain,
            'webapp_id'     => $webappId,
            'credits'       => $signupCredits,
        ], 'Community erfolgreich erstellt', 201);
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

        $tenant = $this->db->queryOne(
            "SELECT id, name, subdomain, plan, status, primary_color, logo_url, dark_mode_default
             FROM tenants WHERE id = ?",
            [$user->tenant_id]
        );

        $webapp = $this->db->queryOne(
            "SELECT id, name, subdomain, niche, logo_url, primary_color, status
             FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
            [$user->tenant_id]
        );

        $credits = $this->db->queryOne(
            "SELECT balance, total_purchased, total_used
             FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$user->id, $webapp->id ?? 0]
        );

        $intent = $this->db->queryOne(
            "SELECT intent, niche, experience_level, monthly_goal_eur,
                    onboarding_completed, onboarding_step, onboarding_answers,
                    first_quick_win_at, first_quick_win_type
             FROM user_intent_profiles WHERE user_id = ?",
            [$user->id]
        );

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

    private function setRefreshCookie(string $token, ?int $ttl = null): void
    {
        $config = require __DIR__ . '/../config/auth.php';
        $cookieTtl = $ttl ?? $config['jwt']['refresh_ttl'];

        setcookie('gl_refresh', $token, [
            'expires'  => time() + $cookieTtl,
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

    private function buildResetEmailHtml(string $userName, string $resetUrl): string
    {
        return "
<!DOCTYPE html>
<html>
<head><meta charset='utf-8'></head>
<body style='margin:0; padding:0; background-color:#f4f4f5; font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", sans-serif;'>
<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background-color:#f4f4f5; padding: 32px 16px;'>
<tr><td align='center'>
    <table role='presentation' width='560' cellspacing='0' cellpadding='0' style='background-color:#ffffff; border-radius:8px; overflow:hidden;'>
        <tr><td style='background-color:#1E40AF; padding: 20px 24px;'><span style='color:#ffffff; font-size:20px; font-weight:700;'>glulando</span></td></tr>
        <tr><td style='padding: 32px 24px;'>
            <h1 style='margin:0 0 16px; font-size:22px; color:#1e293b;'>Passwort zurücksetzen</h1>
            <div style='font-size:15px; line-height:1.6; color:#475569;'>
                <p>Hallo {$userName},</p>
                <p>du hast eine Anfrage zum Zurücksetzen deines Passworts gestellt.</p>
            </div>
            <table role='presentation' cellspacing='0' cellpadding='0' style='margin: 24px auto;'>
                <tr><td style='background-color: #1E40AF; border-radius: 6px; padding: 14px 28px;'>
                    <a href='{$resetUrl}' style='color: #ffffff; text-decoration: none; font-weight: 600; font-size: 16px;'>Neues Passwort wählen</a>
                </td></tr>
            </table>
            <div style='font-size:13px; line-height:1.5; color:#94a3b8;'>
                <p>Dieser Link ist <strong>1 Stunde</strong> gültig.</p>
                <p style='word-break:break-all;'>URL: {$resetUrl}</p>
            </div>
        </td></tr>
        <tr><td style='padding: 16px 24px; background-color:#f8fafc; font-size:12px; color:#94a3b8; text-align:center;'>glulando.de</td></tr>
    </table>
</td></tr>
</table>
</body>
</html>";
    }
}
