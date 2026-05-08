<?php
/**
 * routes-admin-widgets.php — Admin Widget CRUD v1.0
 * Eingebunden via routes-admin.php
 */

use Glulando\Controllers\CommunityWidgetController;

return function ($r) {
    // Static routes BEFORE wildcards
    $r->get('/community/widgets/catalog', [CommunityWidgetController::class, 'catalog']);
    $r->get('/community/widgets', [CommunityWidgetController::class, 'adminList']);
    $r->post('/community/widgets', [CommunityWidgetController::class, 'adminCreate']);
    $r->patch('/community/widgets/{id}', [CommunityWidgetController::class, 'adminUpdate']);
    $r->delete('/community/widgets/{id}', [CommunityWidgetController::class, 'adminDelete']);
};
