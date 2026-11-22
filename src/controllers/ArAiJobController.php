<?php
/**
 * ArAiJobController v1.0 (22.11.2026)
 *
 * POST /api/v1/member/autoresponder/flows/ai/jobs       {url, extra} -> {job_id}
 * GET  /api/v1/member/autoresponder/flows/ai/jobs/{id}  -> {status, msg, draft?, url?}
 *
 * Der KI-Entwurf laeuft NACH der Antwort weiter: Response::json beendet
 * mit exit, danach laufen die Shutdown-Funktionen. Dort schickt
 * fastcgi_finish_request() die Antwort an den Browser und der Prozess
 * arbeitet den Auftrag ab. Ohne PHP-FPM (CLI, Tests) bleibt der Auftrag
 * liegen und der Minuten-Cron holt ihn nach (ArAiJobService::sweep).
 *
 * Die webapp_id kommt aus autoresponder_accounts, nie aus dem Request.
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\ArAiJobService;
use Glulando\Services\AutoresponderAccountService;

class ArAiJobController
{
    public function start(array $params = []): void
    {
        $ctx = $this->context();
        if (!$ctx) return;

        $in  = json_decode(file_get_contents('php://input'), true) ?: [];
        $url = trim((string)($in['url'] ?? ''));
        if (!preg_match('~^https?://[^\s]{6,500}$~i', $url)) {
            Response::error("Bitte eine vollst\u{00E4}ndige Adresse der Seite angeben.", 422);
            return;
        }

        $res = ArAiJobService::start($ctx['wid'], $ctx['uid'], $url, trim((string)($in['extra'] ?? '')));
        if (!$res['ok']) { Response::error($res['msg'], 429); return; }

        $id = (int)$res['id'];
        register_shutdown_function(static function () use ($id) {
            if (!function_exists('fastcgi_finish_request')) return;   // Cron uebernimmt
            fastcgi_finish_request();
            ignore_user_abort(true);
            @set_time_limit(400);
            ArAiJobService::run($id);
        });
        Response::success(['job_id' => $id], 'Auftrag angenommen.', 202);
    }

    public function show(array $params = []): void
    {
        $ctx = $this->context();
        if (!$ctx) return;

        $job = ArAiJobService::get((int)($params['id'] ?? 0), $ctx['wid']);
        if (!$job) { Response::error('Auftrag nicht gefunden.', 404); return; }
        Response::success($job);
    }

    /** @return array{wid:int,uid:int}|null */
    private function context(): ?array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return null; }
        $acc = AutoresponderAccountService::forUser((int)$user->sub);
        if (!$acc) { Response::error('Kein Autoresponder-Zugang vorhanden.', 403); return null; }
        return ['wid' => (int)$acc->webapp_id, 'uid' => (int)$user->sub];
    }
}
