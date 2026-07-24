<?php
/**
 * glulando — Feed-Takeover Routes
 * 7-Tage-Pin ganz oben im Feed (Top-Belohnung, 5.000 P).
 *
 * WICHTIG: /me/takeover-status VOR /posts/{id}/takeover registrieren
 * ist hier nicht noetig (verschiedene Praefixe), aber die Reihenfolge
 * bleibt bewusst statisch-zuerst, damit das Muster konsistent ist.
 */

use Glulando\Controllers\FeedTakeoverController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/me/takeover-status',     [FeedTakeoverController::class, 'status']);
        $r->post('/posts/{id}/takeover',   [FeedTakeoverController::class, 'apply']);
    }, [new AuthMiddleware()]);

    // Public Cron-Endpoint (mit Secret)
    $router->get('/api/v1/cron/takeover-cleanup', [FeedTakeoverController::class, 'cleanup']);
};
