<?php
/**
 * MailAiToolsController v1.0 (27.08.2026)
 *
 * Zwei kurze KI-Werkzeuge rund um E-Mails:
 *   POST /member/mail/subjects  — drei Betreffvarianten zu einem Text
 *   POST /member/mail/sequence  — komplette Sequenz aus einem Thema
 *
 * WARUM UNTER /member/mail/ UND NICHT UNTER /member/autoresponder/:
 * dieselbe Ueberlegung wie bei der Spam-Pruefung. Zusaetzlich ein
 * praktischer Grund — unter /autoresponder/sequences/{id} sitzt bereits
 * eine Wildcard. Eine Route /sequences/ai muesste zwingend VOR ihr
 * registriert werden; da beide Routendateien getrennt geladen werden,
 * waere das eine Reihenfolge-Abhaengigkeit zwischen zwei Dateien. Ein
 * statischer Pfad ohne Wildcard-Nachbarn kann nicht eingefangen werden.
 *
 * Die webapp_id kommt aus autoresponder_accounts, nie aus dem Request.
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\ArMailAiService;
use Glulando\Services\ArSequenceAiService;
use Glulando\Services\AutoresponderAccountService;

class MailAiToolsController
{
    /** POST /member/mail/subjects */
    public function subjects(array $params = []): void
    {
        $ctx = $this->context();
        if (!$ctx) return;

        $in  = $ctx['in'];
        $res = ArMailAiService::subjects(
            $ctx['wid'],
            (string)($in['subject'] ?? ''),
            (string)($in['body_html'] ?? '')
        );
        if (!$res['ok']) { Response::error($res['msg'], 422); return; }

        Response::success(['subjects' => $res['subjects']], $res['msg']);
    }

    /** POST /member/mail/sequence */
    public function sequence(array $params = []): void
    {
        $ctx = $this->context();
        if (!$ctx) return;

        $res = ArSequenceAiService::create($ctx['wid'], $ctx['uid'], $ctx['in']);
        if (!$res['ok']) { Response::error($res['msg'], 422); return; }

        Response::success(
            ['id' => $res['id'], 'name' => $res['name'], 'steps' => $res['steps']],
            $res['msg'],
            201
        );
    }

    // ────────────────────────────────────────────── intern

    /** @return array{wid:int,uid:int,in:array}|null */
    private function context(): ?array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return null; }

        $acc = AutoresponderAccountService::forUser((int)$user->sub);
        if (!$acc) { Response::error('Kein Autoresponder-Zugang vorhanden.', 403); return null; }

        return [
            'wid' => (int)$acc->webapp_id,
            'uid' => (int)$user->sub,
            'in'  => json_decode(file_get_contents('php://input'), true) ?: [],
        ];
    }
}
