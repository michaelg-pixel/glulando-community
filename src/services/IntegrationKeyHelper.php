<?php
/**
 * glulando.de — Integration Key Helper v1.1
 * Liest API-Keys aus webapp_api_integrations (verschlüsselt) mit .env Fallback.
 *
 * Verwendung:
 *   $key = IntegrationKeyHelper::getKey('openai', $webappId);
 *   $url = IntegrationKeyHelper::getEndpoint('qdrant', $webappId);
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class IntegrationKeyHelper
{
    private static array $envFallbacks = [
        'openai'     => ['key' => 'OPENAI_API_KEY'],
        'gemini'     => ['key' => 'GEMINI_API_KEY'],
        'anthropic'  => ['key' => 'CLAUDE_API_KEY'],
        'elevenlabs' => ['key' => 'ELEVENLABS_API_KEY'],
        'qdrant'     => ['key' => 'QDRANT_API_KEY', 'endpoint' => 'QDRANT_URL'],
        'fal'        => ['key' => 'FAL_API_KEY'],
        'google_tts' => ['key' => 'GOOGLE_TTS_API_KEY'],
        'bunny'      => ['key' => 'BUNNY_API_KEY', 'endpoint' => 'BUNNY_LIBRARY_ID'],
    ];

    private static array $cache = [];

    /**
     * API-Key holen: webapp_api_integrations → .env Fallback
     * Wirft RuntimeException wenn kein Key gefunden
     */
    public static function getKey(string $providerSlug, int $webappId): string
    {
        $integration = self::getIntegration($providerSlug, $webappId);

        if ($integration && !empty($integration->api_key_enc)) {
            try {
                $enc = EncryptionService::getInstance();
                $decrypted = $enc->decryptSafe($integration->api_key_enc);
                if (!empty($decrypted)) return $decrypted;
            } catch (\RuntimeException $e) {
                error_log("IntegrationKeyHelper: Encryption-Fehler für {$providerSlug}: " . $e->getMessage());
                return $integration->api_key_enc;
            }
        }

        $envVar = self::$envFallbacks[$providerSlug]['key'] ?? null;
        if ($envVar) {
            $envKey = getenv($envVar);
            if ($envKey) return $envKey;
        }

        throw new \RuntimeException(
            "Kein API-Key für '{$providerSlug}' konfiguriert. " .
            "Bitte unter Admin → Integrationen eintragen oder .env prüfen."
        );
    }

    /**
     * API-Key holen ohne Exception — gibt leeren String zurück wenn nicht gefunden
     */
    public static function getKeySafe(string $providerSlug, int $webappId): string
    {
        try {
            return self::getKey($providerSlug, $webappId);
        } catch (\RuntimeException $e) {
            return '';
        }
    }

    /**
     * Endpoint holen (z.B. Qdrant URL, Bunny Library ID)
     */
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

    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
