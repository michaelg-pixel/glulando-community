<?php
/**
 * glulando — Course RAG Sync + Knowledge Base Routes v1.1
 * v1.1 (03.07.2026): + KI-Wissensbasis Admin-Routen (/admin/knowledge/*)
 *      via RagAdminController. Piggyback in dieses bereits registrierte
 *      Route-File — kein Eingriff in api.php noetig.
 *      WICHTIG: /knowledge/settings + /knowledge/text|url VOR den
 *      {id}-Wildcards registriert (statisch vor Wildcard).
 * v1.0: Course RAG Sync
 *
 * POST /api/v1/admin/courses/{id}/rag-sync           — Alle Transkripte in KI-Wissen ingestieren
 * GET  /api/v1/admin/courses/{id}/pending-transcripts — Videos ohne Transkript laden
 * GET  /api/v1/admin/knowledge                        — Quellen + Settings + Stats
 * POST /api/v1/admin/knowledge/text                   — Text ingestieren
 * POST /api/v1/admin/knowledge/url                    — URL ingestieren
 * PATCH /api/v1/admin/knowledge/settings              — rag_enabled togglen
 * POST /api/v1/admin/knowledge/{id}/reindex           — Quelle neu embedden
 * DELETE /api/v1/admin/knowledge/{id}                 — Quelle loeschen
 */

use Glulando\Controllers\CourseRagSyncController;
use Glulando\Controllers\RagAdminController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->post('/courses/{id}/rag-sync',           [CourseRagSyncController::class, 'ragSync']);
        $r->get('/courses/{id}/pending-transcripts', [CourseRagSyncController::class, 'pendingTranscripts']);

        // v1.1: KI-Wissensbasis — statische Pfade VOR {id}-Wildcards
        $r->get('/knowledge',                  [RagAdminController::class, 'list']);
        $r->post('/knowledge/text',            [RagAdminController::class, 'ingestText']);
        $r->post('/knowledge/url',             [RagAdminController::class, 'ingestUrl']);
        $r->patch('/knowledge/settings',       [RagAdminController::class, 'saveSettings']);
        $r->post('/knowledge/{id}/reindex',    [RagAdminController::class, 'reindex']);
        $r->delete('/knowledge/{id}',          [RagAdminController::class, 'delete']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
