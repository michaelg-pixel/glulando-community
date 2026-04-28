<?php
/**
 * glulando.de — Integration Key Helper v3.2
 * v3.2: Platform-Fallback. Wenn ein SuperAdmin seine Integration mit
 *       share_with_tenant=1 markiert, gilt sie als plattformweite
 *       Default-Integration und ist fuer ALLE Communities/Tenants
 *       nutzbar — unabhaengig davon, welcher Admin eingeloggt ist.
 *       Loest 'Kein API-Key' bei zweiter Community mit anderem
 *       Admin-Account, obwohl der SuperAdmin globale Keys gesetzt hat.
 * v3.1: Owner-Fallback. Wenn die aktuelle Webapp keinen Key fuer den
 *       Provider hat, sucht der Helper Keys aus anderen Webapps des
 *       eingeloggten Users (via $GLOBALS['auth_user']) — sofern dort
 *       share_with_tenant = 1 gesetzt ist.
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

    /**
     * v3.2: Sucht Integration mit 3-stufigem Fallback.
     *  1) Direkt auf Ziel-Webapp
     *  2) Owner-Fallback: Andere Webapps des eingeloggten Users
     *     (share_with_tenant=1)
     *  3) Platform-Fallback: Webapps von SuperAdmins (users.role='superadmin'),
     *     mit share_with_tenant=1 — gilt plattformweit fuer alle Communities
     */
    private static function getIntegration(string $providerSlug, int $webappId): ?object
    {
        $authUid = isset($GLOBALS['auth_user']->sub) ? (int)$GLOBALS['auth_user']->sub : 0;
        $cacheKey = "{$webappId}_{$providerSlug}_{$authUid}";
        if (array_key_exists($cacheKey, self::$cache)) return self::$cache[$cacheKey];

        $db = Database::getInstance();

        // 1) Direkt-Lookup auf der Ziel-Webapp
        $row = $db->queryOne(
            "SELECT wai.api_key_enc, wai.api_endpoint, wai.config_json, wai.active
             FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = ? AND wai.active = 1
             LIMIT 1",
            [$webappId, $providerSlug]
        );

        // 2) Owner-Fallback: nur wenn auth_user vorhanden und kein Key gefunden
        if (!$row && $authUid > 0) {
            $row = $db->queryOne(
                "SELECT wai.api_key_enc, wai.api_endpoint, wai.config_json, wai.active
                 FROM webapp_api_integrations wai
                 JOIN api_providers ap ON ap.id = wai.provider_id
                 JOIN webapps w_src ON w_src.id = wai.webapp_id
                 WHERE ap.slug = ? AND wai.active = 1 AND wai.share_with_tenant = 1
                   AND w_src.status = 'active'
                   AND (
                        w_src.tenant_id = (SELECT tenant_id FROM users WHERE id = ?)
                        OR w_src.tenant_id IN (SELECT id FROM tenants WHERE owner_user_id = ?)
                   )
                 ORDER BY wai.tested_at DESC, wai.id ASC
                 LIMIT 1",
                [$providerSlug, $authUid, $authUid]
            );
            if ($row) {
                error_log("IntegrationKeyHelper: Owner-Fallback fuer '{$providerSlug}' (webapp {$webappId}, user {$authUid})");
            }
        }

        // 3) v3.2: Platform-Fallback — SuperAdmin-geteilte Keys
        if (!$row) {
            $row = $db->queryOne(
                "SELECT wai.api_key_enc, wai.api_endpoint, wai.config_json, wai.active
                 FROM webapp_api_integrations wai
                 JOIN api_providers ap ON ap.id = wai.provider_id
                 JOIN webapps w_src ON w_src.id = wai.webapp_id
                 JOIN tenants t ON t.id = w_src.tenant_id
                 JOIN users u ON u.id = t.owner_user_id
                 WHERE ap.slug = ? AND wai.active = 1 AND wai.share_with_tenant = 1
                   AND w_src.status = 'active'
                   AND u.role = 'superadmin'
                 ORDER BY wai.tested_at DESC, wai.id ASC
                 LIMIT 1",
                [$providerSlug]
            );
            if ($row) {
                error_log("IntegrationKeyHelper: Platform-Fallback (SuperAdmin) fuer '{$providerSlug}' (webapp {$webappId})");
            }
        }

        self::$cache[$cacheKey] = $row;
        return $row;
    }

    public static function clearCache(): void { self::$cache = []; }
}
