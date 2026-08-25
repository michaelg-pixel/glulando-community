<?php
/**
 * glulando — Webhook Routes v1.5 (Digistore24 + Mailjet)
 *
 * v1.5 25.08.2026: + Autoresponder-IPN je Mandant
 *   /api/webhooks/digistore24/ar/{webappId}
 *   Aus einem Kauf wird ein Kontakt mit Kauf-Tag; Kampagnen mit dem
 *   Startelement "Kauf ueber Digistore24" starten fuer diesen Kontakt.
 *   Bewusst mit webapp_id in der URL: hier laufen Kaeufe FREMDER Produkte
 *   auf, die keinen Plattform-Zugang ausloesen duerfen. Die Signatur wird
 *   gegen die IPN-Passphrase des jeweiligen Mandanten geprueft; fehlt sie,
 *   wird abgelehnt (siehe ArDigistoreController).
 *
 * v1.4 25.08.2026: + Hermes-Abo-Webhook /api/webhooks/digistore24/hermes.
 *   Eigener Endpunkt, weil Hermes ein Abo je NUTZER ist und auf dessen
 *   eigenen Autoresponder-Mandanten wirkt — die bestehenden Webhooks
 *   arbeiten dagegen webapp-/tenantbezogen ueber feature_purchases.
 *   Bewusst hier registriert: diese Datei wird nachweislich geladen, so
 *   entfaellt ein weiterer Eingriff in api.php.
 *
 * v1.3 06.08.2026: + Mailjet-Event-Webhook /api/webhooks/mailjet.
 *   Fuellt aus bounce/blocked/spam/unsub die Sperrliste (mail_suppression)
 *   und schuetzt damit die Domain-Reputation. Bewusst HIER registriert und
 *   nicht in einer neuen Datei: dies ist bereits die Webhook-Routendatei und
 *   sie wird nachweislich geladen (die DS24-Webhooks laufen produktiv
 *   darueber). Absicherung ueber ?secret= (MAILJET_WEBHOOK_SECRET) im
 *   Controller — Mailjet signiert Event-Webhooks nicht.
 *
 * v1.2 27.07.2026: + Transformations-Webhook
 *   /api/webhooks/digistore24/transformation
 *   Eigener Endpunkt fuer die Programm-Produkte (Bundle + Laufzeit + Stufe +
 *   VIP-Space). Siehe TransformationDigistoreController: Der allgemeine
 *   Member-Webhook ueberspringt die Bundle-Pruefung, sobald ein
 *   Mapping-Eintrag existiert — deshalb brauchen genau diese Produkte einen
 *   eigenen Weg.
 *
 * v1.1 27.05.2026: Primaerer Endpoint jetzt /api/webhooks/digistore24/space —
 *   konsistent mit den uebrigen DS24-Webhooks. Die alten /digistore-Pfade
 *   bleiben als Alias erhalten (Rueckwaertskompatibilitaet).
 *
 * Public (kein Auth) — die Anbieter rufen serverseitig auf.
 */
use Glulando\Controllers\SpaceDigistoreController;
use Glulando\Controllers\TransformationDigistoreController;
use Glulando\Controllers\HermesDigistoreController;
use Glulando\Controllers\ArDigistoreController;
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
    // Diese URL NUR beim Hermes-Produkt als IPN-Adresse eintragen.
    $router->post('/api/webhooks/digistore24/hermes',    [HermesDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/hermes', [HermesDigistoreController::class, 'webhook']);

    // ── v1.5: Autoresponder-Kaeufe je Mandant ───────────────────
    // Statische Pfade stehen oben, diese Wildcard darf sie nicht einfangen —
    // deshalb hier am Ende der DS24-Gruppe.
    $router->post('/api/webhooks/digistore24/ar/{webappId}',    [ArDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/ar/{webappId}', [ArDigistoreController::class, 'webhook']);

    // ── v1.3: Mailjet Event-Webhook (Bounce/Blocked/Spam/Unsub) ─
    $router->post('/api/webhooks/mailjet',    [MailjetEventController::class, 'webhook']);
    $router->post('/api/v1/webhooks/mailjet', [MailjetEventController::class, 'webhook']);
};
