<?php
/**
 * glulando.de — Route Loader v6.0
 * v6.0: + routes-community-intel-member.php (Community Intelligence Member Routes)
 * v5.9: + routes-agent-executor.php (KI-gesteuerte Plattform-Aktionen)
 * v5.8: + routes-member-actions.php (Member eigene Posts/Kommentare loeschen)
 */

return function (\Glulando\Core\Router $router) {
    $dir = __DIR__;

    (require $dir . '/routes-public.php')($router);
    (require $dir . '/routes-member.php')($router);
    (require $dir . '/routes-member-upload.php')($router);
    (require $dir . '/routes-member-actions.php')($router);
    (require $dir . '/routes-community-intel-member.php')($router);
    (require $dir . '/routes-push.php')($router);
    (require $dir . '/routes-proactive.php')($router);
    (require $dir . '/routes-bubble.php')($router);
    (require $dir . '/routes-bubble-enhanced.php')($router);
    (require $dir . '/routes-bubble-intelligence.php')($router);
    (require $dir . '/routes-tasks.php')($router);
    (require $dir . '/routes-agent-executor.php')($router);
    (require $dir . '/routes-admin.php')($router);
    (require $dir . '/routes-superadmin.php')($router);
    (require $dir . '/routes-tools.php')($router);
    (require $dir . '/routes-avatar.php')($router);
};
