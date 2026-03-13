<?php
/**
 * glulando — Quiz Link Routes v1.0
 * Wird in routes-admin.php eingebunden
 */

use Glulando\Controllers\QuizLinkController;

return function ($r) {
    $r->post('/quizzes/{id}/link/{courseId}', [QuizLinkController::class, 'link']);
    $r->delete('/quizzes/{id}/unlink/{courseId}', [QuizLinkController::class, 'unlink']);
};
