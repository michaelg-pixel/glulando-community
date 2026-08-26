<?php
/**
 * glulando — Webhook + Zaehl-Routen v1.9 (Digistore24, Mailjet, SES, Tracking)
 *
 * v1.9 26.08.2026: + Oeffentliche Anmeldung mit Double-Opt-in
 *   POST /api/v1/ar/optin/{webappId} — Formular auf der Seite des Kunden
 *   traegt einen Kontakt als `pending` ein und schickt die
 *   Bestaetigungsmail ueber dessen eigene Absenderdomain.
 *   GET  /api/v1/ar/ok/{token} — Bestaetigung aus dieser Mail.
 *   BEWUSST unter /api/v1/: index.php gibt nur diesen Praefix ohne eigenen
 *   Dispatch-Block an den Router. Ein kuerzerer Pfad (wie /ar/ok/…) liefe
 *   in den SPA-Fallback und der Klick waere wirkungslos.
 *   CORS fuer den POST ist in CorsMiddleware v1.2 freigegeben.
 *
 * v1.8 25.08.2026: + Abmeldung aus Kundenkampagnen
 *   GET/POST /ab/{token} — meldet den KONTAKT ab, nicht die Adresse
 *   plattformweit. Kurzer Pfad, weil er in jeder Kampagnenmail steht.
 *   POST liegt auf demselben Pfad fuer den spaeteren List-Unsubscribe-Kopf.
 *
 * v1.7 25.08.2026: + SES-Ereignisse ueber Amazon SNS
 *   POST /api/webhooks/ses — Bounces und Beschwerden landen in
 *   mail_suppression. Muss VOR dem ersten Kampagnenversand ueber SES
 *   erreichbar sein: AWS setzt den Versand bei 5 % Bounces oder 0,1 %
 *   Beschwerden aus, und ohne diese Rueckmeldung faellt das erst auf,
 *   wenn nichts mehr rausgeht.
 *   Public ohne Auth — jede Meldung wird im Controller signaturgeprueft.
 *
 * v1.6 25.08.2026: + Zaehlpixel und Klick-Weiterleitung der Kampagnen-Mails
 *   GET /t/o/{token}.gif  und  GET /t/c/{token}?u=…
 *   Bewusst sehr kurze Pfade: sie stehen in jeder versendeten Mail und
 *   werden von Spamfiltern mitbewertet. Public, ohne Auth — der Empfaenger
 *   ist nicht angemeldet. Registriert in dieser Datei, weil sie nachweislich
 *   geladen wird (die DS24-Webhooks laufen produktiv darueber).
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
 */
use Glulando\Controllers\SpaceDigistoreController;
use Glulando\Controllers\TransformationDigistoreController;
use Glulando\Controllers\HermesDigistoreController;
use Glulando\Controllers\ArDigistoreController;
use Glulando\Controllers\ArOptinController;
use Glulando\Controllers\ArTrackController;
use Glulando\Controllers\ArUnsubController;
use Glulando\Controllers\MailjetEventController;
use Glulando\Controllers\SnsEventController;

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

    // ── v1.5: Autoresponder-Kaeufe je Mandant ───────────────────
    // Statische Pfade stehen oben, diese Wildcard darf sie nicht einfangen.
    $router->post('/api/webhooks/digistore24/ar/{webappId}',    [ArDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/ar/{webappId}', [ArDigistoreController::class, 'webhook']);

    // ── v1.9: Oeffentliche Anmeldung mit Double-Opt-in ──────────
    $router->post('/api/v1/ar/optin/{webappId}', [ArOptinController::class, 'submit']);
    $router->get('/api/v1/ar/ok/{token}',        [ArOptinController::class, 'confirm']);

    // ── v1.6: Zaehlpixel + Klick-Weiterleitung ──────────────────
    // Kurze Pfade mit Absicht: sie stehen in jeder Mail.
    $router->get('/t/o/{token}', [ArTrackController::class, 'open']);
    $router->get('/t/c/{token}', [ArTrackController::class, 'click']);

    // ── v1.8: Abmeldung aus Kundenkampagnen ─────────────────────
    $router->get('/ab/{token}',  [ArUnsubController::class, 'handle']);
    $router->post('/ab/{token}', [ArUnsubController::class, 'handle']);

    // ── v1.3: Mailjet Event-Webhook (Bounce/Blocked/Spam/Unsub) ─
    $router->post('/api/webhooks/mailjet',    [MailjetEventController::class, 'webhook']);
    $router->post('/api/v1/webhooks/mailjet', [MailjetEventController::class, 'webhook']);

    // ── v1.7: SES-Ereignisse ueber SNS ──────────────────────────
    // Diese Adresse als HTTPS-Ziel im SNS-Thema eintragen. SNS schickt
    // zuerst eine Bestaetigungsanfrage; der Controller quittiert sie selbst.
    $router->post('/api/webhooks/ses',    [SnsEventController::class, 'webhook']);
    $router->post('/api/v1/webhooks/ses', [SnsEventController::class, 'webhook']);
};
