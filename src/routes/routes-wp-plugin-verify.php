<?php
/**
 * glulando.de — WP-Plugin License Verify Routes v1.1 (20.05.2026)
 *
 * v1.1: + POST /wp-plugin/trial (public Trial-Request mit Rate-Limit)
 * v1.0: POST /wp-plugin/verify
 *
 * Keine Auth — direkt von WP-Plugins / Public-Landingpages aufrufbar.
 */
use Glulando\Controllers\WpPluginLicenseController;
use Glulando\Controllers\WpPluginTrialController;

return function ($router) {
    $router->post('/wp-plugin/verify', [WpPluginLicenseController::class, 'verify']);
    $router->post('/wp-plugin/trial',  [WpPluginTrialController::class,  'publicRequest']);
};
