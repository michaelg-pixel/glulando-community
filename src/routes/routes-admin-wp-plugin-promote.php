<?php
/**
 * glulando.de — Admin WP-Plugin Promote Routes v1.0 (20.05.2026)
 *
 * Routes fuer KI-Experten-Posts ueber WP-Plugins (Step 3).
 *
 *   GET  /api/v1/admin/wp-plugins/available
 *   POST /api/v1/admin/wp-plugins/{id}/generate-post
 *
 * KRITISCH: Static-Pfad (/available) VOR /wp-plugins/{id} sonst Wildcard frisst ihn.
 */

use Glulando\Controllers\WpPluginPromoteController;

return function ($router) {
    $router->get('/wp-plugins/available',              [WpPluginPromoteController::class, 'available']);
    $router->post('/wp-plugins/{id}/generate-post',    [WpPluginPromoteController::class, 'generatePost']);
};
