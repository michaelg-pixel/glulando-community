<?php
/**
 * glulando.de — Route Loader v5.6
 * v5.6: + routes-bubble-enhanced.php (Habits, Escalations, Reports, Vision, Context, Preview)
 * v5.5: + routes-tasks.php (Agent Night Tasks + Briefing)
 * v5.4: + routes-bubble.php (Agent Bubble Config)
 * v5.3: + routes-proactive.php (Proactive Agent Messages)
 * v5.2: + routes-push.php (Web Push Notifications)
 */

return function (\Glulando\Core\Router $router) {
    $dir = __DIR__;

    (require $dir . '/routes-public.php')($router);
    (require $dir . '/routes-member.php')($router);
    (require $dir . '/routes-member-upload.php')($router);
    (require $dir . '/routes-push.php')($router);
    (require $dir . '/routes-proactive.php')($router);
    (require $dir . '/routes-bubble.php')($router);
    (require $dir . '/routes-bubble-enhanced.php')($router);
    (require $dir . '/routes-tasks.php')($router);
    (require $dir . '/routes-admin.php')($router);
    (require $dir . '/routes-superadmin.php')($router);
    (require $dir . '/routes-tools.php')($router);
    (require $dir . '/routes-avatar.php')($router);
};
