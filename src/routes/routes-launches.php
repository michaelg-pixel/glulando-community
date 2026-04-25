<?php
/**
 * glulando — Launches Routes v1.0
 * Eingebunden via routes-admin.php unter /api/v1/admin (AuthMiddleware + admin role).
 */

use Glulando\Controllers\LaunchController;

return function ($r) {
    // Statische Routen VOR Wildcards
    $r->get('/launches',                       [LaunchController::class, 'index']);
    $r->post('/launches',                      [LaunchController::class, 'store']);
    $r->get('/launches/{id}',                  [LaunchController::class, 'show']);
    $r->patch('/launches/{id}',                [LaunchController::class, 'update']);
    $r->delete('/launches/{id}',               [LaunchController::class, 'destroy']);
    $r->post('/launches/{id}/topup',           [LaunchController::class, 'topUpSeats']);
    $r->post('/launches/{id}/test-mail',       [LaunchController::class, 'sendTestMail']);
};
