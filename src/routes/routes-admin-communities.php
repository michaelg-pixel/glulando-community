<?php
/**
 * glulando — Admin Community Routes v1.0
 * Community-Panel rechts auf /admin/home
 */

use Glulando\Controllers\CommunityListController;

return function ($r) {
    // Community-Verwaltung
    $r->get('/communities', [CommunityListController::class, 'list']);
    $r->post('/communities', [CommunityListController::class, 'create']);
    $r->get('/communities/{id}', [CommunityListController::class, 'detail']);
};
