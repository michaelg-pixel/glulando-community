<?php
/**
 * AiKeyResolver — Liest KI-API-Keys aus allen verfuegbaren Quellen
 * Reihenfolge: webapp_api_configs → webapp_api_integrations (verschluesselt) →
 *              Owner-Fallback (andere Webapps des Users) →
 *              Platform-Fallback (SuperAdmin-geteilte Keys, share_with_tenant=1) →
 *              platform_settings → .env
 * v1.5.1 — Defense-in-Depth: Block-Check skipt webapp_id <= 1 (SuperAdmin selbst).
 *          Konsistent mit IntegrationKeyHelper v3.3. Schuetzt davor dass eine
 *          irrtuemliche feature_flags-Zeile fuer wid=1 den SuperAdmin lahmlegt.
 * v1.5 — BLOCK-CHECK: feature_flags.platform_ai_fallback_blocked=1 deaktiviert
 *        Platform-Fallback fuer den Tenant. Wird vom KiExpertSeedingService
 *        nach erfolgreichem Onboarding-Seeding gesetzt → laufender Betrieb
 *        laeuft ueber Tenant-eigenen Key, nicht ueber SuperAdmin (Kostenschutz).
 * v1.4 — Platform-Fallback: SuperAdmin-geteilte Keys gelten plattformweit
 *        fuer alle Communities, unabhaengig vom eingeloggten User.
 * v1.3 — Owner-Fallback: Wenn die Ziel-Webapp keine Keys hat, suche Keys
 *        aus anderen Webapps, auf die der eingeloggte User Zugriff hat.
 * v1.2 — + DeepSeek, Mistral, Groq Keys (OpenAI-API-kompatibel)
 * v1.1 — .env als finaler Fallback
 * v1.0 — 2026-03-06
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

        // 1) webapp_api_configs (Klartext-Keys, legacy)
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

        // 2b) v1.3: Owner-Fallback fuer noch fehlende Keys
        $authUid = isset($GLOBALS['auth_user']->sub) ? (int)$GLOBALS['auth_user']->sub : 0;
        if ($authUid > 0 && !empty(self::missingKeys($result, $allKeys))) {
            self::loadFromIntegrations($db, $webappId, $slugMap, $result, 'owner', $authUid);
        }

        // 2c) v1.5: Platform-Fallback (SuperAdmin-geteilte Keys)
        //    BLOCK-CHECK: feature_flags.platform_ai_fallback_blocked=1 deaktiviert
        //    diesen Fallback fuer den Tenant nach Onboarding. Schutz vor
        //    Dauerbetrieb gegen SuperAdmin-Key (Kostenrisiko).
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

        // 4) .env Fallback
        $envMap = [
            'gemini_api_key'   => ['GEMINI_API_KEY'],
            'openai_api_key'   => ['OPENAI_API_KEY'],
            'claude_api_key'   => ['CLAUDE_API_KEY', 'ANTHROPIC_API_KEY'],
            'fal_api_key'      => ['FAL_API_KEY'],
            'deepseek_api_key' => ['DEEPSEEK_API_KEY'],
            'mistral_api_key'  => ['MISTRAL_API_KEY'],
            'groq_api_key'     => ['GROQ_API_KEY'],
        ];
        foreach ($envMap as $prop => $envKeys) {
            if (!empty($result->$prop)) continue;
            foreach ($envKeys as $envKey) {
                $val = getenv($envKey);
                if ($val && strlen($val) > 10) {
                    $result->$prop = $val;
                    break;
                }
            }
        }

        return $result;
    }

    /**
     * v1.5: Prueft ob der Tenant von Platform-Fallback ausgeschlossen ist.
     * KiExpertSeedingService setzt das Flag nach erfolgreichem Onboarding-Seeding.
     * v1.5.1: webapp_id <= 1 (SuperAdmin) wird NIE blockiert (Defense-in-Depth,
     *         konsistent mit IntegrationKeyHelper::isPlatformAiBlocked).
     */
    private static function isPlatformFallbackBlocked(Database $db, int $webappId): bool
    {
        if ($webappId <= 1) return false; // SuperAdmin selbst nie blocken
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
     *  - direct:   Lookup auf Ziel-Webapp
     *  - owner:    Andere Webapps des eingeloggten Users (share_with_tenant=1)
     *  - platform: SuperAdmin-geteilte Keys (share_with_tenant=1, plattformweit)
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
