<?php
/**
 * routes-booking.php — Terminbuchung (Calendly-Clone) v1.1
 * v1.1: FIX Layout — #bk-app trug selbst .bk-skel (fixe 220px Hoehe +
 *       Shimmer-Hintergrund blieben nach Render) -> Kalender lief ueber
 *       die Card hinaus. Skeleton jetzt als INNERES Element; JS-Cache-Bust v=2.
 *
 * Public:
 *   GET  /termin/{slug}                          — Buchungsseite (HTML-Shell, mobil-first)
 *   GET  /api/v1/booking/public/{slug}           — Konfig
 *   GET  /api/v1/booking/public/{slug}/slots     — freie Slots (?month=YYYY-MM)
 *   POST /api/v1/booking/public/{slug}/book      — buchen
 *   GET  /api/v1/booking/cancel/{token}          — Gast-Storno
 *
 * Admin (Auth):
 *   /api/v1/admin/booking/event-types [GET|POST]
 *   /api/v1/admin/booking/event-types/{id} [PATCH|DELETE]
 *   /api/v1/admin/booking/appointments [GET]
 *   /api/v1/admin/booking/appointments/{id}/cancel [POST]
 */

use Glulando\Controllers\BookingController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {

    // ─── Public Buchungsseite (Shell, JS macht den Rest) ───
    $router->get('/termin/{slug}', function (array $params) {
        $slug = htmlspecialchars((string)($params['slug'] ?? ''), ENT_QUOTES, 'UTF-8');
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<meta name="robots" content="noindex">'
           . '<title>Termin buchen</title>'
           . '<style>'
           . ':root{--p:#6366f1}*{box-sizing:border-box;margin:0;padding:0}'
           . 'body{font-family:system-ui,-apple-system,sans-serif;background:#f1f5f9;color:#1e293b;min-height:100vh}'
           . '.bk-wrap{max-width:520px;margin:0 auto;padding:16px}'
           . '.bk-card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:20px;margin-top:16px;box-shadow:0 1px 3px rgba(0,0,0,.05)}'
           . '.bk-head{text-align:center;padding-top:20px}.bk-head img{max-height:44px;border-radius:8px}'
           . '.bk-title{font-size:20px;font-weight:700;margin-top:10px}.bk-sub{font-size:13px;color:#64748b;margin-top:6px;line-height:1.5}'
           . '.bk-meta{display:flex;gap:12px;justify-content:center;margin-top:10px;font-size:12.5px;color:#475569;flex-wrap:wrap}'
           . '.bk-cal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px}'
           . '.bk-cal-head b{font-size:15px}'
           . '.bk-nav{width:36px;height:36px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;font-size:16px;cursor:pointer}'
           . '.bk-nav:disabled{opacity:.35;cursor:default}'
           . '.bk-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:4px;text-align:center}'
           . '.bk-dow{font-size:11px;color:#94a3b8;font-weight:600;padding:4px 0}'
           . '.bk-day{aspect-ratio:1;border:none;border-radius:10px;background:transparent;font-size:14px;cursor:default;color:#cbd5e1}'
           . '.bk-day.on{background:#eef2ff;color:var(--p);font-weight:700;cursor:pointer}'
           . '.bk-day.on:hover{background:var(--p);color:#fff}'
           . '.bk-day.sel{background:var(--p);color:#fff;font-weight:700}'
           . '.bk-slots{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:14px}'
           . '.bk-slot{padding:11px 4px;border:1.5px solid var(--p);border-radius:10px;background:#fff;color:var(--p);font-weight:600;font-size:13.5px;cursor:pointer}'
           . '.bk-slot:hover,.bk-slot.sel{background:var(--p);color:#fff}'
           . '.bk-lbl{font-size:12.5px;font-weight:600;margin:12px 0 4px;display:block}'
           . '.bk-in{width:100%;padding:12px;border:1px solid #e2e8f0;border-radius:10px;font-size:15px;font-family:inherit}'
           . '.bk-btn{width:100%;padding:14px;margin-top:16px;border:none;border-radius:12px;background:var(--p);color:#fff;font-size:15px;font-weight:700;cursor:pointer}'
           . '.bk-btn:disabled{opacity:.5;cursor:default}'
           . '.bk-back{background:none;border:none;color:#64748b;font-size:13px;cursor:pointer;padding:6px 0;margin-bottom:6px}'
           . '.bk-err{color:#dc2626;font-size:13px;margin-top:10px;text-align:center}'
           . '.bk-ok{text-align:center;padding:12px 0}.bk-ok .big{font-size:44px}'
           . '.bk-meet{display:inline-block;margin-top:14px;padding:12px 18px;background:var(--p);color:#fff;border-radius:12px;text-decoration:none;font-weight:700;font-size:14px}'
           . '.bk-ics{display:inline-block;margin-top:10px;color:var(--p);font-size:13px;text-decoration:underline;cursor:pointer}'
           . '.bk-skel{height:220px;border-radius:12px;background:linear-gradient(90deg,#f1f5f9,#e2e8f0,#f1f5f9);background-size:200% 100%;animation:bk-sh 1.2s infinite}'
           . '@keyframes bk-sh{0%{background-position:200% 0}100%{background-position:-200% 0}}'
           . '.bk-foot{text-align:center;font-size:11px;color:#94a3b8;padding:20px 0}'
           . '</style></head><body>'
           . '<div class="bk-wrap" id="gl-booking" data-slug="' . $slug . '">'
           . '<div class="bk-head" id="bk-head"></div>'
           . '<div class="bk-card"><div id="bk-app"><div class="bk-skel"></div></div></div>'
           . '<div class="bk-foot">Powered by glulando</div>'
           . '</div>'
           . '<script src="/assets/js/booking-public.js?v=2"></script>'
           . '</body></html>';
    });

    // ─── Public API ───
    $router->get('/api/v1/booking/public/{slug}/slots', [BookingController::class, 'publicSlots']);
    $router->get('/api/v1/booking/public/{slug}',        [BookingController::class, 'publicConfig']);
    $router->post('/api/v1/booking/public/{slug}/book',  [BookingController::class, 'publicBook']);
    $router->get('/api/v1/booking/cancel/{token}',       [BookingController::class, 'publicCancel']);

    // ─── Admin API (Auth) ───
    $router->group('/api/v1/admin/booking', function ($r) {
        // Statische Routen VOR Wildcards
        $r->get('/event-types',    [BookingController::class, 'adminList']);
        $r->post('/event-types',   [BookingController::class, 'adminCreate']);
        $r->get('/appointments',   [BookingController::class, 'adminAppointments']);
        $r->patch('/event-types/{id}',  [BookingController::class, 'adminUpdate']);
        $r->delete('/event-types/{id}', [BookingController::class, 'adminDelete']);
        $r->post('/appointments/{id}/cancel', [BookingController::class, 'adminCancelAppointment']);
    }, [new AuthMiddleware()]);
};
