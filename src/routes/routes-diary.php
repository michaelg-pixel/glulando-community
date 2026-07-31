<?php
/**
 * glulando — Erfolgs-Tagebuch Routes v2.1
 * v2.1 31.07.2026: + POST /health-consent/delete-diary (Art. 17). Bewusst
 *       OHNE HealthConsentMiddleware — nach einem Widerruf muss die Loeschung
 *       weiterhin moeglich sein, sonst waeren die Daten unloeschbar eingesperrt.
 * v2.0 31.07.2026: ART.9-GATE. Das Tagebuch erfasst Gewicht, Hunger, Schlaf,
 *       Stimmung und Fotos -> Gesundheitsdaten nach Art. 9 Abs. 1 DSGVO.
 *       Schreibende Endpoints und die KI-Auswertungen laufen jetzt zusaetzlich
 *       durch HealthConsentMiddleware: ohne protokollierte, ausdrueckliche
 *       Einwilligung -> 403 CONSENT_REQUIRED:health_diary.
 *       Bewusst NICHT gegated: /diary/status und /diary/entries — das Frontend
 *       muss den Zustand laden koennen, um das Einwilligungs-Sheet zu zeigen,
 *       und der Zugriff auf die eigenen bereits gespeicherten Daten bleibt
 *       moeglich (Art. 15). + /health-consent/* zum Erteilen/Widerrufen.
 * v1.3: + GET /diary/next-goal (KI-Anschlussziel-Vorschlag nach Zielabschluss).
 * v1.2: + POST /diary/goal (Ziel setzen/aendern).
 * v1.1: + POST /diary/share (Erfolg in Wins-Space/Feed teilen).
 * Member-Endpoints (Auth): Check-in, Status, Eintraege, Wochen-Rueckblick.
 */

use Glulando\Controllers\DiaryController;
use Glulando\Controllers\HealthConsentController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\HealthConsentMiddleware;

return function ($router) {

    // ── Einwilligung + Loeschung: nur Auth. Beides muss auch nach einem
    //    Widerruf erreichbar bleiben (Art. 7 Abs. 3 / Art. 17).
    //    Statische Pfade vor dem allgemeinen POST /health-consent.
    $router->group('/api/v1', function ($r) {
        $r->get('/health-consent/status',        [HealthConsentController::class, 'status']);
        $r->post('/health-consent/delete-diary', [HealthConsentController::class, 'deleteDiaryData']);
        $r->post('/health-consent',              [HealthConsentController::class, 'save']);
    }, [new AuthMiddleware()]);

    // ── Lesend: ohne Gate (Zustand + eigene Daten, Art. 15) ──
    $router->group('/api/v1', function ($r) {
        $r->get('/diary/status',  [DiaryController::class, 'status']);
        $r->get('/diary/entries', [DiaryController::class, 'entries']);
    }, [new AuthMiddleware()]);

    // ── Schreibend + KI-Auswertung: nur mit Art.9-Einwilligung ──
    $router->group('/api/v1', function ($r) {
        $r->get('/diary/week-summary', [DiaryController::class, 'weekSummary']);
        $r->get('/diary/next-goal',    [DiaryController::class, 'nextGoal']);
        $r->post('/diary/checkin',     [DiaryController::class, 'checkin']);
        $r->post('/diary/share',       [DiaryController::class, 'share']);
        $r->post('/diary/goal',        [DiaryController::class, 'saveGoal']);
    }, [new AuthMiddleware(), new HealthConsentMiddleware('health_diary')]);
};
