<?php
/**
 * MemberArEngagementController v1.0 (27.08.2026)
 *
 * Listen-Hygiene: wer reagiert noch, wer nicht — und was damit tun.
 *
 *   GET  /member/autoresponder/engagement          Zahlen + kalte Kontakte
 *   POST /member/autoresponder/engagement/tag      kalte merken
 *   POST /member/autoresponder/engagement/retire   kalte ausmustern
 *
 * WARUM ZWEI GETRENNTE AKTIONEN: "merken" ist umkehrbar und der Weg, der
 * zuerst versucht werden sollte — der Kunde schickt dem Merkmal eine
 * Rueckhol-Kampagne. "Ausmustern" nimmt Kontakte aus dem Versand. Ein
 * einziger Knopf fuer beides wuerde die zweite, folgenschwerere Handlung
 * hinter der harmloseren verstecken.
 *
 * AUSMUSTERN SPERRT NICHT GLOBAL: siehe ArEngagementService. Untaetigkeit
 * ist die Beziehung EINES Kunden zu EINEM Kontakt, kein Problem des
 * gemeinsamen Versandwegs.
 *
 * MANDANTENGRENZE: alles laeuft ueber die webapp_id des Kontos.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\ArEngagementService;
use Glulando\Services\AutoresponderAccountService;

class MemberArEngagementController
{
    private const PAGE = 25;

    /** Rumpf nur einmal lesen und merken. */
    private ?array $body = null;

    /** GET /member/autoresponder/engagement */
    public function index(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $wid    = (int)$acc->webapp_id;
        $offset = max(0, (int)($_GET['offset'] ?? 0));

        $sum = ArEngagementService::summary($wid);

        Response::success([
            'summary' => $sum,
            'cold'    => $sum['cold'] > 0
                ? ArEngagementService::cold($wid, self::PAGE, $offset)
                : [],
            'limit'   => self::PAGE,
            'tag_key' => ArEngagementService::TAG_KEY,
        ]);
    }

    /** POST /member/autoresponder/engagement/tag */
    public function tag(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $r = ArEngagementService::tagCold((int)$acc->webapp_id, $this->limit());

        if (empty($r['ok'])) {
            Response::error('Merkmal konnte nicht gesetzt werden.', 500);
            return;
        }
        Response::success([
            'count'   => (int)$r['count'],
            'tag'     => (string)$r['tag'],
            'message' => $r['count'] > 0
                ? $r['count'] . ' Kontakte tragen jetzt das Merkmal „Inaktiv".'
                : 'Keine inaktiven Kontakte gefunden.',
        ]);
    }

    /** POST /member/autoresponder/engagement/retire */
    public function retire(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;

        // Ausdrueckliche Bestaetigung. Ein versehentlicher Aufruf darf
        // nicht hunderte Kontakte aus dem Versand nehmen.
        if (empty($this->body()['confirm'])) {
            Response::error('Bestätigung fehlt.', 422);
            return;
        }

        $r = ArEngagementService::retireCold((int)$acc->webapp_id, $this->limit());

        if (empty($r['ok'])) {
            Response::error('Aktion fehlgeschlagen.', 500);
            return;
        }
        Response::success([
            'count'   => (int)$r['count'],
            'message' => $r['count'] > 0
                ? $r['count'] . ' Kontakte wurden aus dem Versand genommen.'
                : 'Keine inaktiven Kontakte gefunden.',
        ]);
    }

    // ────────────────────────────────────────────── intern

    private function body(): array
    {
        if ($this->body === null) {
            $d = json_decode((string)file_get_contents('php://input'), true);
            $this->body = is_array($d) ? $d : [];
        }
        return $this->body;
    }

    private function limit(): int
    {
        $n = (int)($this->body()['limit'] ?? ArEngagementService::MAX_BULK);
        return max(1, min(ArEngagementService::MAX_BULK, $n));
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
}
