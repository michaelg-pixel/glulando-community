<?php
/**
 * routes-member-autoresponder.php — Kundenzugang Autoresponder v1.5 (25.08.2026)
 * v1.5: Graph-Speichern zusaetzlich per POST. Nicht jede Fassung des
 *       JS-Clients kennt API.put; derselbe Controller nimmt beides an.
 * v1.4: + Grafische Kampagnen (MemberAutoresponderFlowController)
 * v1.3: + Sequenzen und Schritte (MemberAutoresponderSequenceController)
 * v1.2: + GET /overview (Kennzahlen der Startseite)
 * v1.1: + POST /activate (Free-Tier per Klick anlegen)
 *
 * Eigener Loader statt Anhaengen an routes-member-spaces-ext.php, weil dies
 * ein eigenstaendiges Produkt ist und spaeter um Automationen, Formulare und
 * Domain-Verifizierung waechst.
 *
 * Nur AuthMiddleware — der Zugang wird NICHT ueber eine Rolle geprueft,
 * sondern im Controller ueber autoresponder_accounts. Nicht aktiviert,
 * kein Zugang.
 *
 * Wird in api.php (MEMBER-Block) eingebunden.
 */

use Glulando\Controllers\MemberAutoresponderController;
use Glulando\Controllers\MemberAutoresponderSequenceController;
use Glulando\Controllers\MemberAutoresponderFlowController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/member/autoresponder', function ($r) {
        // Statische Routen VOR Wildcards.
        $r->get('/status',    [MemberAutoresponderController::class, 'status']);
        $r->get('/overview',  [MemberAutoresponderController::class, 'overview']);
        $r->post('/activate', [MemberAutoresponderController::class, 'activate']);
        $r->get('/tags',      [MemberAutoresponderController::class, 'tags']);

        $r->get('/contacts',  [MemberAutoresponderController::class, 'contacts']);
        $r->post('/contacts', [MemberAutoresponderController::class, 'store']);

        $r->get('/contacts/{id}',   [MemberAutoresponderController::class, 'show']);
        $r->patch('/contacts/{id}', [MemberAutoresponderController::class, 'update']);

        $r->post('/contacts/{id}/tag',         [MemberAutoresponderController::class, 'addTag']);
        $r->delete('/contacts/{id}/tag/{key}', [MemberAutoresponderController::class, 'removeTag']);

        // ── Sequenzen ─────────────────────────────────────────────
        // Liste und Anlegen zuerst, danach die Wildcard-Varianten.
        $r->get('/sequences',  [MemberAutoresponderSequenceController::class, 'index']);
        $r->post('/sequences', [MemberAutoresponderSequenceController::class, 'store']);

        // Tiefere Pfade vor den flacheren: /sequences/{id}/steps darf nicht
        // versehentlich von /sequences/{id} eingefangen werden.
        $r->post('/sequences/{id}/steps',            [MemberAutoresponderSequenceController::class, 'saveStep']);
        $r->delete('/sequences/{id}/steps/{stepId}', [MemberAutoresponderSequenceController::class, 'deleteStep']);

        $r->get('/sequences/{id}',    [MemberAutoresponderSequenceController::class, 'show']);
        $r->patch('/sequences/{id}',  [MemberAutoresponderSequenceController::class, 'update']);
        $r->delete('/sequences/{id}', [MemberAutoresponderSequenceController::class, 'destroy']);

        // ── Grafische Kampagnen (Buehne) ──────────────────────────
        // /flows/catalog MUSS vor /flows/{id} stehen, sonst faengt die
        // Wildcard das Wort "catalog" als Id ein.
        $r->get('/flows',         [MemberAutoresponderFlowController::class, 'index']);
        $r->get('/flows/catalog', [MemberAutoresponderFlowController::class, 'catalog']);
        $r->post('/flows',        [MemberAutoresponderFlowController::class, 'store']);

        $r->put('/flows/{id}/graph',  [MemberAutoresponderFlowController::class, 'saveGraph']);
        $r->post('/flows/{id}/graph', [MemberAutoresponderFlowController::class, 'saveGraph']);

        $r->get('/flows/{id}',    [MemberAutoresponderFlowController::class, 'show']);
        $r->patch('/flows/{id}',  [MemberAutoresponderFlowController::class, 'update']);
        $r->delete('/flows/{id}', [MemberAutoresponderFlowController::class, 'destroy']);
    }, [new AuthMiddleware()]);
};
