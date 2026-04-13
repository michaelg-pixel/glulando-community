<?php
/**
 * glulando — PPTX Course Routes v1.5
 * v1.5: + render-videos / render-status fuer bestehende Kurse (CourseRenderController)
 * v1.4: + re-parse Endpoint (Slide-Bilder nachgenerieren)
 * v1.3: VSL-Render via VslSyncRenderController (synchron, kein Cronjob noetig)
 */

use Glulando\Controllers\PptxCourseController;
use Glulando\Controllers\VslSyncRenderController;
use Glulando\Controllers\CourseRenderController;

return function ($r) {
    $r->post('/pptx-course/upload', [PptxCourseController::class, 'upload']);
    $r->get('/pptx-course/slides/{jobId}', [PptxCourseController::class, 'getSlides']);
    $r->put('/pptx-course/slides/{jobId}', [PptxCourseController::class, 'updateSlides']);
    $r->post('/pptx-course/generate-scripts/{jobId}', [PptxCourseController::class, 'generateScripts']);
    $r->post('/pptx-course/generate-script-single/{jobId}/{slideNum}', [PptxCourseController::class, 'generateScriptSingle']);
    $r->get('/pptx-course/voices/{provider}', [PptxCourseController::class, 'getVoices']);
    $r->post('/pptx-course/create-course/{jobId}', [PptxCourseController::class, 'createCourse']);
    $r->post('/pptx-course/start-render/{jobId}', [PptxCourseController::class, 'startRender']);
    // v1.4: Slide-Bilder nachgenerieren fuer bestehende Jobs
    $r->post('/pptx-course/re-parse/{jobId}', [PptxCourseController::class, 'reParse']);
    // v1.3: Synchrones VSL-Rendering
    $r->post('/pptx-course/start-vsl-render/{vslId}', [VslSyncRenderController::class, 'render']);
    $r->get('/pptx-course/render-progress/{jobId}', [PptxCourseController::class, 'renderProgress']);

    // v1.5: Nachtraegliches Rendering fuer bestehende Kurse
    $r->get('/courses/{id}/render-status', [CourseRenderController::class, 'renderStatus']);
    $r->post('/courses/{id}/render-videos', [CourseRenderController::class, 'renderVideos']);
};
