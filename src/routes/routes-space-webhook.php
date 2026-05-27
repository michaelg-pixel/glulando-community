<?php
/**
 * glulando — Space Digistore24 Webhook Route v1.1
 *
 * Empfaengt die DS24-IPN fuer kostenpflichtige Spaces.
 *
 * v1.1 27.05.2026: Primaerer Endpoint jetzt /api/webhooks/digistore24/space —
 *   konsistent mit den uebrigen DS24-Webhooks (.../digistore24/member,
 *   .../digistore24/features). Behebt den "fehlende 24"-Bug im
 *   "Space bearbeiten"-Modal. Die alten /digistore-Pfade bleiben als
 *   Alias erhalten (Rueckwaertskompatibilitaet fuer bereits bei DS24
 *   hinterlegte Produkte). KEINE Kollision mit dem Plattform-Plan-Webhook
 *   (/api/webhooks/digistore24, BillingController), da eigener Subpfad.
 *
 * Public (kein Auth) — DS24 ruft serverseitig auf.
 */
use Glulando\Controllers\SpaceDigistoreController;

return function ($router) {
    // Primaer (neu, konsistent mit member/features)
    $router->post('/api/webhooks/digistore24/space',    [SpaceDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/space', [SpaceDigistoreController::class, 'webhook']);

    // Alias (Rueckwaertskompatibilitaet — bereits konfigurierte Produkte)
    $router->post('/api/webhooks/digistore', [SpaceDigistoreController::class, 'webhook']);
    $router->post('/webhooks/digistore',     [SpaceDigistoreController::class, 'webhook']);
};
