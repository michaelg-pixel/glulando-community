<?php
/**
 * Marketing Public Routes — Founders-Waitlist + Launch-Notify + Push + Confirm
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
};
