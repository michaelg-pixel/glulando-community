<?php
/**
 * glulando.de — DS24-Referral Routes v1.1
 *
 * Member (Auth):      GET /api/v1/me/ds24-referral
 *   Gibt die serverseitig gespeicherte Partnerkennung des eingeloggten
 *   Mitglieds zurueck, damit gl-ds24-aff.js den Kauf-Link auch dann korrekt
 *   zuordnen kann, wenn der Cookie nicht mehr existiert.
 *
 * Superadmin (Auth):  GET /api/v1/superadmin/partner-leads
 *   Leads und Mitglieder je DS24-Partner (read-only).
 *
 * Beide Pfade statisch — keine Kollision mit {id}-Wildcards.
 * Registriert in: src/routes/api.php (MEMBER-Block)
 */

use Glulando\Controllers\Ds24ReferralController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/me/ds24-referral', [Ds24ReferralController::class, 'mine']);
    }, [new AuthMiddleware()]);

    $router->group('/api/v1/superadmin', function ($r) {
        $r->get('/partner-leads', [Ds24ReferralController::class, 'leads']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
