<?php
/**
 * glulando.de — Integration Key Helper v3.0
 * v3.0: KOMPLETT DB-only. Null .env Fallbacks. Alles ueber Admin-Integrationen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class IntegrationKeyHelper
{
    private static array $cache = [];

    public static function getKey(string $providerSlug, int $webappId): string
    {
        $integration = self::getIntegration($providerSlug, $webappId);

        if ($integration && !empty($integration->api_key_enc)) {
            try {
                $enc = EncryptionService::getInstance();
                $decrypted = $enc->decryptSafe($integration->api_key_enc);
                if (!empty($decrypted)) return $decrypted;
                error_log("IntegrationKeyHelper: Entschluesselung leer fuer '{$providerSlug}' (webapp {$webappId})");
            } catch (\Throwable $e) {
                error_log("IntegrationKeyHelper: Encryption-Fehler fuer '{$providerSlug}': " . $e->getMessage());
            }
        }

        throw new \RuntimeException(
            "Kein API-Key fuer '{$providerSlug}' konfiguriert. " .
            "Bitte unter SuperAdmin → Integrationen eintragen."
        );
    }

    public static function getKeySafe(string $providerSlug, int $webappId): string
    {
        try { return self::getKey($providerSlug, $webappId); }
        catch (\RuntimeException $e) { return ''; }
    }

    public static function getEndpoint(string $providerSlug, int $webappId): ?string
    {
        $integration = self::getIntegration($providerSlug, $webappId);
        if ($integration && !empty($integration->api_endpoint)) {
            return rtrim($integration->api_endpoint, '/');
        }
        return null;
    }

    /** Config-JSON auslesen (z.B. library_id, cdn_hostname fuer Bunny) */
    public static function getConfig(string $providerSlug, int $webappId): array
    {
        $integration = self::getIntegration($providerSlug, $webappId);
        if ($integration && !empty($integration->config_json)) {
            $cfg = is_string($integration->config_json)
                ? json_decode($integration->config_json, true)
                : (array)$integration->config_json;
            return $cfg ?: [];
        }
        return [];
    }

    private static function getIntegration(string $providerSlug, int $webappId): ?object
    {
        $cacheKey = "{$webappId}_{$providerSlug}";
        if (!isset(self::$cache[$cacheKey])) {
            $db = Database::getInstance();
            self::$cache[$cacheKey] = $db->queryOne(
                "SELECT wai.api_key_enc, wai.api_endpoint, wai.config_json, wai.active
                 FROM webapp_api_integrations wai
                 JOIN api_providers ap ON ap.id = wai.provider_id
                 WHERE wai.webapp_id = ? AND ap.slug = ? AND wai.active = 1
                 LIMIT 1",
                [$webappId, $providerSlug]
            );
        }
        return self::$cache[$cacheKey];
    }

    public static function clearCache(): void { self::$cache = []; }
}
