<?php
/**
 * glulando.de — WP-Plugin License Routes v1.1 (31.05.2026)
 *
 * Public (keine Auth): Plugin-Verify, Update-Check, ZIP-Download, DS24-Webhook.
 *
 * In src/routes/api.php ergaenzen:
 *   (require $dir . '/routes-wp-plugin.php')($router);
 *
 * v1.1: + check-update + download (signiertes Token, 10min TTL)
 * v1.0: Erstfassung Verify + DS24-Webhook
 */

use Glulando\Controllers\WpPluginLicenseController;

return function ($router) {
    // Lizenzpruefung vom WordPress-Plugin (taeglicher Heartbeat)
    $router->post('/api/v1/wp-plugin/verify', [WpPluginLicenseController::class, 'verify']);

    // Update-Pruefung (Plugin fragt: gibt es eine neuere Version?)
    $router->post('/api/v1/wp-plugin/check-update', [WpPluginLicenseController::class, 'checkUpdate']);

    // ZIP-Download mit signiertem Token (10min TTL)
    $router->get('/api/v1/wp-plugin/download', [WpPluginLicenseController::class, 'download']);

    // DS24-Kauf/Refund fuer Plugin-Lizenzen (eigene IPN-URL)
    $router->post('/api/v1/webhooks/digistore24/wp-plugin', [WpPluginLicenseController::class, 'digistoreWebhook']);
    $router->post('/webhooks/digistore24/wp-plugin', [WpPluginLicenseController::class, 'digistoreWebhook']); // Alias
};
