<?php
/**
 * glulando — PPTX Course Routes v1.0
 * Upload PPTX → Parse → Edit → Generate → Render
 */

use Glulando\Controllers\PptxCourseController;

return function ($r) {
    $r->post('/pptx-course/upload', [PptxCourseController::class, 'upload']);
    $r->get('/pptx-course/slides/{jobId}', [PptxCourseController::class, 'getSlides']);
    $r->put('/pptx-course/slides/{jobId}', [PptxCourseController::class, 'updateSlides']);
    $r->post('/pptx-course/generate-scripts/{jobId}', [PptxCourseController::class, 'generateScripts']);
    $r->post('/pptx-course/create-course/{jobId}', [PptxCourseController::class, 'createCourse']);
    $r->post('/pptx-course/start-render/{jobId}', [PptxCourseController::class, 'startRender']);
    $r->get('/pptx-course/render-progress/{jobId}', [PptxCourseController::class, 'renderProgress']);
};
