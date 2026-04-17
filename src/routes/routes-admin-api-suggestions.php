<?php
/**
 * glulando — Admin API-Suggestions Routes v2.0
 * v2.0: + applied (history), + rollback, + feedback
 * v1.0: list + apply + dismiss + snooze
 */

use Glulando\Controllers\ApiSuggestionController;

return function ($r) {
    // Static routes BEFORE wildcard {id}
    $r->get('/api-suggestions', [ApiSuggestionController::class, 'index']);
    $r->get('/api-suggestions/applied', [ApiSuggestionController::class, 'applied']);
    $r->post('/ai-feedback', [ApiSuggestionController::class, 'feedback']);
    $r->post('/api-suggestions/{id}/apply', [ApiSuggestionController::class, 'apply']);
    $r->post('/api-suggestions/{id}/dismiss', [ApiSuggestionController::class, 'dismiss']);
    $r->post('/api-suggestions/{id}/snooze', [ApiSuggestionController::class, 'snooze']);
    $r->post('/api-suggestions/{id}/rollback', [ApiSuggestionController::class, 'rollback']);
};
