<?php
/**
 * glulando.de — Fridge Thanks Route v1.0 (23.07.2026)
 *
 * Oeffentliche DS24-Dankesseite nach Kauf des Kuehlschrank-Checks.
 * URL: https://glulando.de/danke/kuehlschrank-check
 * Keine Auth — DS24 leitet hierhin weiter.
 */
use Glulando\Controllers\FridgeScanThankYouController;

return function ($router) {
    $router->get('/danke/kuehlschrank-check', [FridgeScanThankYouController::class, 'show']);
};
