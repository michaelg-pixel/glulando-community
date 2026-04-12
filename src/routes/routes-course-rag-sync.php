<?php
/**
 * glulando — Course RAG Sync Routes v1.0
 * POST /api/v1/admin/courses/{id}/rag-sync           — Alle Transkripte in KI-Wissen ingestieren
 * GET  /api/v1/admin/courses/{id}/pending-transcripts — Videos ohne Transkript laden
 */

use Glulando\Controllers\CourseRagSyncController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->post('/courses/{id}/rag-sync',           [CourseRagSyncController::class, 'ragSync']);
        $r->get('/courses/{id}/pending-transcripts', [CourseRagSyncController::class, 'pendingTranscripts']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
