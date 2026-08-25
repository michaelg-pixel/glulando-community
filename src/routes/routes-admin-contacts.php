<?php
/**
 * routes-admin-contacts.php — Kontaktverwaltung v1.0 (25.08.2026)
 * Eingebunden via routes-admin.php (Prefix /api/v1/admin)
 *
 * Autoresponder Stufe 1: Kontakte, Tags, Status.
 */

use Glulando\Controllers\ContactController;

return function ($r) {
    // Statische Routen VOR Wildcards — sonst schluckt {id} die Pfade
    // 'tags' und 'export'.
    $r->get('/contacts/tags',   [ContactController::class, 'tags']);
    $r->get('/contacts/export', [ContactController::class, 'export']);

    $r->get('/contacts',        [ContactController::class, 'index']);
    $r->post('/contacts',       [ContactController::class, 'store']);

    $r->get('/contacts/{id}',   [ContactController::class, 'show']);
    $r->patch('/contacts/{id}', [ContactController::class, 'update']);

    $r->post('/contacts/{id}/tag',        [ContactController::class, 'addTag']);
    $r->delete('/contacts/{id}/tag/{key}', [ContactController::class, 'removeTag']);
};
