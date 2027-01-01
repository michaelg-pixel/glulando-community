<?php
/**
 * glulando — Webhook + Zaehl-Routen v2.5 (Digistore24, Mailjet, Postal, SES, Tracking)
 *
 * v2.5 03.09.2026: + Digistore24 fuer EIGENE Produkte des Autoresponder-Kunden
 *   GET  /api/v1/member/autoresponder/ds24-own           — Status + IPN-Adresse
 *   POST /api/v1/member/autoresponder/ds24-own           — API-Key / IPN-Passphrase
 *   GET  /api/v1/member/autoresponder/ds24-own/products  — Produktliste per API
 *   (MemberArDs24OwnController). Eigener Praefix /ds24-own, damit /ds24
 *   (Affiliate-Postback, v2.3) unangetastet bleibt. Der tiefere Pfad
 *   /ds24-own/products steht zuerst. Speicherort ist webapp_api_configs
 *   des Autoresponder-Webapps — genau dort liest ArDigistoreController.
 *
 * v2.4 27.08.2026: + Postal-Ereignisse (AKTIVER Versandweg)
 *   POST /api/webhooks/postal?secret=…  und  /api/v1/webhooks/postal
 *   Unzustellbarkeit und Beschwerden des eigenen Postal-Servers landen in
 *   mail_suppression und setzen contacts.status. Das war die fehlende
 *   Datenquelle: der automatische Stopp (ArWarmupService) misst genau aus
 *   diesen beiden Quellen — ohne Rueckkanal haette die Bremse nie
 *   ausgeloest, egal wie schlecht die Zustellung lief.
 *   Statischer Pfad, faengt keine Wildcard.
 *   ABGRENZUNG zu /api/webhooks/ses (v1.7): der gehoert zu Amazon SES und
 *   bleibt als Altbestand registriert. Gesendet wird ueber Postal.
 *   Public ohne Auth — Absicherung ueber ?secret= im Controller.
 *
 * v2.3 27.08.2026: + Digistore24 S2S-Postback fuer AFFILIATE-Verkaeufe
 *   GET|POST /api/v1/webhooks/ds24-postback/{webappId}
 *   Meldet Kaeufe zurueck, die aus einem Klick in einer Kampagnen-Mail
 *   entstanden sind. Ohne diesen Weg endet die Messung beim Klick — der
 *   Checkout liegt bei Digistore24, nicht hier.
 *   ABGRENZUNG zu /api/webhooks/digistore24/ar/{webappId}: dort meldet
 *   Digistore24 den Verkauf EIGENER Produkte des Mandanten (mit
 *   Kaeuferdaten, Signatur, Kontaktanlage). Hier geht es um FREMDE
 *   Produkte, die der Mandant als Affiliate bewirbt — ohne Kaeuferdaten,
 *   ohne Signatur, Zuordnung nur ueber die Klick-Kennung `cid`.
 *   Zwei Vorgaenge, zwei Endpunkte, keine gemeinsame Logik.
 *   Die Wildcard {webappId} liegt auf einem eigenen, statischen Praefix
 *   (/webhooks/ds24-postback/) und kann nichts anderes einfangen.
 *
 *   Zusaetzlich die Kundenansicht dazu (mit Auth):
 *   GET /api/v1/member/autoresponder/ds24        — Adresse zum Eintragen
 *   GET /api/v1/member/autoresponder/ds24/sales  — verbuchte Verkaeufe
 *   Bewusst hier statt in routes-member-autoresponder.php: dieser Loader
 *   ist klein und bereits sicher eingebunden, die grosse Routendatei des
 *   Autoresponders wird dafuer nicht angefasst. Beide Pfade sind statisch
 *   und kollidieren mit keiner {id}-Wildcard; der tiefere Pfad /ds24/sales
 *   steht zuerst.
 *
 * v2.2 26.08.2026: + Interne Dankeseite nach dem Formular-Eintrag
 *   GET /api/v1/ar/danke/{id} — erklaert dem Besucher den naechsten
 *   Schritt: Postfach oeffnen, SPAM- und Werbeordner pruefen, Link
 *   klicken. Ohne diesen Hinweis bleibt ein grosser Teil der Anmeldungen
 *   `pending` — und ein unbestaetigter Kontakt darf nach § 7 UWG nie
 *   angeschrieben werden.
 *   Steht VOR keiner Wildcard mit gleichem Praefix; /ar/f/, /ar/form/ und
 *   /ar/ok/ sind eigene Aeste.
 *
 * v2.1 26.08.2026: + Auslieferung der gebauten Anmeldeformulare
 *   GET /api/v1/ar/f/{id}       — JavaScript-Einbettung fuer fremde Seiten
 *   GET /api/v1/ar/f/{id}/hit   — zaehlt eine erfolgreiche Anmeldung
 *   GET /api/v1/ar/form/{id}    — eigenstaendige Seite zum Verlinken
 *   Damit bekommt der Formular-Editor endlich einen Ausgang: bis hierher
 *   liess sich ein Formular bauen und auf "Live" stellen, aber nicht
 *   einbinden — ArFormService verwies auf einen Controller, den es nicht
 *   gab. Die Anmeldung selbst nimmt weiterhin ArOptinController entgegen,
 *   hier wird nichts davon nachgebaut.
 *   REIHENFOLGE: /f/{id}/hit steht VOR /f/{id}, sonst faengt die Wildcard
 *   das Wort "hit" als Id ein — gleiche Falle wie bei /flows/catalog.
 *
 * v2.0 26.08.2026: FIX — Abmeldung und Zaehlung waren nicht erreichbar.
 *   /ab/{token}, /t/o/{token} und /t/c/{token} sind seit v1.6/v1.8 im
 *   Router registriert, aber index.php gibt Nicht-/api/-Pfade nur weiter,
 *   wenn dort ein eigener Dispatch-Block steht. Fuer diese drei fehlte er
 *   — jeder Aufruf waere im SPA-Fallback (app.php) gelandet: Abmeldelink
 *   ohne Wirkung (§ 7 UWG), Zaehlpixel ohne Bild, Klick ohne Weiterleitung.
 *   Gleiche Fehlerklasse wie index.php v3.25 (/resources/), v3.45 (/tool/)
 *   und v3.55 (/wlc/go).
 *   Behoben ohne Eingriff in index.php: dieselben Controller haengen
 *   zusaetzlich unter /api/v1/… — dieser Praefix wird immer dispatcht.
 *   ArMailSender v1.1 und ArTrackingService v1.1 erzeugen ab sofort die
 *   /api/v1-Adressen. Die kurzen Pfade bleiben registriert: sie schaden
 *   nicht und funktionieren sofort, sobald index.php einen Dispatch-Block
 *   bekommt (kurze Pfade werden von Spamfiltern besser bewertet).
 *
 * v1.9 26.08.2026: + Oeffentliche Anmeldung mit Double-Opt-in
 *   POST /api/v1/ar/optin/{webappId} — Formular auf der Seite des Kunden
 *   traegt einen Kontakt als `pending` ein und schickt die
 *   Bestaetigungsmail ueber dessen eigene Absenderdomain.
 *   GET  /api/v1/ar/ok/{token} — Bestaetigung aus dieser Mail.
 *   CORS fuer den POST ist in CorsMiddleware v1.2 freigegeben.
 *
 * v1.8 25.08.2026: + Abmeldung aus Kundenkampagnen
 *   GET/POST /ab/{token} — meldet den KONTAKT ab, nicht die Adresse
 *   plattformweit. POST liegt auf demselben Pfad fuer den spaeteren
 *   List-Unsubscribe-Kopf.
 *
 * v1.7 25.08.2026: + SES-Ereignisse ueber Amazon SNS
 *   POST /api/webhooks/ses — Bounces und Beschwerden landen in
 *   mail_suppression. Muss VOR dem ersten Kampagnenversand ueber SES
 *   erreichbar sein: AWS setzt den Versand bei 5 % Bounces oder 0,1 %
 *   Beschwerden aus, und ohne diese Rueckmeldung faellt das erst auf,
 *   wenn nichts mehr rausgeht.
 *   Public ohne Auth — jede Meldung wird im Controller signaturgeprueft.
 *   ALTBESTAND seit v2.4: gesendet wird ueber Postal.
 *
 * v1.6 25.08.2026: + Zaehlpixel und Klick-Weiterleitung der Kampagnen-Mails
 *   GET /t/o/{token}.gif  und  GET /t/c/{token}?u=…
 *
 * v1.5 25.08.2026: + Autoresponder-IPN je Mandant
 *   /api/webhooks/digistore24/ar/{webappId} — aus einem Kauf wird ein
 *   Kontakt mit Kauf-Tag; Kampagnen mit "Kauf ueber Digistore24" starten.
 *   Signatur gegen die IPN-Passphrase des Mandanten; fehlt sie, wird
 *   abgelehnt (siehe ArDigistoreController).
 *
 * v1.4 25.08.2026: + Hermes-Abo-Webhook /api/webhooks/digistore24/hermes.
 *   Eigener Endpunkt, weil Hermes ein Abo je NUTZER ist.
 *
 * v1.3 06.08.2026: + Mailjet-Event-Webhook /api/webhooks/mailjet.
 *   Fuellt aus bounce/blocked/spam/unsub die Sperrliste (mail_suppression).
 *   Absicherung ueber ?secret= (MAILJET_WEBHOOK_SECRET) im Controller.
 *
 * v1.2 27.07.2026: + Transformations-Webhook
 *   /api/webhooks/digistore24/transformation
 *
 * v1.1 27.05.2026: Primaerer Endpoint /api/webhooks/digistore24/space,
 *   alte /digistore-Pfade bleiben als Alias.
 *
 * Public (kein Auth) — die Anbieter bzw. Mailprogramme rufen direkt auf.
 * Einzige Ausnahme: der /member/-Block am Ende (v2.3, v2.5).
 */
use Glulando\Controllers\SpaceDigistoreController;
use Glulando\Controllers\TransformationDigistoreController;
use Glulando\Controllers\HermesDigistoreController;
use Glulando\Controllers\ArDigistoreController;
use Glulando\Controllers\ArDs24PostbackController;
use Glulando\Controllers\ArOptinController;
use Glulando\Controllers\ArFormRenderController;
use Glulando\Controllers\ArThanksController;
use Glulando\Controllers\ArTrackController;
use Glulando\Controllers\ArUnsubController;
use Glulando\Controllers\MailjetEventController;
use Glulando\Controllers\ArLeadIngestController;
use Glulando\Controllers\MemberArDs24OwnController;
use Glulando\Controllers\PostalEventController;
use Glulando\Controllers\SnsEventController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    // ── Space-Kaeufe (unveraendert) ─────────────────────────────
    $router->post('/api/webhooks/digistore24/space',    [SpaceDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/space', [SpaceDigistoreController::class, 'webhook']);

    // Alias (Rueckwaertskompatibilitaet — bereits konfigurierte Produkte)
    $router->post('/api/webhooks/digistore', [SpaceDigistoreController::class, 'webhook']);
    $router->post('/webhooks/digistore',     [SpaceDigistoreController::class, 'webhook']);

    // ── v1.2: Transformations-Programme ─────────────────────────
    $router->post('/api/webhooks/digistore24/transformation',    [TransformationDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/transformation', [TransformationDigistoreController::class, 'webhook']);

    // ── v1.4: Hermes-Abo ────────────────────────────────────────
    $router->post('/api/webhooks/digistore24/hermes',    [HermesDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/hermes', [HermesDigistoreController::class, 'webhook']);

    // ── v1.5: Autoresponder-Kaeufe je Mandant (EIGENE Produkte) ─
    // Statische Pfade stehen oben, diese Wildcard darf sie nicht einfangen.
    $router->post('/api/webhooks/digistore24/ar/{webappId}',    [ArDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/ar/{webappId}', [ArDigistoreController::class, 'webhook']);

    // ── v2.3: S2S-Postback fuer FREMDE Produkte (Affiliate) ─────
    // Eigener Praefix, siehe Kopf v2.3. GET und POST, weil Digistore24
    // je nach Einstellung anders aufruft.
    $router->get('/api/v1/webhooks/ds24-postback/{webappId}',  [ArDs24PostbackController::class, 'receive']);
    $router->post('/api/v1/webhooks/ds24-postback/{webappId}', [ArDs24PostbackController::class, 'receive']);
    $router->get('/api/webhooks/ds24-postback/{webappId}',     [ArDs24PostbackController::class, 'receive']);
    $router->post('/api/webhooks/ds24-postback/{webappId}',    [ArDs24PostbackController::class, 'receive']);

    // ── v1.9: Oeffentliche Anmeldung mit Double-Opt-in ──────────
    $router->post('/api/v1/ar/optin/{webappId}', [ArOptinController::class, 'submit']);
    $router->get('/api/v1/ar/ok/{token}',        [ArOptinController::class, 'confirm']);

    // ── v2.1: Auslieferung der gebauten Formulare ───────────────
    // Der tiefere Pfad zuerst, siehe Kopf v2.1.
    $router->get('/api/v1/ar/f/{id}/hit', [ArFormRenderController::class, 'hit']);
    $router->get('/api/v1/ar/f/{id}',     [ArFormRenderController::class, 'script']);
    $router->get('/api/v1/ar/form/{id}',  [ArFormRenderController::class, 'page']);

    // ── v2.2: Interne Dankeseite nach dem Eintrag ───────────────
    $router->get('/api/v1/ar/danke/{id}', [ArThanksController::class, 'page']);

    // ── v2.0: Zaehlung + Abmeldung unter /api/v1 (erreichbar) ───
    // Diese Adressen stehen in den versendeten Mails. Siehe Kopf v2.0.
    $router->get('/api/v1/t/o/{token}', [ArTrackController::class, 'open']);
    $router->get('/api/v1/t/c/{token}', [ArTrackController::class, 'click']);
    $router->get('/api/v1/t/k/{token}', [ArTrackController::class, 'count']);
    // Interessen-Abfrage: GET zeigt nur die Seite, POST setzt das Tag.
    $router->get('/api/v1/i/{token}',   [\Glulando\Controllers\ArInterestController::class, 'page']);
    $router->post('/api/v1/i/{token}',  [\Glulando\Controllers\ArInterestController::class, 'page']);
    $router->get('/api/v1/ab/{token}',  [ArUnsubController::class, 'handle']);
    $router->post('/api/v1/ab/{token}', [ArUnsubController::class, 'handle']);

    // ── v1.6/v1.8: kurze Pfade (bleiben registriert, siehe Kopf v2.0) ──
    $router->get('/t/o/{token}', [ArTrackController::class, 'open']);
    $router->get('/t/c/{token}', [ArTrackController::class, 'click']);
    $router->get('/ab/{token}',  [ArUnsubController::class, 'handle']);
    $router->post('/ab/{token}', [ArUnsubController::class, 'handle']);

    // ── v1.3: Mailjet Event-Webhook (Bounce/Blocked/Spam/Unsub) ─
    $router->post('/api/webhooks/mailjet',    [MailjetEventController::class, 'webhook']);
    $router->post('/api/v1/webhooks/mailjet', [MailjetEventController::class, 'webhook']);
    // Eigener Mailserver (Hetzner): Bounces, Beschwerden, Abmeldungen im selben Format-Weg.
    $router->post('/api/v1/webhooks/mailserver', [\Glulando\Controllers\MailserverEventController::class, 'webhook']);

    // ── Lead-Empfang aus der Social-Media-Software (Bearer-Token aus ar_lead_tokens) ──
    $router->post('/api/webhooks/leads',    [ArLeadIngestController::class, 'receive']);
    $router->post('/api/v1/webhooks/leads', [ArLeadIngestController::class, 'receive']);

    // ── v2.4: Postal-Ereignisse (AKTIVER Versandweg) ────────────
    // Diese Adresse in Postal unter Webhooks eintragen, mit ?secret=.
    $router->post('/api/webhooks/postal',    [PostalEventController::class, 'webhook']);
    $router->post('/api/v1/webhooks/postal', [PostalEventController::class, 'webhook']);

    // ── v1.7: SES-Ereignisse ueber SNS (Altbestand) ─────────────
    // Diese Adresse als HTTPS-Ziel im SNS-Thema eintragen. SNS schickt
    // zuerst eine Bestaetigungsanfrage; der Controller quittiert sie selbst.
    $router->post('/api/webhooks/ses',    [SnsEventController::class, 'webhook']);
    $router->post('/api/v1/webhooks/ses', [SnsEventController::class, 'webhook']);

    // ── v2.3/v2.5: Kundenansicht (MIT Auth) ─────────────────────
    // Tiefere Pfade zuerst.
    $router->group('/api/v1/member/autoresponder', function ($r) {
        // v2.5: eigene Produkte
        $r->get('/ds24-own/products', [MemberArDs24OwnController::class, 'products']);
        $r->get('/ds24-own',          [MemberArDs24OwnController::class, 'show']);
        $r->post('/ds24-own',         [MemberArDs24OwnController::class, 'save']);

        // v2.3: Affiliate-Postback
        $r->get('/ds24/sales', [ArDs24PostbackController::class, 'sales']);
        $r->get('/ds24',       [ArDs24PostbackController::class, 'info']);
    }, [new AuthMiddleware()]);
};
