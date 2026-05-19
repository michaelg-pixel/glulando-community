<?php
/**
 * AiKeyResolver — Liest KI-API-Keys aus allen verfuegbaren Quellen
 * Reihenfolge: webapp_api_configs → webapp_api_integrations (verschluesselt) →
 *              Owner-Fallback (andere Webapps des Users) →
 *              Platform-Fallback (SuperAdmin-geteilte Keys, share_with_tenant=1) →
 *              platform_settings
 *
 * v1.6 (19.05.2026): .env-Fallback ENTFERNT. Design ist DB-only (Admin
 *        hinterlegt Keys ausschliesslich ueber /admin/integrations).
 *        Behebt CLI-Bug: CLI hatte $GLOBALS['auth_user']=null, dadurch fielen
 *        Owner-/Platform-Fallback durch und der Resolver griff still auf einen
 *        veralteten .env-OPENAI_API_KEY zurueck — obwohl in DB ein valider
 *        SuperAdmin-Key (share_with_tenant=1) lag. Platform-Fallback findet
 *        diesen jetzt ohne $authUid-Bedingung (war bereits so im Code, aber
 *        .env-Fallback ueberschrieb in seltenen Faellen).
 * v1.5.1: Defense-in-Depth: Block-Check skipt webapp_id <= 1.
 * v1.5: BLOCK-CHECK platform_ai_fallback_blocked.
 * v1.4: Platform-Fallback fuer alle Communities.
 * v1.3: Owner-Fallback.
 * v1.2: + DeepSeek, Mistral, Groq.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiKeyResolver
{
    public static function resolve(int $webappId): object
    {
        $db = Database::getInstance();
        $result = new \stdClass();
        $result->fal_api_key      = null;
        $result->gemini_api_key   = null;
        $result->claude_api_key   = null;
        $result->openai_api_key   = null;
        $result->deepseek_api_key = null;
        $result->mistral_api_key  = null;
        $result->groq_api_key     = null;

        $allKeys = ['fal_api_key', 'gemini_api_key', 'claude_api_key', 'openai_api_key',
                    'deepseek_api_key', 'mistral_api_key', 'groq_api_key'];

        $slugMap = [
            'fal'       => 'fal_api_key',
            'gemini'    => 'gemini_api_key',
            'anthropic' => 'claude_api_key',
            'claude'    => 'claude_api_key',
            'openai'    => 'openai_api_key',
            'deepseek'  => 'deepseek_api_key',
            'mistral'   => 'mistral_api_key',
            'groq'      => 'groq_api_key',
        ];

        // 1) webapp_api_configs (Klartext-Keys, legacy — sollte leer sein)
        try {
            $cfg = $db->queryOne(
                "SELECT * FROM webapp_api_configs WHERE webapp_id = ?",
                [$webappId]
            );
            if ($cfg) {
                foreach ($allKeys as $k) {
                    if (isset($cfg->$k) && !empty($cfg->$k) && strlen($cfg->$k) > 10) {
                        $result->$k = $cfg->$k;
                    }
                }
            }
        } catch (\Throwable $e) { /* legacy table — ignore */ }

        // 2) webapp_api_integrations (Direct-Lookup, verschluesselt)
        self::loadFromIntegrations($db, $webappId, $slugMap, $result, 'direct');

        // 2b) Owner-Fallback fuer noch fehlende Keys
        $authUid = isset($GLOBALS['auth_user']->sub) ? (int)$GLOBALS['auth_user']->sub : 0;
        if ($authUid > 0 && !empty(self::missingKeys($result, $allKeys))) {
            self::loadFromIntegrations($db, $webappId, $slugMap, $result, 'owner', $authUid);
        }

        // 2c) Platform-Fallback (SuperAdmin-geteilte Keys)
        //    BLOCK-CHECK: feature_flags.platform_ai_fallback_blocked=1 deaktiviert
        //    diesen Fallback fuer den Tenant nach Onboarding.
        $platformBlocked = self::isPlatformFallbackBlocked($db, $webappId);
        if (!$platformBlocked && !empty(self::missingKeys($result, $allKeys))) {
            self::loadFromIntegrations($db, $webappId, $slugMap, $result, 'platform');
        }

        // 3) platform_settings (SuperAdmin-Level Fallback)
        $missing = self::missingKeys($result, $allKeys);
        if ($missing) {
            $placeholders = implode(',', array_fill(0, count($missing), '?'));
            $rows = $db->query(
                "SELECT `key`, `value` FROM platform_settings WHERE `key` IN ({$placeholders})",
                $missing
            );
            foreach ($rows as $r) {
                if (!empty($r->value) && strlen($r->value) > 10) {
                    $result->{$r->key} = $r->value;
                }
            }
        }

        // v1.6: .env-Fallback ENTFERNT. Admin hinterlegt Keys ausschliesslich
        // ueber /admin/integrations → webapp_api_integrations-Tabelle. Sonst
        // konnten veraltete .env-Keys still aktive DB-Keys ueberschreiben
        // (passiert besonders bei CLI-Aufrufen ohne $GLOBALS['auth_user']).

        return $result;
    }

    /**
     * Prueft ob der Tenant von Platform-Fallback ausgeschlossen ist.
     * webapp_id <= 1 (SuperAdmin) wird NIE blockiert.
     */
    private static function isPlatformFallbackBlocked(Database $db, int $webappId): bool
    {
        if ($webappId <= 1) return false;
        try {
            $row = $db->queryOne(
                "SELECT 1 AS blk FROM feature_flags
                 WHERE webapp_id = ? AND feature = 'platform_ai_fallback_blocked'
                   AND enabled = 1 LIMIT 1",
                [$webappId]
            );
            return !empty($row);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function missingKeys(object $result, array $allKeys): array
    {
        $missing = [];
        foreach ($allKeys as $k) {
            if (empty($result->$k)) $missing[] = $k;
        }
        return $missing;
    }

    /**
     * Mode: 'direct' | 'owner' | 'platform'
     */
    private static function loadFromIntegrations(
        Database $db, int $webappId, array $slugMap, object $result,
        string $mode, int $authUid = 0
    ): void {
        $providers = "'fal','gemini','anthropic','claude','openai','deepseek','mistral','groq'";

        if ($mode === 'owner') {
            $rows = $db->query(
                "SELECT i.api_key_enc, p.slug
                 FROM webapp_api_integrations i
                 JOIN api_providers p ON p.id = i.provider_id
                 JOIN webapps w_src ON w_src.id = i.webapp_id
                 WHERE i.active = 1 AND i.share_with_tenant = 1
                   AND w_src.status = 'active'
                   AND p.slug IN ({$providers})
                   AND i.api_key_enc IS NOT NULL AND i.api_key_enc != ''
                   AND (
                        w_src.tenant_id = (SELECT tenant_id FROM users WHERE id = ?)
                        OR w_src.tenant_id IN (SELECT id FROM tenants WHERE owner_user_id = ?)
                   )
                 ORDER BY (i.webapp_id = ?) DESC, i.tested_at DESC",
                [$authUid, $authUid, $webappId]
            );
        } elseif ($mode === 'platform') {
            $rows = $db->query(
                "SELECT i.api_key_enc, p.slug
                 FROM webapp_api_integrations i
                 JOIN api_providers p ON p.id = i.provider_id
                 JOIN webapps w_src ON w_src.id = i.webapp_id
                 JOIN tenants t ON t.id = w_src.tenant_id
                 JOIN users u ON u.id = t.owner_user_id
                 WHERE i.active = 1 AND i.share_with_tenant = 1
                   AND w_src.status = 'active'
                   AND u.role = 'superadmin'
                   AND p.slug IN ({$providers})
                   AND i.api_key_enc IS NOT NULL AND i.api_key_enc != ''
                 ORDER BY i.tested_at DESC, i.id ASC"
            );
        } else {
            $rows = $db->query(
                "SELECT i.api_key_enc, p.slug
                 FROM webapp_api_integrations i
                 JOIN api_providers p ON p.id = i.provider_id
                 WHERE i.webapp_id = ? AND i.active = 1
                   AND p.slug IN ({$providers})
                   AND i.api_key_enc IS NOT NULL AND i.api_key_enc != ''",
                [$webappId]
            );
        }
        if (!$rows) return;
        try {
            $enc = EncryptionService::getInstance();
            foreach ($rows as $row) {
                $prop = $slugMap[$row->slug] ?? null;
                if ($prop && empty($result->$prop)) {
                    $decrypted = $enc->decryptSafe($row->api_key_enc);
                    if ($decrypted && strlen($decrypted) > 10) {
                        $result->$prop = $decrypted;
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log("AiKeyResolver: Entschluesselung fehlgeschlagen — " . $e->getMessage());
        }
    }
}
