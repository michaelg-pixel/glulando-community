<?php
/**
 * routes-member-credits-ext.php v1.0
 * Erweiterte Member-Credit-Routes (Deduct + Upload-Costs)
 */

use Glulando\Controllers\MemberCreditController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->post('/credits/deduct', [MemberCreditController::class, 'deduct']);
        $r->get('/credits/upload-costs', [MemberCreditController::class, 'uploadCosts']);
    }, [new AuthMiddleware()]);
};
