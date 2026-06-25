<?php
/**
 * glulando.de — Webinar Chat Route v1.0
 * Public Live-Chat-Endpoint im Webinarraum (Teilnehmer nicht eingeloggt).
 * Rate-Limit + Logging im Controller. Kein Auth-Middleware.
 *   POST /api/v1/webinar-chat/{id}
 */

use Glulando\Controllers\WebinarChatController;

return function ($router) {
    $router->post('/api/v1/webinar-chat/{id}', [WebinarChatController::class, 'send']);
};
