<?php
/**
 * glulando — Launch Public Routes v1.0
 * Public, ohne Auth: Unsubscribe-Endpoint fuer Launch-Mails.
 * Wird von api.php direkt geladen (siehe app.php oder routes/api.php).
 */

use Glulando\Controllers\LaunchController;

return function ($router) {
    $router->get('/launch-unsub', [LaunchController::class, 'unsubscribe']);
};
