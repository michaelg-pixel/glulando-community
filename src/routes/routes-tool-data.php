<?php
/**
 * glulando — Tool Data Routes v1.1
 * v1.1: + POST /{toolId}/{key} fuer direktes Key-Save (Tool-HTML-Kompatibilitaet)
 */

use Glulando\Controllers\ToolDataController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/tool-data', function ($r) {
        // GET
        $r->get('/{toolId}/{key}', [ToolDataController::class, 'getKey']);
        $r->get('/{toolId}', [ToolDataController::class, 'getAll']);

        // POST — v1.1: /{toolId}/{key} VOR /{toolId} (spezifischer zuerst)
        $r->post('/{toolId}/{key}', [ToolDataController::class, 'saveByKey']);
        $r->post('/{toolId}', [ToolDataController::class, 'save']);

        // DELETE
        $r->delete('/{toolId}/{key}', [ToolDataController::class, 'deleteKey']);
    }, [new AuthMiddleware()]);
};
