<?php
/**
 * glulando.de — WP-Plugin Member Routes v1.0 (21.05.2026)
 *
 * Eingeloggter Kaeufer: eigene Plugin-Lizenzen + Download.
 *   GET /api/v1/my/wp-plugins
 */
use Glulando\Controllers\WpPluginMemberController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/my/wp-plugins', [WpPluginMemberController::class, 'myPlugins']);
    }, [new AuthMiddleware()]);
};
