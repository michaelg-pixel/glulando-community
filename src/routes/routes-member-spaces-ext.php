<?php
/**
 * glulando — Member Spaces Ext Routes v1.8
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
 *   Bewusst eigene Top-Level-Pfade (kein /spaces/...), damit keine Kollision mit
 *   der Wildcard /spaces/{id} aus routes-member.php entstehen kann.
 * v1.5 25.07.2026: + /recipes/log (GET/POST) und /recipes/prefs (GET/POST) —
 *   Mahlzeiten-Log und persoenliche Ernaehrungs-Praeferenzen.
 * v1.4 25.07.2026: + POST /recipes/match (RecipeExtraController) — Kuehlschrank-
 *   Treffer gegen die gesammelten Rezepte, deterministisch, ohne AI-Call.
 * v1.3 25.07.2026: + POST /mealplan/settings (SuperAdmin-only, Rollencheck im
 *   Controller). Steht ebenfalls VOR der Wildcard /mealplan/{id}.
 * v1.2 25.07.2026: + Ernaehrungsplan-Routen (/mealplan/*). Sie liegen bewusst
 *   hier statt in einer eigenen Datei, weil dieser Loader bereits sicher in
 *   api.php eingebunden ist — api.php wird dafuer nicht angefasst.
 *   WICHTIG: statische Routen (/mealplan/config, /mealplan/my) stehen VOR
 *   der Wildcard /mealplan/{id} (Projektregel Routen-Reihenfolge).
 * v1.1 04.06.2026: + GET/POST /spaces/{id}/posts + POST /spaces/{id}/quality-check.
 *   Diese Routen lebten bisher nur in routes-member-spaces.php, die NICHT im
 *   api.php-Loader eingebunden ist. Der Mobile-WA-Space-Feed (Basis-Renderer in
 *   member-wa-content.js -> loadSpacePosts) ruft GET /spaces/{id}/posts -> 404
 *   -> "Keine Beitraege" bei Ankuendigungs-/Event-Spaces. GET /posts mappt wie
 *   /feed auf memberFeed; POST /posts auf createSpacePost.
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
    }, [new AuthMiddleware()]);
};
