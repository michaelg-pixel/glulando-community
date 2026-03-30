<?php
/**
 * glulando — Admin Community Routes v1.2
 * v1.2: + DELETE /communities/{id}
 * v1.1: + POST /switch-context
 */

use Glulando\Controllers\CommunityListController;

return function ($r) {
    // Context-Switch (MUSS vor /{id} stehen!)
    $r->post('/switch-context', [CommunityListController::class, 'switchContext']);

    // Community-Verwaltung
    $r->get('/communities', [CommunityListController::class, 'list']);
    $r->post('/communities', [CommunityListController::class, 'create']);
    $r->get('/communities/{id}', [CommunityListController::class, 'detail']);
    $r->delete('/communities/{id}', [CommunityListController::class, 'delete']);
};
