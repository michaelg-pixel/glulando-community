<?php
/**
 * glulando.de — Feature Controller v2.1
 * v2.1: Reicht authUser->sub als $userId an getAdminFeatureView durch,
 *       damit der Checkout-URL-Builder den Affiliate-Partner des Users
 *       aufloesen kann (users.referral_digistore_id).
 * v2.0: + my() Endpoint mit Checkout-URLs fuer gesperrte Features
 *
 * Admin-facing Endpoints fuer Feature-Abfrage.
 *  - GET /api/v1/features     : Legacy — vereinfachte Key/Value-Map
 *  - GET /api/v1/features/my  : Neu — mit Checkout-URLs fuer gesperrte Features
 *
 * Wird von Admin-Frontend bei jedem Page-Load abgefragt. Bestimmt
 * welche Sidebar-Items, Seiten und Gates freigeschaltet sind.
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
     * Admin-UI nutzt diesen fuer Sidebar + Gates.
     *
     * Liefert pro Feature:
     *   - enabled (bool)
     *   - is_core (bool)
     *   - checkout_url (string|null)  — Digistore-Link mit Affiliate-ID des Users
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

        // v2.1: userId an Service durchreichen, damit Affiliate-ID gezogen wird.
        $features = $this->svc->getAdminFeatureView(
            (int)$webapp->id,
            (int)$authUser->tid,
            (int)($authUser->sub ?? 0) ?: null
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
