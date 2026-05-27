<?php
/**
 * Marketing Public Routes — Founders-Waitlist + Launch-Notify + Push + Confirm
 * v1.2: + Pageview-Tracking (anonym, aggregiert) fuer Marketing-Seiten (z.B. /sale)
 * v1.1: + push-subscribe Endpoint
 */

use Glulando\Controllers\MarketingWaitlistController;

return function ($router) {
    $router->post('/api/v1/marketing/waitlist', [MarketingWaitlistController::class, 'joinWaitlist']);
    $router->post('/api/v1/marketing/launch-notify', [MarketingWaitlistController::class, 'notifyLaunch']);
    $router->post('/api/v1/marketing/push-subscribe', [MarketingWaitlistController::class, 'pushSubscribe']);
    $router->get('/api/v1/marketing/confirm', [MarketingWaitlistController::class, 'confirm']);

    // Slot-Counter für /founders Live-Anzeige
    $router->get('/api/v1/marketing/founders-stats', function () {
        $db = \Glulando\Core\Database::getInstance();
        $row = $db->queryOne("SELECT COUNT(*) AS c FROM founders_waitlist");
        $taken = $row ? (int)$row->c : 0;
        $cap = 100;
        \Glulando\Core\Response::success([
            'cap' => $cap,
            'taken' => $taken,
            'remaining' => max(0, $cap - $taken),
            'percent' => $cap > 0 ? min(100, round(($taken / $cap) * 100)) : 0,
        ]);
    });

    // Anonymer Pageview-Tracker (aggregiert pro Tag, kein Cookie, keine IP-Speicherung)
    // Whitelist der erlaubten Seiten verhindert Missbrauch als Open-Counter.
    $router->post('/api/v1/track/pageview', function () {
        $in = json_decode(file_get_contents('php://input'), true);
        if (!is_array($in)) $in = [];
        $page = isset($in['page']) ? substr(preg_replace('/[^a-z0-9_-]/i', '', (string)$in['page']), 0, 60) : '';
        $allowed = ['sale'];
        if (!in_array($page, $allowed, true)) {
            \Glulando\Core\Response::success(['ok' => false]);
            return;
        }
        $db = \Glulando\Core\Database::getInstance();
        $db->execute(
            "INSERT INTO marketing_page_views (page, day, views) VALUES (?, CURDATE(), 1)
             ON DUPLICATE KEY UPDATE views = views + 1",
            [$page]
        );
        \Glulando\Core\Response::success(['ok' => true]);
    });
};
