<?php
/**
 * glulando — Community Challenge Routes v1.0
 * Challenge-Countdown fuer den Feed
 */

use Glulando\Controllers\ChallengeCountdownController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/community/challenges/active', [ChallengeCountdownController::class, 'active']);
    }, [new AuthMiddleware()]);
};
