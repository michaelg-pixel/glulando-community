<?php
/**
 * glulando — Webhook Routes v1.4 (Digistore24 + Mailjet)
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
 *   darueber). So entfaellt ein zweiter Eingriff in den zentralen
 *   Route-Loader (api.php) in derselben Session.
 *   Absicherung ueber ?secret= (MAILJET_WEBHOOK_SECRET) im Controller —
 *   Mailjet signiert Event-Webhooks nicht.
 *
 * v1.2 27.07.2026: + Transformations-Webhook
 *   /api/webhooks/digistore24/transformation
 *   Eigener Endpunkt fuer die Programm-Produkte (Bundle + Laufzeit + Stufe +
 *   VIP-Space). Bewusst hier mit registriert, weil diese Datei nachweislich
 *   geladen wird (die Space-Webhooks laufen produktiv darueber) — so entsteht
 *   keine Abhaengigkeit von einem ungeprueften Route-Loader.
 *   Siehe TransformationDigistoreController: Der allgemeine Member-Webhook
 *   ueberspringt die Bundle-Pruefung, sobald ein Mapping-Eintrag existiert —
 *   deshalb brauchen genau diese Produkte einen eigenen Weg.
 *
 * v1.1 27.05.2026: Primaerer Endpoint jetzt /api/webhooks/digistore24/space —
 *   konsistent mit den uebrigen DS24-Webhooks (.../digistore24/member,
 *   .../digistore24/features). Behebt den "fehlende 24"-Bug im
 *   "Space bearbeiten"-Modal. Die alten /digistore-Pfade bleiben als
 *   Alias erhalten (Rueckwaertskompatibilitaet fuer bereits bei DS24
 *   hinterlegte Produkte). KEINE Kollision mit dem Plattform-Plan-Webhook
 *   (/api/webhooks/digistore24, BillingController), da eigener Subpfad.
 *
 * Public (kein Auth) — die Anbieter rufen serverseitig auf.
 */
use Glulando\Controllers\SpaceDigistoreController;
use Glulando\Controllers\TransformationDigistoreController;
use Glulando\Controllers\HermesDigistoreController;
use Glulando\Controllers\MailjetEventController;

return function ($router) {
    // ── Space-Kaeufe (unveraendert) ─────────────────────────────
    $router->post('/api/webhooks/digistore24/space',    [SpaceDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/space', [SpaceDigistoreController::class, 'webhook']);

    // Alias (Rueckwaertskompatibilitaet — bereits konfigurierte Produkte)
    $router->post('/api/webhooks/digistore', [SpaceDigistoreController::class, 'webhook']);
    $router->post('/webhooks/digistore',     [SpaceDigistoreController::class, 'webhook']);

    // ── v1.2: Transformations-Programme ─────────────────────────
    // Diese URL NUR bei den Programm-Produkten (12 Wochen / 6 Monate)
    // als IPN-Adresse in Digistore24 eintragen.
    $router->post('/api/webhooks/digistore24/transformation',    [TransformationDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/transformation', [TransformationDigistoreController::class, 'webhook']);

    // ── v1.4: Hermes-Abo (49,90 EUR/Monat) ──────────────────────
    // Diese URL NUR beim Hermes-Produkt als IPN-Adresse eintragen.
    $router->post('/api/webhooks/digistore24/hermes',    [HermesDigistoreController::class, 'webhook']);
    $router->post('/api/v1/webhooks/digistore24/hermes', [HermesDigistoreController::class, 'webhook']);

    // ── v1.3: Mailjet Event-Webhook (Bounce/Blocked/Spam/Unsub) ─
    // In Mailjet unter "Event Notifications" eintragen, inkl. ?secret=…
    $router->post('/api/webhooks/mailjet',    [MailjetEventController::class, 'webhook']);
    $router->post('/api/v1/webhooks/mailjet', [MailjetEventController::class, 'webhook']);
};
