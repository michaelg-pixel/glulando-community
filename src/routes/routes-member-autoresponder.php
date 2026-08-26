<?php
/**
 * routes-member-autoresponder.php — Kundenzugang Autoresponder v1.11 (26.08.2026)
 * v1.11: + Mehrfach-Absender (MemberArSendersController) auf /senders und
 *       /domains. Die alten Einzahl-Pfade /sender und /domain bleiben
 *       registriert und unveraendert — bestehende Oberflaechen und der
 *       laufende Versand duerfen davon nichts merken. Die neuen Pfade
 *       stehen VOR den alten, damit beim Lesen sofort sichtbar ist, welcher
 *       Weg der aktuelle ist. Ein Konflikt besteht nicht: /senders und
 *       /sender sind verschiedene statische Pfade.
 * v1.10: + Anmeldeformular (MemberAutoresponderFormController). Nur lesend —
 *       die Seite zeigt den Einbettungscode. Die Anmeldungen selbst nimmt
 *       der oeffentliche ArOptinController entgegen (routes-space-webhook).
 * v1.9: + Zustellbarkeit (MemberAutoresponderHealthController). Nur lesend —
 *       Sperren werden ausschliesslich aus echten Zustellereignissen
 *       gesetzt, nie per Klick aufgehoben. Deshalb bewusst kein DELETE.
 * v1.8: + Absenderangaben (MemberAutoresponderSenderController). Steht VOR
 *       dem Domain-Block: erst WER sendet, dann WOHER. Beide Pfade sind
 *       statisch, die Reihenfolge ist also nur Lesbarkeit — sie folgt der
 *       Reihenfolge im Menue, damit Route und Oberflaeche zusammenpassen.
 * v1.7: + Absenderdomain (MemberAutoresponderDomainController).
 *       /domain/check steht VOR /domain — auch wenn beide statisch sind,
 *       bleibt damit die Reihenfolge "spezifisch vor allgemein" im ganzen
 *       Block einheitlich und ein spaeterer Wildcard-Zusatz kann nichts
 *       einfangen.
 * v1.6: + POST /flows/{id}/status als Zwilling zu PATCH /flows/{id}.
 *       PUT und PATCH kommen nicht ueberall durch (Proxy, WAF, aeltere
 *       Client-Fassungen ohne API.patch). Speichern und Veroeffentlichen
 *       duerfen daran nicht scheitern, deshalb fuer beides ein POST-Weg auf
 *       denselben Controller.
 * v1.5: Graph-Speichern zusaetzlich per POST.
 * v1.4: + Grafische Kampagnen (MemberAutoresponderFlowController)
 * v1.3: + Sequenzen und Schritte (MemberAutoresponderSequenceController)
 * v1.2: + GET /overview (Kennzahlen der Startseite)
 * v1.1: + POST /activate (Free-Tier per Klick anlegen)
 *
 * Nur AuthMiddleware — der Zugang wird NICHT ueber eine Rolle geprueft,
 * sondern im Controller ueber autoresponder_accounts.
 *
 * Wird in api.php (MEMBER-Block) eingebunden.
 */

use Glulando\Controllers\MemberAutoresponderController;
use Glulando\Controllers\MemberAutoresponderSequenceController;
use Glulando\Controllers\MemberAutoresponderFlowController;
use Glulando\Controllers\MemberAutoresponderDomainController;
use Glulando\Controllers\MemberAutoresponderSenderController;
use Glulando\Controllers\MemberAutoresponderHealthController;
use Glulando\Controllers\MemberAutoresponderFormController;
use Glulando\Controllers\MemberArSendersController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/member/autoresponder', function ($r) {
        // Statische Routen VOR Wildcards.
        $r->get('/status',    [MemberAutoresponderController::class, 'status']);
        $r->get('/overview',  [MemberAutoresponderController::class, 'overview']);
        $r->post('/activate', [MemberAutoresponderController::class, 'activate']);
        $r->get('/tags',      [MemberAutoresponderController::class, 'tags']);

        // ── Anmeldeformular (Einbettungscode) ───────────────────────
        $r->get('/form', [MemberAutoresponderFormController::class, 'show']);

        // ── Zustellbarkeit (Kontingent, Quoten, Sperrliste) ──────────
        $r->get('/health', [MemberAutoresponderHealthController::class, 'show']);

        // ── Mehrere Absender und Domains (aktueller Weg) ─────────────
        // Eine Antwort fuer die ganze Seite: /senders liefert beides.
        $r->get('/senders',  [MemberArSendersController::class, 'index']);
        $r->post('/senders', [MemberArSendersController::class, 'saveSender']);

        // Tiefere Pfade vor den flacheren.
        $r->post('/senders/{id}/default', [MemberArSendersController::class, 'makeDefault']);
        $r->delete('/senders/{id}',       [MemberArSendersController::class, 'deleteSender']);

        $r->post('/domains', [MemberArSendersController::class, 'addDomain']);

        $r->post('/domains/{id}/check',   [MemberArSendersController::class, 'checkDomain']);
        $r->post('/domains/{id}/imprint', [MemberArSendersController::class, 'saveImprint']);
        $r->delete('/domains/{id}',       [MemberArSendersController::class, 'deleteDomain']);

        // ── Einzelner Absender (Altbestand, weiter in Betrieb) ───────
        $r->get('/sender',  [MemberAutoresponderSenderController::class, 'show']);
        $r->post('/sender', [MemberAutoresponderSenderController::class, 'save']);

        // ── Einzelne Absenderdomain (Altbestand, weiter in Betrieb) ──
        $r->post('/domain/check', [MemberAutoresponderDomainController::class, 'check']);
        $r->get('/domain',        [MemberAutoresponderDomainController::class, 'show']);
        $r->post('/domain',       [MemberAutoresponderDomainController::class, 'store']);
        $r->delete('/domain',     [MemberAutoresponderDomainController::class, 'destroy']);

        $r->get('/contacts',  [MemberAutoresponderController::class, 'contacts']);
        $r->post('/contacts', [MemberAutoresponderController::class, 'store']);

        $r->get('/contacts/{id}',   [MemberAutoresponderController::class, 'show']);
        $r->patch('/contacts/{id}', [MemberAutoresponderController::class, 'update']);

        $r->post('/contacts/{id}/tag',         [MemberAutoresponderController::class, 'addTag']);
        $r->delete('/contacts/{id}/tag/{key}', [MemberAutoresponderController::class, 'removeTag']);

        // ── Sequenzen ─────────────────────────────────────────────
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

        // Status schalten (Entwurf / aktiv / pausiert) — POST-Zwilling zu PATCH.
        $r->post('/flows/{id}/status', [MemberAutoresponderFlowController::class, 'update']);

        $r->get('/flows/{id}',    [MemberAutoresponderFlowController::class, 'show']);
        $r->patch('/flows/{id}',  [MemberAutoresponderFlowController::class, 'update']);
        $r->delete('/flows/{id}', [MemberAutoresponderFlowController::class, 'destroy']);
    }, [new AuthMiddleware()]);
};
