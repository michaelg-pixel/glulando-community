<?php
/**
 * AiKeyResolver — Liest KI-API-Keys aus allen verfuegbaren Quellen
 * Reihenfolge: webapp_api_configs → webapp_api_integrations (verschluesselt) → platform_settings → .env
 * v1.2 — + DeepSeek, Mistral, Groq Keys (OpenAI-API-kompatibel)
 * v1.1 — .env als finaler Fallback (GEMINI_API_KEY, OPENAI_API_KEY, CLAUDE_API_KEY, FAL_API_KEY)
 * v1.0 — 2026-03-06
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiKeyResolver
{
    /**
     * Gibt ein Objekt mit allen verfuegbaren KI-Keys zurueck.
     * Properties: fal_api_key, gemini_api_key, claude_api_key, openai_api_key,
     *             deepseek_api_key, mistral_api_key, groq_api_key
     */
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

        // 1) webapp_api_configs (Klartext-Keys, legacy) — nur bekannte Spalten lesen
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
        } catch (\Throwable $e) {
            // Spalten fehlen ggf. in der legacy-Tabelle — ignorieren
        }

        // 2) webapp_api_integrations (verschluesselt, ueber provider_slug)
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

        $integrations = $db->query(
            "SELECT i.api_key_enc, p.slug FROM webapp_api_integrations i
             JOIN api_providers p ON p.id = i.provider_id
             WHERE i.webapp_id = ? AND i.active = 1
             AND p.slug IN ('fal', 'gemini', 'anthropic', 'claude', 'openai', 'deepseek', 'mistral', 'groq')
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
        foreach ($allKeys as $k) {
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

        // 4) .env Fallback (letzter Ausweg)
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
}
