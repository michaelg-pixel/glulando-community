<?php
/**
 * AiKeyResolver — Liest KI-API-Keys aus allen verfuegbaren Quellen
 * Reihenfolge: webapp_api_configs → webapp_api_integrations (verschluesselt) → platform_settings → .env
 * v1.1 — .env als finaler Fallback (GEMINI_API_KEY, OPENAI_API_KEY, CLAUDE_API_KEY, FAL_API_KEY)
 * v1.0 — 2026-03-06
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiKeyResolver
{
    /**
     * Gibt ein Objekt mit allen verfuegbaren KI-Keys zurueck.
     * Properties: fal_api_key, gemini_api_key, claude_api_key, openai_api_key
     */
    public static function resolve(int $webappId): object
    {
        $db = Database::getInstance();
        $result = new \stdClass();
        $result->fal_api_key    = null;
        $result->gemini_api_key = null;
        $result->claude_api_key = null;
        $result->openai_api_key = null;

        // 1) webapp_api_configs (Klartext-Keys, legacy)
        $cfg = $db->queryOne(
            "SELECT fal_api_key, gemini_api_key, claude_api_key, openai_api_key FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );
        if ($cfg) {
            foreach (['fal_api_key', 'gemini_api_key', 'claude_api_key', 'openai_api_key'] as $k) {
                if (!empty($cfg->$k) && strlen($cfg->$k) > 10) {
                    $result->$k = $cfg->$k;
                }
            }
        }

        // 2) webapp_api_integrations (verschluesselt, ueber provider_slug)
        $slugMap = [
            'fal'       => 'fal_api_key',
            'gemini'    => 'gemini_api_key',
            'anthropic' => 'claude_api_key',
            'claude'    => 'claude_api_key',
            'openai'    => 'openai_api_key',
        ];

        $integrations = $db->query(
            "SELECT i.api_key_enc, p.slug FROM webapp_api_integrations i
             JOIN api_providers p ON p.id = i.provider_id
             WHERE i.webapp_id = ? AND i.active = 1
             AND p.slug IN ('fal', 'gemini', 'anthropic', 'claude', 'openai')
             AND i.api_key_enc IS NOT NULL AND i.api_key_enc != ''",
            [$webappId]
        );

        if ($integrations) {
            try {
                $enc = EncryptionService::getInstance();
                foreach ($integrations as $row) {
                    $prop = $slugMap[$row->slug] ?? null;
                    if ($prop && empty($result->$prop)) {
                        $decrypted = $enc->decryptSafe($row->api_key_enc);
                        if ($decrypted && strlen($decrypted) > 10) {
                            $result->$prop = $decrypted;
                        }
                    }
                }
            } catch (\Exception $e) {
                error_log("AiKeyResolver: Entschluesselung fehlgeschlagen — " . $e->getMessage());
            }
        }

        // 3) platform_settings (Fallback: SuperAdmin-Level)
        $missing = [];
        foreach (['fal_api_key', 'gemini_api_key', 'claude_api_key', 'openai_api_key'] as $k) {
            if (empty($result->$k)) $missing[] = $k;
        }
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

        // 4) .env Fallback (letzter Ausweg — greift wenn nichts anderes konfiguriert)
        $envMap = [
            'gemini_api_key' => ['GEMINI_API_KEY'],
            'openai_api_key' => ['OPENAI_API_KEY'],
            'claude_api_key' => ['CLAUDE_API_KEY', 'ANTHROPIC_API_KEY'],
            'fal_api_key'    => ['FAL_API_KEY'],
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
}
