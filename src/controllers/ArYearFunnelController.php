<?php
/**
 * ArYearFunnelController v1.0 (27.08.2026)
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
 * WARUM DER GRAPH SO KLEIN IST: vier Knoten — Start, Markierung, Motor,
 * Ende. Die ganze Klugheit steckt nicht im Bild, sondern im Motor: bei
 * hundert Angeboten gibt es zu viele moegliche Reihenfolgen, um sie zu
 * zeichnen. Was gezeichnet waere, koennte man ohnehin nicht mehr lesen.
 *
 * Die webapp_id kommt aus autoresponder_accounts, nie aus dem Request.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ArLinkReader;
use Glulando\Services\ArYearImportService;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\AutoresponderFlowService as Flow;
use Glulando\Services\TagService;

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

        $g = $this->graph($start, $name, $days, $hour);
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

    /**
     * Vier Knoten. Die Markierung vor dem Motor macht die Teilnehmer
     * spaeter auffindbar — ohne sie liesse sich nicht filtern, wer in
     * dieser Kampagne laeuft.
     */
    private function graph(string $start, string $name, array $days, int $hour): array
    {
        $slug = TagService::normalizeKey($name) ?: 'dauer';
        $tag  = mb_substr('funnel-' . $slug, 0, 40);

        return [
            'nodes' => [
                ['key' => 'n1', 'type' => $start,       'config' => [], 'x' => 300, 'y' => 40],
                ['key' => 'n2', 'type' => 'tag_add',    'config' => ['tag' => $tag], 'x' => 300, 'y' => 200],
                ['key' => 'n3', 'type' => 'offer_engine',
                 'config' => ['days' => $days, 'hour' => $hour], 'x' => 300, 'y' => 360],
                ['key' => 'n4', 'type' => 'end',        'config' => [], 'x' => 300, 'y' => 540],
            ],
            'edges' => [
                ['from' => 'n1', 'port' => 'out', 'to' => 'n2'],
                ['from' => 'n2', 'port' => 'out', 'to' => 'n3'],
                ['from' => 'n3', 'port' => 'out', 'to' => 'n4'],
            ],
        ];
    }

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
