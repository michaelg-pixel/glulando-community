<?php
/**
 * glulando.de — OwnAiKeyGuard v1.0 (03.07.2026)
 *
 * Prueft, ob ein Tenant einen EIGENEN Text-KI-Key besitzt (direct oder
 * Owner-Fallback) — OHNE Platform-/SuperAdmin-Keys. Verhindert, dass
 * Builder-KI (Funnel/Seiten) still auf Platform-Keys laeuft und dort
 * Kosten verursacht. Bei fehlendem Key: sauberer Hinweis an den Admin.
 *
 * Nutzung im Controller:
 *   if (!OwnAiKeyGuard::has($wid)) { OwnAiKeyGuard::deny(); return; }
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Core\Response;

class OwnAiKeyGuard
{
    /** Text-Provider (fal = nur Bild, hier bewusst ausgeklammert). */
    private const TEXT_SLUGS = "'gemini','anthropic','claude','openai','deepseek','mistral','groq'";

    /**
     * True, wenn der Tenant selbst (eigene Community) ODER ueber eine seiner
     * anderen Communities (Owner-Fallback) einen aktiven Text-KI-Key hat.
     * Platform-/SuperAdmin-Keys zaehlen NICHT.
     */
    public static function has(int $webappId): bool
    {
        if ($webappId <= 0) return false;
        $db = Database::getInstance();

        // 1) Direkt am Tenant hinterlegt
        try {
            $direct = $db->queryOne(
                "SELECT 1 AS ok
                   FROM webapp_api_integrations i
                   JOIN api_providers p ON p.id = i.provider_id
                  WHERE i.webapp_id = ? AND i.active = 1
                    AND p.slug IN (" . self::TEXT_SLUGS . ")
                    AND i.api_key_enc IS NOT NULL AND i.api_key_enc != ''
                  LIMIT 1",
                [$webappId]
            );
            if ($direct) return true;
        } catch (\Throwable $e) { /* ignore */ }

        // 2) Owner-Fallback: andere Communities desselben Owners (geteilt)
        $authUid = isset($GLOBALS['auth_user']->sub) ? (int)$GLOBALS['auth_user']->sub : 0;
        if ($authUid > 0) {
            try {
                $owner = $db->queryOne(
                    "SELECT 1 AS ok
                       FROM webapp_api_integrations i
                       JOIN api_providers p ON p.id = i.provider_id
                       JOIN webapps w ON w.id = i.webapp_id
                      WHERE i.active = 1 AND i.share_with_tenant = 1
                        AND w.status = 'active'
                        AND p.slug IN (" . self::TEXT_SLUGS . ")
                        AND i.api_key_enc IS NOT NULL AND i.api_key_enc != ''
                        AND w.tenant_id IN (SELECT id FROM tenants WHERE owner_user_id = ?)
                      LIMIT 1",
                    [$authUid]
                );
                if ($owner) return true;
            } catch (\Throwable $e) { /* ignore */ }
        }

        return false;
    }

    /** Einheitliche Fehlerantwort (402) mit Hinweis auf Integrationen. */
    public static function deny(): void
    {
        Response::error(
            'Kein eigener KI-Schluessel hinterlegt. Bitte hinterlege deinen KI-API-Key '
            . 'unter Integrationen, dann kannst du Funnels & Seiten mit KI erstellen.',
            402
        );
    }
}
