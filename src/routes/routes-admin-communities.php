<?php
/**
 * glulando — Admin Community Routes v1.1
 * v1.1: + POST /switch-context (Community wechseln)
 */

use Glulando\Controllers\CommunityListController;

return function ($r) {
    // Context-Switch (MUSS vor /{id} stehen!)
    $r->post('/switch-context', [CommunityListController::class, 'switchContext']);

    // Community-Verwaltung
    $r->get('/communities', [CommunityListController::class, 'list']);
    $r->post('/communities', [CommunityListController::class, 'create']);
    $r->get('/communities/{id}', [CommunityListController::class, 'detail']);
};
