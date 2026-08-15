<?php
/**
 * glulando — Admin Referral-Gift + DS24 Routes v1.2
 *
 * v1.2 15.08.2026: + /referral/ds24-suggest (GET) — Produkt-IDs aus dem
 *   eigenen Bestand vorschlagen, damit die Freigabeliste nicht veraltet.
 *   Statische Route, steht vor keiner Wildcard.
 * v1.1 15.08.2026: + /referral/ds24 (GET/PATCH, ReferralDs24Controller) —
 *   eigene DS24-Produkt-IDs, Provisionssatz (Anzeige) und Affiliate-
 *   Anmeldelink je Community.
 * v1.0: Willkommensgeschenk-Pool (Double-Sided Incentive).
 *
 * Eigene Datei statt Erweiterung von routes-admin-engagement.php,
 * damit die bestehenden Referral-Routen unangetastet bleiben.
 * Eingebunden in routes-admin.php (Gruppe /api/v1/admin,
 * Auth + RoleMiddleware::admin + FeatureMiddleware).
 */

use Glulando\Controllers\ReferralGiftController;
use Glulando\Controllers\ReferralDs24Controller;

return function ($r) {
    $r->get('/referral/gift-options',   [ReferralGiftController::class, 'adminOptions']);
    $r->get('/referral/gift-config',    [ReferralGiftController::class, 'adminGet']);
    $r->patch('/referral/gift-config',  [ReferralGiftController::class, 'adminSave']);

    // v1.1/v1.2: DS24-Partnerprogramm dieser Community
    $r->get('/referral/ds24-suggest', [ReferralDs24Controller::class, 'suggest']);
    $r->get('/referral/ds24',         [ReferralDs24Controller::class, 'adminGet']);
    $r->patch('/referral/ds24',       [ReferralDs24Controller::class, 'adminSave']);
};
