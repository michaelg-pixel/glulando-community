<?php
/**
 * routes-member-autoresponder.php — Kundenzugang Autoresponder v1.31 (25.09.2026)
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
 *       der Dauer-Kampagne. Bisher standen sie nirgends — die Buehne
 *       zeichnet nur den Rahmen, die Mails liegen in der Bibliothek.
 *       Der Pfad ist tiefer als /flows/{id}/year und steht deshalb DAVOR,
 *       sonst faengt die Wildcard das Wort "mails" nicht mehr richtig ein.
 * v1.27: + GET/POST /style (MemberArStyleController): Schreibstil des
 *       Kontos (Copywriting-Framework AIDA/PAS/BAB/HSO/4U + eigene
 *       Tonalitaet). Gilt fuer alle KI-Texter (Kampagnen-Einzelmails,
 *       Sequenz-Schritte, ganze Serien). Statischer Pfad, steht bei den
 *       uebrigen statischen Konto-Routen vor allen Wildcards.
 * v1.26: + /engagement (MemberArEngagementController): Listen-Hygiene.
 *       Zeigt, wer noch reagiert, und bietet zwei Umgangsweisen mit den
 *       kalten Kontakten — merken (Rueckhol-Kampagne) oder ausmustern.
 *       Beim eigenen Postal-Server ist das kein Komfort, sondern
 *       Reputationsschutz: dauerhaft an Nie-Oeffner zu senden senkt die
 *       Zustellrate, ohne dass je eine Fehlermeldung kommt.
 *       /engagement/tag und /engagement/retire sind tiefer als
 *       /engagement und stehen deshalb davor.
 * v1.25: + GET /health/export (CSV der Sperrliste). Statischer Pfad, steht
 *       VOR /health — /health hat zwar keinen Wildcard-Nachbarn, aber die
 *       Reihenfolge bleibt damit auch dann richtig, wenn spaeter ein
 *       /health/{id} dazukommt.
 * v1.24: + GET /forms/flows (MemberArFormFlowsController): welche Kampagne
 *       startet fuer welches Anmeldeformular. Statischer Pfad, steht
 *       deshalb VOR /forms/{id} — sonst faengt die Wildcard das Wort
 *       "flows" als Id ein.
 * v1.23: + Kontakt-Erweiterungen (MemberArContactsExtController): Export,
 *       Sammelaktionen, endgueltiges Loeschen. /contacts/export und
 *       /contacts/bulk sind statisch und stehen VOR /contacts/{id}, sonst
 *       faengt die Wildcard die Worte "export" und "bulk" als Id ein.
 *       /contacts/{id}/delete ist tiefer als /contacts/{id} und steht
 *       deshalb ebenfalls davor.
 * v1.22: + POST /sender/test (Testmail an die eigene Kontoadresse). Steht
 *       VOR /sender, damit die Reihenfolge auch dann stimmt, wenn der
 *       Router spaeter auf Praefixe umgestellt wird.
 * v1.21: + Merkmale verwalten (MemberArTagsController). /tags/manage steht
 *       VOR /tags/{id}, sonst faengt die Wildcard das Wort "manage" als Id
 *       ein. Das bestehende GET /tags (schlanke Liste fuer den Filter im
 *       Kontaktbereich) bleibt unveraendert — es hat andere Aufrufer.
 * v1.20: + /imports (MemberArImportController) — Listenimport in Schritten:
 *       Auftrag anlegen, Zeilen anhaengen, pruefen, uebernehmen. Die tiefen
 *       Pfade /imports/{id}/rows|check|commit|cancel stehen VOR /imports/{id},
 *       sonst faengt die Wildcard die Worte "rows", "check", "commit" und
 *       "cancel" als Id ein.
 * v1.19: + /ai-keys (MemberArAiKeyController) — der Kunde hinterlegt seinen
 *       eigenen KI-Schluessel. Die statischen Pfade /ai-keys/test und
 *       /ai-keys/delete stehen VOR /ai-keys/{provider}, sonst faengt die
 *       Wildcard die Worte "test" und "delete" als Anbieternamen ein.
 * v1.18: + POST /flows/year und GET /flows/{id}/year (ArYearFunnelController)
 *       — Dauer-Kampagne mit Angebotsmotor. /flows/year steht bei den
 *       uebrigen statischen /flows-Pfaden VOR /flows/{id}, sonst faengt die
 *       Wildcard das Wort "year" als Id ein. /flows/{id}/year ist tiefer
 *       als /flows/{id} und steht deshalb ebenfalls davor.
 * v1.17: + GET/POST /doi (MemberArDoiController) — Betreff und Text der
 *       Bestaetigungsmail. Sie ist die erste Nachricht, die ein neuer
 *       Kontakt vom Kunden bekommt; bisher stand sie fest im Quelltext.
 *       Statische Route, steht vor allen Wildcards.
 * v1.16: + POST /flows/{id}/delete als Zwilling zu DELETE /flows/{id}.
 *       Gleicher Grund wie bei /status: DELETE kommt nicht durch jeden
 *       Proxy, und nicht jede Fassung des API-Clients hat API.delete.
 * v1.15: + POST /flows/ai/rewrite — eine einzelne Mail neu schreiben lassen.
 *       Steht bei den anderen tiefen /flows/ai-Pfaden, also vor /flows/ai.
 * v1.14: + POST /flows/ai/preview — Entwurf der KI-Kampagne ansehen, bevor
 *       etwas angelegt wird. Steht VOR /flows/ai (tiefere Pfade zuerst).
 * v1.13: + POST /flows/ai (ArFunnelAiController). Erzeugt aus dem Link einer
 *       Verkaufsseite eine komplette Kampagne. Die Route steht VOR allen
 *       /flows/{id}-Wildcards, sonst faengt die Wildcard das Wort "ai" als
 *       Id ein.
 * v1.12: + Formular-Editor (MemberArFormsController) auf /forms. Der alte
 *       Pfad /form (Einbettungscode fuer ein schlichtes Standardformular)
 *       bleibt unveraendert — wer nur ein Feld braucht, soll nicht durch
 *       einen Editor muessen. /forms steht davor, /forms/{id} hinter der
 *       statischen Sammelroute.
 * v1.11: + Mehrfach-Absender (MemberArSendersController) auf /senders und
 *       /domains. Die alten Einzahl-Pfade /sender und /domain bleiben
 *       registriert und unveraendert — bestehende Oberflaechen und der
 *       laufende Versand duerfen davon nichts merken.
 * v1.10: + Anmeldeformular (MemberAutoresponderFormController). Nur lesend —
 *       die Seite zeigt den Einbettungscode. Die Anmeldungen selbst nimmt
 *       der oeffentliche ArOptinController entgegen (routes-space-webhook).
 * v1.9: + Zustellbarkeit (MemberAutoresponderHealthController). Nur lesend —
 *       Sperren werden ausschliesslich aus echten Zustellereignissen
 *       gesetzt, nie per Klick aufgehoben. Deshalb bewusst kein DELETE.
 * v1.8: + Absenderangaben (MemberAutoresponderSenderController).
 * v1.7: + Absenderdomain (MemberAutoresponderDomainController).
 * v1.6: + POST /flows/{id}/status als Zwilling zu PATCH /flows/{id}.
 *       PUT und PATCH kommen nicht ueberall durch (Proxy, WAF, aeltere
 *       Client-Fassungen ohne API.patch).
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
use Glulando\Controllers\MemberArFormsController;
use Glulando\Controllers\MemberArFormFlowsController;
use Glulando\Controllers\MemberArFormPixelController;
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
        // Bewusst ohne Bezug zu Kampagne oder Kontakt: geprueft wird der
        // Stand im Editor, auch ungespeichert.
        $r->post('/testmail', [MemberArTestMailController::class, 'send']);

        // ── Listen-Hygiene (aktiv / lauwarm / kalt) ──────────────────
        // Die tieferen Pfade zuerst, siehe Kopf v1.26.
        $r->post('/engagement/tag',    [MemberArEngagementController::class, 'tag']);
        $r->post('/engagement/retire', [MemberArEngagementController::class, 'retire']);
        $r->get('/engagement',         [MemberArEngagementController::class, 'index']);

        // ── Merkmale (Tags) ──────────────────────────────────────────
        // /tags = schlanke Liste fuer den Filter (Altbestand, unveraendert).
        // /tags/manage = Verwaltung mit Zaehlern. Beide statisch und VOR
        // /tags/{id}, sonst faengt die Wildcard das Wort "manage" ein.
        $r->get('/tags',        [MemberAutoresponderController::class, 'tags']);
        $r->get('/tags/manage', [MemberArTagsController::class, 'index']);
        $r->post('/tags',       [MemberArTagsController::class, 'store']);

        // Tiefer als /tags/{id} — muss deshalb davor stehen.
        $r->post('/tags/{id}/delete', [MemberArTagsController::class, 'destroy']);

        $r->patch('/tags/{id}',  [MemberArTagsController::class, 'update']);
        $r->delete('/tags/{id}', [MemberArTagsController::class, 'destroy']);

        // ── Listenimport (Auftrag, Zeilen, Pruefung, Uebernahme) ─────
        // Die tieferen Pfade zuerst — sonst faengt /imports/{id} die
        // Worte "rows", "check", "commit" und "cancel" als Id ein.
        $r->get('/imports',  [MemberArImportController::class, 'index']);
        $r->post('/imports', [MemberArImportController::class, 'store']);

        $r->post('/imports/{id}/rows',   [MemberArImportController::class, 'rows']);
        $r->post('/imports/{id}/check',  [MemberArImportController::class, 'check']);
        $r->post('/imports/{id}/commit', [MemberArImportController::class, 'commit']);
        $r->post('/imports/{id}/cancel', [MemberArImportController::class, 'cancel']);

        $r->get('/imports/{id}', [MemberArImportController::class, 'show']);

        // ── Eigener KI-Zugang (Anthropic, OpenAI, Gemini) ────────────
        // Die tieferen, statischen Pfade zuerst — sonst faengt
        // /ai-keys/{provider} die Worte "test" und "delete" ein.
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
        // Tiefere Pfade vor /raffles/{id}.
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

        $r->get('/forms/{id}',    [MemberArFormsController::class, 'show']);
        $r->delete('/forms/{id}', [MemberArFormsController::class, 'destroy']);

        // ── Einbettungscode fuer das Standardformular (Altbestand) ───
        $r->get('/form', [MemberAutoresponderFormController::class, 'show']);

        // ── Zustellbarkeit (Kontingent, Quoten, Sperrliste) ──────────
        // /health/export ist der tiefere Pfad und steht deshalb zuerst.
        $r->get('/health/export', [MemberAutoresponderHealthController::class, 'export']);
        $r->get('/health',        [MemberAutoresponderHealthController::class, 'show']);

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
        // /sender/test ist tiefer und steht deshalb zuerst.
        $r->post('/sender/test', [MemberAutoresponderSenderController::class, 'test']);
        $r->get('/sender',       [MemberAutoresponderSenderController::class, 'show']);
        $r->post('/sender',      [MemberAutoresponderSenderController::class, 'save']);

        // ── Einzelne Absenderdomain (Altbestand, weiter in Betrieb) ──
        $r->post('/domain/check', [MemberAutoresponderDomainController::class, 'check']);
        $r->get('/domain',        [MemberAutoresponderDomainController::class, 'show']);
        $r->post('/domain',       [MemberAutoresponderDomainController::class, 'store']);
        $r->delete('/domain',     [MemberAutoresponderDomainController::class, 'destroy']);

        // ── Kontakte ──────────────────────────────────────────────
        // /contacts/export und /contacts/bulk sind statisch und MUESSEN
        // vor /contacts/{id} stehen, sonst werden die Worte als Id gelesen.
        $r->get('/contacts',         [MemberAutoresponderController::class, 'contacts']);
        $r->get('/contacts/export',  [MemberArContactsExtController::class, 'export']);
        $r->post('/contacts/bulk',   [MemberArContactsExtController::class, 'bulk']);
        $r->post('/contacts',        [MemberAutoresponderController::class, 'store']);

        // Tiefer als /contacts/{id} — muss deshalb davor stehen.
        $r->post('/contacts/{id}/delete', [MemberArContactsExtController::class, 'destroy']);

        $r->get('/contacts/{id}',    [MemberAutoresponderController::class, 'show']);
        $r->patch('/contacts/{id}',  [MemberAutoresponderController::class, 'update']);
        $r->delete('/contacts/{id}', [MemberArContactsExtController::class, 'destroy']);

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
        // /flows/catalog, /flows/ai und /flows/year MUESSEN vor /flows/{id}
        // stehen, sonst faengt die Wildcard diese Worte als Id ein.
        $r->get('/flows',         [MemberAutoresponderFlowController::class, 'index']);
        $r->get('/flows/catalog', [MemberAutoresponderFlowController::class, 'catalog']);
        $r->post('/flows',        [MemberAutoresponderFlowController::class, 'store']);

        // Komplette Kampagne aus dem Link einer Verkaufsseite.
        // Die tieferen Pfade zuerst, sonst faengt /flows/ai sie ein.
        $r->post('/flows/ai/preview', [ArFunnelAiController::class, 'preview']);
        $r->post('/flows/ai/rewrite', [ArFunnelAiController::class, 'rewrite']);
        $r->post('/flows/ai',         [ArFunnelAiController::class, 'generate']);

        // Dauer-Kampagne mit Angebotsmotor (viele Links, laeuft ueber Monate).
        $r->post('/flows/year', [ArYearFunnelController::class, 'create']);

        // Tiefer als /flows/{id}/year — muss deshalb davor stehen.
        $r->get('/flows/{id}/year/mails', [ArYearMailsController::class, 'index']);

        // Tiefer als /flows/{id} — muss deshalb davor stehen.
        $r->get('/flows/{id}/year', [ArYearFunnelController::class, 'status']);

        $r->put('/flows/{id}/graph',  [MemberAutoresponderFlowController::class, 'saveGraph']);
        $r->post('/flows/{id}/graph', [MemberAutoresponderFlowController::class, 'saveGraph']);

        // Status schalten (Entwurf / aktiv / pausiert) — POST-Zwilling zu PATCH.
        $r->post('/flows/{id}/status', [MemberAutoresponderFlowController::class, 'update']);

        // Loeschen — POST-Zwilling zu DELETE, aus demselben Grund.
        $r->post('/flows/{id}/delete', [MemberAutoresponderFlowController::class, 'destroy']);

        $r->get('/flows/{id}',    [MemberAutoresponderFlowController::class, 'show']);
        $r->patch('/flows/{id}',  [MemberAutoresponderFlowController::class, 'update']);
        $r->delete('/flows/{id}', [MemberAutoresponderFlowController::class, 'destroy']);
    }, [new AuthMiddleware()]);
};
