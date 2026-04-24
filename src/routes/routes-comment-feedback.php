<?php
/**
 * glulando.de — Routes: Comment Feedback v1.0
 * Task 4 (Minimal): Daumen-runter unter Fake-Experten-Kommentaren.
 */

use Glulando\Controllers\CommentFeedbackController;

return function (\Glulando\Core\Router $router) {
    $router->post('/api/comments/{id}/feedback',        [CommentFeedbackController::class, 'submit']);
    $router->get ('/api/comments/{id}/feedback-status', [CommentFeedbackController::class, 'status']);

    // SuperAdmin-Dashboard
    $router->get ('/api/superadmin/comment-feedback/overview', [CommentFeedbackController::class, 'superAdminOverview']);
};
