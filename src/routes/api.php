<?php
/**
 * glulando.de — Route Definitions
 * REST API v1
 */

use Glulando\Core\Router;
use Glulando\Controllers\AuthController;
use Glulando\Controllers\UserController;
use Glulando\Controllers\WebAppController;
use Glulando\Controllers\FeatureController;
use Glulando\Controllers\AdminController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function (Router $router) {

    // ─── Auth (öffentlich) ──────────────────────────────────
    $router->post('/api/v1/auth/register', [AuthController::class, 'register']);
    $router->post('/api/v1/auth/login',    [AuthController::class, 'login']);
    $router->post('/api/v1/auth/logout',   [AuthController::class, 'logout']);
    $router->post('/api/v1/auth/refresh',  [AuthController::class, 'refresh']);

    // ─── Geschützte API Routes ──────────────────────────────
    $router->group('/api/v1', function ($r) {

        // User Profil
        $r->get('/users/me',           [AuthController::class, 'me']);
        $r->patch('/users/me',         [AuthController::class, 'updateMe']);

        // User-Verwaltung (Admin-Check im Controller)
        $r->get('/users',              [UserController::class, 'index']);
        $r->get('/users/{id}',         [UserController::class, 'show']);
        $r->patch('/users/{id}',       [UserController::class, 'update']);
        $r->delete('/users/{id}',      [UserController::class, 'delete']);
        $r->get('/users/{id}/credits', [UserController::class, 'credits']);

        // WebApp-Info
        $r->get('/webapp',             [WebAppController::class, 'current']);
        $r->patch('/webapp',           [WebAppController::class, 'update']);
        $r->get('/webapp/stats',       [WebAppController::class, 'stats']);

        // Feature Flags
        $r->get('/features',           [FeatureController::class, 'index']);

    }, [new AuthMiddleware()]);

    // ─── Admin Routes ───────────────────────────────────────
    $router->group('/api/v1/admin', function ($r) {

        // Tenant-Verwaltung
        $r->get('/tenants',            [AdminController::class, 'tenants']);
        $r->get('/tenants/{id}',       [AdminController::class, 'tenant']);
        $r->patch('/tenants/{id}',     [AdminController::class, 'updateTenant']);

        // Platform-Statistiken
        $r->get('/stats',             [AdminController::class, 'platformStats']);

    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // ─── Health Check ───────────────────────────────────────
    $router->get('/api/health', function () {
        \Glulando\Core\Response::success([
            'status'  => 'ok',
            'version' => '1.0.0',
            'time'    => date('c'),
            'tenant'  => $GLOBALS['tenant_id'] ?? null,
        ]);
    });

    // ─── Platform Info (öffentlich) ─────────────────────────
    $router->get('/api/v1/platform/info', function () {
        $db = \Glulando\Core\Database::getInstance();

        $settings = $db->query(
            "SELECT setting_key, setting_value FROM platform_settings 
             WHERE setting_key IN ('platform_version', 'maintenance_mode', 'signup_credits')"
        );

        $info = [];
        foreach ($settings as $s) {
            $info[$s->setting_key] = $s->setting_value;
        }

        \Glulando\Core\Response::success([
            'platform'       => 'glulando',
            'version'        => $info['platform_version'] ?? '1.0.0',
            'maintenance'    => ($info['maintenance_mode'] ?? 'false') === 'true',
            'signup_credits' => (int) ($info['signup_credits'] ?? 10),
        ]);
    });
};
