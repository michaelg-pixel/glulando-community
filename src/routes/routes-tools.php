<?php
/**
 * glulando — Tool Generator Routes v2.0
 * v2.0: + GET /admin/tools/webapps (eigene Communitys des Tenants) und
 *       + PUT /admin/tools/generated/{id}/link-webapp (Tool verschieben oder
 *       in eine andere eigene Community kopieren) via ToolWebappController.
 *       Statische Route /tools/webapps steht vor den {id}-Wildcards.
 * v1.9: + POST /admin/tools/generated/{id}/promote (Tool als Feed-Post) und
 *       + POST /admin/tools/generated/{id}/promote-text (KI-Textvorschlag)
 *       via ToolPromoteController.
 * v1.8: + PUT /admin/tools/generated/{id}/ai-mode (ToolAiModeController) —
 *       schaltet ein Bestands-Tool auf tool_type='ki_powered' um. Ohne diesen
 *       Schalter blieb jedes Tool 'static' und das Regenerieren konnte den
 *       Live-KI-Block nie einbauen.
 * v1.7: + Member POST /api/v1/tools/{id}/redeem-points (ToolSalesController::
 *       redeemWithPoints) — Tool mit Gamification-Punkten freischalten.
 *       Static /my-access bleibt vor den {id}-Wildcards.
 * v1.6: + Public POST /api/v1/tool/{id}/ai (ToolAiController::ask, keine
 *       AuthMiddleware — Token-gated via ?k=/X-Tool-Key). Live-KI nur fuer
 *       bezahlte ki_powered Tools. Laeuft ueber den generischen /api/-
 *       Dispatch in public/index.php (kein Extra-Dispatch-Block noetig).
 *       Singular /tool/ kollidiert nicht mit den /tools/-Routen.
 * v1.5: + Public GET /danke/tool/{id} (DS24 Thank-You-Seite, ohne Auth —
 *       Dispatch-Block in public/index.php v3.46)
 * v1.4: + Tool-Verkauf via DS24 (ToolSalesController):
 *       PUT /admin/tools/generated/{id}/pricing,
 *       GET /tools/my-access, GET /tools/{id}/access, POST /tools/{id}/checkout
 * v1.3: + PUT /admin/tools/generated/{id}/link-space (Space-Zuordnung)
 * v1.2: + GET /api/v1/community/tools (read-only Kachel-Liste fuer Spaces)
 * v1.1: + listCourses, + linkCourse
 */

use Glulando\Controllers\ToolGeneratorController;
use Glulando\Controllers\ToolSalesController;
use Glulando\Controllers\ToolAiController;
use Glulando\Controllers\ToolAiModeController;
use Glulando\Controllers\ToolPromoteController;
use Glulando\Controllers\ToolWebappController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {

    // Public: DS24 Thank-You-Seite nach Tool-Kauf (v1.5, keine Middleware)
    $router->get('/danke/tool/{id}', [ToolSalesController::class, 'thankYou']);

    // Public: Live-KI im bezahlten Tool (v1.6, keine Middleware — Token-gated)
    $router->post('/api/v1/tool/{id}/ai', [ToolAiController::class, 'ask']);

    // Admin Tool Generator
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/tools/courses', [ToolGeneratorController::class, 'listCourses']);
        $r->get('/tools/webapps', [ToolWebappController::class, 'listWebapps']);   // v2.0
        $r->post('/tools/generate', [ToolGeneratorController::class, 'generate']);
        $r->get('/tools/generated', [ToolGeneratorController::class, 'index']);
        $r->get('/tools/generated/{id}', [ToolGeneratorController::class, 'show']);
        $r->post('/tools/generated/{id}/regenerate', [ToolGeneratorController::class, 'regenerate']);
        $r->post('/tools/generated/{id}/promote', [ToolPromoteController::class, 'promote']);           // v1.9
        $r->post('/tools/generated/{id}/promote-text', [ToolPromoteController::class, 'promoteText']);  // v1.9
        $r->put('/tools/generated/{id}/link-course', [ToolGeneratorController::class, 'linkCourse']);
        $r->put('/tools/generated/{id}/link-space', [ToolGeneratorController::class, 'linkSpace']);
        $r->put('/tools/generated/{id}/link-webapp', [ToolWebappController::class, 'assign']);          // v2.0
        $r->put('/tools/generated/{id}/pricing', [ToolSalesController::class, 'setPricing']);
        $r->put('/tools/generated/{id}/ai-mode', [ToolAiModeController::class, 'setMode']); // v1.8
        $r->delete('/tools/generated/{id}', [ToolGeneratorController::class, 'delete']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // Member Tool Generator + Verkauf
    $router->group('/api/v1', function ($r) {
        $r->post('/tools/generate', [ToolGeneratorController::class, 'generate']);
        $r->get('/tools/generated', [ToolGeneratorController::class, 'index']);
        $r->get('/tools/generated/{id}', [ToolGeneratorController::class, 'show']);
        $r->post('/tools/generated/{id}/regenerate', [ToolGeneratorController::class, 'regenerate']);
        $r->delete('/tools/generated/{id}', [ToolGeneratorController::class, 'delete']);

        // Tool-Verkauf (v1.4) — statische Routen VOR {id}-Wildcards
        $r->get('/tools/my-access', [ToolSalesController::class, 'myAccess']);
        $r->get('/tools/{id}/access', [ToolSalesController::class, 'access']);
        $r->post('/tools/{id}/checkout', [ToolSalesController::class, 'checkout']);
        $r->post('/tools/{id}/redeem-points', [ToolSalesController::class, 'redeemWithPoints']); // v1.7

        // Read-only Tool-Kacheln fuer Community-Spaces (alle eingeloggten Mitglieder)
        $r->get('/community/tools', [ToolGeneratorController::class, 'communityTools']);
    }, [new AuthMiddleware()]);
};
