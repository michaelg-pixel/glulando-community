<?php
/**
 * BubbleChatPerformancePatch v1.0
 * Patch: Fuegt Content-Performance-Daten in den Bubble-Prompt ein.
 *
 * WARUM PATCH: BubbleChatController ist eine kritische 400+ Zeilen Datei.
 * Statt die gesamte Datei zu updaten, haken wir uns ueber einen
 * eigenen getAdminDashboardBlock()-Wrapper ein.
 *
 * INSTALLATION: In BubbleChatController::buildPrompt() nach dem
 * Admin-Dashboard-Block einfuegen:
 *
 *   if ($isAdmin) {
 *       $db=$this->getAdminDashboardBlock($wid); if($db) $p[]=$db;
 *       $cpb = BubbleChatPerformancePatch::getBlock($wid); if($cpb) $p[]=$cpb;  // ← NEU
 *   }
 *
 * ODER: Diese Klasse wird direkt aus getAdminDashboardBlock() aufgerufen
 *       via PlatformSummaryService-Erweiterung.
 */

namespace Glulando\Services;

class BubbleChatPerformancePatch
{
    /**
     * Gibt den Content-Performance-Block fuer Admin-Bubble zurueck.
     * Wrapper um ContentPerformanceAgentContext mit Fehlerbehandlung.
     */
    public static function getBlock(int $webappId): string
    {
        try {
            return ContentPerformanceAgentContext::forAgent($webappId, 'coach');
        } catch (\Throwable $e) {
            return '';
        }
    }
}
