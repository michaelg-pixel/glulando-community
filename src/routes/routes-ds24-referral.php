<?php
/**
 * glulando.de — DS24-Referral Routes v1.0
 *
 * Member (Auth): GET /api/v1/me/ds24-referral
 *   Gibt die serverseitig gespeicherte Partnerkennung des eingeloggten
 *   Mitglieds zurueck, damit gl-ds24-aff.js den Kauf-Link auch dann korrekt
 *   zuordnen kann, wenn der Cookie nicht mehr existiert.
 *
 * Statischer Pfad — keine Kollision mit {id}-Wildcards.
 * Registriert in: src/routes/api.php (MEMBER-Block)
 */

use Glulando\Controllers\Ds24ReferralController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/me/ds24-referral', [Ds24ReferralController::class, 'mine']);
    }, [new AuthMiddleware()]);
};
