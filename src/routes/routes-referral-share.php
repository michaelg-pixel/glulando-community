<?php
/**
 * glulando — Referral Share / Gift-Choice Routes v1.0 (17.08.2026)
 *
 * Diese Endpunkte existierten als Controller, waren aber NIE registriert.
 * Folge: member-course-share-patch.js und member-referral-gift-patch.js
 * bekamen 404 und entfernten ihre Karte still — die Funktion war faktisch tot.
 *
 * Member (Auth):
 *   GET  /api/v1/referral/share-context?slug=…  Kontext + Link + Textvorlagen
 *   POST /api/v1/referral/share-gift            Kurs als eigenes Geschenk setzen
 *   GET  /api/v1/referral/gift-choice           Pool + eigene Wahl
 *   POST /api/v1/referral/gift-choice           Wahl speichern
 *
 * Alle Pfade statisch — keine Kollision mit {id}/{slug}-Wildcards.
 * Registriert in: src/routes/api.php (MEMBER-Block)
 */

use Glulando\Controllers\ReferralShareController;
use Glulando\Controllers\ReferralGiftController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/referral/share-context', [ReferralShareController::class, 'context']);
        $r->post('/referral/share-gift',   [ReferralShareController::class, 'setGift']);
        $r->get('/referral/gift-choice',   [ReferralGiftController::class, 'memberGet']);
        $r->post('/referral/gift-choice',  [ReferralGiftController::class, 'memberSet']);
    }, [new AuthMiddleware()]);
};
