<?php
/**
 * glulando.de — Route Loader v10.9 (Lite)
 * v10.9: + routes-course-thanks.php (Public Dankesseite nach DS24-Kurs/Bundle-Kauf)
 * v10.8: + routes-admin-courses.php (AdminCourseController, gated via FeatureService)
 * v10.7: + routes-community-schedule.php
 * v10.6: routes-post-boost + routes-super-like VOR routes-member.php
 * v10.5: + routes-rewards-batch4.php
 * v10.4: + routes-super-like.php
 * v10.3: + routes-coach-dm.php
 * v10.2: + routes-post-boost.php
 * v10.1: + routes-space-thanks.php
 * v10.0: + routes-admin-compliance.php
 * v9.9: + routes-courses-stub.php
 * v9.8: + routes-admin-own-offers.php
 * v9.7: + routes-unsubscribe.php
 * v9.6: + routes-affiliate-clicks.php
 * v9.5: + routes-admin-platform-support.php
 * v9.4: + routes-admin-audit-pdf.php
 * v9.3: + routes-admin-affiliate-sales.php
 * v9.2: + routes-bubble-lite.php
 * v9.1: + routes-affiliate-setup.php
 * v9.0: Lite-Cleanup
 */

return function (\Glulando\Core\Router $router) {
    $dir = __DIR__;

    // === PUBLIC / MARKETING ===
    (require $dir . '/routes-public.php')($router);
    (require $dir . '/routes-marketing.php')($router);
    (require $dir . '/routes-partner-ref.php')($router);
    (require $dir . '/routes-unsubscribe.php')($router);
    (require $dir . '/routes-space-thanks.php')($router);
    (require $dir . '/routes-course-thanks.php')($router);

    // === STATISCHE POST-ROUTEN ===
    (require $dir . '/routes-post-boost.php')($router);
    (require $dir . '/routes-super-like.php')($router);
    (require $dir . '/routes-coach-dm.php')($router);

    // === MEMBER ===
    (require $dir . '/routes-member.php')($router);
    (require $dir . '/routes-member-upload.php')($router);
    (require $dir . '/routes-member-actions.php')($router);
    (require $dir . '/routes-rewards-batch4.php')($router);

    // === COMMUNITY ===
    (require $dir . '/routes-community-intel-member.php')($router);
    (require $dir . '/routes-community-schedule.php')($router);
    (require $dir . '/routes-countdown-posts.php')($router);
    (require $dir . '/routes-comment-feedback.php')($router);
    (require $dir . '/routes-gamification-earn.php')($router);
    (require $dir . '/routes-hub.php')($router);
    (require $dir . '/routes-group-invitations.php')($router);
    (require $dir . '/routes-cross-community.php')($router);

    // === COURSES ===
    (require $dir . '/routes-courses-stub.php')($router);

    // === PUSH / NOTIFICATIONS ===
    (require $dir . '/routes-push.php')($router);

    // === EU AI ACT ===
    (require $dir . '/routes-ai-labels.php')($router);

    // === BILLING (DS24) + AFFILIATE-SETUP ===
    (require $dir . '/routes-sales.php')($router);
    (require $dir . '/routes-refund.php')($router);
    (require $dir . '/routes-affiliate-setup.php')($router);
    (require $dir . '/routes-affiliate-clicks.php')($router);

    // === LITE-CHAT (Admin-Home) ===
    (require $dir . '/routes-bubble-lite.php')($router);

    // === ADMIN / SUPERADMIN ===
    (require $dir . '/routes-admin.php')($router);
    (require $dir . '/routes-admin-affiliate-sales.php')($router);
    (require $dir . '/routes-admin-own-offers.php')($router);
    (require $dir . '/routes-admin-courses.php')($router);
    (require $dir . '/routes-admin-audit-pdf.php')($router);
    (require $dir . '/routes-admin-platform-support.php')($router);
    (require $dir . '/routes-admin-compliance.php')($router);
    (require $dir . '/routes-superadmin.php')($router);

    // === UPLOADS ===
    (require $dir . '/routes-avatar.php')($router);
};
