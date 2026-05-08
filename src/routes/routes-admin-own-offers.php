<?php
/**
 * glulando.de — Admin Own Offers Routes v1.0 (Lite)
 *
 * GET    /admin/own-offers          — Liste eigener Angebote
 * POST   /admin/own-offers          — Neu anlegen
 * PATCH  /admin/own-offers/{id}     — Aktualisieren
 * DELETE /admin/own-offers/{id}     — Loeschen
 */

use Glulando\Controllers\AdminOwnOffersController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/own-offers',         [AdminOwnOffersController::class, 'list']);
        $r->post('/own-offers',        [AdminOwnOffersController::class, 'create']);
        $r->patch('/own-offers/{id}',  [AdminOwnOffersController::class, 'update']);
        $r->delete('/own-offers/{id}', [AdminOwnOffersController::class, 'delete']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
