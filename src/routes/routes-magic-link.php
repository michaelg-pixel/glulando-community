<?php
/**
 * glulando.de — Magic Link Routes v1.2
 * v1.2 10.08.2026: FIX Magic-Link-Pfad von /kurs/zugang auf
 *   /kurs/danke/zugang geaendert. public/index.php dispatcht Nicht-/api/-
 *   Pfade nur ueber eine Whitelist; /kurs/zugang stand dort nicht drin und
 *   fiel damit in den SPA-Fallback (app.php) -> Kaeufer landete auf der
 *   Login-Seite statt im Kurs. Der Block
 *     preg_match('#^/kurs/danke/[a-z0-9][a-z0-9\-_]*$#i', ...)
 *   in index.php (v3.21) deckt /kurs/danke/zugang bereits ab -> kein
 *   Eingriff in index.php noetig. Die Route wird hier VOR
 *   routes-course-thanks.php (/kurs/danke/{slug}) geladen und gewinnt
 *   daher im Router (first match wins). Kein Kurs/Bundle mit Slug
 *   'zugang' vorhanden -> keine Beschattung.
 * v1.1 10.08.2026: + Magic-Link-Einloesung nach DS24-Kauf fuer den
 *   tenant-losen Mitgliederbereich (MemberMagicLoginController).
 *
 * v1.0 — Public (kein Auth) — passwortloser Zugang fuer Member:
 *   POST /api/v1/auth/magic         — Link anfordern (Signup + Login in einem)
 *   POST /api/v1/auth/magic/verify  — Token oder 6-stelligen Code einloesen
 *
 * Statische Pfade, keine Wildcards -> keine Kollision mit bestehenden
 * /api/v1/auth/*-Routen. Der Passwort-Login bleibt unveraendert bestehen.
 */

use Glulando\Controllers\MagicLinkController;
use Glulando\Controllers\MemberMagicLoginController;

return function ($router) {
    $router->post('/api/v1/auth/magic', [MagicLinkController::class, 'request']);
    $router->post('/api/v1/auth/magic/verify', [MagicLinkController::class, 'verify']);

    // v1.2 — Mitgliederbereich: Magic Link aus der Kauf-Mail einloesen.
    // MUSS vor /kurs/danke/{slug} (routes-course-thanks.php) registriert sein.
    $router->get('/kurs/danke/zugang', [MemberMagicLoginController::class, 'login']);
};
