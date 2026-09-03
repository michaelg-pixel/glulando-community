<?php
/**
 * ArYearFunnelController v1.1 (03.09.2026)
 * v1.1: DER GRAPH IST NICHT MEHR VIER KNOTEN GROSS. Bis v1.0 bestand die
 *       Dauer-Kampagne aus Start, Markierung, Motor und Ende — ohne jede
 *       Weiche. Es wurde nie gefragt, ob geoeffnet, geklickt oder gekauft
 *       wurde, und am Ende war Schluss, auch wenn nie etwas gekauft wurde.
 *       Der Bauplan liegt jetzt in ArYearFunnelGraph: Begruessung, erste
 *       Sortierung nach Oeffnung, Motor, danach Auswertung nach Kauf und
 *       Klick samt Neustart der Strecke bei Nichtkauf.
 *       WARUM AUSGELAGERT: der Controller nimmt den Auftrag entgegen und
 *       gibt Fortschritt zurueck. Der Bauplan ist eigene Arbeit und wird
 *       sich haeufiger aendern als die Schnittstelle.
 *
 * Dauer-Kampagne mit Angebotsmotor.
 *
 * POST /api/v1/member/autoresponder/flows/year        {links, name, extra, days, hour, start}
 * GET  /api/v1/member/autoresponder/flows/{id}/year   Fortschritt und Bibliothek
 *
 * WARUM DIE KAMPAGNE SOFORT ENTSTEHT, OBWOHL NOCH NICHTS GELESEN IST:
 * hundert Seiten zu lesen und einzuordnen dauert Minuten. Wuerde der
 * Aufruf darauf warten, liefe er in die Zeitgrenze des Webservers und der
 * Nutzer saehe einen Fehler, obwohl alles in Ordnung war. Stattdessen
 * steht die Kampagne als Entwurf sofort da, der Auftrag laeuft im
 * Hintergrund, und der Fortschritt ist jederzeit abrufbar.
 *
 * WARUM DIE ANGEBOTE TROTZDEM NICHT IM BILD STEHEN: bei hundert Angeboten
 * gibt es zu viele moegliche Reihenfolgen, um sie zu zeichnen. Die Auswahl
 * bleibt Sache des Motors; gezeichnet wird nur der Rahmen darum.
 *
 * Die webapp_id kommt aus autoresponder_accounts, nie aus dem Request.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ArLinkReader;
use Glulando\Services\ArYearFunnelGraph;
use Glulando\Services\ArYearImportService;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\AutoresponderFlowService as Flow;

class ArYearFunnelController
{
    private const STARTS = ['start_doi', 'start_tag', 'start_purchase', 'start_manual'];

    /** POST /flows/year */
    public function create(array $params = []): void
    {
        $ctx = $this->context();
        if (!$ctx) return;
        $in = $ctx['in'];

        $urls = ArLinkReader::parse((string)($in['links'] ?? ''));
        if (count($urls) < 2) {
            Response::error('Bitte mindestens zwei Links eingeben (einen je Zeile).', 422);
            return;
        }

        $name  = mb_substr(trim((string)($in['name'] ?? '')), 0, 120) ?: 'Dauer-Kampagne';
        $start = (string)($in['start'] ?? 'start_doi');
        if (!in_array($start, self::STARTS, true)) $start = 'start_doi';

        $days = [];
        foreach ((is_array($in['days'] ?? null) ? $in['days'] : []) as $d) {
            $v = (int)$d;
            if ($v >= 1 && $v <= 7) $days[] = $v;
        }
        $days = array_values(array_unique($days));
        sort($days);
        if (!$days) $days = [1, 2, 4, 5];
        $hour = max(0, min(23, (int)($in['hour'] ?? 9)));

        $id = Flow::create($ctx['wid'], $ctx['uid'], [
            'name'         => $name,
            'start'        => $start,
            'ai_generated' => 1,
        ]);
        if ($id <= 0) { Response::error('Kampagne konnte nicht angelegt werden.', 500); return; }

        $g = ArYearFunnelGraph::build($start, $name, $days, $hour, $ctx['wid']);
        $save = Flow::saveGraph($id, $ctx['wid'], $g['nodes'], $g['edges']);
        if (!$save['ok']) {
            Flow::delete($id, $ctx['wid']);   // halbe Kampagne stiftet nur Verwirrung
            Response::error($save['msg'], 422);
            return;
        }

        $job = ArYearImportService::queue($id, $ctx['wid'], $ctx['uid'], $urls,
            trim((string)($in['extra'] ?? '')));
        if ($job <= 0) {
            Flow::delete($id, $ctx['wid']);
            Response::error('Der Auftrag konnte nicht angelegt werden.', 500);
            return;
        }

        Response::success([
            'id'    => $id,
            'name'  => $name,
            'links' => count($urls),
            'nodes' => count($g['nodes']),
            'tags'  => $g['tags'],
        ], count($urls) . ' Links werden im Hintergrund eingelesen.', 201);
    }

    /**
     * GET /flows/{id}/year — Fortschritt und Bibliothek.
     *
     * Eine Antwort fuer die ganze Ansicht. Drei einzelne Abrufe waeren auf
     * dem Telefon drei Ladevorgaenge fuer eine Seite, die man ohnehin nur
     * als Ganzes versteht.
     */
    public function status(array $params = []): void
    {
        $ctx = $this->context();
        if (!$ctx) return;

        $id = (int)($params['id'] ?? 0);
        if ($id <= 0 || !$this->owns($id, $ctx['wid'])) {
            Response::error('Kampagne nicht gefunden.', 404);
            return;
        }

        $db = Database::getInstance();
        $jobs = [];
        foreach ($db->query(
            "SELECT kind, status, cursor_pos, total, message FROM ar_year_jobs
              WHERE flow_id = ? ORDER BY id ASC", [$id]) ?: [] as $j) {
            $jobs[(string)$j->kind] = [
                'status'  => (string)$j->status,
                'done'    => (int)$j->cursor_pos,
                'total'   => (int)$j->total,
                'message' => (string)$j->message,
            ];
        }

        // Angebote samt Wirkung. Die Zaehlung laeuft ueber Unterabfragen
        // statt ueber einen Join — bei zwei Zaehlungen nebeneinander
        // multiplizierte ein Join die Zeilen und beide Werte waeren falsch.
        $offers = [];
        foreach ($db->query(
            "SELECT o.id, o.title, o.url, o.topics, o.months, o.strength, o.status,
                    (SELECT COUNT(*) FROM ar_year_mails m WHERE m.offer_id = o.id) AS mails,
                    (SELECT COUNT(*) FROM ar_year_sends s WHERE s.offer_id = o.id) AS sent,
                    (SELECT COUNT(*) FROM ar_year_sends s
                      WHERE s.offer_id = o.id AND s.clicked_at IS NOT NULL) AS clicks
               FROM ar_year_offers o
              WHERE o.flow_id = ?
              ORDER BY o.strength DESC, o.id ASC", [$id]) ?: [] as $o) {
            $sent = (int)$o->sent;
            $offers[] = [
                'id'       => (int)$o->id,
                'title'    => (string)$o->title,
                'url'      => (string)$o->url,
                'topics'   => json_decode((string)($o->topics ?? '[]'), true) ?: [],
                'months'   => json_decode((string)($o->months ?? '[]'), true) ?: [],
                'strength' => (int)$o->strength,
                'status'   => (string)$o->status,
                'mails'    => (int)$o->mails,
                'sent'     => $sent,
                'clicks'   => (int)$o->clicks,
                // Erst ab einer belastbaren Menge — bei drei Sendungen sagt
                // eine Quote nichts und verleitet nur zu falschen Schluessen.
                'rate'     => $sent >= 20 ? round(100 * (int)$o->clicks / $sent, 1) : null,
            ];
        }

        $run = $db->queryOne(
            "SELECT COUNT(*) AS n FROM ar_flow_runs WHERE flow_id = ? AND status = 'active'", [$id]
        );

        Response::success([
            'jobs'    => $jobs,
            'offers'  => $offers,
            'active'  => (int)($run->n ?? 0),
            'ready'   => $this->ready($offers),
        ]);
    }

    // ────────────────────────────────────────────── intern

    /** Sendebereit, sobald wenigstens ein Angebot einen Text hat. */
    private function ready(array $offers): bool
    {
        foreach ($offers as $o) {
            if ($o['status'] === 'active' && $o['mails'] > 0) return true;
        }
        return false;
    }

    private function owns(int $id, int $wid): bool
    {
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT id FROM ar_flows WHERE id = ? AND webapp_id = ? LIMIT 1", [$id, $wid]
            );
            return (bool)$r;
        } catch (\Throwable $e) {
            return false;
        }
    }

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
