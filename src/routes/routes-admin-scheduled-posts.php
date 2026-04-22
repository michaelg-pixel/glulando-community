<?php
/**
 * glulando — Admin Scheduled Posts Routes v1.0
 * Bindet den bereits existierenden ScheduledPostController an HTTP-Routes.
 * Tabelle: scheduled_posts | Frontend: admin-community-calendar.js
 * Static routes VOR Wildcards (Router-Konvention).
 */

use Glulando\Controllers\ScheduledPostController;

return function ($r) {
    // Static first
    $r->get('/scheduled-posts',                  [ScheduledPostController::class, 'index']);
    $r->post('/scheduled-posts',                 [ScheduledPostController::class, 'store']);
    $r->get('/scheduled-posts/best-time',        [ScheduledPostController::class, 'bestTime']);

    // Wildcards last
    $r->patch('/scheduled-posts/{id}',           [ScheduledPostController::class, 'update']);
    $r->delete('/scheduled-posts/{id}',          [ScheduledPostController::class, 'destroy']);
    $r->post('/scheduled-posts/{id}/publish',    [ScheduledPostController::class, 'publishNow']);
};
