<?php
/**
 * glulando — Erfolgs-Tagebuch Routes v1.0
 * Member-Endpoints (Auth): Check-in, Status, Eintraege, Wochen-Rueckblick.
 */

use Glulando\Controllers\DiaryController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/diary/status',        [DiaryController::class, 'status']);
        $r->get('/diary/entries',       [DiaryController::class, 'entries']);
        $r->get('/diary/week-summary',  [DiaryController::class, 'weekSummary']);
        $r->post('/diary/checkin',      [DiaryController::class, 'checkin']);
    }, [new AuthMiddleware()]);
};
