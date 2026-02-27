<?php
/**
 * glulando.de — Feature Controller
 * Feature Flags aus feature_flags Tabelle
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class FeatureController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/features
     */
    public function index(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];

        // WebApp des Users ermitteln
        $webapp = $this->db->queryOne(
            "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
            [$authUser->tid]
        );

        if (!$webapp) {
            Response::success([]);
            return;
        }

        $flags = $this->db->query(
            "SELECT feature, enabled, config FROM feature_flags WHERE webapp_id = ?",
            [$webapp->id]
        );

        $features = [];
        foreach ($flags as $flag) {
            $features[$flag->feature] = [
                'enabled' => (bool) $flag->enabled,
                'config'  => $flag->config ? json_decode($flag->config, true) : null,
            ];
        }

        Response::success($features);
    }
}
