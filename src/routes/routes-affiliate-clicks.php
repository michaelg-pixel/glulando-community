<?php
/**
 * routes-affiliate-clicks.php v1.5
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
use Glulando\Controllers\CommunityWidgetController;
use Glulando\Controllers\ReferralInviteController;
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

    // ADMIN: Stats — STATIC vor WILDCARD!
    $router->group('/api/v1/admin/affiliate-products', function ($r) {
        $r->get('/stats-overview', [AffiliateClickController::class, 'statsOverview']);
        $r->get('/{id}/stats',     [AffiliateClickController::class, 'stats']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
