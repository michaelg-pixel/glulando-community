<?php
/**
 * glulando.de — Integration Key Helper v1.6 (Helpers)
 * v1.6 02.05.2026: + Hard-Disable Plattform-AI-Fallback per Tenant.
 *       Wenn feature_flags.platform_ai_fallback_blocked=1 fuer die Ziel-Webapp,
 *       wird der SuperAdmin-Platform-Fallback fuer AI-Provider uebersprungen.
 *       Greift nach Onboarding-Seeding via KiExpertSeedingService.
 *       NICHT-AI-Provider (mailjet/digistore24/bunny/qdrant) bleiben unberuehrt.
 *       Symmetrisch zu Services\IntegrationKeyHelper v3.3.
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
 *  4. Platform-Fallback (SuperAdmin) — v1.6 BLOCKBAR fuer AI-Provider
 *  5. .env-Fallback (Platform-Default)
 */

namespace Glulando\Helpers;

use Glulando\Core\Database;
use Glulando\Services\EncryptionService;

class IntegrationKeyHelper
{
    /**
     * v1.6: AI-Provider deren Plattform-Fallback nach Onboarding blockiert wird.
     */
    private const AI_PROVIDER_SLUGS = [
        'anthropic', 'openai', 'gemini', 'fal',
        'elevenlabs', 'cartesia', 'deepseek', 'mistral', 'groq', 'cohere',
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
     * v1.6: Prueft ob fuer Ziel-Webapp der AI-Plattform-Fallback blockiert ist.
     */
    private static function isPlatformAiBlocked(Database $db, int $webappId): bool
    {
        if ($webappId <= 1) return false;
        $row = $db->queryOne(
            "SELECT 1 FROM feature_flags WHERE webapp_id = ? AND feature = 'platform_ai_fallback_blocked' AND enabled = 1 LIMIT 1",
            [$webappId]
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

        // v1.6: .env-Fallback fuer AI-Provider auch blockieren wenn Tenant-Block aktiv.
        $envVar = self::$envFallbacks[$providerSlug]['key'] ?? null;
        if ($envVar) {
            $isAi = in_array($providerSlug, self::AI_PROVIDER_SLUGS, true);
            if ($isAi) {
                $db = Database::getInstance();
                if (self::isPlatformAiBlocked($db, $webappId)) {
                    throw new \RuntimeException(
                        "Plattform-AI-Fallback fuer '{$providerSlug}' wurde nach Onboarding deaktiviert. " .
                        "Bitte unter Admin → Integrationen einen eigenen API-Key hinterlegen."
                    );
                }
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
     * Bunny-spezifische Config-Aufloesung. Bunny ist KEIN AI-Provider, daher
     * NICHT vom v1.6 Hard-Disable betroffen — bleibt komplett unveraendert.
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
     * v1.6: Returns 'blocked' wenn Plattform-Fallback fuer AI-Provider deaktiviert.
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

        // v1.6: Block-Check vor Platform-Fallback fuer AI-Provider
        $isAi = in_array($providerSlug, self::AI_PROVIDER_SLUGS, true);
        if ($isAi && self::isPlatformAiBlocked($db, $webappId)) {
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

        // 4. v1.4: Platform-Fallback — v1.6: BLOCKBAR fuer AI-Provider
        $isAi = in_array($providerSlug, self::AI_PROVIDER_SLUGS, true);
        if ($isAi && self::isPlatformAiBlocked($db, $webappId)) {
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
