<?php
/**
 * glulando — Admin API-Suggestions Routes v1.0
 * Endpoints fuer API-Alternativen-Vorschlaege im Admin-Home.
 */

use Glulando\Controllers\ApiSuggestionController;

return function ($r) {
    // Static routes BEFORE wildcard {id}
    $r->get('/api-suggestions', [ApiSuggestionController::class, 'index']);
    $r->post('/api-suggestions/{id}/apply', [ApiSuggestionController::class, 'apply']);
    $r->post('/api-suggestions/{id}/dismiss', [ApiSuggestionController::class, 'dismiss']);
    $r->post('/api-suggestions/{id}/snooze', [ApiSuggestionController::class, 'snooze']);
};
