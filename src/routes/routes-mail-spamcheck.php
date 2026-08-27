<?php
/**
 * routes-mail-spamcheck.php — Spam-Pruefung v1.0 (27.08.2026)
 *
 * Eine einzige, statische Route. Bewusst unter /member/mail/ und NICHT
 * unter /member/autoresponder/, weil dieselbe Pruefung auch dort gebraucht
 * wird, wo jemand ohne eigenen Autoresponder eine Mail schreibt.
 *
 * Nur AuthMiddleware — die Pruefung liest und schreibt keine Daten.
 *
 * Wird in api.php (MEMBER-Block) eingebunden.
 */

use Glulando\Controllers\MailSpamCheckController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/member', function ($r) {
        $r->post('/mail/spamcheck', [MailSpamCheckController::class, 'check']);
    }, [new AuthMiddleware()]);
};
