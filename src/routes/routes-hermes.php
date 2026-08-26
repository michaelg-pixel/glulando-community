<?php
/**
 * routes-hermes.php — KI-Agent Hermes v1.0 (26.08.2026)
 *
 * Nur AuthMiddleware. Die Freischaltung wird NICHT ueber eine Rolle geprueft,
 * sondern im Controller ueber member_agent_state — wie beim Autoresponder
 * ueber autoresponder_accounts.
 *
 * Statische Routen stehen vor den Wildcards.
 *
 * Wird in api.php (MEMBER-Block) eingebunden.
 */

use Glulando\Controllers\HermesController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/member/hermes', function ($r) {
        $r->get('/state',   [HermesController::class, 'state']);
        $r->get('/context', [HermesController::class, 'context']);

        $r->post('/answer', [HermesController::class, 'answer']);
        $r->post('/finish', [HermesController::class, 'finish']);
        $r->post('/enable', [HermesController::class, 'enable']);

        // Kein PUT/PATCH: kommt nicht ueberall durch (Proxy, WAF).
        $r->post('/step/{id}/done',  [HermesController::class, 'stepDone']);
        $r->post('/step/{id}/block', [HermesController::class, 'stepBlock']);
    }, [new AuthMiddleware()]);
};
