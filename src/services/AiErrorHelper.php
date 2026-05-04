<?php
/**
 * glulando.de — AiErrorHelper v1.0 (LITE)
 * Erkennt "Kein KI-API-Key"-Fehler und liefert eine konsistente
 * 503-Response mit error_code='AI_KEY_MISSING'. Frontend (api-resilience-patch)
 * erkennt diesen Code und zeigt einen Toast mit Link zu /admin/integrations.
 *
 * Kontext: Seit AiKeyResolver v1.5 wird Platform-Fallback fuer Tenants
 * blockiert sobald feature_flags.platform_ai_fallback_blocked=1.
 * Der AiService wirft dann RuntimeException('Kein KI-API-Key konfiguriert.').
 */

namespace Glulando\Services;

use Glulando\Core\Response;

class AiErrorHelper
{
    public const ERROR_CODE = 'AI_KEY_MISSING';
    public const MESSAGE    = 'Kein KI-API-Key konfiguriert. Bitte unter Einstellungen hinterlegen.';

    /**
     * Erkennt den Marker-Fehler aus AiService::chat() und Vision-Service.
     */
    public static function isMissingKey(\Throwable $e): bool
    {
        $msg = $e->getMessage();
        return (
            stripos($msg, 'kein KI-API-Key') !== false
            || stripos($msg, 'Kein KI-API-Key') !== false
            || stripos($msg, 'Kein KI ') !== false
            || stripos($msg, 'Kein API-Key') !== false
            || stripos($msg, 'no api key') !== false
        );
    }

    /**
     * Sendet 503-Response mit error_code damit Frontend speziell reagieren kann.
     */
    public static function respondMissingKey(?string $customMessage = null): void
    {
        // Response::error setzt nur message — wir brauchen zusaetzlich error_code.
        // Daher direkt JSON ausgeben.
        if (!headers_sent()) {
            http_response_code(503);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success'    => false,
            'error_code' => self::ERROR_CODE,
            'message'    => $customMessage ?: self::MESSAGE,
        ], JSON_UNESCAPED_UNICODE);
    }
}
