<?php
/**
 * ArFunnelAiController v1.0 (26.08.2026)
 *
 * POST /api/v1/member/autoresponder/flows/ai
 *   {url, start, extra} -> legt eine komplette Kampagne auf der Buehne an.
 *
 * WARUM EIGENER CONTROLLER: MemberAutoresponderFlowController pflegt den
 * Graphen. Die Erzeugung braucht KI, HTTP nach aussen und einen eigenen
 * Fehlerweg — beides in einer Datei wuerde die Zustaendigkeiten vermischen.
 *
 * Die webapp_id kommt aus autoresponder_accounts, nie aus dem Request.
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\ArFunnelAiService;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\AutoresponderFlowService as Flow;

class ArFunnelAiController
{
    private const STARTS = ['start_doi', 'start_tag', 'start_manual'];

    public function generate(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }

        $acc = AutoresponderAccountService::forUser((int)$user->sub);
        if (!$acc) { Response::error('Kein Autoresponder-Zugang vorhanden.', 403); return; }
        $wid = (int)$acc->webapp_id;

        $in    = json_decode(file_get_contents('php://input'), true) ?: [];
        $url   = trim((string)($in['url'] ?? ''));
        $start = (string)($in['start'] ?? 'start_doi');
        $extra = trim((string)($in['extra'] ?? ''));

        if (!preg_match('~^https?://[^\s]{6,500}$~i', $url)) {
            Response::error("Bitte eine vollst\u{00E4}ndige Adresse der Verkaufsseite angeben.", 422);
            return;
        }
        if (!in_array($start, self::STARTS, true)) $start = 'start_doi';

        $res = ArFunnelAiService::build($wid, $url, $start, $extra);
        if (!$res['ok']) { Response::error($res['msg'], 502); return; }

        $id = Flow::create($wid, (int)$user->sub, [
            'name'         => $res['name'],
            'start'        => $start,
            'ai_generated' => 1,
        ]);
        if ($id <= 0) { Response::error('Kampagne konnte nicht angelegt werden.', 500); return; }

        // Der Graph ersetzt den beim Anlegen erzeugten Start-Knoten komplett.
        $save = Flow::saveGraph($id, $wid, $res['nodes'], $res['edges']);
        if (!$save['ok']) {
            Flow::delete($id, $wid);   // halbe Kampagne stiftet nur Verwirrung
            Response::error($save['msg'], 422);
            return;
        }

        Response::success([
            'id'   => $id,
            'name' => $res['name'],
            'warn' => $save['warn'] ?? '',
        ], 'Kampagne erstellt.', 201);
    }
}
