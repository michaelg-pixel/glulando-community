<?php
/**
 * glulando — Push Notification Routes v3.2
 * v3.2: + /optin-confirm (PushOptinConfirmController::confirm) — schreibt
 *        users.push_optin nach einem BEWUSSTEN Opt-in. Ohne das lieferte
 *        /optin-status dauerhaft opted_in=false, der Guard-Patch loeschte
 *        die frische Subscription wieder und der Banner kam endlos zurueck.
 * v3.1: + /endpoint-status (PushHealthController::endpointStatus) — der Client
 *        fragt, ob sein eigenes Abo vom Push-Dienst als abgelaufen gemeldet
 *        wurde. Ohne das schickt der Browser sein totes Abo endlos wieder hoch
 *        und Pushes gehen still verloren (Versand meldet "sent", nichts kommt an).
 * v3.0: + /optin-status (PushOptinStatusController::status) — liefert das
 *        serverseitige push_optin des Members. Notwendig, weil
 *        Notification.permission an der Origin haengt und nicht am User:
 *        ueber Ref-Links geworbene Member bekamen sonst Push-Punkte, ohne
 *        die Checkbox bei der Registrierung gesetzt zu haben.
 * v2.9: + /reward-optin (PushController::rewardOptin) — Member erhaelt einmalig
 *        Punkte fuers Aktivieren von Push (Earn-Rule 'push_enabled', is_once).
 * v2.8: + /campaign/analytics/ab (PushCampaignController::abAnalytics) —
 *        rein lesende A/B-Kampagnen-Auswertung (CTR-Gewinner). Kein Versand.
 * v2.7: + Kampagnen-Routen (PushCampaignController) — Aktions-Targeting,
 *        geplante Pushes, Launch-Sequenz, A/B-Titel. /admin/push UI.
 * v2.6: + /admin/push/limit-status (PushLimitController) — Frontend-Hinweis +
 *        Upgrade-CTA fuer Nicht-Kaeufer von 'unlimited_push_notifications'.
 * v2.5: + per-trigger preferences (Lite)
 * v2.4: + analytics + track-open/track-click (public, called from SW)
 * v2.3: + Push-only registration endpoint (no auth required)
 * v2.2: + Push Funnel Routes (KI-Serien Generator)
 * v2.1: + subscriber-count for social proof (member auth)
 */

use Glulando\Controllers\PushController;
use Glulando\Controllers\PushCampaignController;
use Glulando\Controllers\PushLimitController;
use Glulando\Controllers\PushFunnelController;
use Glulando\Controllers\PushRegisterController;
use Glulando\Controllers\PushPreferencesController;
use Glulando\Controllers\PushOptinStatusController;
use Glulando\Controllers\PushOptinConfirmController;
use Glulando\Controllers\PushHealthController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Public (no auth)
    $router->get('/api/v1/push/vapid-key', [PushController::class, 'vapidKey']);
    $router->post('/api/v1/push/register', [PushRegisterController::class, 'register']);

    // Tracking endpoints (public, called from Service Worker — no auth)
    $router->post('/api/v1/push/track-open/{id}', [PushController::class, 'trackOpen']);
    $router->post('/api/v1/push/track-click/{id}', [PushController::class, 'trackClick']);

    $router->group('/api/v1/push', function ($r) {
        $r->post('/subscribe', [PushController::class, 'subscribe']);
        $r->post('/unsubscribe', [PushController::class, 'unsubscribe']);
        $r->post('/reward-optin', [PushController::class, 'rewardOptin']);
        $r->post('/invite-notify', [PushController::class, 'inviteNotify']);
        $r->get('/subscriber-count', [PushController::class, 'subscriberCount']);

        // v3.1: Health-Check des eigenen Abos (Re-Subscribe-Mechanik)
        $r->post('/endpoint-status', [PushHealthController::class, 'endpointStatus']);

        // v3.0: echtes Opt-in des Members (Quelle der Wahrheit fuer den Client)
        $r->get('/optin-status', [PushOptinStatusController::class, 'status']);

        // v3.2: Opt-in nach bewusster Nutzeraktion persistieren
        $r->post('/optin-confirm', [PushOptinConfirmController::class, 'confirm']);

        // Lite: per-trigger preferences (member-side)
        $r->get('/preferences', [PushPreferencesController::class, 'get']);
        $r->post('/preferences', [PushPreferencesController::class, 'set']);
    }, [new AuthMiddleware()]);

    $router->group('/api/v1/admin/push', function ($r) {
        $r->post('/test', [PushController::class, 'testPush']);
        $r->post('/broadcast', [PushController::class, 'broadcast']);
        $r->get('/stats', [PushController::class, 'stats']);
        $r->get('/limit-status', [PushLimitController::class, 'status']);
        $r->get('/analytics', [PushController::class, 'analytics']);
        $r->post('/generate-image', [PushController::class, 'generateImage']);

        // v2.7: Kampagnen — Targeting + Planung (statische Routen VOR Wildcards)
        $r->get('/campaign/options',        [PushCampaignController::class, 'options']);
        $r->get('/campaign/target-count',   [PushCampaignController::class, 'targetCount']);
        $r->get('/campaign/analytics/ab',   [PushCampaignController::class, 'abAnalytics']);
        $r->post('/campaign/send',          [PushCampaignController::class, 'send']);
        $r->post('/campaign/schedule',      [PushCampaignController::class, 'schedule']);
        $r->get('/campaign/scheduled',      [PushCampaignController::class, 'scheduledList']);
        $r->post('/campaign/scheduled/{id}/cancel', [PushCampaignController::class, 'cancel']);

        // Push Funnel — KI-Serien Generator
        $r->post('/funnel/generate',        [PushFunnelController::class, 'generate']);
        $r->get('/funnel/series',           [PushFunnelController::class, 'listSeries']);
        $r->post('/funnel/series',          [PushFunnelController::class, 'saveSeries']);
        $r->delete('/funnel/series/{id}',   [PushFunnelController::class, 'deleteSeries']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
