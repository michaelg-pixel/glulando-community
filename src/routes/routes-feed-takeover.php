<?php
/**
 * glulando — Feed-Takeover + Namens-Highlight Routes
 *
 * Beide gehoeren zu den beiden Top-Belohnungen (5.000 P / 3.000 P) und
 * teilen sich diese Datei, damit nicht fuer jede Belohnung eine eigene
 * Route-Datei entsteht.
 *
 * WICHTIG: statische Routen (/me/..., /name-highlights) stehen VOR den
 * Wildcard-Routen (/posts/{id}/...), damit sie nicht vom Router
 * verschluckt werden.
 */

use Glulando\Controllers\FeedTakeoverController;
use Glulando\Controllers\NameHighlightController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        // --- statisch zuerst ---
        $r->get('/me/takeover-status',   [FeedTakeoverController::class, 'status']);
        $r->get('/name-highlights',      [NameHighlightController::class, 'batch']);

        // --- danach Wildcards ---
        $r->post('/posts/{id}/takeover', [FeedTakeoverController::class, 'apply']);
    }, [new AuthMiddleware()]);

    // Public Cron-Endpoint (mit Secret)
    $router->get('/api/v1/cron/takeover-cleanup', [FeedTakeoverController::class, 'cleanup']);
};
