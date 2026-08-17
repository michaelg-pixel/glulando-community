<?php
/**
 * glulando - Referral Share / Gift-Choice / DS24-Info Routes v1.2 (17.08.2026)
 *
 * v1.2: + POST /referral/ai-image (ReferralShareImageController::create).
 *   Erzeugt ein teilbares Werbebild zum Einladungslink: KI-Hintergrund,
 *   Hook passend zum gewaehlten Geschenk, KI-Kennzeichnung fest eingebrannt.
 *
 * v1.1: + GET /referral/ds24-info (ReferralDs24Controller::memberInfo).
 *   Dieselbe Luecke wie unten: member-referral-ds24-patch.js v3.0 wurde
 *   gebaut, damit im Provisions-Modal nicht laenger eine fest verdrahtete
 *   "10 %" steht - die Route wurde aber nie registriert. Der Aufruf schlug
 *   fail-silent fehl, das Frontend fiel auf genau die 10 % zurueck, die
 *   ersetzt werden sollten. Der Admin-Wert aus referral_settings kam beim
 *   Mitglied also nie an.
 *
 * v1.0: Diese Endpunkte existierten als Controller, waren aber NIE registriert.
 * Folge: member-course-share-patch.js und member-referral-gift-patch.js
 * bekamen 404 und entfernten ihre Karte still - die Funktion war faktisch tot.
 *
 * Member (Auth):
 *   GET  /api/v1/referral/share-context   Kontext + Link + Textvorlagen
 *   POST /api/v1/referral/share-gift      Kurs als eigenes Geschenk setzen
 *   GET  /api/v1/referral/gift-choice     Pool + eigene Wahl
 *   POST /api/v1/referral/gift-choice     Wahl speichern
 *   GET  /api/v1/referral/ds24-info       Provisionssatz + Anmeldelink
 *   POST /api/v1/referral/ai-image        KI-Werbebild (Story / Feed-Post)
 *
 * Alle Pfade statisch - keine Kollision mit {id}/{slug}-Wildcards.
 * Registriert in: src/routes/api.php (MEMBER-Block)
 */

use Glulando\Controllers\ReferralShareController;
use Glulando\Controllers\ReferralGiftController;
use Glulando\Controllers\ReferralDs24Controller;
use Glulando\Controllers\ReferralShareImageController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/referral/share-context', [ReferralShareController::class, 'context']);
        $r->post('/referral/share-gift',   [ReferralShareController::class, 'setGift']);
        $r->get('/referral/gift-choice',   [ReferralGiftController::class, 'memberGet']);
        $r->post('/referral/gift-choice',  [ReferralGiftController::class, 'memberSet']);
        $r->get('/referral/ds24-info',     [ReferralDs24Controller::class, 'memberInfo']);
        $r->post('/referral/ai-image',     [ReferralShareImageController::class, 'create']);
    }, [new AuthMiddleware()]);
};
