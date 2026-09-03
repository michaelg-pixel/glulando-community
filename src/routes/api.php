<?php
/**
 * glulando.de — Route Loader v8.8
 * v8.8: + routes-ses-webhook.php (Amazon SES Events via SNS)
 * v8.7: + routes-wp-plugin.php (WP-Plugin Lizenz + DS24-Webhook + Update-Server)
 * v8.6: + routes-gc-meeting.php (Meeting + RSVP Endpoints für Group Coaching)
 * v8.5: + routes-launches-public.php (Public Unsubscribe-Endpoint fuer Launch-Mails)
 * v8.4: + routes-marketing.php (Founders-Waitlist + Launch-Notify)
 * v8.3: + routes-comment-feedback.php (Task 4: Feedback-Loop)
 * v8.2: + routes-partner-ref.php (/r/{digistore_id} cookie-free partner link)
 * v8.1: + routes-content-insights.php (Pr\u00fcfer, Invisible Form, Deep Dives)
 * v8.0: + routes-course-rag-sync.php (Batch-RAG fuer Kurs-Transkripte)
 * v7.9: + routes-launch-counter.php (Live Slot Counter fuer Launch)
 * v7.8: + routes-countdown-posts.php (Countdown-Timer in Community Posts)
 */

return function (\Glulando\Core\Router $router) {
    $dir = __DIR__;

    (require $dir . '/routes-public.php')($router);
    (require $dir . '/routes-ses-webhook.php')($router);
    (require $dir . '/routes-wp-plugin.php')($router);
    (require $dir . '/routes-launches-public.php')($router);
    (require $dir . '/routes-marketing.php')($router);
    (require $dir . '/routes-partner-ref.php')($router);
    (require $dir . '/routes-member.php')($router);
    (require $dir . '/routes-member-upload.php')($router);
    (require $dir . '/routes-member-credits-ext.php')($router);
    (require $dir . '/routes-member-actions.php')($router);
    (require $dir . '/routes-community-intel-member.php')($router);
    (require $dir . '/routes-community-challenges.php')($router);
    (require $dir . '/routes-countdown-posts.php')($router);
    (require $dir . '/routes-comment-feedback.php')($router);
    (require $dir . '/routes-gamification-earn.php')($router);
    (require $dir . '/routes-hub.php')($router);
    (require $dir . '/routes-push.php')($router);
    (require $dir . '/routes-launch-counter.php')($router);
    (require $dir . '/routes-group-invitations.php')($router);
    (require $dir . '/routes-cross-community.php')($router);
    (require $dir . '/routes-ai-labels.php')($router);
    (require $dir . '/routes-learning-paths.php')($router);
    (require $dir . '/routes-proactive.php')($router);
    (require $dir . '/routes-content-insights.php')($router);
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
    (require $dir . '/routes-gc-meeting.php')($router);
    (require $dir . '/routes-sales.php')($router);
    (require $dir . '/routes-refund.php')($router);
    (require $dir . '/routes-admin.php')($router);
    (require $dir . '/routes-admin-pptx-course.php')($router);
    (require $dir . '/routes-superadmin.php')($router);
    (require $dir . '/routes-tools.php')($router);
    (require $dir . '/routes-course-tools.php')($router);
    (require $dir . '/routes-course-rag-sync.php')($router);
    (require $dir . '/routes-avatar.php')($router);
};
