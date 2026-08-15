<?php
/**
 * glulando — Admin Referral-Gift Routes v1.0
 *
 * Willkommensgeschenk-Pool (Double-Sided Incentive).
 * Eigene Datei statt Erweiterung von routes-admin-engagement.php,
 * damit die bestehenden Referral-Routen unangetastet bleiben.
 *
 * Routen sind statisch — kein Konflikt mit Wildcards, da es unter
 * /referral/ keine {id}-Route gibt.
 * Eingebunden in routes-admin.php (Gruppe /api/v1/admin,
 * Auth + RoleMiddleware::admin + FeatureMiddleware).
 */

use Glulando\Controllers\ReferralGiftController;

return function ($r) {
    $r->get('/referral/gift-options',   [ReferralGiftController::class, 'adminOptions']);
    $r->get('/referral/gift-config',    [ReferralGiftController::class, 'adminGet']);
    $r->patch('/referral/gift-config',  [ReferralGiftController::class, 'adminSave']);
};
