<?php
/**
 * MemberAutoresponderFlowController v1.3 (04.09.2026)
 * v1.3: LEBENDE KENNZAHLEN. show() und saveGraph() liefern jetzt zusaetzlich
 *       zu Versand/Oeffnung/Klick (ArTrackingService) auch die Einstiege je
 *       Startelement und die Kaeufe (ArFlowLiveStats). Ausserdem haengt eine
 *       Zusammenfassung der Kaeufe am Flow selbst — die Buehne zeigt daran,
 *       ob ueber Digistore24 ueberhaupt etwas ankommt.
 *       WARUM ZWEI QUELLEN UND KEINE ZUSAMMENGELEGTE: ArTrackingService
 *       haengt am Zaehlpixel und damit an jeder versendeten Mail. Eine
 *       Auswertung, die nur die Buehne braucht, gehoert nicht in denselben
 *       Dienst.
 * v1.2: STARTGERUEST BEIM ANLEGEN. Bisher entstand genau ein Knoten (das
 *       Startelement) und die Buehne war leer — keine Mail, keine
 *       Wartezeit, keine Bedingung, kein Tag. Der Nutzer musste alles von
 *       Hand zusammensetzen, bevor die Kampagne ueberhaupt etwas tun
 *       konnte. Jetzt legt ArFlowStarterGraph sofort einen vollstaendigen
 *       Ablauf an (Tag, drei Mails, Warten, Bedingung, Ende) samt der
 *       beiden Tags in der Merkmalsverwaltung.
 *       BEWUSST FAIL-SILENT: schlaegt das Geruest fehl, bleibt der einzelne
 *       Start-Knoten stehen und die Kampagne existiert trotzdem. Ein
 *       Abbruch waere die schlechtere Antwort — der Nutzer haette dann gar
 *       nichts statt einer Buehne, die er selbst fuellen kann.
 * v1.1: show() liefert Kennzahlen je Knoten mit (gesendet / geoeffnet /
 *       geklickt / wartend). Die Buehne zeigt sie als Chips im Kasten an,
 *       sobald sie da sind — ohne Zahlen bleibt die Zeile leer, statt
 *       Nullen zu malen, die wie Messwerte aussehen.
 *
 * Grafische Kampagnen im Kundenzugang des Autoresponders.
 *
 * WARUM EIGENER CONTROLLER: MemberAutoresponderSequenceController bedient die
 * lineare Sequenz. Beides parallel in einer Datei wuerde die Zustaendigkeiten
 * vermischen.
 *
 * Die webapp_id kommt ausschliesslich aus autoresponder_accounts, nie aus dem
 * Request. Ein Mitglied sieht damit nur den eigenen Mandanten.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\ArFlowLiveStats;
use Glulando\Services\ArFlowStarterGraph as Starter;
use Glulando\Services\ArTrackingService;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\AutoresponderFlowService as Flow;
use Glulando\Services\AutoresponderFlowSchema as Schema;

class MemberAutoresponderFlowController
{
    /** GET /member/autoresponder/flows */
    public function index(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        Response::success(['flows' => Flow::listFor((int)$acc->webapp_id)]);
    }

    /**
     * GET /member/autoresponder/flows/catalog
     *
     * Palette und erlaubte Ports kommen aus dem Backend, damit die Buehne nie
     * ein Element anbietet, das die Pruefung anschliessend ablehnt.
     */
    public function catalog(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        Response::success(['catalog' => Schema::catalog(), 'max_nodes' => Schema::MAX_NODES]);
    }

    /** GET /member/autoresponder/flows/{id} */
    public function show(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $id = (int)($params['id'] ?? 0);
        $flow = Flow::get($id, (int)$acc->webapp_id);
        if (!$flow) { Response::error('Kampagne nicht gefunden.', 404); return; }

        Response::success(['flow' => $this->withStats($id, $flow), 'catalog' => Schema::catalog()]);
    }

    /**
     * POST /member/autoresponder/flows
     *
     * Legt die Kampagne an und fuellt sie sofort mit einem lauffaehigen
     * Ablauf. Siehe Kopf v1.2 — der Aufbau ist fail-silent.
     */
    public function store(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $d   = $this->json();
        $wid = (int)$acc->webapp_id;

        $id = Flow::create($wid, $this->userId(), $d);
        if (!$id) { Response::error('Kampagne konnte nicht angelegt werden.', 422); return; }

        $filled = $this->fill($id, $wid, $d);

        Response::success(
            ['id' => $id, 'filled' => $filled],
            $filled ? 'Kampagne mit Vorlage angelegt.' : 'Kampagne angelegt.',
            201
        );
    }

    /**
     * PATCH /member/autoresponder/flows/{id}
     * POST  /member/autoresponder/flows/{id}/status
     *
     * Der Service liefert bei abgelehnten Aenderungen einen Klartext (z. B.
     * "Es fehlt ein Startelement"). Der wird durchgereicht — ein allgemeines
     * "Fehler" wuerde den Nutzer raten lassen.
     */
    public function update(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $res = Flow::update((int)($params['id'] ?? 0), (int)$acc->webapp_id, $this->json());
        if (!$res['ok']) { Response::error($res['msg'], 422); return; }

        Response::success([], $res['msg']);
    }

    /**
     * PUT|POST /member/autoresponder/flows/{id}/graph
     *
     * Immer der Gesamtstand. Teilschreibungen wuerden bei zwei offenen
     * Fenstern Kanten hinterlassen, deren Knoten es nicht mehr gibt.
     */
    public function saveGraph(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $id = (int)($params['id'] ?? 0);
        $d  = $this->json();
        $res = Flow::saveGraph(
            $id,
            (int)$acc->webapp_id,
            is_array($d['nodes'] ?? null) ? $d['nodes'] : [],
            is_array($d['edges'] ?? null) ? $d['edges'] : []
        );
        if (!$res['ok']) { Response::error($res['msg'], 422); return; }

        $flow = Flow::get($id, (int)$acc->webapp_id);
        Response::success(
            ['flow' => $flow ? $this->withStats($id, $flow) : null, 'warn' => $res['warn'] ?? ''],
            $res['msg']
        );
    }

    /** DELETE /member/autoresponder/flows/{id} */
    public function destroy(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        if (!Flow::delete((int)($params['id'] ?? 0), (int)$acc->webapp_id)) {
            Response::error('Kampagne nicht gefunden.', 404);
            return;
        }
        Response::success([], "Kampagne gel\u{00F6}scht.");
    }

    // ────────────────────────────────────────────── intern

    /**
     * Fuellt die frisch angelegte Kampagne mit dem Startgeruest.
     *
     * Der Startknoten aus Flow::create() wird dabei ersetzt — saveGraph
     * schreibt immer den Gesamtstand. Gibt zurueck, ob es geklappt hat.
     */
    private function fill(int $id, int $wid, array $d): bool
    {
        try {
            $start = (string)($d['start'] ?? 'start_manual');
            if (Schema::ports($start) === null || strncmp($start, 'start_', 6) !== 0) {
                $start = 'start_manual';
            }
            $name = mb_substr(trim((string)($d['name'] ?? '')), 0, 120);
            $g    = Starter::build($start, $name, $wid);
            $res  = Flow::saveGraph($id, $wid, $g['nodes'], $g['edges']);
            return !empty($res['ok']);
        } catch (\Throwable $e) {
            error_log('[ArFlow] starter: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Haengt die Kennzahlen an die Knoten. Nur Knoten MIT Zahlen bekommen
     * ein stats-Feld — die Buehne zeigt sonst eine Zeile mit Nullen, und
     * eine gemalte Null sieht aus wie ein gemessener Wert.
     *
     * Zwei Quellen: Versand/Oeffnung/Klick/Wartend aus der Zustellmessung,
     * Einstiege und Kaeufe aus ArFlowLiveStats. Beide sind fehlertolerant —
     * die Buehne muss auch ohne Zahlen aufgehen.
     */
    private function withStats(int $flowId, array $flow): array
    {
        try {
            $stats = ArTrackingService::statsFor($flowId);
        } catch (\Throwable $e) {
            $stats = [];
        }

        try {
            $live = ArFlowLiveStats::forFlow($flowId);
        } catch (\Throwable $e) {
            $live = ['nodes' => [], 'purchases' => []];
        }

        foreach (($live['nodes'] ?? []) as $k => $v) {
            $stats[$k] = array_merge($stats[$k] ?? [], $v);
        }
        if (!empty($live['purchases'])) $flow['purchases'] = $live['purchases'];

        if (!$stats) return $flow;

        $flow['nodes'] = array_map(static function ($n) use ($stats) {
            $s = $stats[$n['key']] ?? null;
            if ($s) $n['stats'] = $s;
            return $n;
        }, $flow['nodes'] ?? []);
        return $flow;
    }

    private function account(): ?object
    {
        $acc = AutoresponderAccountService::forUser($this->userId());
        if (!$acc) {
            Response::error('Kein Autoresponder-Zugang vorhanden.', 403);
            return null;
        }
        return $acc;
    }

    private function userId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        return (int)$user->sub;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
