<?php
/**
 * glulando — Content Repurpose & Tools Routes v2.0
 * v2.0: + Caption Templates, Brand Kit, Score, Repost, Video Pipeline
 * v1.0: Upload → KI-Analyse → Reel/Story/Carousel erstellen
 */

use Glulando\Controllers\ContentRepurposeController;
use Glulando\Controllers\ContentToolsController;
use Glulando\Controllers\ContentVideoPipelineController;

return function ($r) {
    // Repurpose (v1.0)
    $r->post('/content/repurpose/analyze', [ContentRepurposeController::class, 'analyze']);
    $r->post('/content/repurpose/execute', [ContentRepurposeController::class, 'execute']);

    // Caption Templates
    $r->get('/content/caption-templates', [ContentToolsController::class, 'listCaptions']);
    $r->post('/content/caption-templates', [ContentToolsController::class, 'createCaption']);
    $r->post('/content/caption-templates/generate', [ContentToolsController::class, 'generateCaptions']);
    $r->patch('/content/caption-templates/{id}', [ContentToolsController::class, 'updateCaption']);
    $r->delete('/content/caption-templates/{id}', [ContentToolsController::class, 'deleteCaption']);
    $r->post('/content/caption-templates/{id}/use', [ContentToolsController::class, 'useCaption']);

    // Brand Kit
    $r->get('/content/brand-kit', [ContentToolsController::class, 'getBrandKit']);
    $r->post('/content/brand-kit', [ContentToolsController::class, 'saveBrandKit']);

    // Content Score
    $r->post('/content/score', [ContentToolsController::class, 'score']);

    // Repost
    $r->post('/content/repost', [ContentToolsController::class, 'repost']);

    // Video Pipeline
    $r->post('/content/video-pipeline', [ContentVideoPipelineController::class, 'run']);
};
