<?php
/**
 * glulando.de — Auth Controller v6.9 (LITE)
 * v6.9 14.06.2026: resetPassword() — email-Parameter optional. Der gehashte
 *      Reset-Token ist bereits UNIQUE und eindeutig einem User zugeordnet.
 *      Manche Mail-Clients / Link-Sanitizer schneiden den &email=-Parameter
 *      aus der URL -> bisher faelschlich "Link ungueltig". Token allein genuegt.
 *      Wird email mitgeschickt, wird sie weiterhin zusaetzlich abgeglichen.
 * v6.8.1 19.05.2026: HOTFIX register() — typo $rateLimiter.record(...)
 *      auf $rateLimiter->record(...) korrigiert (entstanden in v6.8).
 * v6.8 19.05.2026: signupAdmin() — + ResourceLibraryService::seedForWebapp()
 *      im register_shutdown_function-Block. Erzeugt automatisch 5 echte
 *      KI-generierte Resources (Checklisten/Templates/Guides) passend zur
 *      Nische damit AntiHallucinationGuard ab Tag 1 echte Links hat.
 * v6.7 18.05.2026: Bug 2 — register() nutzt PaidCommunityCheckService statt
 *      direkte webapp_access_settings-Query. Erkennt jetzt auch Communities
 *      die nur in webapps.* als paid markiert sind (Defense-in-Depth fuer
 *      den Fall dass syncAccessSettings ausgefallen ist). Stripe + DS24
 *      werden beide unterstuetzt; payment_type (one_time vs recurring) im
 *      Preis-Label korrekt.
 * v6.6 15.05.2026: signupAdmin() — ApiKeyInheritanceService synchron im
 *      register_shutdown_function-Block.
 * v6.5 15.05.2026: SECURITY — login() vergibt moderator-Membership nur an
 *      Tenant-Owner; sonst member. me() — INSERT IGNORE durch SELECT-then-INSERT.
 * v6.4 12.05.2026: signupAdmin() — withdrawal_waiver verarbeiten.
 * v6.3 11.05.2026: signupAdmin() — ContentCalendarSeedingService-Hook.
 * v6.2 11.05.2026: me() — daily_login synchron.
 * v6.1 06.05.2026: signupAdmin() — ai_disclosure + ai_profiling consent_log.
 * v6.0 05.05.2026: register() — Pay-First-Gate fuer kostenpflichtige Communities.
 * v5.9: me() — addon_slots + child_tenants fuer admin/superadmin
 * v5.8: signupAdmin() — FIX user_community_memberships moderator-Eintrag
 * v5.7: signupAdmin() — sendWelcome()-Aufruf ENTFERNT
 * v5.6: signupAdmin() — active_webapp_id + signup_webapp_id setzen
 * v5.5: register() — Cloudflare Turnstile Bot-Challenge
 * v5.4: register() — Honeypot-Schutz
 * v5.3: register() — Rate-Limit-Schutz
 * v5.2: signupAdmin() — KiExpertSeedingService-Hook
 * v4.9: signupAdmin() — +ds24_affiliate_id
 * v4.0: DOUBLE OPT-IN — register() mit email_verified_at=NULL
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;
use Glulando\Services\AutoresponderService;
use Glulando\Services\ReferralFraudService;
use Glulando\Services\MemberActivityHooks;
use Glulando\Services\DoubleOptinService;
use Glulando\Services\PartnerReferralService;
use Glulando\Services\PendingFeaturePurchaseResolver;
use Glulando\Services\KiExpertSeedingService;
use Glulando\Services\ContentCalendarSeedingService;
use Glulando\Services\ResourceLibraryService;
use Glulando\Services\ApiKeyInheritanceService;
use Glulando\Services\MailRateLimiter;
use Glulando\Services\TurnstileVerifier;
use Glulando\Services\PaidCommunityCheckService;
use Glulando\Helpers\ContractHelper;
use Glulando\Helpers\AuthCookieHelper;

class AuthController
{
    private Auth $auth;
    private Database $db;

    public function __construct()
    {
        $this->auth = new Auth();
        $this->db = Database::getInstance();
    }

    public function register(array $params): void
    {
        $input = $this->getJsonInput();
        $firstName = trim($input['first_name'] ?? '');
        $lastName = trim($input['last_name'] ?? '');
        $name = trim($input['name'] ?? '');
        if ($firstName && !$name) $name = trim($firstName . ' ' . $lastName);
        if ($name && !$firstName) { $parts = explode(' ', $name, 2); $firstName = $parts[0]; $lastName = $parts[1] ?? ''; }

        $errors = [];
        if (empty($input['email']))    $errors[] = 'E-Mail ist erforderlich';
        if (empty($input['password'])) $errors[] = 'Passwort ist erforderlich';
        if (empty($name))              $errors[] = 'Name ist erforderlich';
        if (!empty($input['email']) && !filter_var($input['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Ung&#xFC;ltige E-Mail-Adresse';
        if (!empty($input['password']) && strlen($input['password']) < 8) $errors[] = 'Passwort muss mindestens 8 Zeichen lang sein';
        if (empty($input['tos_accepted'])) $errors[] = 'Du musst den Nutzungsbedingungen und der Datenschutzerkl&#xE4;rung zustimmen';
        if ($errors) Response::error('Validierungsfehler', 422, $errors);

        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);
        if (!$webapp) Response::error('WebApp nicht gefunden', 404);

        $paidCheck = PaidCommunityCheckService::check((int)$webapp->id);
        if ($paidCheck['paid']) {
            $payload = PaidCommunityCheckService::buildPaidErrorPayload($paidCheck, 'de');
            $buyUrl = !empty($paidCheck['digistore_product_id'])
                ? 'https://www.digistore24.com/product/' . urlencode((string)$paidCheck['digistore_product_id'])
                : $paidCheck['buy_url'];
            Response::error($payload['message'], 403, [
                'paid_community' => true,
                'price_monthly'  => $payload['price_monthly'],
                'price_eur'      => $payload['price_eur'],
                'payment_type'   => $payload['payment_type'],
                'buy_url'        => $buyUrl,
            ]);
        }

        $regIp = $_SERVER['REMOTE_ADDR'] ?? null;
        $rateLimiter = new MailRateLimiter();

        if (!empty($input['_hp'])) {
            $rateLimiter->record($regIp, (int)($webapp->id ?? 0), $input['email'] ?? null, 'honeypot_triggered');
            error_log("[Register] Honeypot triggered from IP {$regIp} for email " . ($input['email'] ?? '?'));
            Response::success([
                'status' => 'pending_verification',
                'email' => strtolower(trim((string)($input['email'] ?? ''))),
                'mail_sent' => true,
            ], 'Fast fertig! Wir haben dir eine Best&#xE4;tigungs-Email geschickt. Bitte pr&#xFC;fe dein Postfach (auch Spam).', 201);
        }

        if (TurnstileVerifier::isEnabled()) {
            $token = $input['turnstile_token'] ?? ($input['cf-turnstile-response'] ?? null);
            $verify = TurnstileVerifier::verify($token, $regIp);
            if (!$verify['ok']) {
                $rateLimiter->record($regIp, (int)($webapp->id ?? 0), $input['email'] ?? null, 'turnstile_failed');
                error_log("[Register] Turnstile failed from IP {$regIp}: " . ($verify['reason'] ?? '?'));
                Response::error('Sicherheitspr&#xFC;fung fehlgeschlagen. Bitte aktualisiere die Seite und versuche es erneut.', 403, ['reason' => 'turnstile_' . ($verify['reason'] ?? 'rejected')]);
            }
        }

        $rlCheck = $rateLimiter->checkRegister($regIp, (int)($webapp->id ?? 0), $input['email']);
        if (!$rlCheck['ok']) {
            $rateLimiter->record($regIp, (int)($webapp->id ?? 0), $input['email'], 'register_blocked');
            Response::error($rlCheck['message'], 429, ['reason' => $rlCheck['reason'], 'retry_after' => $rlCheck['retry_after']]);
        }

        $email = strtolower(trim($input['email']));
        $existing = $this->auth->getUserByEmail($email, $webapp->tenant_id);
        if ($existing) {
            if (empty($existing->email_verified_at)) {
                try { (new DoubleOptinService())->resend($email, (int)$webapp->tenant_id, (int)$webapp->id); } catch (\Throwable $e) { error_log("[Register] Resend failed for {$email}: " . $e->getMessage()); }
                $rateLimiter->record($regIp, (int)$webapp->id, $email, 'register_resend');
                Response::success(['status' => 'pending_verification', 'email' => $email, 'resent' => true], 'Wir haben dir eine neue Best&#xE4;tigungs-Email gesendet. Bitte pr&#xFC;fe dein Postfach.', 200);
            }
            Response::error('Diese E-Mail ist bereits registriert. Bitte melde dich an.', 409);
        }

        $pushOptin = !empty($input['push_optin']);
        $marketingOptin = !empty($input['marketing_optin']);

        $utmSource   = (isset($input['utm_source'])   && $input['utm_source']   !== '') ? mb_substr(trim((string)$input['utm_source']),   0, 100) : null;
        $utmMedium   = (isset($input['utm_medium'])   && $input['utm_medium']   !== '') ? mb_substr(trim((string)$input['utm_medium']),   0, 100) : null;
        $utmCampaign = (isset($input['utm_campaign']) && $input['utm_campaign'] !== '') ? mb_substr(trim((string)$input['utm_campaign']), 0, 100) : null;

        $userId = $this->db->insert(
            "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, email_verified_at, tos_accepted_at, registration_ip, signup_webapp_id, signup_utm_source, signup_utm_medium, signup_utm_campaign, created_at) VALUES (?, ?, ?, ?, ?, ?, 'free', 'free', 'active', NULL, NOW(), ?, ?, ?, ?, ?, NOW())",
            [$webapp->tenant_id, $email, $this->auth->hashPassword($input['password']), $name, $firstName, $lastName, $regIp, $webapp->id, $utmSource, $utmMedium, $utmCampaign]
        );

        $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
        $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'tos', '1.0', 'accepted', ?, ?)", [$userId, $webapp->tenant_id, $regIp, $ua]);
        $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'datenschutz', '1.0', 'accepted', ?, ?)", [$userId, $webapp->tenant_id, $regIp, $ua]);

        if ($marketingOptin) {
            $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'marketing_email', '1.0', 'accepted', ?, ?)", [$userId, $webapp->tenant_id, $regIp, $ua]);
        }
        if ($pushOptin) {
            $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'push', '1.0', 'accepted', ?, ?)", [$userId, $webapp->tenant_id, $regIp, $ua]);
        }
        if (!empty($input['ai_consent'])) {
            $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'ai_disclosure', '1.0', 'accepted', ?, ?)", [$userId, $webapp->tenant_id, $regIp, $ua]);
            $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'ai_profiling', '1.0', 'accepted', ?, ?)", [$userId, $webapp->tenant_id, $regIp, $ua]);
        }

        if (!empty($input['ref_code']) && empty($_COOKIE['gl_ref'])) {
            setcookie('gl_ref', trim($input['ref_code']), time() + 2592000, '/', '.glulando.de', true, true);
        }

        try { $this->trackReferral($userId, (int)$webapp->id, $input['ref_code'] ?? null); } catch (\Throwable $e) { error_log("[Register] Referral tracking failed: " . $e->getMessage()); }
        try { (new PartnerReferralService())->applyOnSignup((int)$userId, $input['ref'] ?? null); } catch (\Throwable $e) { error_log("[Register] Partner referral failed: " . $e->getMessage()); }

        $optin = new DoubleOptinService();
        $optin->createToken($userId);
        $mailSent = $optin->sendVerificationEmail($userId, (int)$webapp->id);

        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, ip_address, created_at) VALUES (?, 'email_verification_sent', 'user', ?, ?, NOW())",
            [$userId, $userId, $regIp]
        );

        $rateLimiter->record($regIp, (int)$webapp->id, $email, 'register');

        Response::success([
            'status' => 'pending_verification', 'email' => $email, 'mail_sent' => $mailSent,
            'webapp' => ['subdomain' => $webapp->subdomain ?? null, 'name' => $webapp->name ?? null],
        ], 'Fast fertig! Wir haben dir eine Best&#xE4;tigungs-Email geschickt. Bitte pr&#xFC;fe dein Postfach (auch Spam).', 201);
    }

    public function login(array $params): void
    {
        $input = $this->getJsonInput();
        if (empty($input['email']) || empty($input['password'])) Response::error('E-Mail und Passwort sind erforderlich', 422);

        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);
        if (!$webapp) Response::error('WebApp nicht gefunden', 404);

        $user = $this->auth->getUserByEmail($input['email'], $webapp->tenant_id);
        if (!$user || !$this->auth->verifyPassword($input['password'], $user->password)) Response::error('Ung&#xFC;ltige Anmeldedaten', 401);

        if (DoubleOptinService::requiresVerification($user)) {
            Response::error('Bitte best&#xE4;tige zuerst deine Email-Adresse. Wir haben dir den Link bei der Registrierung geschickt.', 403, ['requires_verification' => true, 'email' => $user->email]);
        }

        $this->db->execute("UPDATE users SET last_login_at = NOW() WHERE id = ?", [$user->id]);

        $defaultRole = 'member';
        if (in_array($user->role ?? '', ['admin', 'superadmin'], true)) {
            $isOwner = $this->db->queryOne(
                "SELECT id FROM tenants WHERE id = ? AND owner_user_id = ?",
                [$webapp->tenant_id, $user->id]
            );
            if ($isOwner) $defaultRole = 'moderator';
        }
        $this->db->execute("INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE role = IF(role='moderator', 'moderator', VALUES(role))", [$user->id, $webapp->id, $defaultRole]);

        $rememberMe = !empty($input['remember_me']);
        $config = require __DIR__ . '/../config/auth.php';
        $refreshTtl = $rememberMe ? $config['jwt']['remember_me_ttl'] : $config['jwt']['refresh_ttl'];

        $accessToken = $this->auth->createAccessToken($user);
        $refreshToken = $this->auth->createRefreshTokenWithTtl($user->id, $refreshTtl);
        AuthCookieHelper::setRefreshCookie($refreshToken, $refreshTtl);

        $credits = $this->db->queryOne("SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?", [$user->id, $webapp->id]);
        Response::success(['user' => $this->sanitizeUser($user), 'access_token' => $accessToken, 'refresh_token' => $refreshToken, 'remember_me' => $rememberMe, 'credits' => (int) ($credits->balance ?? 0)], 'Login erfolgreich');
    }

    public function logout(array $params): void
    {
        $refreshToken = $_COOKIE['gl_refresh'] ?? null;
        if ($refreshToken) $this->auth->revokeRefreshToken($refreshToken);
        AuthCookieHelper::clearRefreshCookie();
        Response::success(null, 'Logout erfolgreich');
    }

    public function refresh(array $params): void
    {
        $refreshToken = $_COOKIE['gl_refresh'] ?? null;
        if (!$refreshToken) { $input = $this->getJsonInput(); $refreshToken = $input['refresh_token'] ?? null; }
        if (!$refreshToken) Response::error('Kein Refresh-Token vorhanden', 401);
        $tokenRecord = $this->auth->validateRefreshToken($refreshToken);
        if (!$tokenRecord) Response::error('Refresh-Token ung&#xFC;ltig oder abgelaufen', 401);
        $this->auth->revokeRefreshToken($refreshToken);
        $user = $this->auth->getUserById($tokenRecord->user_id);
        if (!$user) Response::error('Benutzer nicht gefunden', 404);
        $remainingTtl = max(strtotime($tokenRecord->expires_at) - time(), 604800);
        $newAccessToken = $this->auth->createAccessToken($user);
        $newRefreshToken = $this->auth->createRefreshTokenWithTtl($user->id, $remainingTtl);
        AuthCookieHelper::setRefreshCookie($newRefreshToken, $remainingTtl);
        Response::success(['user' => $this->sanitizeUser($user), 'access_token' => $newAccessToken, 'refresh_token' => $newRefreshToken], 'Token erneuert');
    }

    public function forgotPassword(array $params): void
    {
        $input = $this->getJsonInput();
        if (empty($input['email'])) Response::error('E-Mail ist erforderlich', 422);
        $email = strtolower(trim($input['email']));
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);
        if (!$webapp) { Response::success(null, 'Falls ein Konto mit dieser E-Mail existiert, wurde ein Link zum Zur&#xFC;cksetzen gesendet.'); return; }
        $user = $this->auth->getUserByEmail($email, $webapp->tenant_id);
        if (!$user) { Response::success(null, 'Falls ein Konto mit dieser E-Mail existiert, wurde ein Link zum Zur&#xFC;cksetzen gesendet.'); return; }
        $config = require __DIR__ . '/../config/auth.php';
        $resetConfig = $config['password_reset'] ?? ['ttl' => 3600, 'rate_limit' => 3, 'rate_window' => 3600];
        $recentRequests = $this->db->queryOne("SELECT COUNT(*) as cnt FROM password_resets WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)", [$user->id, $resetConfig['rate_window']]);
        if ($recentRequests && $recentRequests->cnt >= $resetConfig['rate_limit']) Response::error('Zu viele Anfragen. Bitte versuche es sp&#xE4;ter erneut.', 429);
        $token = bin2hex(random_bytes(32));
        $hashedToken = hash('sha256', $token);
        $expiresAt = date('Y-m-d H:i:s', time() + $resetConfig['ttl']);
        $this->db->execute("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL", [$user->id]);
        $this->db->insert("INSERT INTO password_resets (user_id, tenant_id, token, expires_at) VALUES (?, ?, ?, ?)", [$user->id, $webapp->tenant_id, $hashedToken, $expiresAt]);
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $resetUrl = $protocol . '://' . $host . '/reset-password?token=' . $token . '&email=' . urlencode($email);
        $mailService = new MailService();
        $sent = $mailService->sendPasswordReset($email, $user->first_name ?: $user->name ?: $email, $resetUrl, $webapp->id ?? null);
        if (!$sent && $mailService->isConfigured()) {
            $mailService->send($email, $user->first_name ?: $user->name ?: 'Nutzer', "Passwort zur\xC3\xBCcksetzen \xE2\x80\x94 glulando", $this->buildResetEmailHtml($user->first_name ?: $user->name ?: 'Nutzer', $resetUrl));
        }
        Response::success(null, 'Falls ein Konto mit dieser E-Mail existiert, wurde ein Link zum Zur&#xFC;cksetzen gesendet.');
    }

    public function resetPassword(array $params): void
    {
        $input = $this->getJsonInput();
        $errors = [];
        // v6.9 14.06.2026: email optional. Der gehashte Token ist bereits UNIQUE und
        //   eindeutig einem User zugeordnet. Manche Mail-Clients/Link-Sanitizer
        //   schneiden den &email=-Parameter aus der URL -> fuehrte bisher faelschlich
        //   zu "Link ungueltig". Token allein genuegt zur Validierung.
        if (empty($input['token'])) $errors[] = 'Token ist erforderlich';
        if (empty($input['password'])) $errors[] = 'Neues Passwort ist erforderlich';
        if (!empty($input['password']) && strlen($input['password']) < 8) $errors[] = 'Passwort muss mindestens 8 Zeichen lang sein';
        if (!empty($input['password']) && !empty($input['password_confirmation']) && $input['password'] !== $input['password_confirmation']) $errors[] = "Passw\xC3\xB6rter stimmen nicht \xC3\xBCberein";
        if ($errors) Response::error('Validierungsfehler', 422, $errors);
        $hashedToken = hash('sha256', $input['token']);
        $email = isset($input['email']) ? strtolower(trim((string)$input['email'])) : '';
        if ($email !== '') {
            // email mitgeschickt -> zusaetzlich abgleichen (Defense-in-Depth)
            $resetRecord = $this->db->queryOne("SELECT pr.*, u.email as user_email FROM password_resets pr JOIN users u ON u.id = pr.user_id WHERE pr.token = ? AND u.email = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()", [$hashedToken, $email]);
        } else {
            // Fallback: nur Token (eindeutig) -> deckt fehlenden &email=-Parameter ab
            $resetRecord = $this->db->queryOne("SELECT pr.*, u.email as user_email FROM password_resets pr JOIN users u ON u.id = pr.user_id WHERE pr.token = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()", [$hashedToken]);
        }
        if (!$resetRecord) Response::error("Ung\xC3\xBCltiger oder abgelaufener Link. Bitte fordere einen neuen an.", 400);
        $this->db->execute("UPDATE users SET password = ? WHERE id = ?", [$this->auth->hashPassword($input['password']), $resetRecord->user_id]);
        $this->db->execute("UPDATE password_resets SET used_at = NOW() WHERE id = ?", [$resetRecord->id]);
        $this->auth->revokeAllUserTokens($resetRecord->user_id);
        Response::success(null, "Passwort erfolgreich zur\xC3\xBCckgesetzt. Du kannst dich jetzt anmelden.");
    }

    public function checkSubdomain(array $params): void
    {
        $subdomain = strtolower(trim($_GET['subdomain'] ?? ''));
        if (strlen($subdomain) < 3 || strlen($subdomain) > 30) { Response::success(['available' => false, 'reason' => "L\xC3\xA4nge: 3-30 Zeichen"]); return; }
        if (!preg_match('/^[a-z0-9][a-z0-9-]*[a-z0-9]$/', $subdomain)) { Response::success(['available' => false, 'reason' => 'Nur Kleinbuchstaben, Zahlen und Bindestriche']); return; }
        if (in_array($subdomain, $this->getReservedSubdomains())) { Response::success(['available' => false, 'reason' => 'Reserviert']); return; }
        if ($this->db->queryOne("SELECT id FROM tenants WHERE subdomain = ?", [$subdomain]) || $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$subdomain])) { Response::success(['available' => false, 'reason' => 'Bereits vergeben']); return; }
        Response::success(['available' => true, 'subdomain' => $subdomain]);
    }

    public function signupAdmin(array $params): void
    {
        $input = $this->getJsonInput();
        $firstName = trim($input['first_name'] ?? ''); $lastName = trim($input['last_name'] ?? ''); $name = trim($firstName . ' ' . $lastName);
        $email = strtolower(trim($input['email'] ?? '')); $password = $input['password'] ?? '';
        $communityName = trim($input['community_name'] ?? ''); $subdomain = strtolower(trim($input['subdomain'] ?? ''));
        $niche = trim($input['niche'] ?? '');
        $ds24AffiliateId = trim((string)($input['ds24_affiliate_id'] ?? ''));
        $plan = $input['plan'] ?? 'starter';
        $errors = [];
        if (empty($firstName)) $errors[] = 'Vorname ist erforderlich';
        if (empty($email)) $errors[] = 'E-Mail ist erforderlich';
        if (empty($password)) $errors[] = 'Passwort ist erforderlich';
        if (empty($communityName)) $errors[] = 'Community-Name ist erforderlich';
        if (empty($subdomain)) $errors[] = 'Subdomain ist erforderlich';
        if (empty($niche)) $errors[] = 'Nische ist erforderlich';
        if (empty($ds24AffiliateId)) $errors[] = 'DS24-Affiliate-ID ist erforderlich';
        if (!empty($ds24AffiliateId) && !preg_match('/^[a-zA-Z0-9_-]{1,50}$/', $ds24AffiliateId)) $errors[] = 'DS24-Affiliate-ID: nur Buchstaben, Zahlen, _ und - (max. 50)';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Ung\xC3\xBCltige E-Mail";
        if (strlen($password) < 8) $errors[] = 'Passwort: mind. 8 Zeichen';
        if (strlen($subdomain) < 3 || strlen($subdomain) > 30) $errors[] = 'Subdomain: 3-30 Zeichen';
        if (!preg_match('/^[a-z0-9][a-z0-9-]*[a-z0-9]$/', $subdomain)) $errors[] = 'Subdomain: nur a-z, 0-9, Bindestriche';
        if (in_array($subdomain, $this->getReservedSubdomains())) $errors[] = 'Diese Subdomain ist reserviert';
        if (!in_array($plan, ['starter', 'pro', 'business', 'enterprise'])) $errors[] = "Ung\xC3\xBCltiger Plan";
        if (empty($input['tos_accepted'])) $errors[] = "AGB m\xC3\xBCssen akzeptiert werden";
        if (empty($input['withdrawal_waiver'])) $errors[] = "Widerrufsverzicht muss best\xC3\xA4tigt werden (sofortige Bereitstellung)";
        if ($errors) Response::error('Validierungsfehler', 422, $errors);
        if ($this->db->queryOne("SELECT id FROM tenants WHERE subdomain = ?", [$subdomain]) || $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$subdomain])) Response::error('Diese Subdomain ist bereits vergeben', 409);
        if ($this->db->queryOne("SELECT id FROM users WHERE email = ? AND role = 'admin'", [$email])) Response::error('Diese E-Mail ist bereits als Admin registriert', 409);

        $hasPending = $this->db->queryOne(
            "SELECT id FROM feature_purchases WHERE pending_email = ? AND status = 'pending_signup' LIMIT 1",
            [$email]
        );
        if (!$hasPending) {
            Response::error("Wir konnten keinen passenden Kauf finden. Bitte schliesse zuerst deinen Kauf bei Digistore24 ab. Falls du gerade eben gekauft hast, warte einen Moment und versuche es erneut.", 403);
        }

        $adIp = $_SERVER['REMOTE_ADDR'] ?? null;
        $adUa = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

        $tenantId = $this->db->insert(
            "INSERT INTO tenants (name, subdomain, plan, plan_billing, status, primary_color, ds24_affiliate_id, tos_accepted_at, tos_version, withdrawal_waiver_at, withdrawal_waiver_ip, created_at) VALUES (?, ?, ?, 'monthly', 'active', '#1E40AF', ?, NOW(), '1.0', NOW(), ?, NOW())",
            [$communityName, $subdomain, $plan, $ds24AffiliateId, $adIp]
        );
        $webappId = $this->db->insert("INSERT INTO webapps (tenant_id, name, subdomain, description, niche, primary_color, status, billing_plan, billing_type, created_at) VALUES (?, ?, ?, ?, ?, '#1E40AF', 'active', ?, 'monthly', NOW())", [$tenantId, $communityName, $subdomain, 'Community von ' . $name, $niche, $plan]);
        $userId = $this->db->insert("INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, onboarding_completed, email_verified_at, tos_accepted_at, registration_ip, active_webapp_id, signup_webapp_id, created_at) VALUES (?, ?, ?, ?, ?, ?, 'admin', 'premium', 'active', 1, NOW(), NOW(), ?, ?, ?, NOW())", [$tenantId, $email, $this->auth->hashPassword($password), $name, $firstName, $lastName, $adIp, $webappId, $webappId]);
        $this->db->execute("UPDATE tenants SET owner_user_id = ? WHERE id = ?", [$userId, $tenantId]);
        $this->db->insert("INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'moderator', NOW())", [$userId, $webappId]);
        $this->db->insert("INSERT INTO user_intent_profiles (user_id, intent, niche, detected_via) VALUES (?, 'business_builder', ?, 'registration')", [$userId, $niche]);
        $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'tos', '1.0', 'accepted', ?, ?)", [$userId, $tenantId, $adIp, $adUa]);
        $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'datenschutz', '1.0', 'accepted', ?, ?)", [$userId, $tenantId, $adIp, $adUa]);
        if (!empty($input['av_accepted'])) {
            $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'avv', '1.0', 'accepted', ?, ?)", [$userId, $tenantId, $adIp, $adUa]);
        }
        if (!empty($input['ai_consent'])) {
            $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'ai_disclosure', '1.0', 'accepted', ?, ?)", [$userId, $tenantId, $adIp, $adUa]);
            $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'ai_profiling', '1.0', 'accepted', ?, ?)", [$userId, $tenantId, $adIp, $adUa]);
        }
        $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'withdrawal_waiver', '2.0', 'accepted', ?, ?)", [$userId, $tenantId, $adIp, $adUa]);
        if (!empty($input['marketing_optin']) || !empty($input['newsletter'])) {
            $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'marketing_email', '1.0', 'accepted', ?, ?)", [$userId, $tenantId, $adIp, $adUa]);
        }
        $this->trackReferral($userId, $webappId, $input['ref_code'] ?? null);
        try { (new PartnerReferralService())->applyOnSignup((int)$userId, $input['ref'] ?? null); } catch (\Throwable $e) { error_log("[SignupAdmin] Partner referral failed: " . $e->getMessage()); }
        $signupCredits = 50;
        $setting = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'signup_credits'");
        if ($setting) $signupCredits = (int) $setting->value;
        $this->db->insert("INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used) VALUES (?, ?, ?, 0, 0)", [$userId, $webappId, $signupCredits]);
        $this->db->insert("INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, balance_after, created_at) VALUES (?, ?, ?, 'signup_bonus', 'Admin Signup-Bonus', ?, NOW())", [$userId, $webappId, $signupCredits, $signupCredits]);
        $webappStartCredits = 5;
        $waSetting = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'webapp_signup_credits'");
        if ($waSetting) $webappStartCredits = (int) $waSetting->value;
        $this->db->insert("INSERT INTO webapp_credits (webapp_id, balance, total_purchased, total_used) VALUES (?, ?, 0, 0) ON DUPLICATE KEY UPDATE balance = balance + ?", [$webappId, $webappStartCredits, $webappStartCredits]);
        $this->db->insert("INSERT INTO credit_transactions (webapp_id, user_id, amount, type, description, balance_after, created_at) VALUES (?, NULL, ?, 'signup_bonus', 'WebApp Willkommens-Credits', ?, NOW())", [$webappId, $webappStartCredits, $webappStartCredits]);
        $defaults = $this->db->query("SELECT feature, enabled, `limit` FROM plan_feature_defaults WHERE plan = ?", [$plan]);
        foreach ($defaults as $d) {
            $this->db->insert("INSERT IGNORE INTO feature_flags (webapp_id, feature, enabled, `limit`, source, activated_at) VALUES (?, ?, ?, ?, 'default', NOW())", [$webappId, $d->feature, (int)$d->enabled, $d->limit]);
        }

        $this->db->insert("INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, created_at) VALUES (?, 'admin_signup', 'tenant', ?, ?, NOW())", [$userId, $tenantId, json_encode(['subdomain' => $subdomain, 'plan' => $plan, 'niche' => $niche, 'ds24_affiliate_id' => $ds24AffiliateId, 'withdrawal_waiver' => true])]);
        try { ContractHelper::createSignupContracts($tenantId, $userId); } catch (\Exception $e) { error_log("Contract creation failed: " . $e->getMessage()); }

        try { PendingFeaturePurchaseResolver::resolveForEmail($email); } catch (\Throwable $e) { error_log("[SignupAdmin] PendingResolver: " . $e->getMessage()); }

        try {
            ApiKeyInheritanceService::inheritForWebapp((int)$webappId, (int)$userId);
        } catch (\Throwable $e) {
            error_log("[SignupAdmin] ApiKeyInheritance failed wid={$webappId}: " . $e->getMessage());
        }

        $seedWid = (int)$webappId;
        $seedNiche = $niche;
        $seedCom = $communityName;
        register_shutdown_function(function () use ($seedWid, $seedNiche, $seedCom) {
            if (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); }
            @ignore_user_abort(true);
            @set_time_limit(240);
            try {
                KiExpertSeedingService::seedFromNiche($seedWid, $seedNiche, $seedCom);
            } catch (\Throwable $e) {
                error_log("[SignupAdmin] Expert seeding failed wid={$seedWid}: " . $e->getMessage());
            }
            try {
                ContentCalendarSeedingService::seedForWebapp($seedWid, $seedNiche, $seedCom);
            } catch (\Throwable $e) {
                error_log("[SignupAdmin] Calendar seeding failed wid={$seedWid}: " . $e->getMessage());
            }
            // v6.8: Resources-Library Seeding (5 KI-Checklisten/Templates)
            // Erfolgt nach den anderen Seedings damit der Coach-Account
            // schon Experten + Auto-Posts hat falls hier etwas crashed.
            try {
                ResourceLibraryService::seedForWebapp($seedWid, $seedNiche);
            } catch (\Throwable $e) {
                error_log("[SignupAdmin] Resource seeding failed wid={$seedWid}: " . $e->getMessage());
            }
        });

        $user = $this->auth->getUserById($userId);
        $accessToken = $this->auth->createAccessToken($user);
        $refreshToken = $this->auth->createRefreshToken($userId);
        AuthCookieHelper::setRefreshCookie($refreshToken);
        Response::success(['user' => $this->sanitizeUser($user), 'access_token' => $accessToken, 'refresh_token' => $refreshToken, 'subdomain' => $subdomain, 'webapp_id' => $webappId, 'credits' => $signupCredits, 'webapp_credits' => $webappStartCredits], 'Community erfolgreich erstellt', 201);
    }

    public function me(array $params): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) Response::error('Nicht autorisiert', 401);
        $user = $this->auth->getUserById($authUser->sub);
        if (!$user) Response::error('Benutzer nicht gefunden', 404);
        $tenant = $this->db->queryOne("SELECT id, name, subdomain, plan, status, primary_color, logo_url, dark_mode_default, addon_communities_purchased, addon_communities_available, tenant_type, parent_tenant_id FROM tenants WHERE id = ?", [$user->tenant_id]);
        $webapp = $this->db->queryOne("SELECT id, name, subdomain, niche, language, logo_url, primary_color, status FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1", [$user->tenant_id]);

        if ($webapp && in_array($user->role, ['free', 'member'])) {
            $exists = $this->db->queryOne(
                "SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ? LIMIT 1",
                [$user->id, $webapp->id]
            );
            if (!$exists) {
                $this->db->execute("INSERT IGNORE INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())", [$user->id, $webapp->id]);
            }
        }
        $credits = $this->db->queryOne("SELECT balance, total_purchased, total_used FROM user_credits WHERE user_id = ? AND webapp_id = ?", [$user->id, $webapp->id ?? 0]);
        $intent = $this->db->queryOne("SELECT intent, niche, experience_level, monthly_goal_eur, onboarding_completed, onboarding_step, onboarding_answers, first_quick_win_at, first_quick_win_type FROM user_intent_profiles WHERE user_id = ?", [$user->id]);
        $isMember = in_array($user->role, ['free', 'member']);
        if ($isMember && $webapp) {
            $alreadyToday = $this->db->queryOne("SELECT id FROM gamification_points WHERE user_id=? AND webapp_id=? AND reference_type='daily_login' AND DATE(created_at)=CURDATE() LIMIT 1", [$user->id, $webapp->id]);
            if (!$alreadyToday) {
                try {
                    MemberActivityHooks::onDailyLogin((int)$user->id, (int)$webapp->id);
                } catch (\Throwable $e) {
                    error_log("[me] daily_login award failed: " . $e->getMessage());
                }
            }
        }
        $flags = [];
        if ($webapp) { $flagRows = $this->db->query("SELECT feature, enabled FROM feature_flags WHERE webapp_id = ?", [$webapp->id]); foreach ($flagRows as $f) $flags[$f->feature] = (bool) $f->enabled; }
        $webappCredits = null;
        if ($webapp && in_array($user->role, ['admin', 'superadmin'])) { $wc = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webapp->id]); $webappCredits = (int) ($wc->balance ?? 0); }

        $addonSlots = null;
        $childTenants = [];
        if ($tenant && in_array($user->role, ['admin', 'superadmin'])) {
            $purchased = (int)($tenant->addon_communities_purchased ?? 0);
            $available = (int)($tenant->addon_communities_available ?? 0);
            $addonSlots = ['purchased' => $purchased, 'available' => $available, 'used' => max(0, $purchased - $available)];
            $kids = $this->db->query("SELECT id, name, subdomain FROM tenants WHERE parent_tenant_id = ? AND status = 'active' ORDER BY id", [$tenant->id]);
            foreach ($kids as $k) { $childTenants[] = ['id' => (int)$k->id, 'name' => $k->name, 'subdomain' => $k->subdomain]; }
        }

        $features = $flags;
        if ($isMember && $webapp) {
            $wid = $webapp->id; $uid = $user->id; $isPaid = ($user->access_level !== 'free');
            $hasCourses = false;
            if (!empty($flags['video_courses'])) { $cnt = $isPaid ? $this->db->queryOne("SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ? AND status = 'published'", [$wid]) : $this->db->queryOne("SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ? AND status = 'published' AND (access_level = 'free' OR access_level IS NULL)", [$wid]); $hasCourses = $cnt && (int)$cnt->cnt > 0; }
            $hasWebinars = false;
            if (!empty($flags['webinars'])) { $cnt = $this->db->queryOne("SELECT COUNT(*) as cnt FROM webinars WHERE webapp_id = ? AND status = 'published'", [$wid]); $hasWebinars = $cnt && (int)$cnt->cnt > 0; }
            $hasCommunity = false;
            if (!empty($flags['community_feed'])) { if ($isPaid) { $hasCommunity = true; } else { $cnt = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE user_id = ? AND webapp_id = ?", [$uid, $wid]); $hasCommunity = $cnt && (int)$cnt->cnt > 0; } }
            $hasCredits = (int)($credits->balance ?? 0) > 0 || (int)($credits->total_purchased ?? 0) > 0;
            $features = ['community' => $hasCommunity, 'courses' => $hasCourses, 'webinars' => $hasWebinars, 'member_credits' => $hasCredits, 'member_support' => !empty($flags['support_system']), 'gamification' => !empty($flags['gamification']) && $isPaid, 'contentflow' => !empty($flags['contentflow']) && $isPaid, 'smart_crm' => !empty($flags['smart_crm']) && $isPaid, 'smart_booking' => !empty($flags['smart_booking']) && $isPaid, 'affiliate' => !empty($flags['affiliate']) && $isPaid, 'coaching_1on1' => !empty($flags['coaching_1on1']) && $isPaid, 'group_coaching' => !empty($flags['group_coaching']) && $isPaid];
        }
        Response::success(['user' => $this->sanitizeUser($user), 'tenant' => $tenant ? ['id'=>$tenant->id,'name'=>$tenant->name,'subdomain'=>$tenant->subdomain,'plan'=>$tenant->plan,'status'=>$tenant->status,'primary_color'=>$tenant->primary_color,'logo_url'=>$tenant->logo_url??null,'dark_mode'=>(bool)($tenant->dark_mode_default??false),'tenant_type'=>$tenant->tenant_type??'primary','parent_tenant_id'=>$tenant->parent_tenant_id?(int)$tenant->parent_tenant_id:null,'addon_slots'=>$addonSlots,'child_tenants'=>$childTenants] : null, 'webapp' => $webapp ? ['id'=>$webapp->id,'name'=>$webapp->name,'subdomain'=>$webapp->subdomain,'niche'=>$webapp->niche,'language'=>$webapp->language??'de','logo_url'=>$webapp->logo_url??null,'primary_color'=>$webapp->primary_color??null] : null, 'credits' => ['balance'=>(int)($credits->balance??0),'total_purchased'=>(int)($credits->total_purchased??0),'total_used'=>(int)($credits->total_used??0)], 'webapp_credits' => $webappCredits, 'intent' => $intent ? ['type'=>$intent->intent,'niche'=>$intent->niche,'level'=>$intent->experience_level,'monthly_goal'=>$intent->monthly_goal_eur,'onboarding_done'=>(bool)$intent->onboarding_completed,'onboarding_step'=>(int)$intent->onboarding_step,'first_quick_win'=>$intent->first_quick_win_at?true:false] : null, 'features'=> $features]);
    }

    public function updateMe(array $params): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) Response::error('Nicht autorisiert', 401);
        $input = $this->getJsonInput();
        $updates = []; $values = [];
        if (isset($input['name']) && !empty(trim($input['name']))) { $updates[] = 'name = ?'; $values[] = trim($input['name']); }
        if (isset($input['first_name'])) { $updates[] = 'first_name = ?'; $values[] = trim($input['first_name']); $lastName = $input['last_name'] ?? ''; if (!isset($input['name'])) { $updates[] = 'name = ?'; $values[] = trim($input['first_name'] . ' ' . $lastName); } }
        if (isset($input['last_name'])) { $updates[] = 'last_name = ?'; $values[] = trim($input['last_name']); }
        if (isset($input['avatar_url'])) { $updates[] = 'avatar_url = ?'; $values[] = $input['avatar_url']; }
        if (isset($input['dark_mode'])) { $updates[] = 'dark_mode = ?'; $values[] = $input['dark_mode'] ? 1 : 0; }
        if (array_key_exists('gender', $input)) { $g = $input['gender']; if (in_array($g, ['male', 'female', 'diverse', '', null], true)) { $updates[] = 'gender = ?'; $values[] = (in_array($g, ['', null], true)) ? null : $g; } }
        if (array_key_exists('bio', $input)) { $bio = $input['bio']; $updates[] = 'bio = ?'; $values[] = ($bio === '' || $bio === null) ? null : mb_substr(trim($bio), 0, 500); }
        if (!empty($input['new_password'])) { if (empty($input['current_password'])) Response::error('Aktuelles Passwort ist erforderlich', 422); $user = $this->auth->getUserById($authUser->sub); if (!$this->auth->verifyPassword($input['current_password'], $user->password)) Response::error('Aktuelles Passwort ist falsch', 422); if (strlen($input['new_password']) < 8) Response::error('Neues Passwort muss mindestens 8 Zeichen lang sein', 422); $updates[] = 'password = ?'; $values[] = $this->auth->hashPassword($input['new_password']); }
        if (empty($updates)) Response::error("Keine \xC3\x84nderungen angegeben", 422);
        $values[] = $authUser->sub;
        $this->db->execute("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?", $values);
        $user = $this->auth->getUserById($authUser->sub);
        Response::success(['user' => $this->sanitizeUser($user)], 'Profil aktualisiert');
    }

    private function trackReferral(int $userId, int $webappId, ?string $inputRefCode = null): void
    {
        $promoCode = $_COOKIE['gl_ref'] ?? null;
        if (!$promoCode && $inputRefCode) $promoCode = trim($inputRefCode);
        if (!$promoCode) return;
        try {
            $affiliate = $this->db->query("SELECT id, webapp_id FROM affiliates WHERE promo_code = ? AND status = 'active'", [$promoCode]);
            if (empty($affiliate)) return;
            $affiliateId = (int) $affiliate[0]->id; $affWebappId = $affiliate[0]->webapp_id ? (int) $affiliate[0]->webapp_id : null;
            $this->db->execute("UPDATE users SET referred_by_affiliate_id = ?, registration_ip = ? WHERE id = ?", [$affiliateId, $_SERVER['REMOTE_ADDR'] ?? '', $userId]);
            setcookie('gl_ref', '', time() - 3600, '/', '.glulando.de', true, true);
            if ($affWebappId) { try { $result = (new ReferralFraudService())->processJoinReferral($userId, $affiliateId, $affWebappId); error_log("[Referral] User #{$userId} via affiliate #{$affiliateId}: " . json_encode($result)); } catch (\Exception $e) { error_log("[Referral] Fraud check failed: " . $e->getMessage()); } }
        } catch (\Exception $e) { error_log("Referral tracking failed for user {$userId}: " . $e->getMessage()); }
    }

    private function getReservedSubdomains(): array
    {
        return [
            'www','api','app','admin','mail','ftp','bridge','community','platform',
            'test','demo','staging','blog','docs','help','support','status',
            'cdn','static','assets','signup','login','register','dev','stage','ns1','ns2',
        ];
    }

    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
    private function setRefreshCookie(string $token, ?int $ttl = null): void { AuthCookieHelper::setRefreshCookie($token, $ttl); }

    private function sanitizeUser(object $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'first_name' => $user->first_name ?? null, 'last_name' => $user->last_name ?? null, 'email' => $user->email, 'role' => $user->role, 'access_level' => $user->access_level, 'status' => $user->status ?? 'active', 'avatar_url' => $user->avatar_url ?? null, 'gender' => $user->gender ?? null, 'bio' => $user->bio ?? null, 'dark_mode' => (bool) ($user->dark_mode ?? false), 'onboarding_completed' => (bool) ($user->onboarding_completed ?? false), 'created_at' => $user->created_at];
    }

    private function buildResetEmailHtml(string $userName, string $resetUrl): string
    {
        return "<!DOCTYPE html><html><head><meta charset='utf-8'></head><body style='margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,\"Segoe UI\",sans-serif;'><table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background-color:#f4f4f5;padding:32px 16px;'><tr><td align='center'><table role='presentation' width='560' cellspacing='0' cellpadding='0' style='background-color:#ffffff;border-radius:8px;overflow:hidden;'><tr><td style='background-color:#1E40AF;padding:20px 24px;'><span style='color:#ffffff;font-size:20px;font-weight:700;'>glulando</span></td></tr><tr><td style='padding:32px 24px;'><h1 style='margin:0 0 16px;font-size:22px;color:#1e293b;'>Passwort zur\xC3\xBCcksetzen</h1><div style='font-size:15px;line-height:1.6;color:#475569;'><p>Hallo {$userName},</p><p>du hast eine Anfrage zum Zur\xC3\xBCcksetzen deines Passworts gestellt.</p></div><table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px auto;'><tr><td style='background-color:#1E40AF;border-radius:6px;padding:14px 28px;'><a href='{$resetUrl}' style='color:#ffffff;text-decoration:none;font-weight:600;font-size:16px;'>Neues Passwort w\xC3\xA4hlen</a></td></tr></table><div style='font-size:13px;line-height:1.5;color:#94a3b8;'><p>Dieser Link ist <strong>1 Stunde</strong> g\xC3\xBCltig.</p><p style='word-break:break-all;'>URL: {$resetUrl}</p></div></td></tr><tr><td style='padding:16px 24px;background-color:#f8fafc;font-size:12px;color:#94a3b8;text-align:center;'>glulando.de</td></tr></table></td></tr></table></body></html>";
    }
}
