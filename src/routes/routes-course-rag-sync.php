<?php
/**
 * glulando — Knowledge Base Routes v1.2
 * v1.2 (05.07.2026): Course-RAG-Sync-Routen ENTFERNT — CourseRagSyncController
 *      existiert nicht im Repo (haette bei Dispatch 500 geworfen). File wird
 *      jetzt via api.php v10.33 geladen (war vorher NIE registriert -> 404).
 * v1.1 (03.07.2026): + KI-Wissensbasis Admin-Routen (/admin/knowledge/*)
 *      via RagAdminController. Statische Pfade VOR {id}-Wildcards.
 *
 * GET    /api/v1/admin/knowledge              — Quellen + Settings + Stats
 * POST   /api/v1/admin/knowledge/text         — Text ingestieren
 * POST   /api/v1/admin/knowledge/url          — URL ingestieren
 * PATCH  /api/v1/admin/knowledge/settings     — rag_enabled togglen
 * POST   /api/v1/admin/knowledge/{id}/reindex — Quelle neu embedden
 * DELETE /api/v1/admin/knowledge/{id}         — Quelle loeschen
 */

use Glulando\Controllers\RagAdminController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        // Statische Pfade VOR {id}-Wildcards
        $r->get('/knowledge',                  [RagAdminController::class, 'list']);
        $r->post('/knowledge/text',            [RagAdminController::class, 'ingestText']);
        $r->post('/knowledge/url',             [RagAdminController::class, 'ingestUrl']);
        $r->patch('/knowledge/settings',       [RagAdminController::class, 'saveSettings']);
        $r->post('/knowledge/{id}/reindex',    [RagAdminController::class, 'reindex']);
        $r->delete('/knowledge/{id}',          [RagAdminController::class, 'delete']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
