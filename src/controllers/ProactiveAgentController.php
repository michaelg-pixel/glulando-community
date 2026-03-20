<?php
/**
 * ProactiveAgentController v1.0
 * API fuer Agent-Bubble: pending messages abrufen + als gelesen markieren.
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
        if (!$user) { Response::error('Unauthorized', 401); return; }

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
}
