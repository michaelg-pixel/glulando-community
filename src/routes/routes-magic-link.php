<?php
/**
 * glulando.de — Magic Link Routes v1.1
 * v1.1 10.08.2026: + GET /kurs/zugang — Magic-Link-Einloesung nach DS24-Kauf
 *   fuer den tenant-losen Mitgliederbereich. Loest das beim Kauf erzeugte
 *   course_access_token ein (MemberMagicLoginController), setzt die
 *   gl_member-Cookies und leitet direkt in den Kurs. Ersetzt das temporaere
 *   Klartext-Passwort in der Kauf-Mail (CoursePaymentService v1.6).
 *   Statischer Pfad, zweites Segment 'zugang' -> keine Kollision mit
 *   /kurs/danke/{slug} aus routes-course-thanks.php.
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

    // v1.1 — Mitgliederbereich: Magic Link aus der Kauf-Mail einloesen
    $router->get('/kurs/zugang', [MemberMagicLoginController::class, 'login']);
};
