<?php
/**
 * glulando — Webhook + Zaehl-Routen v1.6 (Digistore24, Mailjet, Tracking)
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
use Glulando\Controllers\ArTrackController;
use Glulando\Controllers\MailjetEventController;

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

    // ── v1.6: Zaehlpixel + Klick-Weiterleitung ──────────────────
    // Kurze Pfade mit Absicht: sie stehen in jeder Mail.
    $router->get('/t/o/{token}', [ArTrackController::class, 'open']);
    $router->get('/t/c/{token}', [ArTrackController::class, 'click']);

    // ── v1.3: Mailjet Event-Webhook (Bounce/Blocked/Spam/Unsub) ─
    $router->post('/api/webhooks/mailjet',    [MailjetEventController::class, 'webhook']);
    $router->post('/api/v1/webhooks/mailjet', [MailjetEventController::class, 'webhook']);
};
