<?php
/**
 * glulando.de — Integration Key Helper v2.1
 * v2.1: .env Fallback NUR fuer Infrastruktur (bunny, qdrant) — NICHT fuer AI-Provider
 * v2.0: .env Fallback komplett entfernt (zu aggressiv — Bunny/Qdrant brauchen es)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class IntegrationKeyHelper
{
    /**
     * Infrastruktur-Fallbacks: SuperAdmin-Keys die NICHT per Admin-UI konfiguriert werden.
     * AI-Provider (openai, gemini, anthropic, elevenlabs etc.) haben KEINEN .env Fallback!
     */
    private static array $infraFallbacks = [
        'bunny'  => ['key' => 'BUNNY_API_KEY', 'endpoint' => 'BUNNY_LIBRARY_ID'],
        'qdrant' => ['key' => 'QDRANT_API_KEY', 'endpoint' => 'QDRANT_URL'],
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

        // .env Fallback NUR fuer Infrastruktur (bunny, qdrant)
        $infra = self::$infraFallbacks[$providerSlug] ?? null;
        if ($infra && !empty($infra['key'])) {
            $envKey = getenv($infra['key']);
            if ($envKey) return $envKey;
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

        $infra = self::$infraFallbacks[$providerSlug] ?? null;
        if ($infra && !empty($infra['endpoint'])) {
            $val = getenv($infra['endpoint']);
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
