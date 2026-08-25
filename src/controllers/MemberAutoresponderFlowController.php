<?php
/**
 * MemberAutoresponderFlowController v1.0 (25.08.2026)
 *
 * Grafische Kampagnen im Kundenzugang des Autoresponders.
 *
 * WARUM EIGENER CONTROLLER: MemberAutoresponderSequenceController bedient die
 * lineare Sequenz. Beides parallel in einer Datei wuerde die Zustaendigkeiten
 * vermischen — der Graph waechst noch um Statistik und Hermes-Import.
 *
 * Die webapp_id kommt ausschliesslich aus autoresponder_accounts, nie aus dem
 * Request. Ein Mitglied sieht damit nur den eigenen Mandanten.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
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

        $flow = Flow::get((int)($params['id'] ?? 0), (int)$acc->webapp_id);
        if (!$flow) { Response::error('Kampagne nicht gefunden.', 404); return; }

        Response::success(['flow' => $flow, 'catalog' => Schema::catalog()]);
    }

    /** POST /member/autoresponder/flows */
    public function store(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $id = Flow::create((int)$acc->webapp_id, $this->userId(), $this->json());
        if (!$id) { Response::error('Kampagne konnte nicht angelegt werden.', 422); return; }

        Response::success(['id' => $id], 'Kampagne angelegt.', 201);
    }

    /**
     * PATCH /member/autoresponder/flows/{id}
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
     * PUT /member/autoresponder/flows/{id}/graph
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

        Response::success(
            ['flow' => Flow::get($id, (int)$acc->webapp_id), 'warn' => $res['warn'] ?? ''],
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
