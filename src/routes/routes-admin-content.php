<?php
/**
 * glulando — Admin Content Routes v2.2
 * v2.2: + /courses/{id}/generate-cover-ai + /courses/cover-styles (KI-Cover via fal.ai)
 * v2.1: FIX VSL route adminIndex -> index
 * v2.0: + Course CRUD + VSL CRUD + Landing Pages CRUD
 */

use Glulando\Controllers\CourseController;
use Glulando\Controllers\CourseCoverController;
use Glulando\Controllers\CourseCoverAiController;
use Glulando\Controllers\WebinarController;
use Glulando\Controllers\VslController;
use Glulando\Controllers\LandingPageController;

return function ($r) {
    // === Kurse ===
    $r->get('/courses',                        [CourseController::class, 'index']);
    $r->post('/courses',                       [CourseController::class, 'create']);
    $r->get('/courses/cover-styles',           [CourseCoverAiController::class, 'styles']);
    $r->get('/courses/{id}',                   [CourseController::class, 'show']);
    $r->patch('/courses/{id}',                 [CourseController::class, 'update']);
    $r->delete('/courses/{id}',                [CourseController::class, 'delete']);
    $r->post('/courses/{id}/generate-cover',   [CourseCoverController::class, 'generate']);
    $r->post('/courses/{id}/regenerate-cover', [CourseCoverController::class, 'generate']);
    $r->post('/courses/{id}/generate-cover-ai',[CourseCoverAiController::class, 'generate']);
    $r->get('/courses/{id}/cover-download',    [CourseCoverController::class, 'download']);

    // === Webinare ===
    $r->get('/webinars',                       [WebinarController::class, 'index']);
    $r->post('/webinars',                      [WebinarController::class, 'create']);
    $r->get('/webinars/{id}',                  [WebinarController::class, 'show']);
    $r->patch('/webinars/{id}',                [WebinarController::class, 'update']);
    $r->delete('/webinars/{id}',               [WebinarController::class, 'delete']);
    $r->post('/webinars/{id}/status',          [WebinarController::class, 'setStatus']);
    $r->post('/webinars/{id}/register',        [WebinarController::class, 'register']);
    $r->post('/webinars/{id}/fake-chats',      [WebinarController::class, 'saveFakeChats']);

    // === VSLs ===
    $r->get('/vsls',                           [VslController::class, 'index']);
    $r->post('/vsls',                          [VslController::class, 'create']);
    $r->get('/vsls/{id}',                      [VslController::class, 'show']);
    $r->patch('/vsls/{id}',                    [VslController::class, 'update']);
    $r->delete('/vsls/{id}',                   [VslController::class, 'delete']);

    // === Landing Pages ===
    $r->get('/landing-pages',                  [LandingPageController::class, 'index']);
    $r->post('/landing-pages',                 [LandingPageController::class, 'create']);
    $r->get('/landing-pages/{id}',             [LandingPageController::class, 'show']);
    $r->patch('/landing-pages/{id}',           [LandingPageController::class, 'update']);
    $r->delete('/landing-pages/{id}',          [LandingPageController::class, 'delete']);
};
