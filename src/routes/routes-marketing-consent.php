<?php
/**
 * glulando — Marketing-Consent Routes v1.0
 * Nachgelagertes Newsletter-Opt-in (Karte im Feed statt Checkbox im Formular):
 *   GET  /api/v1/consent/marketing  — soll die Karte gezeigt werden?
 *   POST /api/v1/consent/marketing  — { accepted: true|false }
 *
 * Auth-pflichtig: die Einwilligung wird erst eingeholt, wenn der Member
 * bereits eingeloggt ist. Statische Pfade, keine Wildcards.
 */

use Glulando\Controllers\MarketingConsentController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/consent/marketing',  [MarketingConsentController::class, 'status']);
        $r->post('/consent/marketing', [MarketingConsentController::class, 'submit']);
    }, [new AuthMiddleware()]);
};
