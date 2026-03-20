<?php
/**
 * FunnelExtController v1.0
 * Patch: Email Stats, Conversion Analysis, Health Check
 * Erweitert FunnelController + FunnelEmailController ohne die grossen Dateien zu aendern.
 * Routes in routes-admin-funnels.php zeigen auf die Original-Controller,
 * daher muessen wir die Methoden dort hinzufuegen.
 *
 * WORKAROUND: Wir haengen die Methoden an FunnelEmailController und FunnelController
 * via Trait-Pattern an — oder wir registrieren als eigene Klasse.
 *
 * Hier als eigenstaendiger Controller der von den Routes aufgerufen wird.
 * routes-admin-funnels.php muss aktualisiert werden um auf diese Klasse zu zeigen.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FunnelEmailStatsService;
use Glulando\Services\FunnelHealthChecker;

class FunnelExtController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /funnels/{id}/emails/stats — Provider-Stats abrufen */
    public function emailStats(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $svc = new FunnelEmailStatsService();
        $result = $svc->fetchAndUpdate((int)$funnel->id, $wid);
        Response::success($result);
    }

    /** GET /funnels/{id}/emails/conversion — Conversion-Flow */
    public function emailConversion(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $svc = new FunnelEmailStatsService();
        $result = $svc->conversionAnalysis((int)$funnel->id);
        Response::success($result);
    }

    /** GET /funnels/{id}/health — HealthChecker */
    public function health(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $result = FunnelHealthChecker::check((int)$funnel->id, $wid);
        Response::success($result);
    }

    private function loadFunnel(array $params): object
    {
        $id = (int)($params['id'] ?? 0);
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Unauthorized', 401); exit; }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1", [$u->sub]);
        if (!$w) { Response::error('Keine WebApp', 404); exit; }
        $f = $this->db->queryOne("SELECT * FROM funnels WHERE id=? AND webapp_id=?", [$id, $w->id]);
        if (!$f) { Response::error('Funnel nicht gefunden', 404); exit; }
        return $f;
    }
}
