<?php
/**
 * glulando.de — AI Selling Compliance Routes v1.2 (Lite)
 *
 * Admin:
 *   GET  /api/v1/admin/compliance/ai-selling           Status + History
 *   POST /api/v1/admin/compliance/ai-selling           Toggle setzen + Audit-Log
 *   GET  /api/v1/admin/legal/cookie-banner             Cookie-Banner-Config laden
 *   POST /api/v1/admin/legal/cookie-banner             Cookie-Banner-Config speichern
 *
 * SuperAdmin:
 *   GET  /api/v1/superadmin/tenants/{id}/compliance/ai-selling  Audit-Trail je Tenant
 *
 * v1.2 02.07.2026: + Cookie-Banner Admin-Routen (CookieBannerController).
 */

use Glulando\Controllers\AiSellingComplianceController;
use Glulando\Controllers\CookieBannerController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Admin (eigener Tenant)
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/compliance/ai-selling',  [AiSellingComplianceController::class, 'getStatus']);
        $r->post('/compliance/ai-selling', [AiSellingComplianceController::class, 'setStatus']);
        $r->get('/legal/cookie-banner',    [CookieBannerController::class, 'get']);
        $r->post('/legal/cookie-banner',   [CookieBannerController::class, 'save']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // SuperAdmin — per Tenant-ID (resolved im Controller zu Webapp-ID)
    $router->group('/api/v1/superadmin', function ($r) {
        $r->get('/tenants/{id}/compliance/ai-selling',
                [AiSellingComplianceController::class, 'superadminAuditLog']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
