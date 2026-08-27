<?php
/**
 * routes-mail-spamcheck.php — Mail-Werkzeuge v1.2 (27.08.2026)
 *
 * v1.2: + /mail/linkcheck (MailLinkCheckController). Prueft die Links
 *       einer Mail auf Erreichbarkeit. Die Spam-Ampel bewertet nur den
 *       Text — ein Link auf eine abgeschaltete Verkaufsseite besteht
 *       jede Textpruefung und kostet trotzdem den ganzen Umsatz der
 *       Aussendung. Statischer Pfad ohne Wildcard-Nachbarn.
 * v1.1: + /mail/subjects und /mail/sequence (MailAiToolsController).
 *       Beide sind statische Pfade ohne Wildcard-Nachbarn und koennen
 *       deshalb von keiner {id}-Route eingefangen werden — der Grund,
 *       warum die KI-Sequenz hier und nicht unter /autoresponder/
 *       registriert wird.
 * v1.0: Spam-Pruefung.
 *
 * Bewusst unter /member/mail/ und NICHT unter /member/autoresponder/,
 * weil dieselben Werkzeuge auch dort gebraucht werden, wo jemand ohne
 * eigenen Autoresponder eine Mail schreibt.
 *
 * Nur AuthMiddleware. Die Mandantenpruefung machen die Controller.
 *
 * Wird in api.php (MEMBER-Block) eingebunden.
 */

use Glulando\Controllers\MailSpamCheckController;
use Glulando\Controllers\MailLinkCheckController;
use Glulando\Controllers\MailAiToolsController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/member', function ($r) {
        $r->post('/mail/spamcheck', [MailSpamCheckController::class, 'check']);
        $r->post('/mail/linkcheck', [MailLinkCheckController::class, 'check']);
        $r->post('/mail/subjects',  [MailAiToolsController::class, 'subjects']);
        $r->post('/mail/sequence',  [MailAiToolsController::class, 'sequence']);
    }, [new AuthMiddleware()]);
};
