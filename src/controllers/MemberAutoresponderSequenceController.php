<?php
/**
 * MemberAutoresponderSequenceController v1.0 (25.08.2026)
 *
 * Sequenzen und deren Schritte im Kundenzugang des Autoresponders.
 *
 * WARUM EIGENER CONTROLLER: MemberAutoresponderController ist mit Kontakten,
 * Tags und Kennzahlen bereits gut gefuellt. Sequenzen wachsen noch (Splits,
 * Bedingungen, Statistik) — getrennt bleiben beide Dateien lesbar und die
 * bestehende Datei muss nicht angefasst werden.
 *
 * Die webapp_id kommt wie dort ausschliesslich aus autoresponder_accounts,
 * nie aus dem Request. Ein Mitglied sieht damit nur den eigenen Mandanten.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\AutoresponderSequenceService as Seq;

class MemberAutoresponderSequenceController
{
    /** GET /member/autoresponder/sequences */
    public function index(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        Response::success([
            'sequences' => Seq::listFor((int)$acc->webapp_id),
            'triggers'  => $this->triggerLabels(),
            'max_steps' => Seq::MAX_STEPS,
        ]);
    }

    /** GET /member/autoresponder/sequences/{id} */
    public function show(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $seq = Seq::get((int)($params['id'] ?? 0), (int)$acc->webapp_id);
        if (!$seq) { Response::error('Sequenz nicht gefunden.', 404); return; }

        Response::success(['sequence' => $seq, 'triggers' => $this->triggerLabels()]);
    }

    /** POST /member/autoresponder/sequences */
    public function store(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $d  = $this->json();
        $id = Seq::create((int)$acc->webapp_id, $this->userId(), $d);
        if (!$id) { Response::error('Sequenz konnte nicht angelegt werden.', 422); return; }

        Response::success(['id' => $id], 'Sequenz angelegt.', 201);
    }

    /**
     * PATCH /member/autoresponder/sequences/{id}
     *
     * Der Service liefert bei abgelehnten Aenderungen einen Klartext zurueck
     * (z. B. Aktivieren ohne Schritt). Der wird durchgereicht statt durch ein
     * allgemeines "Fehler" ersetzt — sonst raetselt der Nutzer.
     */
    public function update(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $res = Seq::update((int)($params['id'] ?? 0), (int)$acc->webapp_id, $this->json());
        if (!$res['ok']) { Response::error($res['msg'], 422); return; }

        Response::success([], $res['msg']);
    }

    /** DELETE /member/autoresponder/sequences/{id} */
    public function destroy(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        if (!Seq::delete((int)($params['id'] ?? 0), (int)$acc->webapp_id)) {
            Response::error('Sequenz nicht gefunden.', 404);
            return;
        }
        Response::success([], "Sequenz gel\u{00F6}scht.");
    }

    /**
     * POST /member/autoresponder/sequences/{id}/steps
     *
     * Legt an oder aendert — je nachdem, ob `id` im Rumpf steht. Ein eigener
     * PATCH-Endpunkt waere hier nur zusaetzliche Oberflaeche fuer denselben
     * Vorgang.
     */
    public function saveStep(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $seqId  = (int)($params['id'] ?? 0);
        $stepId = Seq::saveStep($seqId, (int)$acc->webapp_id, $this->json());
        if (!$stepId) {
            Response::error("Betreff und Text werden ben\u{00F6}tigt.", 422);
            return;
        }

        Response::success(
            ['id' => $stepId, 'sequence' => Seq::get($seqId, (int)$acc->webapp_id)],
            'Schritt gespeichert.'
        );
    }

    /** DELETE /member/autoresponder/sequences/{id}/steps/{stepId} */
    public function deleteStep(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $seqId = (int)($params['id'] ?? 0);
        $ok = Seq::deleteStep((int)($params['stepId'] ?? 0), $seqId, (int)$acc->webapp_id);
        if (!$ok) { Response::error('Schritt nicht gefunden.', 404); return; }

        Response::success(
            ['sequence' => Seq::get($seqId, (int)$acc->webapp_id)],
            'Schritt entfernt.'
        );
    }

    // ────────────────────────────────────────────── intern

    /**
     * Beschriftungen zentral im Backend, damit Oberflaeche und erlaubte
     * Trigger nicht auseinanderlaufen koennen.
     */
    private function triggerLabels(): array
    {
        return [
            ['value' => 'tag_added',     'label' => 'Tag wird vergeben',
             'hint'  => 'Startet, sobald ein Kontakt diesen Tag bekommt.', 'needs_tag' => true],
            ['value' => 'doi_confirmed', 'label' => "Anmeldung best\u{00E4}tigt",
             'hint'  => "Startet nach dem Klick im Best\u{00E4}tigungslink.", 'needs_tag' => false],
            ['value' => 'ds24_purchase', 'label' => "Kauf \u{00FC}ber Digistore24",
             'hint'  => 'Startet, wenn ein Kauf verbucht wurde.', 'needs_tag' => false],
            ['value' => 'manual',        'label' => 'Nur manuell',
             'hint'  => 'Startet nicht von selbst. Du buchst Kontakte ein.', 'needs_tag' => false],
        ];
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
