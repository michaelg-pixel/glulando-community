<?php
/**
 * glulando.de — Route Loader v7.8
 * v7.8: + routes-countdown-posts.php (Countdown-Timer in Community Posts)
 * v7.7: + routes-learning-paths.php (AI-kuratierte Lernpfade)
 * v7.6: + routes-admin-pptx-course.php (fehlte — PPTX Script-Generierung war nicht erreichbar)
 * v7.5: + routes-ai-labels.php (KI-Experten Disclosure Labels fuer Members)
 * v7.4: + routes-cross-community.php (KI-Cross-Community-Funnel)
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
    (require $dir . '/routes-countdown-posts.php')($router);
    (require $dir . '/routes-gamification-earn.php')($router);
    (require $dir . '/routes-hub.php')($router);
    (require $dir . '/routes-push.php')($router);
    (require $dir . '/routes-group-invitations.php')($router);
    (require $dir . '/routes-cross-community.php')($router);
    (require $dir . '/routes-ai-labels.php')($router);
    (require $dir . '/routes-learning-paths.php')($router);
    (require $dir . '/routes-proactive.php')($router);
    (require $dir . '/routes-bubble.php')($router);
    (require $dir . '/routes-bubble-enhanced.php')($router);
    (require $dir . '/routes-bubble-intelligence.php')($router);
    (require $dir . '/routes-tasks.php')($router);
    (require $dir . '/routes-agent-executor.php')($router);
    (require $dir . '/routes-ki-editor.php')($router);
    (require $dir . '/routes-business-builder.php')($router);
    (require $dir . '/routes-smart-ai.php')($router);
    (require $dir . '/routes-tool-data.php')($router);
    (require $dir . '/routes-gc-autopilot.php')($router);
    (require $dir . '/routes-sales.php')($router);
    (require $dir . '/routes-refund.php')($router);
    (require $dir . '/routes-admin.php')($router);
    (require $dir . '/routes-admin-pptx-course.php')($router);
    (require $dir . '/routes-superadmin.php')($router);
    (require $dir . '/routes-tools.php')($router);
    (require $dir . '/routes-course-tools.php')($router);
    (require $dir . '/routes-avatar.php')($router);
};
