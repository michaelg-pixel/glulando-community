<?php
/**
 * glulando — Erfolgs-Tagebuch Routes v1.1
 * v1.1: + POST /diary/share (Erfolg in Wins-Space/Feed teilen).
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
        $r->post('/diary/share',        [DiaryController::class, 'share']);
    }, [new AuthMiddleware()]);
};
