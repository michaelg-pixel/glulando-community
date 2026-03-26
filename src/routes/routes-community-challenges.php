<?php
/**
 * glulando — Community Challenge Routes v1.0
 * Oeffentlich fuer Members (nur webapp_id noetig)
 */

use Glulando\Controllers\ChallengeCountdownController;

return function ($r) {
    $r->get('/community/challenges/active', [ChallengeCountdownController::class, 'active']);
};
