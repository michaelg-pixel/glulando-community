<?php
/**
 * glulando.de — Integration Key Helper v1.2
 * v1.2: + Tenant-weites Sharing (share_with_tenant Flag)
 *       Multi-Community-Upsell: 1x eintragen, alle Communities des Tenants nutzen
 * v1.1: + getKeySafe() — gibt '' statt Exception zurueck
 * Liest API-Keys aus webapp_api_integrations (verschluesselt) mit .env Fallback.
 *
 * Aufloesungs-Reihenfolge:
 *  1. Eigene WebApp-Integration (webapp_id = :webappId, active = 1)
 *  2. Geteilte Tenant-Integration (gleicher tenant_id, share_with_tenant = 1)
 *  3. .env-Fallback
 */

namespace Glulando\Helpers;

use Glulando\Core\Database;
use Glulando\Services\EncryptionService;

class IntegrationKeyHelper
{
    private static array $envFallbacks = [
        'openai'    => ['key' => 'OPENAI_API_KEY'],
        'gemini'    => ['key' => 'GEMINI_API_KEY'],
        'anthropic' => ['key' => 'CLAUDE_API_KEY'],
        'elevenlabs'=> ['key' => 'ELEVENLABS_API_KEY'],
        'qdrant'    => ['key' => 'QDRANT_API_KEY', 'endpoint' => 'QDRANT_URL'],
        'fal'       => ['key' => 'FAL_API_KEY'],
    ];

    private static array $cache = [];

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

        $envVar = self::$envFallbacks[$providerSlug]['key'] ?? null;
        if ($envVar) {
            $envKey = getenv($envVar);
            if ($envKey) return $envKey;
        }

        throw new \RuntimeException(
            "Kein API-Key fuer '{$providerSlug}' konfiguriert. " .
            "Bitte unter Admin → Integrationen eintragen oder .env pruefen."
        );
    }

    /**
     * Wie getKey(), aber gibt '' zurueck statt Exception zu werfen.
     */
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
     * Quelle des Keys ermitteln (fuer UI-Anzeige).
     * Returns: 'webapp' | 'tenant' | 'env' | 'none'
     */
    public static function getKeySource(string $providerSlug, int $webappId): string
    {
        $db = Database::getInstance();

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

        $envVar = self::$envFallbacks[$providerSlug]['key'] ?? null;
        if ($envVar && getenv($envVar)) return 'env';

        return 'none';
    }

    private static function getIntegration(string $providerSlug, int $webappId): ?object
    {
        $cacheKey = "{$webappId}_{$providerSlug}";
        if (array_key_exists($cacheKey, self::$cache)) {
            return self::$cache[$cacheKey];
        }

        $db = Database::getInstance();

        // Stufe 1: Eigene WebApp-Integration (hoechste Prioritaet)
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

        // Stufe 2: Geteilte Tenant-Integration (Multi-Community-Sharing)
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

        return self::$cache[$cacheKey] = ($shared ?: null);
    }

    public static function clearCache(): void { self::$cache = []; }
}
