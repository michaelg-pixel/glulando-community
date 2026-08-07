<?php
/**
 * glulando.de — Magic Link Routes v1.0
 * Public (kein Auth) — passwortloser Zugang fuer Member:
 *   POST /api/v1/auth/magic         — Link anfordern (Signup + Login in einem)
 *   POST /api/v1/auth/magic/verify  — Token oder 6-stelligen Code einloesen
 *
 * Statische Pfade, keine Wildcards -> keine Kollision mit bestehenden
 * /api/v1/auth/*-Routen. Der Passwort-Login bleibt unveraendert bestehen.
 */

use Glulando\Controllers\MagicLinkController;

return function ($router) {
    $router->post('/api/v1/auth/magic', [MagicLinkController::class, 'request']);
    $router->post('/api/v1/auth/magic/verify', [MagicLinkController::class, 'verify']);
};
