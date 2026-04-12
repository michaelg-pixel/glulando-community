<?php
/**
 * glulando — Admin Content Routes v1.1
 * v1.1: + Webinar CRUD + Fake-Chats + Status
 * v1.0: Kurs-Cover-Generierung und Download
 */

use Glulando\Controllers\CourseCoverController;
use Glulando\Controllers\WebinarController;
use Glulando\Controllers\WebinarEnhanceController;
use Glulando\Controllers\WebinarChatController;

return function ($r) {
    // Kurs-Cover
    $r->post('/courses/{id}/generate-cover',   [CourseCoverController::class, 'generate']);
    $r->post('/courses/{id}/regenerate-cover', [CourseCoverController::class, 'generate']);
    $r->get('/courses/{id}/cover-download',    [CourseCoverController::class, 'download']);

    // Webinar CRUD
    $r->get('/webinars',                       [WebinarController::class, 'index']);
    $r->post('/webinars',                      [WebinarController::class, 'create']);
    $r->get('/webinars/{id}',                  [WebinarController::class, 'show']);
    $r->patch('/webinars/{id}',                [WebinarController::class, 'update']);
    $r->delete('/webinars/{id}',               [WebinarController::class, 'delete']);
    $r->post('/webinars/{id}/status',          [WebinarController::class, 'setStatus']);
    $r->post('/webinars/{id}/register',        [WebinarController::class, 'register']);
    $r->post('/webinars/{id}/fake-chats',      [WebinarController::class, 'saveFakeChats']);
};
