<?php
/**
 * MemberArSendersController v1.0 (26.08.2026)
 *
 * Mehrere Absenderdomains und -adressen im Kundenzugang des Autoresponders.
 *
 * ABGRENZUNG zu MemberAutoresponderDomainController und
 * MemberAutoresponderSenderController: die beiden verwalten die EINE Domain
 * und den EINEN Absender im autoresponder_accounts-Datensatz und bleiben
 * unangetastet in Betrieb. Dieser Controller arbeitet auf `ar_domains` und
 * `ar_senders` und loest sie in der Oberflaeche ab. Zwei parallele Wege
 * sind bewusst in Kauf genommen — so kann nichts brechen, was heute laeuft.
 *
 * EINE ANTWORT FUER DIE GANZE SEITE: index() liefert Domains UND Adressen.
 * Die Oberflaeche zeigt beides untereinander; zwei Abfragen wuerden auf dem
 * Handy nur zwei Ladezustaende erzeugen.
 *
 * SICHERHEIT: alles haengt an der user_id des angemeldeten Nutzers. Es gibt
 * keinen Parameter, ueber den eine fremde Domain lesbar oder aenderbar
 * waere — die Dienste filtern jede Abfrage selbst nach user_id.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\ArDomainService;
use Glulando\Services\ArSenderService;
use Glulando\Services\AutoresponderAccountService;

class MemberArSendersController
{
    /** GET /member/autoresponder/senders */
    public function index(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;
        Response::success($this->state($acc));
    }

    // ────────────────────────────────────────────── Domains

    /** POST /member/autoresponder/domains — Body: { domain } */
    public function addDomain(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $res = ArDomainService::add(
            (int)$acc->user_id,
            (int)$acc->webapp_id,
            (string)($this->json()['domain'] ?? '')
        );
        if (empty($res['ok'])) {
            Response::error($res['error'] ?? 'Domain konnte nicht gespeichert werden.', 422);
            return;
        }

        Response::success(
            $this->state($acc) + ['id' => (int)$res['id']],
            "Domain gespeichert. Jetzt die Eintr\u{00E4}ge bei deinem Anbieter setzen."
        );
    }

    /**
     * POST /member/autoresponder/domains/{id}/check
     *
     * Antwortet auch ohne Treffer mit Erfolg: "noch nicht gefunden" ist bei
     * DNS der Normalfall und kein Defekt. Neue Eintraege brauchen je nach
     * Anbieter Minuten bis Stunden.
     */
    public function checkDomain(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $res = ArDomainService::check((int)$acc->user_id, (int)($params['id'] ?? 0));
        if (empty($res['ok'])) {
            Response::error($res['error'] ?? 'Domain nicht gefunden.', 404);
            return;
        }

        Response::success(
            $this->state($acc) + ['checks' => $res['checks'] ?? []],
            (string)($res['message'] ?? '')
        );
    }

    /**
     * POST /member/autoresponder/domains/{id}/imprint — Body: { imprint }
     *
     * Leerer Text bedeutet: wieder das Impressum des Kontos verwenden.
     * Deshalb hier KEINE Mindestlaenge — die Pruefung greift nur, wenn
     * ueberhaupt etwas eingetragen wurde.
     */
    public function saveImprint(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $text = trim((string)($this->json()['imprint'] ?? ''));
        if ($text !== '' && mb_strlen($text) < 20) {
            Response::error("Bitte ein vollst\u{00E4}ndiges Impressum hinterlegen "
                . '(Name, Anschrift, Kontakt) oder das Feld leer lassen, um das '
                . 'Impressum deines Kontos zu verwenden.', 422);
            return;
        }

        if (!ArDomainService::setImprint((int)$acc->user_id, (int)($params['id'] ?? 0), $text)) {
            Response::error('Impressum konnte nicht gespeichert werden.', 404);
            return;
        }

        Response::success(
            $this->state($acc),
            $text !== '' ? 'Impressum für diese Domain gespeichert.'
                         : 'Diese Domain nutzt jetzt wieder das Impressum deines Kontos.'
        );
    }

    /**
     * DELETE /member/autoresponder/domains/{id}
     *
     * Nur der Eintrag bei uns wird geloescht. Die DNS-Eintraege beim
     * Anbieter des Kunden bleiben stehen — darauf weist die Oberflaeche hin.
     */
    public function deleteDomain(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        if (!ArDomainService::remove((int)$acc->user_id, (int)($params['id'] ?? 0))) {
            Response::error('Domain nicht gefunden.', 404);
            return;
        }
        Response::success($this->state($acc), "Domain und zugeh\u{00F6}rige Absender entfernt.");
    }

    // ────────────────────────────────────────────── Absender

    /**
     * POST /member/autoresponder/senders
     * Body: { id?, domain_id, from_local, from_name, reply_to? }
     *
     * Legt an oder aendert — je nachdem, ob `id` gesetzt ist. Ein eigener
     * PATCH-Endpunkt waere nur zusaetzliche Oberflaeche fuer denselben
     * Vorgang, und PATCH kommt nicht ueberall durch.
     */
    public function saveSender(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $in  = $this->json();
        $id  = (int)($in['id'] ?? 0);
        $res = ArSenderService::save((int)$acc->user_id, (int)$acc->webapp_id, $id, $in);

        if (empty($res['ok'])) {
            Response::error($res['error'] ?? 'Absender konnte nicht gespeichert werden.', 422);
            return;
        }

        Response::success(
            $this->state($acc) + ['id' => (int)$res['id']],
            $id > 0 ? 'Absender aktualisiert.' : 'Absender angelegt.'
        );
    }

    /** POST /member/autoresponder/senders/{id}/default */
    public function makeDefault(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        if (!ArSenderService::setDefault((int)$acc->user_id, (int)($params['id'] ?? 0))) {
            Response::error('Absender nicht gefunden.', 404);
            return;
        }
        Response::success($this->state($acc), 'Standard-Absender gesetzt.');
    }

    /** DELETE /member/autoresponder/senders/{id} */
    public function deleteSender(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        if (!ArSenderService::remove((int)$acc->user_id, (int)($params['id'] ?? 0))) {
            Response::error('Absender nicht gefunden.', 404);
            return;
        }
        Response::success($this->state($acc), "Absender gel\u{00F6}scht.");
    }

    // ────────────────────────────────────────────── intern

    /**
     * Gesamtzustand der Seite. `account_imprint` wird mitgeliefert, damit
     * die Oberflaeche zeigen kann, WAS eine Domain ohne eigenes Impressum
     * anhaengen wuerde — sonst bliebe der Ersatzwert unsichtbar.
     */
    private function state(object $acc): array
    {
        $domains = [];
        foreach (ArDomainService::all((int)$acc->user_id) as $d) {
            $domains[] = ArDomainService::present($d);
        }

        $senders = [];
        foreach (ArSenderService::all((int)$acc->user_id) as $s) {
            $senders[] = ArSenderService::present($s);
        }

        $imprint = trim((string)($acc->imprint ?? ''));

        return [
            'domains'         => $domains,
            'senders'         => $senders,
            'account_imprint' => $imprint,
            'imprint_missing' => $imprint === '',
            'max_domains'     => ArDomainService::MAX_DOMAINS,
            'max_senders'     => ArSenderService::MAX_SENDERS,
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
