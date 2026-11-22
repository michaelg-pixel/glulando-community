<?php
/**
 * ArFunnelAiController v1.6 (22.11.2026)
 * v1.6: Fehler beim Entwurf kommen mit 422 statt 502. Ein 502 ersetzt der
 *       Proxy gern durch eine eigene Fehlerseite — dann kam die Meldung, die
 *       sagt was fehlt, nie im Browser an. Zeitlimit fuer die zwei KI-Aufrufe.
 * v1.5: measure wird durchgereicht ('purchase' oder 'click'). Ungueltiges
 *       laesst der Service auf die naheliegende Wahl fallen — deshalb hier
 *       keine zweite Pruefung, sonst stehen zwei Wahrheiten im Code.
 * v1.4: Versandzeit (hour) wird durchgereicht.
 * v1.3: + POST /flows/ai/rewrite — EINE Mail neu schreiben lassen. Sitzt
 *       hier, weil der Aufruf denselben Zugang und dieselbe Mandanten-
 *       pruefung braucht; die Textarbeit macht ArMailAiService.
 * v1.2: start_purchase als Startelement zugelassen. Sinnvoll fuer
 *       Upsell-Strecken nach einem Kauf. Die Produkt-Id setzt der Service
 *       aus dem erkannten Digistore24-Link — der Client kann sie nicht
 *       vorgeben, sonst waere fremde Zuordnung moeglich.
 * v1.1: + POST /flows/ai/preview — Entwurf zeigen, bevor etwas angelegt
 *       wird. generate() nimmt den Entwurf entgegen und spart sich dann
 *       den zweiten KI-Aufruf. Ohne Entwurf laeuft es weiter in einem Zug.
 *
 * POST /api/v1/member/autoresponder/flows/ai/preview  {url, extra}
 * POST /api/v1/member/autoresponder/flows/ai/rewrite  {subject, body_html, ...}
 * POST /api/v1/member/autoresponder/flows/ai          {url, start, hour, measure, draft?}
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
use Glulando\Services\ArMailAiService;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\AutoresponderFlowService as Flow;

class ArFunnelAiController
{
    private const STARTS = ['start_doi', 'start_tag', 'start_purchase', 'start_manual'];

    /** POST /flows/ai/preview — nur Texte, es wird nichts gespeichert. */
    public function preview(array $params = []): void
    {
        $ctx = $this->context();
        if (!$ctx) return;

        $in  = $ctx['in'];
        $url = $this->url($in);
        if ($url === '') return;

        @set_time_limit(330);
        $res = ArFunnelAiService::draft($ctx['wid'], $url, trim((string)($in['extra'] ?? '')));
        if (!$res['ok']) { Response::error($res['msg'], 422); return; }

        Response::success(['draft' => $res['draft'], 'url' => $url], 'Entwurf erstellt.');
    }

    /**
     * POST /flows/ai/rewrite — eine einzelne Mail ueberarbeiten.
     *
     * Bewusst zustandslos: Text rein, Text raus. Uebernommen wird erst,
     * wenn der Nutzer im Editor auf "Uebernehmen" tippt — so kann eine
     * misslungene Fassung nichts ueberschreiben.
     */
    public function rewrite(array $params = []): void
    {
        $ctx = $this->context();
        if (!$ctx) return;

        $in  = $ctx['in'];
        $res = ArMailAiService::rewrite(
            $ctx['wid'],
            (string)($in['subject'] ?? ''),
            (string)($in['body_html'] ?? ''),
            (string)($in['instruction'] ?? ''),
            (string)($in['cta_url'] ?? '')
        );
        if (!$res['ok']) { Response::error($res['msg'], 502); return; }

        Response::success(
            ['subject' => $res['subject'], 'body_html' => $res['body_html']],
            $res['msg']
        );
    }

    /** POST /flows/ai — legt die Kampagne an. */
    public function generate(array $params = []): void
    {
        $ctx = $this->context();
        if (!$ctx) return;

        $in  = $ctx['in'];
        $url = $this->url($in);
        if ($url === '') return;

        $start = (string)($in['start'] ?? 'start_doi');
        if (!in_array($start, self::STARTS, true)) $start = 'start_doi';
        $hour    = isset($in['hour']) ? (int)$in['hour'] : 9;
        $measure = (string)($in['measure'] ?? '');

        // Mit Entwurf: der teure Teil ist schon gelaufen. Ohne: alles in einem Zug.
        $draft = is_array($in['draft'] ?? null) ? $in['draft'] : null;
        if (!$draft) {
            @set_time_limit(330);
            $d = ArFunnelAiService::draft($ctx['wid'], $url, trim((string)($in['extra'] ?? '')));
            if (!$d['ok']) { Response::error($d['msg'], 422); return; }
            $draft = $d['draft'];
        }

        $res = ArFunnelAiService::graph($draft, $start, $url, $hour, $measure);
        if (!$res['ok']) { Response::error($res['msg'], 422); return; }

        $id = Flow::create($ctx['wid'], $ctx['uid'], [
            'name'         => $res['name'],
            'start'        => $start,
            'ai_generated' => 1,
        ]);
        if ($id <= 0) { Response::error('Kampagne konnte nicht angelegt werden.', 500); return; }

        // Der Graph ersetzt den beim Anlegen erzeugten Start-Knoten komplett.
        $save = Flow::saveGraph($id, $ctx['wid'], $res['nodes'], $res['edges']);
        if (!$save['ok']) {
            Flow::delete($id, $ctx['wid']);   // halbe Kampagne stiftet nur Verwirrung
            Response::error($save['msg'], 422);
            return;
        }

        Response::success([
            'id'   => $id,
            'name' => $res['name'],
            'warn' => $save['warn'] ?? '',
        ], 'Kampagne erstellt.', 201);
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

    /** Leerer Rueckgabewert bedeutet: Antwort ist bereits raus. */
    private function url(array $in): string
    {
        $url = trim((string)($in['url'] ?? ''));
        if (!preg_match('~^https?://[^\s]{6,500}$~i', $url)) {
            Response::error("Bitte eine vollst\u{00E4}ndige Adresse der Verkaufsseite angeben.", 422);
            return '';
        }
        return $url;
    }
}
