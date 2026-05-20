<?php
/**
 * glulando.de — WP-Plugin Affiliate Routes v1.0 (20.05.2026)
 *
 * Public-Endpoints (kein Auth, Sicherheit via share_token):
 *   GET  /api/v1/public/wp-plugin-affiliate         - Profil + Status (?t={token})
 *   POST /api/v1/public/wp-plugin-affiliate/activate - DS24-ID setzen
 *   GET  /api/v1/public/wp-plugin-affiliate/links   - Share-Links (?t={token})
 *
 * KRITISCH: Statische Pfade. KEIN Wildcard.
 */

use Glulando\Controllers\WpPluginAffiliateController;

return function ($router) {
    $router->get('/api/v1/public/wp-plugin-affiliate',
        [WpPluginAffiliateController::class, 'show']);
    $router->post('/api/v1/public/wp-plugin-affiliate/activate',
        [WpPluginAffiliateController::class, 'activate']);
    $router->get('/api/v1/public/wp-plugin-affiliate/links',
        [WpPluginAffiliateController::class, 'links']);
};
