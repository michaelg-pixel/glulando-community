<?php
/**
 * glulando — Admin Community Routes v1.5
 * v1.5: + GET /communities/bulk-avatar-status
 * v1.4: + POST /communities/bulk-generate + POST /communities/bulk-create (SuperAdmin KI-Generator)
 * v1.3: + PUT /communities/{id}/visibility
 * v1.2: + DELETE /communities/{id}
 * v1.1: + POST /switch-context
 */

use Glulando\Controllers\CommunityListController;
use Glulando\Controllers\CommunityBulkController;

return function ($r) {
    // Context-Switch (MUSS vor /{id} stehen!)
    $r->post('/switch-context', [CommunityListController::class, 'switchContext']);

    // Community-Verwaltung
    $r->get('/communities', [CommunityListController::class, 'list']);
    $r->post('/communities', [CommunityListController::class, 'create']);

    // KI Bulk-Generator (MUSS vor /communities/{id} stehen — Static vor Wildcard!)
    $r->post('/communities/bulk-generate', [CommunityBulkController::class, 'bulkGenerate']);
    $r->post('/communities/bulk-create', [CommunityBulkController::class, 'bulkCreate']);
    $r->get('/communities/bulk-avatar-status', [CommunityBulkController::class, 'avatarStatus']);

    // Detail + Actions
    $r->get('/communities/{id}', [CommunityListController::class, 'detail']);
    $r->put('/communities/{id}/visibility', [CommunityListController::class, 'updateVisibility']);
    $r->delete('/communities/{id}', [CommunityListController::class, 'delete']);
};
