<?php
/**
 * glulando.de — Member Audit PDF Routes v1.0
 * GET /admin/members/{id}/audit-pdf — printbare HTML-Seite (DSGVO-Nachweis)
 * Auth via Query-Token: ?token=<jwt> (window.open kann keine Header setzen)
 */

use Glulando\Controllers\MemberAuditController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/members/{id}/audit-pdf', [MemberAuditController::class, 'auditPdf']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
