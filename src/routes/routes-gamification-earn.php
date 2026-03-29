<?php
/**
 * glulando — Gamification Earn Rules Routes v1.0
 * Admin: Earn Rules CRUD + Seed
 * Member: Profile, Earn Rules, Leaderboard, Achievements
 */

use Glulando\Controllers\GamificationEarnController;

return function ($router) {

    // ─── MEMBER ROUTES (Auth required, registered in api.php) ──
    // Diese Routes werden im Member-Kontext registriert

    $router->get('/api/v1/gamification/profile', [GamificationEarnController::class, 'profile']);
    $router->get('/api/v1/gamification/earn-rules', [GamificationEarnController::class, 'earnRules']);
    $router->get('/api/v1/gamification/leaderboard', [GamificationEarnController::class, 'leaderboard']);
    $router->get('/api/v1/gamification/achievements', [GamificationEarnController::class, 'achievements']);

    // ─── ADMIN ROUTES ──────────────────────────────────────────
    $router->get('/api/v1/admin/gamification/earn-rules', [GamificationEarnController::class, 'adminListRules']);
    $router->post('/api/v1/admin/gamification/earn-rules', [GamificationEarnController::class, 'adminCreateRule']);
    $router->patch('/api/v1/admin/gamification/earn-rules/{id}', [GamificationEarnController::class, 'adminUpdateRule']);
    $router->delete('/api/v1/admin/gamification/earn-rules/{id}', [GamificationEarnController::class, 'adminDeleteRule']);
    $router->post('/api/v1/admin/gamification/seed-rules', [GamificationEarnController::class, 'adminSeedRules']);
    $router->post('/api/v1/admin/gamification/award-action', [GamificationEarnController::class, 'adminAwardAction']);
};
