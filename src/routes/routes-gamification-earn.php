<?php
/**
 * glulando — Gamification Earn Rules Routes v1.7
 * v1.7: + /admin/gamification/redemptions (Praemien-Einloesungen je Mitglied)
 * v1.6: + /gamification/achievements-batch (Abzeichen fuer Feed-Autoren)
 * v1.5: + /gamification/points-badges (Batch-Punktestand fuer Avatar-Badge)
 * v1.4: + Onboarding-Checklist (MemberOnboardingChecklistController)
 * v1.3: + /gamification/balance (leichtgewichtiger Chip-Endpoint)
 * v1.2: Korrekte Middleware (AuthMiddleware + RoleMiddleware::admin())
 */

use Glulando\Controllers\GamificationEarnController;
use Glulando\Controllers\GamificationRedemptionsController;
use Glulando\Controllers\MemberOnboardingChecklistController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {

    // ─── MEMBER ROUTES (Auth required) ─────────────────────
    $router->group('/api/v1', function ($r) {
        $r->get('/gamification/balance',      [GamificationEarnController::class, 'balance']);
        $r->get('/gamification/points-badges', [GamificationEarnController::class, 'pointsBadges']);
        $r->get('/gamification/profile',      [GamificationEarnController::class, 'profile']);
        $r->get('/gamification/earn-rules',   [GamificationEarnController::class, 'earnRules']);
        $r->get('/gamification/leaderboard',  [GamificationEarnController::class, 'leaderboard']);
        $r->get('/gamification/achievements-batch', [GamificationEarnController::class, 'achievementsBatch']);
        $r->get('/gamification/achievements', [GamificationEarnController::class, 'achievements']);
        $r->get('/gamification/onboarding-checklist',  [MemberOnboardingChecklistController::class, 'status']);
        $r->post('/gamification/onboarding-tour-done', [MemberOnboardingChecklistController::class, 'tourDone']);
    }, [new AuthMiddleware()]);

    // ─── ADMIN ROUTES (Auth + Admin required) ──────────────
    $router->group('/api/v1/admin', function ($r) {
        // Statische Route VOR evtl. Wildcards
        $r->get('/gamification/redemptions',        [GamificationRedemptionsController::class, 'index']);
        $r->get('/gamification/earn-rules',          [GamificationEarnController::class, 'adminListRules']);
        $r->post('/gamification/earn-rules',         [GamificationEarnController::class, 'adminCreateRule']);
        $r->patch('/gamification/earn-rules/{id}',   [GamificationEarnController::class, 'adminUpdateRule']);
        $r->delete('/gamification/earn-rules/{id}',  [GamificationEarnController::class, 'adminDeleteRule']);
        $r->post('/gamification/seed-rules',         [GamificationEarnController::class, 'adminSeedRules']);
        $r->post('/gamification/award-action',       [GamificationEarnController::class, 'adminAwardAction']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
