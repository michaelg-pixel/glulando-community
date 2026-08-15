<?php
/**
 * glulando — Admin Referral-Gift + DS24 Routes v1.1
 *
 * v1.1 15.08.2026: + /referral/ds24 (GET/PATCH, ReferralDs24Controller) —
 *   eigene DS24-Produkt-IDs, Provisionssatz (Anzeige) und Affiliate-
 *   Anmeldelink je Community.
 * v1.0: Willkommensgeschenk-Pool (Double-Sided Incentive).
 *
 * Eigene Datei statt Erweiterung von routes-admin-engagement.php,
 * damit die bestehenden Referral-Routen unangetastet bleiben.
 *
 * Routen sind statisch — kein Konflikt mit Wildcards, da es unter
 * /referral/ keine {id}-Route gibt.
 * Eingebunden in routes-admin.php (Gruppe /api/v1/admin,
 * Auth + RoleMiddleware::admin + FeatureMiddleware).
 */

use Glulando\Controllers\ReferralGiftController;
use Glulando\Controllers\ReferralDs24Controller;

return function ($r) {
    $r->get('/referral/gift-options',   [ReferralGiftController::class, 'adminOptions']);
    $r->get('/referral/gift-config',    [ReferralGiftController::class, 'adminGet']);
    $r->patch('/referral/gift-config',  [ReferralGiftController::class, 'adminSave']);

    // v1.1: DS24-Partnerprogramm dieser Community
    $r->get('/referral/ds24',   [ReferralDs24Controller::class, 'adminGet']);
    $r->patch('/referral/ds24', [ReferralDs24Controller::class, 'adminSave']);
};
