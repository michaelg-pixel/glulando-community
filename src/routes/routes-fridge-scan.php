<?php
/**
 * glulando — Fridge-Scan Routes v1.1 (19.07.2026)
 * v1.1: + POST /fridge-scan/checkout (DS24-Kauf = unbegrenzt).
 * Kuehlschrank-Check (Vision-KI, Ampel, 3 Gratis-Scans gesamt, dann Paywall).
 * Statische Routen VOR dem POST-Scan.
 */

use Glulando\Controllers\FridgeScanController;
use Glulando\Controllers\FridgeScanSalesController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/fridge-scan/status', [FridgeScanController::class, 'status']);
        $r->post('/fridge-scan/checkout', [FridgeScanSalesController::class, 'checkout']);
        $r->post('/fridge-scan', [FridgeScanController::class, 'scan']);
    }, [new AuthMiddleware()]);
};
