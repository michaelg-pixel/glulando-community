<?php
/**
 * ProactiveAgentController v1.1
 * API fuer Agent-Bubble: pending abrufen, delivered markieren, JS-Trigger.
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\ProactiveAgentService;

class ProactiveAgentController
{
    /** GET /agent/proactive/pending */
    public function pending(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::success(['messages' => []]); return; }

        $messages = ProactiveAgentService::getPending((int)$user->sub);
        $formatted = array_map(fn($m) => [
            'id'      => (int)$m->id,
            'event'   => $m->trigger_event,
            'message' => $m->message,
            'context' => json_decode($m->context_json ?? '{}', true),
            'time'    => $m->created_at,
        ], $messages);

        Response::success(['messages' => $formatted]);
    }

    /** POST /agent/proactive/{id}/delivered */
    public function delivered(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Unauthorized', 401); return; }

        $id = (int)($params['id'] ?? 0);
        ProactiveAgentService::markDelivered($id, (int)$user->sub);
        Response::success(null, 'OK');
    }

    /** POST /agent/proactive/trigger — Client-side trigger */
    public function triggerFromClient(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Unauthorized', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $event = $input['event'] ?? '';
        $context = $input['context'] ?? [];
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $allowed = [
            'funnel_created','funnel_published','page_published',
            'webinar_created','course_created','vsl_created',
            'post_created','first_login'
        ];
        if (!in_array($event, $allowed)) {
            Response::error('Unbekanntes Event.', 400); return;
        }

        $id = ProactiveAgentService::trigger($event, (int)$user->sub, $wid, $context);
        Response::success(['queued' => $id !== null, 'id' => $id]);
    }
}
