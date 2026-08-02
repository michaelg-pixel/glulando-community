<?php
/**
 * glulando.de — Integration Key Helper v1.7 (Helpers)
 * v1.7 02.08.2026: + Blockierbarer Platform-Fallback fuer Bunny.net.
 *       Neuer Flag: feature_flags.platform_bunny_fallback_blocked=1
 *       -> getBunnyConfig() ueberspringt Platform- UND .env-Stufe,
 *          liefert source='blocked', configured=false.
 *       Tenant MUSS eigenen Bunny-Key + library_id hinterlegen.
 *       Schuetzt Plattform-Traffickosten bei White-Label-Kunden.
 *       Generalisiert ueber blockFlagFor(). Symmetrisch zu Services\IntegrationKeyHelper v3.4.
 * v1.6 02.05.2026: + Hard-Disable Plattform-AI-Fallback per Tenant.
 * v1.5: + Owner-Fallback (Stufe 2.5).
 * v1.4: + Platform-Fallback (SuperAdmin-geteilte Keys plattformweit).
 * v1.3: + Bunny.net als Platform-Provider.
 * v1.2: + Tenant-weites Sharing (share_with_tenant Flag).
 * v1.1: + getKeySafe().
 *
 * Aufloesungs-Reihenfolge fuer API-Keys:
 *  1. Eigene WebApp-Integration
 *  2. Geteilte Tenant-Integration (gleicher tenant_id, share_with_tenant=1)
 *  3. Owner-Fallback: andere Webapps des Users
 *  4. Platform-Fallback (SuperAdmin) — BLOCKBAR (AI + Bunny)
 *  5. .env-Fallback (Platform-Default) — BLOCKBAR (AI + Bunny)
 */

namespace Glulando\Helpers;

use Glulando\Core\Database;
use Glulando\Services\EncryptionService;

class IntegrationKeyHelper
{
    /**
     * AI-Provider deren Plattform-Fallback nach Onboarding blockiert wird.
     */
    private const AI_PROVIDER_SLUGS = [
        'anthropic', 'openai', 'gemini', 'fal',
        'elevenlabs', 'cartesia', 'deepseek', 'mistral', 'groq', 'cohere',
    ];

    /**
     * v1.7: Nicht-AI-Provider mit eigenem Block-Flag.
     */
    private const MEDIA_BLOCK_FLAGS = [
        'bunny' => 'platform_bunny_fallback_blocked',
    ];

    private static array $envFallbacks = [
        'openai'    => ['key' => 'OPENAI_API_KEY'],
        'gemini'    => ['key' => 'GEMINI_API_KEY'],
        'anthropic' => ['key' => 'CLAUDE_API_KEY'],
        'elevenlabs'=> ['key' => 'ELEVENLABS_API_KEY'],
        'qdrant'    => ['key' => 'QDRANT_API_KEY', 'endpoint' => 'QDRANT_URL'],
        'fal'       => ['key' => 'FAL_API_KEY'],
        'bunny'     => ['key' => 'BUNNY_STREAM_API_KEY'],
    ];

    private static array $cache = [];

    private static function getAuthUid(): int
    {
        $au = $GLOBALS['auth_user'] ?? null;
        if (is_object($au)) return (int)($au->id ?? $au->sub ?? 0);
        if (is_array($au))  return (int)($au['id'] ?? $au['sub'] ?? 0);
        return 0;
    }

    /**
     * v1.7: Liefert den zustaendigen feature_flags-Key fuer einen Provider-Slug
     * oder null, wenn der Provider nicht blockierbar ist.
     */
    private static function blockFlagFor(string $providerSlug): ?string
    {
        if (in_array($providerSlug, self::AI_PROVIDER_SLUGS, true)) {
            return 'platform_ai_fallback_blocked';
        }
        return self::MEDIA_BLOCK_FLAGS[$providerSlug] ?? null;
    }

    /**
     * v1.7: Prueft ob Platform-/ENV-Fallback fuer Provider + Webapp deaktiviert ist.
     */
    public static function isPlatformBlocked(int $webappId, string $providerSlug): bool
    {
        if ($webappId <= 1) return false; // SuperAdmin/Master nie blocken
        $flag = self::blockFlagFor($providerSlug);
        if ($flag === null) return false;

        $row = Database::getInstance()->queryOne(
            "SELECT 1 FROM feature_flags WHERE webapp_id = ? AND feature = ? AND enabled = 1 LIMIT 1",
            [$webappId, $flag]
        );
        return (bool)$row;
    }

    public static function getKey(string $providerSlug, int $webappId): string
    {
        $integration = self::getIntegration($providerSlug, $webappId);

        if ($integration && !empty($integration->api_key_enc)) {
            try {
                $enc = EncryptionService::getInstance();
                $decrypted = $enc->decryptSafe($integration->api_key_enc);
                if (!empty($decrypted)) return $decrypted;
            } catch (\RuntimeException $e) {
                error_log("IntegrationKeyHelper: Encryption-Fehler fuer {$providerSlug}: " . $e->getMessage());
                return $integration->api_key_enc;
            }
        }

        // v1.7: .env-Fallback blockieren wenn Tenant-Block aktiv (AI + Bunny).
        $envVar = self::$envFallbacks[$providerSlug]['key'] ?? null;
        if ($envVar) {
            if (self::isPlatformBlocked($webappId, $providerSlug)) {
                throw new \RuntimeException(
                    "Plattform-Fallback fuer '{$providerSlug}' ist fuer diese Community deaktiviert. " .
                    "Bitte unter Admin → Integrationen einen eigenen API-Key hinterlegen."
                );
            }
            $envKey = getenv($envVar);
            if ($envKey) return $envKey;
        }

        throw new \RuntimeException(
            "Kein API-Key fuer '{$providerSlug}' konfiguriert. " .
            "Bitte unter Admin → Integrationen eintragen oder .env pruefen."
        );
    }

    public static function getKeySafe(string $providerSlug, int $webappId): string
    {
        try {
            return self::getKey($providerSlug, $webappId);
        } catch (\RuntimeException $e) {
            return '';
        }
    }

    public static function getEndpoint(string $providerSlug, int $webappId): ?string
    {
        $integration = self::getIntegration($providerSlug, $webappId);
        if ($integration && !empty($integration->api_endpoint)) {
            return rtrim($integration->api_endpoint, '/');
        }
        $envVar = self::$envFallbacks[$providerSlug]['endpoint'] ?? null;
        if ($envVar) {
            $val = getenv($envVar);
            if ($val) return rtrim($val, '/');
        }
        return null;
    }

    /**
     * Bunny-spezifische Config-Aufloesung.
     * v1.7: Platform- und .env-Stufe werden uebersprungen, wenn
     * feature_flags.platform_bunny_fallback_blocked=1 gesetzt ist.
     * Eigene / Tenant- / Owner-Keys bleiben immer erlaubt.
     */
    public static function getBunnyConfig(int $webappId): array
    {
        $db = Database::getInstance();
        $accountKey = (string)(getenv('BUNNY_ACCOUNT_API_KEY') ?: '');
        $authUid = self::getAuthUid();

        $own = $db->queryOne(
            "SELECT wai.api_key_enc, wai.config_json
             FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = 'bunny' AND wai.active = 1
             LIMIT 1",
            [$webappId]
        );
        if ($own && !empty($own->api_key_enc)) {
            return self::buildBunnyResult($own, $accountKey, 'webapp');
        }

        $shared = $db->queryOne(
            "SELECT wai.api_key_enc, wai.config_json
             FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             JOIN webapps w_src ON w_src.id = wai.webapp_id
             JOIN webapps w_target ON w_target.id = ?
             WHERE w_src.tenant_id = w_target.tenant_id
               AND ap.slug = 'bunny'
               AND wai.share_with_tenant = 1
               AND wai.active = 1
             ORDER BY wai.webapp_id ASC LIMIT 1",
            [$webappId]
        );
        if ($shared && !empty($shared->api_key_enc)) {
            return self::buildBunnyResult($shared, $accountKey, 'tenant');
        }

        if ($authUid > 0) {
            $owner = $db->queryOne(
                "SELECT wai.api_key_enc, wai.config_json
                 FROM webapp_api_integrations wai
                 JOIN api_providers ap ON ap.id = wai.provider_id
                 JOIN webapps w_src ON w_src.id = wai.webapp_id
                 WHERE ap.slug = 'bunny' AND wai.share_with_tenant = 1 AND wai.active = 1
                   AND w_src.status = 'active'
                   AND w_src.tenant_id IN (SELECT id FROM tenants WHERE owner_user_id = ?)
                 ORDER BY wai.tested_at DESC, wai.id ASC LIMIT 1",
                [$authUid]
            );
            if ($owner && !empty($owner->api_key_enc)) {
                return self::buildBunnyResult($owner, $accountKey, 'owner');
            }
        }

        // v1.7: Ab hier greift der Block — weder SuperAdmin-Library noch .env.
        if (self::isPlatformBlocked($webappId, 'bunny')) {
            error_log("IntegrationKeyHelper: bunny platform_fallback BLOCKED (webapp {$webappId})");
            return [
                'library_api_key' => '',
                'account_api_key' => $accountKey,
                'library_id'      => '',
                'cdn_hostname'    => '',
                'source'          => 'blocked',
                'configured'      => false,
            ];
        }

        $platform = $db->queryOne(
            "SELECT wai.api_key_enc, wai.config_json
             FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             JOIN webapps w_src ON w_src.id = wai.webapp_id
             JOIN tenants t ON t.id = w_src.tenant_id
             JOIN users u ON u.id = t.owner_user_id
             WHERE ap.slug = 'bunny'
               AND wai.share_with_tenant = 1
               AND wai.active = 1
               AND w_src.status = 'active'
               AND u.role = 'superadmin'
             ORDER BY wai.tested_at DESC, wai.id ASC LIMIT 1"
        );
        if ($platform && !empty($platform->api_key_enc)) {
            return self::buildBunnyResult($platform, $accountKey, 'platform');
        }

        $envLibKey  = (string)(getenv('BUNNY_STREAM_API_KEY') ?: '');
        $envLibId   = (string)(getenv('BUNNY_LIBRARY_ID') ?: '');
        $envCdnHost = (string)(getenv('BUNNY_CDN_HOSTNAME') ?: '');

        return [
            'library_api_key' => $envLibKey,
            'account_api_key' => $accountKey,
            'library_id'      => $envLibId,
            'cdn_hostname'    => $envCdnHost,
            'source'          => 'env',
            'configured'      => $envLibKey !== '' && $envLibId !== '',
        ];
    }

    private static function buildBunnyResult(object $integration, string $accountKey, string $source): array
    {
        $libKey = '';
        try {
            $enc = EncryptionService::getInstance();
            $libKey = (string)$enc->decryptSafe($integration->api_key_enc);
        } catch (\Throwable $e) {
            error_log("IntegrationKeyHelper::buildBunnyResult decrypt error: " . $e->getMessage());
        }

        $config = [];
        if (!empty($integration->config_json)) {
            $config = is_string($integration->config_json)
                ? (json_decode($integration->config_json, true) ?: [])
                : (array)$integration->config_json;
        }

        return [
            'library_api_key' => $libKey,
            'account_api_key' => $accountKey,
            'library_id'      => (string)($config['library_id'] ?? ''),
            'cdn_hostname'    => (string)($config['cdn_hostname'] ?? ''),
            'source'          => $source,
            'configured'      => $libKey !== '' && !empty($config['library_id']),
        ];
    }

    /**
     * Quelle des Keys (fuer UI). Returns: 'webapp'|'tenant'|'owner'|'platform'|'env'|'blocked'|'none'
     * v1.7: 'blocked' jetzt auch fuer Bunny.
     */
    public static function getKeySource(string $providerSlug, int $webappId): string
    {
        $db = Database::getInstance();
        $authUid = self::getAuthUid();

        $own = $db->queryOne(
            "SELECT 1 FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = ?
               AND wai.active = 1 AND wai.api_key_enc IS NOT NULL
             LIMIT 1",
            [$webappId, $providerSlug]
        );
        if ($own) return 'webapp';

        $shared = $db->queryOne(
            "SELECT 1 FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             JOIN webapps w_src ON w_src.id = wai.webapp_id
             JOIN webapps w_target ON w_target.id = ?
             WHERE w_src.tenant_id = w_target.tenant_id
               AND ap.slug = ?
               AND wai.share_with_tenant = 1
               AND wai.active = 1
               AND wai.api_key_enc IS NOT NULL
             LIMIT 1",
            [$webappId, $providerSlug]
        );
        if ($shared) return 'tenant';

        if ($authUid > 0) {
            $owner = $db->queryOne(
                "SELECT 1 FROM webapp_api_integrations wai
                 JOIN api_providers ap ON ap.id = wai.provider_id
                 JOIN webapps w_src ON w_src.id = wai.webapp_id
                 WHERE ap.slug = ?
                   AND wai.share_with_tenant = 1
                   AND wai.active = 1
                   AND wai.api_key_enc IS NOT NULL
                   AND w_src.status = 'active'
                   AND w_src.tenant_id IN (SELECT id FROM tenants WHERE owner_user_id = ?)
                 LIMIT 1",
                [$providerSlug, $authUid]
            );
            if ($owner) return 'owner';
        }

        // v1.7: Block-Check vor Platform-Fallback (AI + Bunny)
        if (self::isPlatformBlocked($webappId, $providerSlug)) {
            return 'blocked';
        }

        $platform = $db->queryOne(
            "SELECT 1 FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             JOIN webapps w_src ON w_src.id = wai.webapp_id
             JOIN tenants t ON t.id = w_src.tenant_id
             JOIN users u ON u.id = t.owner_user_id
             WHERE ap.slug = ?
               AND wai.share_with_tenant = 1
               AND wai.active = 1
               AND wai.api_key_enc IS NOT NULL
               AND w_src.status = 'active'
               AND u.role = 'superadmin'
             LIMIT 1",
            [$providerSlug]
        );
        if ($platform) return 'platform';

        $envVar = self::$envFallbacks[$providerSlug]['key'] ?? null;
        if ($envVar && getenv($envVar)) return 'env';

        return 'none';
    }

    private static function getIntegration(string $providerSlug, int $webappId): ?object
    {
        $authUid = self::getAuthUid();
        $cacheKey = "{$webappId}_{$providerSlug}_{$authUid}";
        if (array_key_exists($cacheKey, self::$cache)) {
            return self::$cache[$cacheKey];
        }

        $db = Database::getInstance();

        // 1. Eigene WebApp-Integration
        $own = $db->queryOne(
            "SELECT wai.api_key_enc, wai.api_endpoint, wai.active
             FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = ? AND wai.active = 1
             LIMIT 1",
            [$webappId, $providerSlug]
        );
        if ($own && !empty($own->api_key_enc)) {
            return self::$cache[$cacheKey] = $own;
        }

        // 2. Tenant-Sharing
        $shared = $db->queryOne(
            "SELECT wai.api_key_enc, wai.api_endpoint, wai.active
             FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             JOIN webapps w_src ON w_src.id = wai.webapp_id
             JOIN webapps w_target ON w_target.id = ?
             WHERE w_src.tenant_id = w_target.tenant_id
               AND ap.slug = ?
               AND wai.share_with_tenant = 1
               AND wai.active = 1
             ORDER BY wai.webapp_id ASC
             LIMIT 1",
            [$webappId, $providerSlug]
        );
        if ($shared && !empty($shared->api_key_enc)) {
            return self::$cache[$cacheKey] = $shared;
        }

        // 3. v1.5: Owner-Fallback
        if ($authUid > 0) {
            $owner = $db->queryOne(
                "SELECT wai.api_key_enc, wai.api_endpoint, wai.active
                 FROM webapp_api_integrations wai
                 JOIN api_providers ap ON ap.id = wai.provider_id
                 JOIN webapps w_src ON w_src.id = wai.webapp_id
                 WHERE ap.slug = ? AND wai.active = 1 AND wai.share_with_tenant = 1
                   AND w_src.status = 'active'
                   AND w_src.tenant_id IN (SELECT id FROM tenants WHERE owner_user_id = ?)
                 ORDER BY wai.tested_at DESC, wai.id ASC
                 LIMIT 1",
                [$providerSlug, $authUid]
            );
            if ($owner && !empty($owner->api_key_enc)) {
                return self::$cache[$cacheKey] = $owner;
            }
        }

        // 4. Platform-Fallback — v1.7: BLOCKBAR (AI + Bunny)
        if (self::isPlatformBlocked($webappId, $providerSlug)) {
            error_log("IntegrationKeyHelper: platform_fallback BLOCKED fuer '{$providerSlug}' (webapp {$webappId})");
            return self::$cache[$cacheKey] = null;
        }

        $platform = $db->queryOne(
            "SELECT wai.api_key_enc, wai.api_endpoint, wai.active
             FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             JOIN webapps w_src ON w_src.id = wai.webapp_id
             JOIN tenants t ON t.id = w_src.tenant_id
             JOIN users u ON u.id = t.owner_user_id
             WHERE ap.slug = ?
               AND wai.share_with_tenant = 1
               AND wai.active = 1
               AND w_src.status = 'active'
               AND u.role = 'superadmin'
             ORDER BY wai.tested_at DESC, wai.id ASC LIMIT 1",
            [$providerSlug]
        );

        return self::$cache[$cacheKey] = ($platform ?: null);
    }

    public static function clearCache(): void { self::$cache = []; }
}
