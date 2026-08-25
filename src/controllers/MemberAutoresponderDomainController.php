<?php
/**
 * MemberAutoresponderDomainController v1.1 (25.08.2026)
 * v1.1: DKIM wird jetzt tatsaechlich bereitgestellt. Bisher zeigte die
 *       Oberflaeche dauerhaft "wird vorbereitet", weil `dkim_tokens`
 *       niemand fuellte. Sobald der Inhaberschafts-TXT gefunden wurde,
 *       legt check() die SES-Identitaet an und liefert die drei CNAMEs
 *       im selben Antwortpaket zurueck.
 * v1.0: Erstfassung.
 *
 * Absenderdomain des Autoresponder-Kunden: eintragen, DNS-Eintraege
 * abholen, pruefen, wieder entfernen.
 *
 * ABGRENZUNG zu MemberAutoresponderController: dort liegen Kontakte und
 * Kennzahlen. Die Domain ist ein eigener, klar abgegrenzter Vorgang mit
 * eigenem Zustandsautomaten (none → pending → verified) und bekommt
 * deshalb einen eigenen Controller, statt den bestehenden weiter wachsen
 * zu lassen.
 *
 * SICHERHEIT: Die Domain haengt am autoresponder_accounts-Eintrag des
 * angemeldeten Nutzers. Es gibt keinen Weg, ueber Parameter eine fremde
 * Domain zu setzen oder zu lesen.
 *
 * DIE PRUEFUNG IST ABSICHTLICH MANUELL. Ein Hintergrundjob, der still
 * verifiziert, laesst den Kunden im Unklaren; der Knopf gibt ihm eine
 * eindeutige Rueckmeldung im Moment der Erwartung.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\SendingDomainService;
use Glulando\Services\SesIdentityService;

class MemberAutoresponderDomainController
{
    /**
     * Mindestabstand zwischen zwei Live-Pruefungen je Konto. DNS-Abfragen
     * sind langsam; ohne Bremse wuerde ein ungeduldiger Doppelklick die
     * Anfrage doppelt aufhalten. Bewusst kurz — der Kunde wartet gerade.
     */
    private const CHECK_COOLDOWN = 4;

    /** GET /member/autoresponder/domain — gespeicherter Stand, ohne DNS. */
    public function show(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;
        Response::success(SendingDomainService::state($acc, false));
    }

    /**
     * POST /member/autoresponder/domain
     *
     * Body: { "domain": "deine-firma.de" }
     *
     * Fehler kommen als 422 mit Klartext zurueck — der Kunde soll lesen,
     * WAS an seiner Eingabe nicht passt, nicht nur dass etwas nicht passt.
     */
    public function store(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $domain = (string)($this->json()['domain'] ?? '');
        $res = SendingDomainService::setDomain((int)$acc->user_id, $domain);

        if (empty($res['ok'])) {
            Response::error($res['error'] ?? 'Domain konnte nicht gespeichert werden.', 422);
            return;
        }

        $fresh = AutoresponderAccountService::forUser((int)$acc->user_id);
        Response::success(
            SendingDomainService::state($fresh ?: $acc, false),
            'Domain gespeichert. Jetzt die Einträge bei deinem Anbieter setzen.'
        );
    }

    /**
     * POST /member/autoresponder/domain/check — DNS jetzt abfragen.
     *
     * Antwortet auch im Fehlerfall mit dem vollen Zustand statt mit einem
     * Fehler: "noch nicht gefunden" ist bei DNS der Normalfall, kein Defekt.
     * Neue Eintraege brauchen je nach Anbieter Minuten bis Stunden.
     */
    public function check(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        if (empty($acc->sending_domain)) {
            Response::error('Bitte zuerst eine Domain eintragen.', 422);
            return;
        }

        $last = !empty($acc->domain_checked_at) ? strtotime((string)$acc->domain_checked_at) : 0;
        if ($last && (time() - $last) < self::CHECK_COOLDOWN) {
            Response::success(
                SendingDomainService::state($acc, false),
                'Gerade geprüft. Bitte einen Moment warten.'
            );
            return;
        }

        $state = SendingDomainService::state($acc, true);

        // Inhaberschaft steht, DKIM fehlt noch → Identitaet bei SES anlegen.
        // Erst jetzt, damit ein Tippfehler keine verwaiste Identitaet erzeugt.
        $justPrepared = false;
        if (empty($acc->dkim_tokens) && ($state['checks']['owner'] ?? false) === true) {
            $p = SesIdentityService::provision($acc);
            if (!empty($p['ok'])) {
                $fresh = AutoresponderAccountService::forUser((int)$acc->user_id);
                if ($fresh) {
                    $state = $this->withKnownChecks($fresh, $state['checks']);
                    $justPrepared = true;
                }
            }
        }

        Response::success($state, $this->checkMessage($state, $justPrepared));
    }

    /**
     * DELETE /member/autoresponder/domain
     *
     * Nur der Eintrag bei uns wird geloescht. Die DNS-Eintraege beim
     * Anbieter des Kunden bleiben stehen — darauf wird im UI hingewiesen,
     * sonst wundert er sich spaeter ueber verwaiste Records.
     */
    public function destroy(array $params): void
    {
        $acc = $this->account();
        if (!$acc) return;

        if (!SendingDomainService::clear((int)$acc->user_id)) {
            Response::error('Domain konnte nicht entfernt werden.', 500);
            return;
        }

        $fresh = AutoresponderAccountService::forUser((int)$acc->user_id);
        Response::success(
            SendingDomainService::state($fresh ?: $acc, false),
            'Domain entfernt.'
        );
    }

    // ────────────────────────────────────────────── intern

    /**
     * Zustand mit den neuen DKIM-Eintraegen neu aufbauen, ohne ein zweites
     * Mal DNS abzufragen (das waere langsam und fuer die eben erzeugten
     * CNAMEs ohnehin ergebnislos). Bekannte Ergebnisse werden uebernommen,
     * die neuen Eintraege stehen auf "fehlt noch".
     */
    private function withKnownChecks(object $fresh, array $known): array
    {
        $state  = SendingDomainService::state($fresh, false);
        $checks = [];
        foreach ($state['records'] as $r) {
            $key = (string)($r['key'] ?? '');
            if ($key === '') continue;
            $checks[$key] = array_key_exists($key, $known) ? $known[$key] : false;
        }
        $state['checks'] = $checks;
        return $state;
    }

    private function checkMessage(array $state, bool $justPrepared): string
    {
        if (($state['status'] ?? '') === 'verified') {
            return 'Domain bestätigt. Du kannst jetzt unter deiner eigenen Adresse senden.';
        }
        if ($justPrepared) {
            return 'Inhaberschaft bestätigt. Jetzt noch die drei DKIM-Einträge setzen.';
        }
        return 'Noch nicht alle Einträge gefunden. Das kann je nach Anbieter bis zu einigen Stunden dauern.';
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
