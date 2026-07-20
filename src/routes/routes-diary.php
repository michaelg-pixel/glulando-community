<?php
/**
 * glulando — Erfolgs-Tagebuch Routes v1.2
 * v1.2: + POST /diary/goal (Ziel setzen/aendern).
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
        $r->post('/diary/goal',         [DiaryController::class, 'saveGoal']);
    }, [new AuthMiddleware()]);
};
