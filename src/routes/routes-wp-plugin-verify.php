<?php
/**
 * glulando.de — WP-Plugin License Verify Routes v1.4 (06.08.2026)
 *
 * v1.4: + POST /api/v1/wp-plugin/update-check — WordPress-nativer
 *        Update-Checker. Liefert Versionsinfo oeffentlich, die Paket-URL
 *        aber nur bei gueltiger, nicht abgelaufener Lizenz.
 * v1.3: FIX — Routen mit vollem /api/v1-Praefix registriert. Der Router
 *        matcht den kompletten Pfad (kein Auto-Praefix). Vorher waren die
 *        Pfade bare (/wp-plugin/...) registriert -> Aufrufe auf
 *        /api/v1/wp-plugin/... lieferten "Route not found" (404).
 *        Betrifft verify, trial UND den lizenzgebundenen Download-Link,
 *        der genau diese /api/v1-URL erzeugt.
 * v1.2: + GET /wp-plugin/download/{id}?k={license_key} (lizenzgebundener
 *        .zip-Download, nutzbar in Community-UI UND E-Mail-Links).
 * v1.1: + POST /wp-plugin/trial (public Trial-Request mit Rate-Limit)
 * v1.0: POST /wp-plugin/verify
 *
 * Keine Auth — direkt von WP-Plugins / Public-Landingpages aufrufbar.
 * Sicherheit beim Download: gueltiger, aktiver Lizenz-Schluessel erforderlich.
 */
use Glulando\Controllers\WpPluginLicenseController;
use Glulando\Controllers\WpPluginTrialController;
use Glulando\Controllers\WpPluginUpdateController;
use Glulando\Controllers\WpPluginZipController;

return function ($router) {
    $router->post('/api/v1/wp-plugin/verify',          [WpPluginLicenseController::class, 'verify']);
    $router->post('/api/v1/wp-plugin/update-check',    [WpPluginUpdateController::class,  'check']);
    $router->post('/api/v1/wp-plugin/trial',           [WpPluginTrialController::class,   'publicRequest']);
    $router->get('/api/v1/wp-plugin/download/{id}',    [WpPluginZipController::class,     'download']);
};
