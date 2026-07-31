<?php
/**
 * glulando — Ernaehrungs-Journal Routes v1.0
 * Member-Endpoints (Auth). Erweiterung des Erfolgs-Tagebuchs; schreibt in
 * diary_entries (meals, water_ml, nutrition_ai).
 *
 * Statische Pfade vor Wildcards — hier ausschliesslich statische Pfade,
 * keine Kollision mit routes-diary.php (anderer Praefix).
 */

use Glulando\Controllers\NutritionController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/nutrition/status',     [NutritionController::class, 'status']);
        $r->get('/nutrition/week',       [NutritionController::class, 'week']);
        $r->post('/nutrition/consent',   [NutritionController::class, 'consent']);
        $r->post('/nutrition/entry',     [NutritionController::class, 'entry']);
        $r->delete('/nutrition/data',    [NutritionController::class, 'deleteData']);
    }, [new AuthMiddleware()]);
};
