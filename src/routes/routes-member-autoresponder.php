<?php
/**
 * routes-member-autoresponder.php — Kundenzugang Autoresponder v1.0 (25.08.2026)
 *
 * Eigener Loader statt Anhaengen an routes-member-spaces-ext.php, weil dies
 * ein eigenstaendiges Produkt ist und spaeter um Sequenzen, Automationen und
 * Domain-Verifizierung waechst.
 *
 * Nur AuthMiddleware — der Zugang wird NICHT ueber eine Rolle geprueft,
 * sondern im Controller ueber autoresponder_accounts. Ohne Kauf kein Konto,
 * ohne Konto 403.
 *
 * Wird in api.php (MEMBER-Block) eingebunden.
 */

use Glulando\Controllers\MemberAutoresponderController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/member/autoresponder', function ($r) {
        // Statische Routen VOR Wildcards.
        $r->get('/status', [MemberAutoresponderController::class, 'status']);
        $r->get('/tags',   [MemberAutoresponderController::class, 'tags']);

        $r->get('/contacts',  [MemberAutoresponderController::class, 'contacts']);
        $r->post('/contacts', [MemberAutoresponderController::class, 'store']);

        $r->get('/contacts/{id}',   [MemberAutoresponderController::class, 'show']);
        $r->patch('/contacts/{id}', [MemberAutoresponderController::class, 'update']);

        $r->post('/contacts/{id}/tag',         [MemberAutoresponderController::class, 'addTag']);
        $r->delete('/contacts/{id}/tag/{key}', [MemberAutoresponderController::class, 'removeTag']);
    }, [new AuthMiddleware()]);
};
