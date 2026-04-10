<?php
/**
 * glulando — Content Calendar Routes v1.0
 * ContentFlow: CRUD + Stats + AI + Media-Generierung
 */

use Glulando\Controllers\ContentCalendarController;
use Glulando\Controllers\ContentAutoPilotController;
use Glulando\Controllers\ContentStrategyWizardController;

return function ($r) {
    // ═══ Content Calendar CRUD + Stats ═══
    $r->get('/content-calendar/stats',          [ContentCalendarController::class, 'stats']);
    $r->get('/content-calendar/formats',        [ContentCalendarController::class, 'mediaFormats']);
    $r->get('/content-calendar',                [ContentCalendarController::class, 'index']);
    $r->post('/content-calendar',               [ContentCalendarController::class, 'store']);
    $r->get('/content-calendar/{id}',           [ContentCalendarController::class, 'show']);
    $r->patch('/content-calendar/{id}',         [ContentCalendarController::class, 'update']);
    $r->delete('/content-calendar/{id}',        [ContentCalendarController::class, 'delete']);
    $r->post('/content-calendar/{id}/publish',  [ContentCalendarController::class, 'publish']);

    // ═══ AI Features ═══
    $r->post('/content-calendar/ai-ideas',      [ContentCalendarController::class, 'aiIdeas']);
    $r->post('/content-calendar/ai-caption',    [ContentCalendarController::class, 'aiCaption']);
    $r->post('/content-calendar/ai-hashtags',   [ContentCalendarController::class, 'aiHashtags']);
    $r->post('/content-calendar/generate-media',[ContentCalendarController::class, 'generateMedia']);

    // ═══ Auto-Pilot ═══
    if (class_exists(ContentAutoPilotController::class)) {
        $r->post('/content-calendar/autopilot/plan',         [ContentAutoPilotController::class, 'plan']);
        $r->post('/content-calendar/autopilot/execute-item', [ContentAutoPilotController::class, 'executeItem']);
    }

    // ═══ Strategy Wizard ═══
    if (class_exists(ContentStrategyWizardController::class)) {
        $r->post('/content-calendar/strategy/analyze',   [ContentStrategyWizardController::class, 'analyze']);
        $r->post('/content-calendar/strategy/generate',  [ContentStrategyWizardController::class, 'generate']);
    }
};
