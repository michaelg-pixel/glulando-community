<?php
/**
 * glulando.de — Platform Support Routes v1.0 (Lite)
 *
 * Admin-Käufer ↔ SuperAdmin Michael Support-Tickets (KI-First, Eskalation an SA).
 *
 * POST /api/v1/admin/platform-support/tickets             → Ticket erstellen
 * GET  /api/v1/admin/platform-support/tickets             → eigene Tickets
 * GET  /api/v1/admin/platform-support/tickets/{id}        → Detail + Verlauf
 * POST /api/v1/admin/platform-support/tickets/{id}/messages → Antwort schreiben
 * POST /api/v1/admin/platform-support/tickets/{id}/close  → Ticket schließen
 */

use Glulando\Controllers\PlatformSupportController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->post('/platform-support/tickets',                  [PlatformSupportController::class, 'createTicket']);
        $r->get ('/platform-support/tickets',                  [PlatformSupportController::class, 'myTickets']);
        $r->get ('/platform-support/tickets/{id}',             [PlatformSupportController::class, 'showTicket']);
        $r->post('/platform-support/tickets/{id}/messages',    [PlatformSupportController::class, 'sendMessage']);
        $r->post('/platform-support/tickets/{id}/close',       [PlatformSupportController::class, 'closeTicket']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
