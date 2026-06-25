<?php
/**
 * glulando.de — Webinar-Embed Routes v1.0
 * Public (kein Auth) — einbettbares Anmeldeformular fuer eigene Landeseiten.
 *   GET  /api/v1/webinar-embed/{slug}            Config (Slots, Titel, WA, mode)
 *   POST /api/v1/webinar-embed/{slug}/register   E-Mail-Anmeldung -> Raum-Link
 *   POST /api/v1/webinar-embed/{slug}/wa-click   WhatsApp-Klick-Tracking
 * CORS wird im Controller gesetzt (Embed laeuft auf Fremd-Domains).
 */

use Glulando\Controllers\WebinarEmbedController;

return function ($router) {
    $router->get('/api/v1/webinar-embed/{slug}', [WebinarEmbedController::class, 'config']);
    $router->post('/api/v1/webinar-embed/{slug}/register', [WebinarEmbedController::class, 'register']);
    $router->post('/api/v1/webinar-embed/{slug}/wa-click', [WebinarEmbedController::class, 'waClick']);
};
