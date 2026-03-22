<?php
/**
 * glulando.de — Route Loader v5.8
 * v5.8: + routes-member-actions.php (Member eigene Posts/Kommentare loeschen)
 * v5.7: + routes-bubble-intelligence.php (Feedback, Analytics, Gaps, Cache, Guard)
 * v5.6: + routes-bubble-enhanced.php (Habits, Escalations, Reports, Vision, Context, Preview)
 */

return function (\Glulando\Core\Router $router) {
    $dir = __DIR__;

    (require $dir . '/routes-public.php')($router);
    (require $dir . '/routes-member.php')($router);
    (require $dir . '/routes-member-upload.php')($router);
    (require $dir . '/routes-member-actions.php')($router);
    (require $dir . '/routes-push.php')($router);
    (require $dir . '/routes-proactive.php')($router);
    (require $dir . '/routes-bubble.php')($router);
    (require $dir . '/routes-bubble-enhanced.php')($router);
    (require $dir . '/routes-bubble-intelligence.php')($router);
    (require $dir . '/routes-tasks.php')($router);
    (require $dir . '/routes-admin.php')($router);
    (require $dir . '/routes-superadmin.php')($router);
    (require $dir . '/routes-tools.php')($router);
    (require $dir . '/routes-avatar.php')($router);
};
