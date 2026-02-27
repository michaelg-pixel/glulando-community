<?php
/**
 * glulando.de — Route Definitions
 * REST API v1
 */

use Glulando\Core\Router;
use Glulando\Controllers\AuthController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\CorsMiddleware;

return function (Router $router) {

    // ─── Auth (öffentlich) ──────────────────────────────────
    $router->post('/api/v1/auth/register', [AuthController::class, 'register']);
    $router->post('/api/v1/auth/login',    [AuthController::class, 'login']);
    $router->post('/api/v1/auth/logout',   [AuthController::class, 'logout']);
    $router->post('/api/v1/auth/refresh',  [AuthController::class, 'refresh']);

    // ─── Geschützte API Routes ──────────────────────────────
    $router->group('/api/v1', function ($r) {

        // Users
        $r->get('/users/me',        [AuthController::class, 'me']);
        $r->patch('/users/me',      [AuthController::class, 'updateMe']);

        // Posts (Community Feed) — Platzhalter
        // $r->get('/posts',          [PostController::class, 'index']);
        // $r->post('/posts',         [PostController::class, 'store']);

        // WebApps — Platzhalter
        // $r->get('/webapps',        [WebAppController::class, 'index']);
        // $r->post('/webapps',       [WebAppController::class, 'store']);

        // Credits — Platzhalter
        // $r->get('/credits',        [CreditController::class, 'balance']);

    }, [new AuthMiddleware()]);

    // ─── Health Check ───────────────────────────────────────
    $router->get('/api/health', function () {
        \Glulando\Core\Response::success([
            'status'  => 'ok',
            'version' => '1.0.0',
            'time'    => date('c'),
        ]);
    });
};
