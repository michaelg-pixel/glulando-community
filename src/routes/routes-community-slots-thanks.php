<?php
/**
 * glulando.de — Community Slots Thanks Routes v1.0
 *
 * Oeffentliche DS24-Dankesseite nach Kauf eines Community-Slot-Pakets.
 * URL: https://glulando.de/danke/slots/{pack}
 *
 * Pack-Keys: 3, 5, 10 (entsprechen DS24-Produkten 690165, 690166, 690168).
 *
 * Keine Auth-Middleware — oeffentlich (DS24 leitet hier hin nach Kauf).
 */
use Glulando\Controllers\CommunitySlotsThankYouController;

return function ($router) {
    $router->get('/danke/slots/{pack}', [CommunitySlotsThankYouController::class, 'show']);
};
