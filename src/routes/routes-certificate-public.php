<?php
/**
 * glulando.de — Certificate Public Route v1.0
 *
 * Oeffentliche Print-View fuer ausgestellte Zertifikate.
 * URL: https://{subdomain}.glulando.de/zertifikat/{certificate_number}
 *
 * Keine Auth-Middleware - oeffentlich teilbar (Zertifikatsnummer schwer zu raten).
 */
use Glulando\Controllers\CourseCertificateController;

return function ($router) {
    $router->get('/zertifikat/{number}', [CourseCertificateController::class, 'showHtml']);
};
