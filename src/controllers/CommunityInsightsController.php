<?php
/**
 * glulando.de — CommunityInsightsController v1.0 (12.08.2026)
 * Admin-API fuer die Community-Bedarfsanalyse (CommunityInsightsService).
 *
 * GET    /api/v1/admin/community-insights            letzte Analyse + Historie
 * GET    /api/v1/admin/community-insights/{id}       eine Analyse im Detail
 * POST   /api/v1/admin/community-insights/generate   jetzt neu analysieren
 * POST   /api/v1/admin/community-insights/{id}/read  als gelesen markieren
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\CommunityInsightsService;

class CommunityInsightsController
{
    private function wid(): int { return (int)($GLOBALS['webapp_id'] ?? 0); }

    /** GET /community-insights */
    public function index(array $params = []): void
    {
        $wid = $this->wid();
        if (!$wid) { Response::error('Keine WebApp im Kontext.', 404); return; }

        try {
            $svc = new CommunityInsightsService();
            Response::success([
                'latest'  => $svc->getLatest($wid),
                'history' => $svc->getList($wid, 12),
            ]);
        } catch (\Throwable $e) {
            error_log('[InsightsCtrl] index: ' . $e->getMessage());
            Response::error('Analyse konnte nicht geladen werden.', 500);
        }
    }

    /** GET /community-insights/{id} */
    public function show(array $params = []): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$wid || !$id) { Response::error('Ungueltige Anfrage.', 400); return; }

        try {
            $row = (new CommunityInsightsService())->getById($id, $wid);
            if (!$row) { Response::error('Analyse nicht gefunden.', 404); return; }
            Response::success($row);
        } catch (\Throwable $e) {
            error_log('[InsightsCtrl] show: ' . $e->getMessage());
            Response::error('Analyse konnte nicht geladen werden.', 500);
        }
    }

    /**
     * POST /community-insights/generate
     * Erzeugt die Analyse fuer die laufende Woche neu (ueberschreibt).
     * Kostet 1 KI-Call — daher nur auf ausdruecklichen Klick.
     */
    public function generate(array $params = []): void
    {
        $wid = $this->wid();
        if (!$wid) { Response::error('Keine WebApp im Kontext.', 404); return; }

        try {
            $svc = new CommunityInsightsService();
            $res = $svc->generate($wid, true);
            if (!$res) { Response::error('Analyse nicht moeglich.', 422); return; }

            Response::success([
                'status'  => $res['status'],
                'summary' => $res['summary'],
                'latest'  => $svc->getLatest($wid),
            ]);
        } catch (\Throwable $e) {
            error_log('[InsightsCtrl] generate: ' . $e->getMessage());
            Response::error('Analyse fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /** POST /community-insights/{id}/read */
    public function markRead(array $params = []): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$wid || !$id) { Response::error('Ungueltige Anfrage.', 400); return; }

        try {
            (new CommunityInsightsService())->markRead($id, $wid);
            Response::success(['ok' => true]);
        } catch (\Throwable $e) {
            error_log('[InsightsCtrl] markRead: ' . $e->getMessage());
            Response::error('Konnte nicht gespeichert werden.', 500);
        }
    }
}
