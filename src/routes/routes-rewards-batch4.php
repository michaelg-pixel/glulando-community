<?php
/**
 * glulando — Reward-Effects Routes (Batch 4)
 * AI-Premium, PDF-Unlock, Coaching-Discount.
 */

use Glulando\Controllers\AiPremiumController;
use Glulando\Controllers\PdfResourceController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        // AI-Premium
        $r->get('/ai/premium-status', [AiPremiumController::class, 'status']);
        $r->post('/ai/premium-ask',   [AiPremiumController::class, 'ask']);

        // PDF-Unlock
        $r->get('/pdf-resources/my',                [PdfResourceController::class, 'myList']);
        $r->get('/pdf-resources/{id}/download',     [PdfResourceController::class, 'download']);
    }, [new AuthMiddleware()]);
};
