<?php
/**
 * glulando — Knowledge Base Routes v1.6
 * v1.6 (09.08.2026): + GET /knowledge/communities und POST /knowledge/{id}/assign
 *      (RagAdminCommunityController) — Wissensquellen mehreren Communities
 *      zuordnen. Statische Pfade weiterhin VOR {id}-Wildcards.
 * v1.5 (20.07.2026): + GET /knowledge/sources (schlanke Liste aktiver Quellen
 *      fuer das Video-Dropdown im AutoPost).
 * v1.4 (05.07.2026): + POST /knowledge/file (PDF/DOCX/PPTX/TXT/MD Upload).
 * v1.3: + POST /knowledge/youtube. v1.2: tote CourseRagSync-Routen entfernt.
 * v1.1: KI-Wissensbasis Admin-Routen. Geladen via api.php v10.33.
 */

use Glulando\Controllers\RagAdminController;
use Glulando\Controllers\RagAdminCommunityController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        // Statische Pfade VOR {id}-Wildcards
        $r->get('/knowledge',                  [RagAdminController::class, 'list']);
        $r->get('/knowledge/sources',          [RagAdminController::class, 'sources']);
        $r->get('/knowledge/communities',      [RagAdminCommunityController::class, 'communities']);
        $r->post('/knowledge/text',            [RagAdminController::class, 'ingestText']);
        $r->post('/knowledge/url',             [RagAdminController::class, 'ingestUrl']);
        $r->post('/knowledge/youtube',         [RagAdminController::class, 'ingestYoutube']);
        $r->post('/knowledge/file',            [RagAdminController::class, 'ingestFile']);
        $r->patch('/knowledge/settings',       [RagAdminController::class, 'saveSettings']);
        $r->post('/knowledge/{id}/reindex',    [RagAdminController::class, 'reindex']);
        $r->post('/knowledge/{id}/assign',     [RagAdminCommunityController::class, 'assign']);
        $r->delete('/knowledge/{id}',          [RagAdminController::class, 'delete']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
