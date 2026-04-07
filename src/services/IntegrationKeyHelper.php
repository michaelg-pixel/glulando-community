<?php
/**
 * glulando.de — Integration Key Helper v2.0
 * v2.0: BREAKING — .env Fallback entfernt. Alle API-Keys NUR aus DB (Admin → Integrationen).
 *       Verhindert dass alte .env Keys aktive DB-Keys überschreiben.
 * v1.2: openai_tts + cartesia Fallbacks
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class IntegrationKeyHelper
{
    /** Endpoint-only Fallbacks (kein Key!) fuer Infrastruktur */
    private static array $endpointFallbacks = [
        'qdrant' => 'QDRANT_URL',
        'bunny'  => 'BUNNY_LIBRARY_ID',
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
                error_log("IntegrationKeyHelper: Entschluesselung leer fuer '{$providerSlug}' (webapp {$webappId})");
            } catch (\Throwable $e) {
                error_log("IntegrationKeyHelper: Encryption-Fehler fuer '{$providerSlug}': " . $e->getMessage());
            }
        }

        throw new \RuntimeException(
            "Kein API-Key fuer '{$providerSlug}' konfiguriert. " .
            "Bitte unter Admin → Integrationen eintragen."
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

        // Endpoint-Fallback nur fuer Infrastruktur (Qdrant URL, Bunny Library)
        $envVar = self::$endpointFallbacks[$providerSlug] ?? null;
        if ($envVar) {
            $val = getenv($envVar);
            if ($val) return rtrim($val, '/');
        }

        return null;
    }

    private static function getIntegration(string $providerSlug, int $webappId): ?object
    {
        $cacheKey = "{$webappId}_{$providerSlug}";

        if (!isset(self::$cache[$cacheKey])) {
            $db = Database::getInstance();
            self::$cache[$cacheKey] = $db->queryOne(
                "SELECT wai.api_key_enc, wai.api_endpoint, wai.active
                 FROM webapp_api_integrations wai
                 JOIN api_providers ap ON ap.id = wai.provider_id
                 WHERE wai.webapp_id = ? AND ap.slug = ? AND wai.active = 1
                 LIMIT 1",
                [$webappId, $providerSlug]
            );
        }

        return self::$cache[$cacheKey];
    }

    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
