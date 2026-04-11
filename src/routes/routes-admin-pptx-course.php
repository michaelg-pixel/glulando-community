<?php
/**
 * glulando — PPTX Course Routes v1.2
 * v1.2: + start-vsl-render endpoint
 * v1.1: slide-by-slide script gen + voices endpoint
 */

use Glulando\Controllers\PptxCourseController;

return function ($r) {
    $r->post('/pptx-course/upload', [PptxCourseController::class, 'upload']);
    $r->get('/pptx-course/slides/{jobId}', [PptxCourseController::class, 'getSlides']);
    $r->put('/pptx-course/slides/{jobId}', [PptxCourseController::class, 'updateSlides']);
    $r->post('/pptx-course/generate-scripts/{jobId}', [PptxCourseController::class, 'generateScripts']);
    $r->post('/pptx-course/generate-script-single/{jobId}/{slideNum}', [PptxCourseController::class, 'generateScriptSingle']);
    $r->get('/pptx-course/voices/{provider}', [PptxCourseController::class, 'getVoices']);
    $r->post('/pptx-course/create-course/{jobId}', [PptxCourseController::class, 'createCourse']);
    $r->post('/pptx-course/start-render/{jobId}', [PptxCourseController::class, 'startRender']);
    $r->post('/pptx-course/start-vsl-render/{vslId}', [PptxCourseController::class, 'startVslRender']);
    $r->get('/pptx-course/render-progress/{jobId}', [PptxCourseController::class, 'renderProgress']);
};
