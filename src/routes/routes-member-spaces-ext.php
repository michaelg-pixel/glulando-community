<?php
/**
 * glulando — Member Spaces Ext Routes v1.9
 * v1.9 15.08.2026: + GET /referral/ds24-info (ReferralDs24Controller) —
 *   Provisionssatz + Affiliate-Anmeldelink der jeweiligen Community fuer
 *   das Member-Modal. Bisher stand dort eine fest verdrahtete 10 %.
 * v1.8 15.08.2026: + /referral/share-context (GET) und /referral/share-gift
 *   (POST, ReferralShareController) — Teilen aus dem Kurs heraus.
 * v1.7 15.08.2026: + /referral/gift-choice (GET/POST, ReferralGiftController).
 *   Der Werber waehlt daraus EIN vom Admin freigegebenes Willkommensgeschenk
 *   fuer seine Eingeladenen. Bewusst hier statt in einer eigenen Datei, weil
 *   dieser Loader bereits sicher in api.php eingebunden ist — api.php wird
 *   dafuer nicht angefasst (gleiche Begruendung wie v1.2).
 *   Kein Konflikt mit den /referral/*-Routen aus routes-member.php: alle
 *   Segmente sind statisch, es gibt dort keine Wildcard /referral/{id}.
 * v1.6 27.07.2026: + /feed-unread, /feed-read, /feed-sorted (FeedReadsController).
 * v1.5 25.07.2026: + /recipes/log (GET/POST) und /recipes/prefs (GET/POST).
 * v1.4 25.07.2026: + POST /recipes/match (RecipeExtraController).
 * v1.3 25.07.2026: + POST /mealplan/settings (SuperAdmin-only).
 * v1.2 25.07.2026: + Ernaehrungsplan-Routen (/mealplan/*). Sie liegen bewusst
 *   hier statt in einer eigenen Datei, weil dieser Loader bereits sicher in
 *   api.php eingebunden ist — api.php wird dafuer nicht angefasst.
 *   WICHTIG: statische Routen stehen VOR der Wildcard /mealplan/{id}.
 * v1.1 04.06.2026: + GET/POST /spaces/{id}/posts + /quality-check.
 * v1.0: checkout / redeem-points / preview.
 * Gleiches /api/v1-Group + AuthMiddleware wie routes-member.php.
 * Wird in api.php (MEMBER-Block) eingebunden.
 */

use Glulando\Controllers\SpacesController;
use Glulando\Controllers\SpaceCheckoutController;
use Glulando\Controllers\MealPlanController;
use Glulando\Controllers\RecipeExtraController;
use Glulando\Controllers\FeedReadsController;
use Glulando\Controllers\ReferralGiftController;
use Glulando\Controllers\ReferralShareController;
use Glulando\Controllers\ReferralDs24Controller;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->post('/spaces/{id}/checkout', [SpaceCheckoutController::class, 'createCheckout']);
        $r->post('/spaces/{id}/redeem-points', [SpaceCheckoutController::class, 'redeemPoints']);
        $r->get('/spaces/{id}/preview', [SpacesController::class, 'memberPreview']);
        // v1.1: fehlende Space-Feed-Routen (Mobile-WA Basis-Renderer ruft /posts)
        $r->get('/spaces/{id}/posts', [SpacesController::class, 'memberFeed']);
        $r->post('/spaces/{id}/posts', [SpacesController::class, 'createSpacePost']);
        $r->post('/spaces/{id}/quality-check', [SpacesController::class, 'qualityPreCheck']);

        // v1.2/v1.3: Ernaehrungsplan (statische Routen zuerst!)
        $r->get('/mealplan/config', [MealPlanController::class, 'config']);
        $r->get('/mealplan/my', [MealPlanController::class, 'my']);
        $r->post('/mealplan/settings', [MealPlanController::class, 'saveSettings']);
        $r->post('/mealplan/generate', [MealPlanController::class, 'generate']);
        $r->get('/mealplan/{id}', [MealPlanController::class, 'show']);

        // v1.4/v1.5: Rezept-Zusatzfunktionen
        $r->post('/recipes/match', [RecipeExtraController::class, 'match']);
        $r->get('/recipes/log', [RecipeExtraController::class, 'logToday']);
        $r->post('/recipes/log', [RecipeExtraController::class, 'logToggle']);
        $r->get('/recipes/prefs', [RecipeExtraController::class, 'prefsGet']);
        $r->post('/recipes/prefs', [RecipeExtraController::class, 'prefsSave']);

        // v1.6: Ungelesen-Zaehler + Feed-Sortierung
        $r->get('/feed-unread', [FeedReadsController::class, 'unread']);
        $r->post('/feed-read', [FeedReadsController::class, 'markRead']);
        $r->get('/feed-sorted', [FeedReadsController::class, 'sorted']);

        // v1.7: Willkommensgeschenk — Auswahl des Werbers
        $r->get('/referral/gift-choice', [ReferralGiftController::class, 'memberGet']);
        $r->post('/referral/gift-choice', [ReferralGiftController::class, 'memberSet']);

        // v1.8: Teilen aus dem Kurs heraus
        $r->get('/referral/share-context', [ReferralShareController::class, 'context']);
        $r->post('/referral/share-gift', [ReferralShareController::class, 'setGift']);

        // v1.9: DS24-Provision + Anmeldelink dieser Community
        $r->get('/referral/ds24-info', [ReferralDs24Controller::class, 'memberInfo']);
    }, [new AuthMiddleware()]);
};
