<?php
/**
 * glulando.de — SuperAdmin SEO Routes v2.5
 * v2.5 26.05.2026: + POST /seo/discover (Seed -> DataForSEO Longtail-Discovery in der UI).
 * v2.4 24.05.2026: + GET /seo/rankings/status (GSC-Anbindungs-Status fuers Badge).
 * v2.3 24.05.2026: + GET /seo/rankings (SeoRankingAdminController) — echte
 *      Search-Console-Ranking-Auswertung (Woche/Monat/Jahr).
 * v2.2 23.05.2026: + YouTube-Pool GET/POST/DELETE /seo/youtube-pool.
 * v2.1 23.05.2026: + AutoPilot GET/PATCH /seo/autopilot (Voll-Auto-Schalter).
 * v2.0 23.05.2026: Freebie-Kurse read-only (echte Community-Kurse, webapp 1).
 * Steuerung des SEO-Leadgen-Systems (Auth + Superadmin-Rolle).
 */

use Glulando\Controllers\SeoAdminController;
use Glulando\Controllers\SeoRankingAdminController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/superadmin/seo', function ($r) {
        // Seiten — Static-Pfade VOR Wildcard {id}
        $r->get('/pages', [SeoAdminController::class, 'pages']);
        $r->post('/pages', [SeoAdminController::class, 'createKeywords']);
        $r->post('/pages/{id}/generate', [SeoAdminController::class, 'generate']);
        $r->patch('/pages/{id}/publish', [SeoAdminController::class, 'publishPage']);
        $r->delete('/pages/{id}', [SeoAdminController::class, 'deletePage']);

        // DataForSEO
        $r->post('/enrich', [SeoAdminController::class, 'enrich']);     // Volumen für bestehende Keywords
        $r->post('/discover', [SeoAdminController::class, 'discover']); // Seed -> neue Longtails finden

        // AutoPilot (Voll-Auto)
        $r->get('/autopilot', [SeoAdminController::class, 'autopilotGet']);
        $r->patch('/autopilot', [SeoAdminController::class, 'autopilotSave']);

        // Rankings — echte Search-Console-Auswertung (Woche/Monat/Jahr)
        // Static-Pfad /rankings/status VOR /rankings (kein Konflikt, aber sauber)
        $r->get('/rankings/status', [SeoRankingAdminController::class, 'status']);
        $r->get('/rankings', [SeoRankingAdminController::class, 'rankings']);

        // Freebie-Kurse (read-only — echte Kurse der eigenen Community)
        $r->get('/courses', [SeoAdminController::class, 'courses']);

        // YouTube-Pool (eigene Videos → Auto-Match bei Generierung)
        // Static-Pfade VOR Wildcard {id}
        $r->get('/youtube-pool', [SeoAdminController::class, 'youtubePoolList']);
        $r->post('/youtube-pool', [SeoAdminController::class, 'youtubePoolAdd']);
        $r->delete('/youtube-pool/{id}', [SeoAdminController::class, 'youtubePoolDelete']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};
