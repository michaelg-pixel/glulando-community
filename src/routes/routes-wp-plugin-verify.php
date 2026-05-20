<?php
/**
 * glulando.de — WP-Plugin License Verify Routes v1.0 (20.05.2026)
 *
 * Public-API-Endpoint fuer WordPress-Plugin-Lizenz-Checks.
 *   POST /api/v1/wp-plugin/verify
 *
 * Keine Auth — wird direkt von WP-Plugins per HTTP-POST aufgerufen.
 * Rate-Limiting + Validierung im Controller.
 */
use Glulando\Controllers\WpPluginLicenseController;

return function ($router) {
    $router->post('/wp-plugin/verify', [WpPluginLicenseController::class, 'verify']);
};
