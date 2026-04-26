<?php
/**
 * routes-gc-meeting.php — Group Coaching Meeting + RSVP Routes
 * Behebt 404 bei /group-coaching/{id}/meeting + RSVP-Endpoints für Community-Posts.
 */

use Glulando\Controllers\GroupCoachingMeetingController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/group-coaching/{id}/meeting',      [GroupCoachingMeetingController::class, 'meeting']);
        $r->get('/group-coaching/{id}/rsvp-status',  [GroupCoachingMeetingController::class, 'rsvpStatus']);
        $r->post('/group-coaching/{id}/register',    [GroupCoachingMeetingController::class, 'register']);
        $r->delete('/group-coaching/{id}/register',  [GroupCoachingMeetingController::class, 'unregister']);
    }, [new AuthMiddleware()]);
};
