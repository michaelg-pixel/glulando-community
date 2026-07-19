<?php
/**
 * glulando — Fridge-Scan Routes v1.0 (19.07.2026)
 * Kuehlschrank-Check (Vision-KI, Ampel, Tageslimit).
 * Statische Route /fridge-scan/status VOR POST /fridge-scan.
 */

use Glulando\Controllers\FridgeScanController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/fridge-scan/status', [FridgeScanController::class, 'status']);
        $r->post('/fridge-scan', [FridgeScanController::class, 'scan']);
    }, [new AuthMiddleware()]);
};
