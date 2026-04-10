<?php
/**
 * glulando — Content Repurpose Routes v1.0
 * Upload → KI-Analyse → Reel/Story/Carousel erstellen
 */

use Glulando\Controllers\ContentRepurposeController;

return function ($r) {
    $r->post('/content/repurpose/analyze', [ContentRepurposeController::class, 'analyze']);
    $r->post('/content/repurpose/execute', [ContentRepurposeController::class, 'execute']);
};
