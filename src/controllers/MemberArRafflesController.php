<?php
/**
 * MemberArRafflesController v1.0 (25.09.2026)
 *
 * Gewinnspiele im Autoresponder: anlegen, ansehen, auslosen, loeschen.
 * Die Logik liegt in ArRaffleService; hier nur Zugang und Ein-/Ausgabe.
 *
 * Zugang wie alle Autoresponder-Controller ueber autoresponder_accounts,
 * alles ist auf webapp_id des Kontos beschraenkt.
 * DELETE hat einen POST-Zwilling (Proxy-Sicherheit), wie bei /flows.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\ArRaffleService;
use Glulando\Services\AutoresponderAccountService;

class MemberArRafflesController
{
    /** GET /member/autoresponder/raffles */
    public function index(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        Response::success(['raffles' => ArRaffleService::listFor((int)$acc->webapp_id)]);
    }

    /** POST /member/autoresponder/raffles — Body: { title, prize, tag, ends_at, winners } */
    public function store(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;
        $res = ArRaffleService::create($wid, $this->json());
        if (!$res['ok']) { Response::error($res['msg'], 422); return; }
        Response::success(['raffle' => ArRaffleService::detail($wid, (int)$res['id'])], $res['msg']);
    }

    /** GET /member/autoresponder/raffles/{id} */
    public function show(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;
        $r = ArRaffleService::detail($wid, (int)($params['id'] ?? 0));
        if (!$r) { Response::error('Gewinnspiel nicht gefunden.', 404); return; }
        if ($r['status'] === 'drawn') {
            $r['proof']['verified'] = ArRaffleService::verifyDraw($wid, (int)$r['id']);
        }
        Response::success(['raffle' => $r]);
    }

    /** POST /member/autoresponder/raffles/{id}/draw */
    public function draw(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;
        $id  = (int)($params['id'] ?? 0);
        $res = ArRaffleService::draw($wid, $id);
        if (!$res['ok']) { Response::error($res['msg'], 422); return; }
        Response::success(['raffle' => ArRaffleService::detail($wid, $id)], $res['msg']);
    }

    /**
     * DELETE /member/autoresponder/raffles/{id}
     * POST   /member/autoresponder/raffles/{id}/delete
     */
    public function destroy(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;
        $wid = (int)$acc->webapp_id;
        $res = ArRaffleService::delete($wid, (int)($params['id'] ?? 0));
        if (!$res['ok']) { Response::error($res['msg'], 422); return; }
        Response::success(['raffles' => ArRaffleService::listFor($wid)], $res['msg']);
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
