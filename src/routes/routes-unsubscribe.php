<?php
/**
 * glulando.de — Unsubscribe Routes v1.1
 *
 * v1.1 24.08.2026: BUGFIX One-Click-Abmeldung. MailService setzt in JEDER
 *       Mail die Header List-Unsubscribe + List-Unsubscribe-Post
 *       (One-Click). Gmail und Yahoo schicken daraufhin einen POST auf
 *       genau diese URL — registriert war aber nur GET. Der Router lieferte
 *       404, die Abmeldung ueber den Gmail-Button lief also ins Leere,
 *       waehrend die Mail dem Empfaenger einen funktionierenden Weg
 *       versprach. Fuer Absender mit Massenversand ist das seit 2024 zudem
 *       eine Zustellbedingung bei Gmail/Yahoo.
 *       UnsubscribeController::show() erkennt POST bereits selbst und
 *       leitet an handlePost() weiter — es fehlte ausschliesslich die
 *       Route.
 *
 * 1-Click DSGVO-konforme Abmeldung ohne Login.
 *   GET  /unsubscribe?t={token}            HTML-Bestaetigungsseite
 *   POST /unsubscribe?t={token}            RFC 8058 One-Click (Mail-Client)
 *   POST /api/v1/unsubscribe/resub         Re-Subscribe (Token-basiert)
 */

use Glulando\Controllers\UnsubscribeController;

return function ($router) {
    $router->get('/unsubscribe', [UnsubscribeController::class, 'show']);
    $router->post('/unsubscribe', [UnsubscribeController::class, 'show']);
    $router->post('/api/v1/unsubscribe/resub', [UnsubscribeController::class, 'resubscribe']);
};
