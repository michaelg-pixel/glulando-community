<?php
/**
 * glulando — Tool Data Routes v1.0
 * Persistente Daten-API fuer generierte Tools
 * Auth Required — wird in api.php geladen
 */

use Glulando\Controllers\ToolDataController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/tool-data', function ($r) {
        // Statische Routes VOR {toolId}
        // (keine statischen Routes noetig aktuell)

        // CRUD pro Tool
        $r->get('/{toolId}/{key}', [ToolDataController::class, 'getKey']);
        $r->get('/{toolId}', [ToolDataController::class, 'getAll']);
        $r->post('/{toolId}', [ToolDataController::class, 'save']);
        $r->delete('/{toolId}/{key}', [ToolDataController::class, 'deleteKey']);
    }, [new AuthMiddleware()]);
};
