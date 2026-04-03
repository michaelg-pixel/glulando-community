<?php
/**
 * routes-gc-autopilot.php — KI-Autopilot für Gruppencoaching
 * FIX 03.04.2026: String-Format "$gc@method" durch [Class::class, 'method'] ersetzt
 */

use Glulando\Controllers\GroupCoachingAutopilotController;

return function (\Glulando\Core\Router $router) {
    $router->get('/admin/gc-autopilot',                         [GroupCoachingAutopilotController::class, 'getStatus']);
    $router->post('/admin/gc-autopilot/toggle',                 [GroupCoachingAutopilotController::class, 'toggle']);
    $router->post('/admin/gc-autopilot/generate',               [GroupCoachingAutopilotController::class, 'generateProposal']);
    $router->post('/admin/gc-autopilot/proposals/{id}/approve', [GroupCoachingAutopilotController::class, 'approveProposal']);
    $router->post('/admin/gc-autopilot/proposals/{id}/reject',  [GroupCoachingAutopilotController::class, 'rejectProposal']);
};
