<?php
/**
 * routes-gc-autopilot.php — KI-Autopilot für Gruppencoaching
 */
return function (\Glulando\Core\Router $router) {
    $gc = 'GroupCoachingAutopilotController';

    $router->get('/admin/gc-autopilot',                        "$gc@getStatus");
    $router->post('/admin/gc-autopilot/toggle',                "$gc@toggle");
    $router->post('/admin/gc-autopilot/generate',              "$gc@generateProposal");
    $router->post('/admin/gc-autopilot/proposals/{id}/approve',"$gc@approveProposal");
    $router->post('/admin/gc-autopilot/proposals/{id}/reject', "$gc@rejectProposal");
};
