<?php
/**
 * glulando.de — Feature Controller v2.0
 *
 * Admin-facing Endpoints fuer Feature-Abfrage.
 *  - GET /api/v1/features     : Legacy — vereinfachte Key/Value-Map
 *  - GET /api/v1/features/my  : Neu — mit Checkout-URLs fuer gesperrte Features
 *
 * Wird von Admin-Frontend bei jedem Page-Load abgefragt. Bestimmt
 * welche Sidebar-Items, Seiten und Gates freigeschaltet sind.
 *
 * @author Michael Gluska
 * @since  2026-04-18
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;

class FeatureController
{
    private Database $db;
    private FeatureService $svc;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->svc = new FeatureService();
    }

    /**
     * GET /api/v1/features
     * Legacy-Endpoint — liefert flache Key/Value-Map der aktivierten Features.
     * Wird z. B. vom alten bubble-auth-guard.js genutzt. NICHT entfernen.
     */
    public function index(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::success([]); return; }

        $webapp = $this->db->queryOne(
            "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
            [$authUser->tid]
        );
        if (!$webapp) { Response::success([]); return; }

        $flags = $this->db->query(
            "SELECT feature, enabled, config FROM feature_flags WHERE webapp_id = ?",
            [$webapp->id]
        );

        $features = [];
        foreach ($flags as $flag) {
            $features[$flag->feature] = [
                'enabled' => (bool)$flag->enabled,
                'config'  => $flag->config ? json_decode($flag->config, true) : null,
            ];
        }
        Response::success($features);
    }

    /**
     * GET /api/v1/features/my
     * Neuer Endpoint — Admin-UI nutzt diesen fuer Sidebar + Gates.
     *
     * Liefert pro Feature:
     *   - enabled (bool)
     *   - is_core (bool)
     *   - checkout_url (string|null)  — Digistore-Link fuer gesperrte Features
     *   - category (string)
     *
     * Nur Features, die heute verfuegbar sind (available_from).
     */
    public function my(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::success(['features' => []]); return; }

        $webapp = $this->db->queryOne(
            "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
            [$authUser->tid]
        );
        if (!$webapp) { Response::success(['features' => []]); return; }

        $features = $this->svc->getAdminFeatureView(
            (int)$webapp->id,
            (int)$authUser->tid
        );

        $grouped = [];
        foreach ($features as $f) {
            $grouped[$f['category']][] = $f;
        }

        $stats = [
            'total'    => count($features),
            'enabled'  => count(array_filter($features, fn($f) => $f['enabled'])),
            'locked'   => count(array_filter($features, fn($f) => !$f['enabled'])),
        ];

        Response::success([
            'features' => $features,
            'grouped'  => $grouped,
            'stats'    => $stats,
        ]);
    }
}
