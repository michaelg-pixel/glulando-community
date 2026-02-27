<?php
/**
 * glulando.de — Feature Controller
 * Feature Flags für das Frontend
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
     * Gibt alle aktiven Feature Flags zurück
     */
    public function index(array $params): void
    {
        $flags = $this->db->query(
            "SELECT flag_key, enabled FROM feature_flags"
        );

        $features = [];
        foreach ($flags as $flag) {
            $features[$flag->flag_key] = (bool) $flag->enabled;
        }

        Response::success($features);
    }
}
