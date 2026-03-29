<?php
/**
 * glulando.de — Route Loader v6.6
 * v6.6: + routes-business-builder.php (Full KI Business Builder)
 * v6.5: + routes-gamification-earn.php (Earn Rules, Profile, Leaderboard)
 * v6.4: + routes-community-challenges.php (Challenge Countdown)
 * v6.3: + routes-member-credits-ext.php
 */

return function (\Glulando\Core\Router $router) {
    $dir = __DIR__;

    (require $dir . '/routes-public.php')($router);
    (require $dir . '/routes-member.php')($router);
    (require $dir . '/routes-member-upload.php')($router);
    (require $dir . '/routes-member-credits-ext.php')($router);
    (require $dir . '/routes-member-actions.php')($router);
    (require $dir . '/routes-community-intel-member.php')($router);
    (require $dir . '/routes-community-challenges.php')($router);
    (require $dir . '/routes-gamification-earn.php')($router);
    (require $dir . '/routes-hub.php')($router);
    (require $dir . '/routes-push.php')($router);
    (require $dir . '/routes-proactive.php')($router);
    (require $dir . '/routes-bubble.php')($router);
    (require $dir . '/routes-bubble-enhanced.php')($router);
    (require $dir . '/routes-bubble-intelligence.php')($router);
    (require $dir . '/routes-tasks.php')($router);
    (require $dir . '/routes-agent-executor.php')($router);
    (require $dir . '/routes-ki-editor.php')($router);
    (require $dir . '/routes-business-builder.php')($router);
    (require $dir . '/routes-admin.php')($router);
    (require $dir . '/routes-superadmin.php')($router);
    (require $dir . '/routes-tools.php')($router);
    (require $dir . '/routes-avatar.php')($router);
};
