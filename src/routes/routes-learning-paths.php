<?php
/**
 * glulando.de — Routes: AI Learning Paths v1.0
 */

use Glulando\Controllers\LearningPathController;

return function (\Glulando\Core\Router $router) {
    // Member: Lernpfade
    $router->get('/learning-paths', [LearningPathController::class, 'index']);
    $router->get('/learning-paths/next-step', [LearningPathController::class, 'nextStep']);
    $router->get('/learning-paths/settings', [LearningPathController::class, 'getSettings']);
    $router->post('/learning-paths/settings', [LearningPathController::class, 'saveSettings']);
    $router->get('/learning-paths/{id}', [LearningPathController::class, 'show']);
    $router->post('/learning-paths/{id}/purchase', [LearningPathController::class, 'purchase']);
    $router->post('/learning-paths/{id}/complete-video', [LearningPathController::class, 'completeVideo']);
};
