<?php
/**
 * routes-member-autoresponder.php — Kundenzugang Autoresponder v1.33 (22.11.2026)
 * v1.33: + /flows/ai/jobs (ArAiJobController): KI-Entwurf im Hintergrund.
 * v1.32: + Quiz je Formular (MemberArQuizController): GET/POST
 *       /forms/{id}/quiz. Tiefer als /forms/{id}, steht deshalb davor.
 * v1.31: + Meta-Pixel je Formular (MemberArFormPixelController).
 *       GET /forms/pixels ist statisch und steht VOR /forms/{id};
 *       /forms/{id}/pixel/test und /forms/{id}/pixel sind tiefer als
 *       /forms/{id} und stehen deshalb ebenfalls davor.
 * v1.30: + /raffles (MemberArRafflesController): Gewinnspiele anlegen,
 *       auslosen, loeschen. /raffles/{id}/draw und /raffles/{id}/delete
 *       sind tiefer als /raffles/{id} und stehen deshalb davor.
 * v1.29: + POST /testmail (MemberArTestMailController): eine einzelne Mail
 *       aus dem Editor an eine frei gewaehlte Adresse schicken, ohne sie
 *       vorher zu speichern und ohne einen Kontakt anzulegen. Statischer
 *       Pfad, steht bei den uebrigen statischen Konto-Routen vor allen
 *       Wildcards.
 * v1.28: + GET /flows/{id}/year/mails (ArYearMailsController): die Texte
 *       der Dauer-Kampagne. Der Pfad ist tiefer als /flows/{id}/year und
 *       steht deshalb DAVOR.
 * v1.27: + GET/POST /style (MemberArStyleController): Schreibstil des
 *       Kontos. Statischer Pfad, steht vor allen Wildcards.
 * v1.26: + /engagement (MemberArEngagementController): Listen-Hygiene.
 *       /engagement/tag und /engagement/retire sind tiefer als
 *       /engagement und stehen deshalb davor.
 * v1.25: + GET /health/export (CSV der Sperrliste), steht VOR /health.
 * v1.24: + GET /forms/flows (MemberArFormFlowsController). Statischer Pfad,
 *       steht deshalb VOR /forms/{id}.
 * v1.23: + Kontakt-Erweiterungen (MemberArContactsExtController): Export,
 *       Sammelaktionen, endgueltiges Loeschen. /contacts/export und
 *       /contacts/bulk stehen VOR /contacts/{id}; /contacts/{id}/delete
 *       ist tiefer und steht ebenfalls davor.
 * v1.22: + POST /sender/test, steht VOR /sender.
 * v1.21: + Merkmale verwalten (MemberArTagsController). /tags/manage steht
 *       VOR /tags/{id}.
 * v1.20: + /imports (MemberArImportController). Die tiefen Pfade
 *       /imports/{id}/rows|check|commit|cancel stehen VOR /imports/{id}.
 * v1.19: + /ai-keys (MemberArAiKeyController). /ai-keys/test und
 *       /ai-keys/delete stehen VOR /ai-keys/{provider}.
 * v1.18: + POST /flows/year und GET /flows/{id}/year (ArYearFunnelController).
 * v1.17: + GET/POST /doi (MemberArDoiController).
 * v1.16: + POST /flows/{id}/delete als Zwilling zu DELETE /flows/{id}.
 * v1.15: + POST /flows/ai/rewrite.
 * v1.14: + POST /flows/ai/preview.
 * v1.13: + POST /flows/ai (ArFunnelAiController).
 * v1.12: + Formular-Editor (MemberArFormsController) auf /forms.
 * v1.11: + Mehrfach-Absender (MemberArSendersController) auf /senders und /domains.
 * v1.10: + Anmeldeformular (MemberAutoresponderFormController).
 * v1.9: + Zustellbarkeit (MemberAutoresponderHealthController).
 * v1.8: + Absenderangaben (MemberAutoresponderSenderController).
 * v1.7: + Absenderdomain (MemberAutoresponderDomainController).
 * v1.6: + POST /flows/{id}/status als Zwilling zu PATCH /flows/{id}.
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
use Glulando\Controllers\ArAiJobController;
use Glulando\Controllers\MemberAutoresponderDomainController;
use Glulando\Controllers\MemberAutoresponderSenderController;
use Glulando\Controllers\MemberAutoresponderHealthController;
use Glulando\Controllers\MemberAutoresponderFormController;
use Glulando\Controllers\MemberArSendersController;
use Glulando\Controllers\MemberArFormsController;
use Glulando\Controllers\MemberArFormFlowsController;
use Glulando\Controllers\MemberArFormPixelController;
use Glulando\Controllers\MemberArQuizController;
use Glulando\Controllers\MemberArDoiController;
use Glulando\Controllers\MemberArStyleController;
use Glulando\Controllers\MemberArAiKeyController;
use Glulando\Controllers\MemberArImportController;
use Glulando\Controllers\MemberArTagsController;
use Glulando\Controllers\MemberArTestMailController;
use Glulando\Controllers\MemberArContactsExtController;
use Glulando\Controllers\MemberArEngagementController;
use Glulando\Controllers\MemberArRafflesController;
use Glulando\Controllers\ArFunnelAiController;
use Glulando\Controllers\ArYearFunnelController;
use Glulando\Controllers\ArYearMailsController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/member/autoresponder', function ($r) {
        // Statische Routen VOR Wildcards.
        $r->get('/status',    [MemberAutoresponderController::class, 'status']);
        $r->get('/overview',  [MemberAutoresponderController::class, 'overview']);
        $r->post('/activate', [MemberAutoresponderController::class, 'activate']);

        // ── Testversand einer einzelnen Mail aus dem Editor ──────────
        $r->post('/testmail', [MemberArTestMailController::class, 'send']);

        // ── Listen-Hygiene (aktiv / lauwarm / kalt) ──────────────────
        $r->post('/engagement/tag',    [MemberArEngagementController::class, 'tag']);
        $r->post('/engagement/retire', [MemberArEngagementController::class, 'retire']);
        $r->get('/engagement',         [MemberArEngagementController::class, 'index']);

        // ── Merkmale (Tags) ──────────────────────────────────────────
        $r->get('/tags',        [MemberAutoresponderController::class, 'tags']);
        $r->get('/tags/manage', [MemberArTagsController::class, 'index']);
        $r->post('/tags',       [MemberArTagsController::class, 'store']);

        $r->post('/tags/{id}/delete', [MemberArTagsController::class, 'destroy']);

        $r->patch('/tags/{id}',  [MemberArTagsController::class, 'update']);
        $r->delete('/tags/{id}', [MemberArTagsController::class, 'destroy']);

        // ── Listenimport (Auftrag, Zeilen, Pruefung, Uebernahme) ─────
        $r->get('/imports',  [MemberArImportController::class, 'index']);
        $r->post('/imports', [MemberArImportController::class, 'store']);

        $r->post('/imports/{id}/rows',   [MemberArImportController::class, 'rows']);
        $r->post('/imports/{id}/check',  [MemberArImportController::class, 'check']);
        $r->post('/imports/{id}/commit', [MemberArImportController::class, 'commit']);
        $r->post('/imports/{id}/cancel', [MemberArImportController::class, 'cancel']);

        $r->get('/imports/{id}', [MemberArImportController::class, 'show']);

        // ── Eigener KI-Zugang (Anthropic, OpenAI, Gemini) ────────────
        $r->post('/ai-keys/test',   [MemberArAiKeyController::class, 'test']);
        $r->post('/ai-keys/delete', [MemberArAiKeyController::class, 'destroy']);

        $r->get('/ai-keys',  [MemberArAiKeyController::class, 'index']);
        $r->post('/ai-keys', [MemberArAiKeyController::class, 'save']);

        $r->delete('/ai-keys/{provider}', [MemberArAiKeyController::class, 'destroy']);

        // ── Bestaetigungsmail (Double-Opt-in) ────────────────────────
        $r->get('/doi',  [MemberArDoiController::class, 'show']);
        $r->post('/doi', [MemberArDoiController::class, 'save']);

        // ── Schreibstil (Framework + Tonalitaet, gilt fuer alle KI-Texter) ──
        $r->get('/style',  [MemberArStyleController::class, 'show']);
        $r->post('/style', [MemberArStyleController::class, 'save']);

        // ── Gewinnspiele (v1.30) ─────────────────────────────────────
        $r->get('/raffles',  [MemberArRafflesController::class, 'index']);
        $r->post('/raffles', [MemberArRafflesController::class, 'store']);

        $r->post('/raffles/{id}/draw',   [MemberArRafflesController::class, 'draw']);
        $r->post('/raffles/{id}/delete', [MemberArRafflesController::class, 'destroy']);

        $r->get('/raffles/{id}',    [MemberArRafflesController::class, 'show']);
        $r->delete('/raffles/{id}', [MemberArRafflesController::class, 'destroy']);

        // ── Formular-Editor (gestaltete Formulare) ───────────────────
        // /forms/flows und /forms/pixels sind statisch und MUESSEN vor
        // /forms/{id} stehen.
        $r->get('/forms',        [MemberArFormsController::class, 'index']);
        $r->get('/forms/flows',  [MemberArFormFlowsController::class, 'index']);
        $r->get('/forms/pixels', [MemberArFormPixelController::class, 'index']);
        $r->post('/forms',       [MemberArFormsController::class, 'save']);

        // Meta-Pixel je Formular (v1.31) — tiefer als /forms/{id}, also davor.
        $r->post('/forms/{id}/pixel/test', [MemberArFormPixelController::class, 'test']);
        $r->post('/forms/{id}/pixel',      [MemberArFormPixelController::class, 'save']);

        // Quiz je Formular (v1.32) — tiefer als /forms/{id}, also davor.
        $r->get('/forms/{id}/quiz',  [MemberArQuizController::class, 'show']);
        $r->post('/forms/{id}/quiz', [MemberArQuizController::class, 'save']);

        $r->get('/forms/{id}',    [MemberArFormsController::class, 'show']);
        $r->delete('/forms/{id}', [MemberArFormsController::class, 'destroy']);

        // ── Einbettungscode fuer das Standardformular (Altbestand) ───
        $r->get('/form', [MemberAutoresponderFormController::class, 'show']);

        // ── Zustellbarkeit (Kontingent, Quoten, Sperrliste) ──────────
        $r->get('/health/export', [MemberAutoresponderHealthController::class, 'export']);
        $r->get('/health',        [MemberAutoresponderHealthController::class, 'show']);

        // ── Mehrere Absender und Domains (aktueller Weg) ─────────────
        $r->get('/senders',  [MemberArSendersController::class, 'index']);
        $r->post('/senders', [MemberArSendersController::class, 'saveSender']);

        $r->post('/senders/{id}/default', [MemberArSendersController::class, 'makeDefault']);
        $r->delete('/senders/{id}',       [MemberArSendersController::class, 'deleteSender']);

        $r->post('/domains', [MemberArSendersController::class, 'addDomain']);

        $r->post('/domains/{id}/check',   [MemberArSendersController::class, 'checkDomain']);
        $r->post('/domains/{id}/imprint', [MemberArSendersController::class, 'saveImprint']);
        $r->delete('/domains/{id}',       [MemberArSendersController::class, 'deleteDomain']);

        // ── Einzelner Absender (Altbestand, weiter in Betrieb) ───────
        $r->post('/sender/test', [MemberAutoresponderSenderController::class, 'test']);
        $r->get('/sender',       [MemberAutoresponderSenderController::class, 'show']);
        $r->post('/sender',      [MemberAutoresponderSenderController::class, 'save']);

        // ── Einzelne Absenderdomain (Altbestand, weiter in Betrieb) ──
        $r->post('/domain/check', [MemberAutoresponderDomainController::class, 'check']);
        $r->get('/domain',        [MemberAutoresponderDomainController::class, 'show']);
        $r->post('/domain',       [MemberAutoresponderDomainController::class, 'store']);
        $r->delete('/domain',     [MemberAutoresponderDomainController::class, 'destroy']);

        // ── Kontakte ──────────────────────────────────────────────
        $r->get('/contacts',         [MemberAutoresponderController::class, 'contacts']);
        $r->get('/contacts/export',  [MemberArContactsExtController::class, 'export']);
        $r->post('/contacts/bulk',   [MemberArContactsExtController::class, 'bulk']);
        $r->post('/contacts',        [MemberAutoresponderController::class, 'store']);

        $r->post('/contacts/{id}/delete', [MemberArContactsExtController::class, 'destroy']);

        $r->get('/contacts/{id}',    [MemberAutoresponderController::class, 'show']);
        $r->patch('/contacts/{id}',  [MemberAutoresponderController::class, 'update']);
        $r->delete('/contacts/{id}', [MemberArContactsExtController::class, 'destroy']);

        $r->post('/contacts/{id}/tag',         [MemberAutoresponderController::class, 'addTag']);
        $r->delete('/contacts/{id}/tag/{key}', [MemberAutoresponderController::class, 'removeTag']);

        // ── Sequenzen ─────────────────────────────────────────────
        $r->get('/sequences',  [MemberAutoresponderSequenceController::class, 'index']);
        $r->post('/sequences', [MemberAutoresponderSequenceController::class, 'store']);

        $r->post('/sequences/{id}/steps',            [MemberAutoresponderSequenceController::class, 'saveStep']);
        $r->delete('/sequences/{id}/steps/{stepId}', [MemberAutoresponderSequenceController::class, 'deleteStep']);

        $r->get('/sequences/{id}',    [MemberAutoresponderSequenceController::class, 'show']);
        $r->patch('/sequences/{id}',  [MemberAutoresponderSequenceController::class, 'update']);
        $r->delete('/sequences/{id}', [MemberAutoresponderSequenceController::class, 'destroy']);

        // ── Grafische Kampagnen (Buehne) ──────────────────────────
        $r->get('/flows',         [MemberAutoresponderFlowController::class, 'index']);
        $r->get('/flows/catalog', [MemberAutoresponderFlowController::class, 'catalog']);
        $r->post('/flows',        [MemberAutoresponderFlowController::class, 'store']);

        $r->post('/flows/interests',    [\Glulando\Controllers\ArInterestController::class, 'createFlow']);
        $r->post('/flows/ai/jobs',      [ArAiJobController::class, 'start']);
        $r->get('/flows/ai/jobs/{id}',  [ArAiJobController::class, 'show']);
        $r->post('/flows/ai/preview', [ArFunnelAiController::class, 'preview']);
        $r->post('/flows/ai/rewrite', [ArFunnelAiController::class, 'rewrite']);
        $r->post('/flows/ai',         [ArFunnelAiController::class, 'generate']);

        $r->post('/flows/year', [ArYearFunnelController::class, 'create']);

        $r->get('/flows/{id}/year/mails', [ArYearMailsController::class, 'index']);
        $r->get('/flows/{id}/year',       [ArYearFunnelController::class, 'status']);

        $r->put('/flows/{id}/graph',  [MemberAutoresponderFlowController::class, 'saveGraph']);
        $r->post('/flows/{id}/graph', [MemberAutoresponderFlowController::class, 'saveGraph']);

        $r->post('/flows/{id}/status', [MemberAutoresponderFlowController::class, 'update']);
        $r->post('/flows/{id}/delete', [MemberAutoresponderFlowController::class, 'destroy']);

        $r->get('/flows/{id}',    [MemberAutoresponderFlowController::class, 'show']);
        $r->patch('/flows/{id}',  [MemberAutoresponderFlowController::class, 'update']);
        $r->delete('/flows/{id}', [MemberAutoresponderFlowController::class, 'destroy']);
    }, [new AuthMiddleware()]);
};
