<?php
/**
 * routes-admin-gc-ext.php — Admin Group Coaching Extension Routes
 * 
 * Wird vom Admin-Routes-Loader innerhalb der /api/v1/admin Group registriert
 * (mit Auth + Admin-Role + Feature-Middleware).
 *
 * Aktuell: DELETE-Route für Räume (zusätzlich zu den Routes in routes-admin-engagement.php).
 */

use Glulando\Controllers\GroupCoachingExtController;

return function ($r) {
    $r->delete('/group-coaching/{id}', [GroupCoachingExtController::class, 'adminDelete']);
};
