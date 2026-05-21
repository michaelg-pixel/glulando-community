<?php
/**
 * glulando — Space Digistore24 Webhook Route v1.0
 *
 * Empfaengt die DS24-IPN fuer kostenpflichtige Spaces.
 * URL exakt wie im "Space bearbeiten"-Modal angezeigt:
 *   https://glulando.de/api/webhooks/digistore
 *
 * Public (kein Auth) — DS24 ruft serverseitig auf.
 */
use Glulando\Controllers\SpaceDigistoreController;

return function ($router) {
    $router->post('/api/webhooks/digistore', [SpaceDigistoreController::class, 'webhook']);
    $router->post('/webhooks/digistore',     [SpaceDigistoreController::class, 'webhook']); // alias
};
