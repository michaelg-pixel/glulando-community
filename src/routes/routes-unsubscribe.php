<?php
/**
 * glulando.de — Unsubscribe Routes v1.0
 *
 * 1-Click DSGVO-konforme Abmeldung ohne Login.
 *   GET  /unsubscribe?t={token}            HTML-Bestaetigungsseite
 *   POST /api/v1/unsubscribe/resub         Re-Subscribe (Token-basiert)
 */

use Glulando\Controllers\UnsubscribeController;

return function ($router) {
    $router->get('/unsubscribe', [UnsubscribeController::class, 'show']);
    $router->post('/api/v1/unsubscribe/resub', [UnsubscribeController::class, 'resubscribe']);
};
