<?php
/**
 * glulando.de — AI Selling Compliance Routes v1.0 (Lite)
 *
 * Admin:
 *   GET  /api/v1/admin/compliance/ai-selling           Status + History
 *   POST /api/v1/admin/compliance/ai-selling           Toggle setzen + Audit-Log
 *
 * SuperAdmin:
 *   GET  /api/v1/superadmin/compliance/{wid}/ai-selling Audit-Trail je Tenant
 */

use Glulando\Controllers\AiSellingComplianceController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Admin (eigener Tenant)
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/compliance/ai-selling',  [AiSellingComplianceController::class, 'getStatus']);
        $r->post('/compliance/ai-selling', [AiSellingComplianceController::class, 'setStatus']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // SuperAdmin (alle Tenants einsehbar)
    $router->group('/api/v1/superadmin', function ($r) {
        $r->get('/compliance/{wid}/ai-selling', [AiSellingComplianceController::class, 'superadminAuditLog']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
