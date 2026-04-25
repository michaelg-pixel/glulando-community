<?php
/**
 * glulando — Cron Referral Routes v1.0
 * POST /api/v1/cron/referral-fraud-process — Verarbeitet pending_review Referral-Rewards
 *   nach 48h: vergibt Punkte/Credits an Werber bei legitimen Joins, blockiert Fraud-Cases.
 *   Auth via X-CRON-KEY Header ODER ?key= Query-Param. Secret via ENV CRON_SECRET.
 */

use Glulando\Services\ReferralFraudService;
use Glulando\Core\Response;

return function ($router) {

    $router->post('/api/v1/cron/referral-fraud-process', function () {
        $key = $_SERVER['HTTP_X_CRON_KEY'] ?? $_GET['key'] ?? '';
        $expected = getenv('CRON_SECRET') ?: 'glulando-cron-2026';
        if ($key !== $expected) {
            Response::error('Unauthorized', 401);
            return;
        }

        try {
            $service = new ReferralFraudService();
            $result = $service->cronProcessPending();
            error_log('[CronReferralFraud] granted=' . ($result['granted'] ?? 0) . ' blocked=' . ($result['blocked'] ?? 0));
            Response::success([
                'granted' => (int) ($result['granted'] ?? 0),
                'blocked' => (int) ($result['blocked'] ?? 0),
                'processed_at' => date('c'),
            ]);
        } catch (\Throwable $e) {
            error_log('[CronReferralFraud] FAILED: ' . $e->getMessage());
            Response::error('Cron failed: ' . $e->getMessage(), 500);
        }
    });

};
