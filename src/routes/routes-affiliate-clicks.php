<?php
/**
 * routes-affiliate-clicks.php v1.7
 * v1.7 23.08.2026: + fester CTA-Button-Text pro Affiliate-Produkt
 *        GET   /api/v1/admin/affiliate-products/cta-labels
 *        PATCH /api/v1/admin/affiliate-products/{id}/cta-label
 *        (AdminAffiliateCtaController). WICHTIG: die statische Route
 *        /cta-labels steht VOR /{id}/stats und /{id}/cta-label, sonst
 *        wuerde die Wildcard "cta-labels" als {id} schlucken.
 * v1.6 20.08.2026: + Kampagnen-Generator fuer AFFILIATE-PRODUKTE
 *        GET  /api/v1/admin/community-autopost/campaign/products
 *        POST /api/v1/admin/community-autopost/campaign-product
 *        (CommunityCampaignProductController). Bewusst hier statt in
 *        routes-admin-engagement.php: dieser Loader ist klein, bereits
 *        eingebunden und thematisch (Affiliate) passend — die grosse
 *        Engagement-Routendatei wird dafuer nicht angefasst. Keine Kollision
 *        mit den Kurs-Kampagnen-Routen (/campaign/courses, /campaign), da
 *        beide Pfade statisch und eindeutig sind.
 * v1.5 15.08.2026: + GET /api/v1/referral/invite/{code} (PUBLIC, kein Auth,
 *        ReferralInviteController). Liefert Vorname des Werbers, Community-
 *        Name und das Willkommensgeschenk fuer den Einladungs-Hero auf
 *        /register. Muss oeffentlich sein — der Geworbene hat naturgemaess
 *        noch kein Konto.
 *        Bewusst hier statt in routes-public.php: dieser Loader ist klein
 *        und bereits sicher eingebunden, api.php/routes-public.php werden
 *        dafuer nicht angefasst. Statischer Praefix, keine Wildcard-Kollision
 *        (die /referral/*-Routen der Member liegen in einer Auth-Gruppe und
 *        haben keine {id}-Wildcard).
 * v1.4: + POST /api/v1/community/affiliate/track (authentifizierter Klick-Track
 *        mit user_id fuer eingeloggte Member; autopost-Klicks waren bisher anonym).
 * v1.3: + POST /api/v1/community/widgets/click (Widget-Affiliate-Klicks tracken)
 * v1.2: + /admin/affiliate-products/stats-overview (Bulk-Stats für Produkt-Karten)
 *        WICHTIG: static route VOR /{id}/stats (Wildcard) registrieren!
 * v1.1: + /api/v1/community/affiliate-feed-meta
 * v1.0: Klick-Tracking + Stats.
 */

use Glulando\Controllers\AffiliateClickController;
use Glulando\Controllers\AdminAffiliateCtaController;
use Glulando\Controllers\CommunityWidgetController;
use Glulando\Controllers\ReferralInviteController;
use Glulando\Controllers\CommunityCampaignProductController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // PUBLIC: Klick-Tracking + Redirect (auch fuer Gaeste)
    $router->get('/api/v1/affiliate/click/{product_id}', [AffiliateClickController::class, 'track']);

    // PUBLIC v1.5: Einladungs-Info fuer den Hero auf /register (kein Auth).
    $router->get('/api/v1/referral/invite/{code}', [ReferralInviteController::class, 'publicInvite']);

    // AUTH: Feed-Meta + authentifizierter Klick-Track (Member + Admin)
    $router->group('/api/v1/community', function ($r) {
        $r->get('/affiliate-feed-meta', [AffiliateClickController::class, 'feedMeta']);
        // v1.4: authentifizierter Klick-Track (liefert finale URL als JSON)
        $r->post('/affiliate/track', [AffiliateClickController::class, 'trackAuthClick']);
        // v1.3: Widget-Klick-Tracking
        $r->post('/widgets/click', [CommunityWidgetController::class, 'trackClick']);
    }, [new AuthMiddleware()]);

    // ADMIN: Stats + CTA-Label — STATIC vor WILDCARD!
    $router->group('/api/v1/admin/affiliate-products', function ($r) {
        $r->get('/stats-overview', [AffiliateClickController::class, 'statsOverview']);
        // v1.7: statisch, muss vor jeder {id}-Wildcard stehen
        $r->get('/cta-labels',     [AdminAffiliateCtaController::class, 'labels']);
        $r->get('/{id}/stats',     [AffiliateClickController::class, 'stats']);
        $r->patch('/{id}/cta-label', [AdminAffiliateCtaController::class, 'save']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // ADMIN v1.6: Kampagnen-Generator fuer Affiliate-Produkte
    $router->group('/api/v1/admin/community-autopost', function ($r) {
        $r->get('/campaign/products',  [CommunityCampaignProductController::class, 'products']);
        $r->post('/campaign-product',  [CommunityCampaignProductController::class, 'generate']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
