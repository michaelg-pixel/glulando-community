<?php
/**
 * glulando.de — Feature Thanks Routes v1.0
 *
 * Oeffentliche DS24-Dankesseite pro Plattform-Feature.
 * URL: https://glulando.de/danke/feature/{feature_key}
 *
 * Keine Auth-Middleware - oeffentlich (DS24 leitet hier hin nach Kauf).
 */
use Glulando\Controllers\FeatureThankYouController;

return function ($router) {
    $router->get('/danke/feature/{feature_key}', [FeatureThankYouController::class, 'show']);
};
