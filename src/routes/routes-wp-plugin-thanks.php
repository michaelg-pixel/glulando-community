<?php
/**
 * glulando.de — WP-Plugin Thanks Routes v1.0 (20.05.2026)
 *
 * Oeffentliche Dankesseite nach DS24-Kauf eines WordPress-Plugins.
 * URL: https://glulando.de/plugin/danke/{slug}
 *
 * Keine Auth-Middleware - oeffentlich (DS24-Thank-You).
 */
use Glulando\Controllers\WpPluginThankYouController;

return function ($router) {
    $router->get('/plugin/danke/{slug}', [WpPluginThankYouController::class, 'show']);
};
