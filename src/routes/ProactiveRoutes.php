<?php
/**
 * Proactive Agent Routes — registriert via routes-member.php include
 * Standalone-File damit routes-member.php nicht angefasst werden muss.
 */

namespace Glulando\Routes;

use Glulando\Controllers\ProactiveAgentController;

class ProactiveRoutes
{
    public static function register($router): void
    {
        $router->get('/api/v1/agent/proactive/pending', [ProactiveAgentController::class, 'pending']);
        $router->post('/api/v1/agent/proactive/{id}/delivered', [ProactiveAgentController::class, 'delivered']);
        $router->post('/api/v1/agent/proactive/trigger', [ProactiveAgentController::class, 'triggerFromClient']);
    }
}
