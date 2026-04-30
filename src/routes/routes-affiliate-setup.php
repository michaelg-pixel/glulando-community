<?php
/**
 * Routes: Affiliate-Setup (LITE) — 30.04.2026
 * Admin-Eingabe fuer DS24-Affiliate-ID + Nische der Community.
 */

use Glulando\Controllers\AffiliateSetupController;
use Glulando\Middleware\AuthMiddleware;

return function (\Glulando\Core\Router $router) {
    $router->group('/api/v1', function ($r) {
        $c = new AffiliateSetupController();
        $r->get('/admin/affiliate/setup',   [$c, 'get']);
        $r->patch('/admin/affiliate/setup', [$c, 'update']);
    }, [new AuthMiddleware()]);
};
