<?php
/**
 * glulando.de — Route Loader v7.4
 * v7.4: + routes-cross-community.php (KI-Cross-Community-Funnel)
 * v7.3: + routes-refund.php (3-Stufen R\u00fcckgabe-Flow f\u00fcr Kurse)
 * v7.2: + routes-group-invitations.php (Member-zu-Member Gruppeneinladungen)
 * v7.1: + routes-sales.php (Sales-Tracking + Admin-Sales-Stats)
 * v7.0: + routes-gc-autopilot.php (KI-Autopilot f\u00fcr Gruppencoaching)
 * v6.9: + routes-course-tools.php (Kurs-Mini-Tools + Datenpersistenz)
 * v6.8: + routes-tool-data.php (persistente Tool-User-Daten API)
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
    (require $dir . '/routes-group-invitations.php')($router);
    (require $dir . '/routes-cross-community.php')($router);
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
    (require $dir . '/routes-superadmin.php')($router);
    (require $dir . '/routes-tools.php')($router);
    (require $dir . '/routes-course-tools.php')($router);
    (require $dir . '/routes-avatar.php')($router);
};
