<?php
/**
 * routes-poll-posts.php v1.1
 * v1.1 (29.07.2026): + Raetsel-Posts (RiddlePostController). Bewusst in dieser
 *       Datei registriert, damit api.php nicht angefasst werden muss
 *       (github_update_file ist destruktiv -> jede Aenderung an der grossen
 *       Routen-Datei ist unnoetiges Risiko). Gleiche Struktur wie Umfragen.
 *
 * Umfragen:
 *  GET    /api/v1/community/polls/{id}          → Poll-Daten + counts (alle Auth-User)
 *  POST   /api/v1/community/polls/{id}/vote     → Stimme abgeben (alle Auth-User)
 *  POST   /api/v1/community/polls/{id}/set      → Poll setzen (Admin)
 *  DELETE /api/v1/community/polls/{id}          → Poll entfernen (Admin)
 *
 * Raetsel:
 *  GET    /api/v1/community/riddles/{id}        → Raetsel-Daten ohne Loesung (alle Auth-User)
 *  POST   /api/v1/community/riddles/{id}/solve  → Loesungswort pruefen (alle Auth-User)
 *  POST   /api/v1/community/riddles/{id}/set    → Raetsel setzen (Admin)
 *  DELETE /api/v1/community/riddles/{id}        → Raetsel entfernen (Admin)
 */

use Glulando\Controllers\PollPostController;
use Glulando\Controllers\RiddlePostController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member + Admin: lesen + voten
    $router->group('/api/v1/community/polls', function ($r) {
        $r->get('/{id}', [PollPostController::class, 'get']);
        $r->post('/{id}/vote', [PollPostController::class, 'vote']);
    }, [new AuthMiddleware()]);

    // Admin only: setzen + entfernen
    $router->group('/api/v1/community/polls', function ($r) {
        $r->post('/{id}/set', [PollPostController::class, 'set']);
        $r->delete('/{id}', [PollPostController::class, 'remove']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // v1.1 — Raetsel: Member + Admin lesen + loesen
    $router->group('/api/v1/community/riddles', function ($r) {
        $r->get('/{id}', [RiddlePostController::class, 'get']);
        $r->post('/{id}/solve', [RiddlePostController::class, 'solve']);
    }, [new AuthMiddleware()]);

    // v1.1 — Raetsel: Admin only
    $router->group('/api/v1/community/riddles', function ($r) {
        $r->post('/{id}/set', [RiddlePostController::class, 'set']);
        $r->delete('/{id}', [RiddlePostController::class, 'remove']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
