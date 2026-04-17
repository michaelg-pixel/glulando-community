<?php
/**
 * glulando.de — Auth Service v3.0
 * JWT Token Management + Password Hashing (Argon2)
 * v3.0: resolveTenant() — 'app' Subdomain ausgeschlossen + Fallback-Kette
 *       (platform → community → first active) für Subdomain-Migration
 * UPDATE 28.02.2026: createRefreshTokenWithTtl() für Remember-Me
 */

namespace Glulando\Core;

class Auth
{
    private array $config;
    private Database $db;

    public function __construct()
    {
        $this->config = require __DIR__ . '/../config/auth.php';
        $this->db = Database::getInstance();
    }

    public function hashPassword(string $password): string
    {
        return password_hash($password, $this->config['password']['algorithm'], [
            'memory_cost' => $this->config['password']['memory_cost'],
            'time_cost'   => $this->config['password']['time_cost'],
            'threads'     => $this->config['password']['threads'],
        ]);
    }

    public function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public function createAccessToken(object $user): string
    {
        $payload = [
            'iss' => $this->config['jwt']['issuer'],
            'sub' => $user->id,
            'tid' => $user->tenant_id,
            'role' => $user->role,
            'iat' => time(),
            'exp' => time() + $this->config['jwt']['access_ttl'],
        ];
        return $this->encodeJwt($payload);
    }

    /**
     * Standard Refresh-Token (7 Tage)
     */
    public function createRefreshToken(int $userId): string
    {
        return $this->createRefreshTokenWithTtl($userId, $this->config['jwt']['refresh_ttl']);
    }

    /**
     * Refresh-Token mit benutzerdefiniertem TTL
     * Wird für "Angemeldet bleiben" (60 Tage) verwendet
     */
    public function createRefreshTokenWithTtl(int $userId, int $ttl): string
    {
        $token = bin2hex(random_bytes(64));
        $expiresAt = date('Y-m-d H:i:s', time() + $ttl);
        $this->db->insert(
            "INSERT INTO refresh_tokens (user_id, token, expires_at) VALUES (?, ?, ?)",
            [$userId, hash('sha256', $token), $expiresAt]
        );
        return $token;
    }

    public function validateAccessToken(string $token): ?object
    {
        try {
            $payload = $this->decodeJwt($token);
            if ($payload->exp < time()) return null;
            return $payload;
        } catch (\Exception $e) {
            return null;
        }
    }

    public function validateRefreshToken(string $token): ?object
    {
        $hashed = hash('sha256', $token);
        return $this->db->queryOne(
            "SELECT * FROM refresh_tokens WHERE token = ? AND revoked = FALSE AND expires_at > NOW()",
            [$hashed]
        );
    }

    public function revokeRefreshToken(string $token): void
    {
        $hashed = hash('sha256', $token);
        $this->db->execute("UPDATE refresh_tokens SET revoked = TRUE WHERE token = ?", [$hashed]);
    }

    public function revokeAllUserTokens(int $userId): void
    {
        $this->db->execute("UPDATE refresh_tokens SET revoked = TRUE WHERE user_id = ?", [$userId]);
    }

    public function getUserById(int $id): ?object
    {
        return $this->db->queryOne("SELECT * FROM users WHERE id = ?", [$id]);
    }

    public function getUserByEmail(string $email, int $tenantId): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM users WHERE email = ? AND tenant_id = ?",
            [$email, $tenantId]
        );
    }

    /**
     * Tenant Resolution v3.0:
     * 1. {name}.glulando.de -> WebApp mit subdomain={name}
     *    (Ausnahmen: bridge, api, www, mail, admin, app → Platform-Tenant)
     * 2. Custom Domain -> WebApp via custom_domains Tabelle
     * 3. Hauptdomain (glulando.de, localhost) -> Platform-Tenant WebApp
     *    Fallback-Kette: platform (alt) → community (neu) → erster aktiver Tenant
     */
    public function resolveTenant(string $host): ?object
    {
        if (preg_match('/^([a-z0-9-]+)\.glulando\.de$/', $host, $m)) {
            $sub = $m[1];
            // v3.0: 'app' hinzugefügt — Admin-App-Subdomain
            if (!in_array($sub, ['bridge', 'api', 'www', 'mail', 'admin', 'app'])) {
                $webapp = $this->db->queryOne(
                    "SELECT * FROM webapps WHERE subdomain = ? AND status = 'active'",
                    [$sub]
                );
                if ($webapp) return $webapp;
            }
        }

        $domain = $this->db->queryOne(
            "SELECT * FROM custom_domains WHERE domain = ? AND verified = TRUE",
            [$host]
        );
        if ($domain) {
            return $this->db->queryOne(
                "SELECT * FROM webapps WHERE id = ? AND status = 'active'",
                [$domain->webapp_id]
            );
        }

        // v3.0: Fallback-Kette — platform (alt) → community (neu) → erster aktiver Tenant
        $platformTenant = $this->db->queryOne(
            "SELECT id FROM tenants WHERE subdomain IN ('platform', 'community') AND status = 'active' ORDER BY FIELD(subdomain, 'platform', 'community') LIMIT 1"
        );
        if (!$platformTenant) {
            $platformTenant = $this->db->queryOne(
                "SELECT id FROM tenants WHERE status = 'active' ORDER BY id ASC LIMIT 1"
            );
        }
        if ($platformTenant) {
            return $this->db->queryOne(
                "SELECT * FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
                [$platformTenant->id]
            );
        }

        return null;
    }

    private function encodeJwt(array $payload): string
    {
        $header = $this->base64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $this->base64UrlEncode(json_encode($payload));
        $signature = $this->base64UrlEncode(
            hash_hmac('sha256', "$header.$body", $this->config['jwt']['secret'], true)
        );
        return "$header.$body.$signature";
    }

    private function decodeJwt(string $token): object
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) throw new \Exception('Invalid JWT format');
        [$header, $body, $signature] = $parts;
        $expectedSig = $this->base64UrlEncode(
            hash_hmac('sha256', "$header.$body", $this->config['jwt']['secret'], true)
        );
        if (!hash_equals($expectedSig, $signature)) throw new \Exception('Invalid JWT signature');
        return json_decode($this->base64UrlDecode($body));
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        return base64_decode(strtr($data, '-_', '+/'));
    }
}
