<?php
/**
 * glulando.de — SEO-Lead Routes v1.0
 * Public (kein Auth) — Conversion-Funnel der Ratgeber-Seiten:
 *   POST /api/seo-lead          — Opt-in (E-Mail gegen Freebie) -> DOI-Mail
 *   GET  /api/seo-lead/confirm  — DOI-Bestätigung (?token=…) -> Freebie + HTML
 */

use Glulando\Controllers\SeoLeadController;

return function ($router) {
    $router->post('/api/seo-lead', [SeoLeadController::class, 'optin']);
    $router->get('/api/seo-lead/confirm', [SeoLeadController::class, 'confirm']);
};
