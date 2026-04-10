<?php
/**
 * glulando.de — Integration Key Helper v1.1
 * v1.1: + getKeySafe() — gibt '' statt Exception zurueck
 * Liest API-Keys aus webapp_api_integrations (verschluesselt) mit .env Fallback.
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

    public static function clearCache(): void { self::$cache = []; }
}
