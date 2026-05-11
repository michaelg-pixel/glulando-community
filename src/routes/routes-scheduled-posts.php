<?php
/**
 * glulando — Scheduled Posts Routes v1.2
 * v1.2: + DELETE /scheduled-posts/bulk (KI-Seeding-Massendelete; statische Route VOR {id})
 * v1.1: + Post-Analytics (Top-Posts + KI-Wiederholung)
 * v1.0: Verbindet Frontend admin-community-calendar.js mit ScheduledPostController.
 * Eingebunden via routes-admin.php unter /api/v1/admin mit AuthMiddleware + RoleMiddleware::admin + FeatureMiddleware.
 */

use Glulando\Controllers\ScheduledPostController;
use Glulando\Controllers\PostAnalyticsController;

return function ($r) {
    // Statische Routen VOR Wildcards!
    $r->get('/scheduled-posts/best-time',     [ScheduledPostController::class, 'bestTime']);
    $r->delete('/scheduled-posts/bulk',       [ScheduledPostController::class, 'bulkDeleteSeed']);  // v1.2
    $r->get('/scheduled-posts',               [ScheduledPostController::class, 'index']);
    $r->post('/scheduled-posts',              [ScheduledPostController::class, 'store']);
    $r->patch('/scheduled-posts/{id}',        [ScheduledPostController::class, 'update']);
    $r->delete('/scheduled-posts/{id}',       [ScheduledPostController::class, 'destroy']);
    $r->post('/scheduled-posts/{id}/publish', [ScheduledPostController::class, 'publishNow']);

    // Post-Analytics (Top-Posts + KI-Wiederholung) - v1.1
    $r->get('/post-analytics',                [PostAnalyticsController::class, 'index']);
    $r->post('/post-analytics/{id}/repeat',   [PostAnalyticsController::class, 'repeat']);
};
