<?php
/**
 * glulando.de — Route Loader v10.5 (Lite)
 * v10.5: + routes-rewards-batch4.php (AI-Premium + PDF-Unlock)
 * v10.4: + routes-super-like.php (Super-Reaktion via Voucher)
 * v10.3: + routes-coach-dm.php (Priority-DM via Voucher an Tenant-Admin)
 * v10.2: + routes-post-boost.php (Boost-Voucher anwenden auf eigene Posts)
 * v10.1: + routes-space-thanks.php (Public Danke-Seite nach Space-Kauf)
 * v10.0: + routes-admin-compliance.php (EU-KI-VO Art. 5 Toggle + Audit-Trail)
 * v9.9: + routes-courses-stub.php (leere Course-Endpoints gegen 404-Spam)
 * v9.8: + routes-admin-own-offers.php (eigene Angebote: Coachings, Produkte)
 * v9.7: + routes-unsubscribe.php (DSGVO 1-Click Abmeldung)
 * v9.6: + routes-affiliate-clicks.php (Click-Tracking + Stats fuer DS24-Empfehlungen)
 * v9.5: + routes-admin-platform-support.php (Admin ↔ SuperAdmin Support)
 * v9.4: + routes-admin-audit-pdf.php (DSGVO-Nachweis-PDF pro Member)
 * v9.3: + routes-admin-affiliate-sales.php (Sales-Uebersicht /admin/sales)
 * v9.2: + routes-bubble-lite.php (Admin-Home Chat Endpoint)
 * v9.1: + routes-affiliate-setup.php (DS24-Affiliate-ID + Niche fuer Admin)
 * v9.0: Lite-Cleanup — Bubble/Launch/GC/Course/Quiz/Content-Routes raus
 */

return function (\Glulando\Core\Router $router) {
    $dir = __DIR__;

    // === PUBLIC / MARKETING ===
    (require $dir . '/routes-public.php')($router);
    (require $dir . '/routes-marketing.php')($router);
    (require $dir . '/routes-partner-ref.php')($router);
    (require $dir . '/routes-unsubscribe.php')($router);
    (require $dir . '/routes-space-thanks.php')($router); // v10.1

    // === MEMBER ===
    (require $dir . '/routes-member.php')($router);
    (require $dir . '/routes-member-upload.php')($router);
    (require $dir . '/routes-member-actions.php')($router);
    (require $dir . '/routes-post-boost.php')($router);     // v10.2
    (require $dir . '/routes-coach-dm.php')($router);       // v10.3
    (require $dir . '/routes-super-like.php')($router);     // v10.4
    (require $dir . '/routes-rewards-batch4.php')($router); // v10.5

    // === COMMUNITY ===
    (require $dir . '/routes-community-intel-member.php')($router);
    (require $dir . '/routes-countdown-posts.php')($router);
    (require $dir . '/routes-comment-feedback.php')($router);
    (require $dir . '/routes-gamification-earn.php')($router);
    (require $dir . '/routes-hub.php')($router);
    (require $dir . '/routes-group-invitations.php')($router);
    (require $dir . '/routes-cross-community.php')($router);

    // === COURSES (Lite-Stub, leere Listen) ===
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
    (require $dir . '/routes-admin-audit-pdf.php')($router);
    (require $dir . '/routes-admin-platform-support.php')($router);
    (require $dir . '/routes-admin-compliance.php')($router); // v10.0
    (require $dir . '/routes-superadmin.php')($router);

    // === UPLOADS ===
    (require $dir . '/routes-avatar.php')($router);

    // === LITE-ENTFERNT (siehe GLULANDO_LITE_PLAN.md):
    // routes-bubble.php / routes-bubble-enhanced.php / routes-bubble-intelligence.php
    // routes-launches-public.php / routes-launch-counter.php
    // routes-agent-executor.php / routes-ki-editor.php / routes-smart-ai.php
    // routes-business-builder.php / routes-tool-data.php / routes-tools.php
    // routes-gc-autopilot.php / routes-gc-meeting.php
    // routes-content-insights.php / routes-learning-paths.php / routes-proactive.php
    // routes-tasks.php / routes-community-challenges.php
    // routes-admin-pptx-course.php / routes-course-tools.php / routes-course-rag-sync.php
    // routes-member-credits-ext.php (kein Credits)
};
