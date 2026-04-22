<?php
/**
 * glulando — Scheduled Posts Routes v1.0
 * Verbindet Frontend admin-community-calendar.js mit ScheduledPostController.
 * Eingebunden via routes-admin.php unter /api/v1/admin mit AuthMiddleware + RoleMiddleware::admin + FeatureMiddleware.
 */

use Glulando\Controllers\ScheduledPostController;

return function ($r) {
    // Statische Routen VOR Wildcards!
    $r->get('/scheduled-posts/best-time',     [ScheduledPostController::class, 'bestTime']);
    $r->get('/scheduled-posts',               [ScheduledPostController::class, 'index']);
    $r->post('/scheduled-posts',              [ScheduledPostController::class, 'store']);
    $r->patch('/scheduled-posts/{id}',        [ScheduledPostController::class, 'update']);
    $r->delete('/scheduled-posts/{id}',       [ScheduledPostController::class, 'destroy']);
    $r->post('/scheduled-posts/{id}/publish', [ScheduledPostController::class, 'publishNow']);
};
