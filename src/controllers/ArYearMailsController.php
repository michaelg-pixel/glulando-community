<?php
/**
 * ArYearMailsController v1.0 (04.09.2026)
 *
 * Die Texte der Dauer-Kampagne (Angebotsmotor) sichtbar machen.
 *
 * WARUM EIN EIGENER CONTROLLER: ArYearFunnelController ist mit rund 330
 * Zeilen bereits an der Grenze, und seine status()-Antwort wird waehrend
 * des Aufbaus alle sechs Sekunden abgefragt. Die Texte dort mitzuschicken
 * haette jede dieser Abfragen aufgeblaeht — gebraucht werden sie aber nur
 * einmal, wenn jemand hinsieht.
 *
 * GET /flows/{id}/year/mails            Angebote samt Betreffzeilen
 * GET /flows/{id}/year/mails?mail=123   ein Text vollstaendig
 *
 * WARUM NICHT ALLE TEXTE AUF EINMAL: hundert Angebote mit je sechs Mails
 * waeren mehrere hundert Kilobyte. Auf dem Telefon ist das eine spuerbare
 * Wartezeit fuer etwas, wovon man drei Zeilen liest. Die Liste traegt
 * deshalb nur Aufhaenger und Betreff; der Text kommt beim Antippen.
 *
 * Die webapp_id kommt aus autoresponder_accounts, nie aus dem Request.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AutoresponderAccountService;

class ArYearMailsController
{
    /** Mehr Angebote passen ohnehin nicht sinnvoll in eine Liste. */
    private const MAX_OFFERS = 120;

    /** Betreffzeilen je Angebot in der Uebersicht. */
    private const MAX_MAILS = 6;

    /** GET /flows/{id}/year/mails */
    public function index(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }

        $acc = AutoresponderAccountService::forUser((int)$user->sub);
        if (!$acc) { Response::error('Kein Autoresponder-Zugang vorhanden.', 403); return; }
        $wid = (int)$acc->webapp_id;

        $id = (int)($params['id'] ?? 0);
        if ($id <= 0 || !$this->owns($id, $wid)) {
            Response::error('Kampagne nicht gefunden.', 404);
            return;
        }

        $mailId = (int)($_GET['mail'] ?? 0);
        if ($mailId > 0) { $this->one($id, $mailId); return; }
        $this->all($id);
    }

    // ────────────────────────────────────────────── intern

    /**
     * Ein Text vollstaendig.
     *
     * Die Kampagnennummer steht doppelt in der Bedingung — an der Mail und
     * am Angebot. Das ist Absicht: eine Mail, deren Angebot inzwischen zu
     * einer anderen Kampagne gehoert, waere sonst ueber die alte Nummer
     * weiter lesbar.
     */
    private function one(int $flowId, int $mailId): void
    {
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT m.id, m.offer_id, m.angle, m.subject, m.body_html, m.status,
                        o.title, o.url
                   FROM ar_year_mails m
                   JOIN ar_year_offers o ON o.id = m.offer_id
                  WHERE m.id = ? AND m.flow_id = ? AND o.flow_id = ? LIMIT 1",
                [$mailId, $flowId, $flowId]
            );
        } catch (\Throwable $e) {
            error_log('[ArYearMails] one: ' . $e->getMessage());
            $r = null;
        }
        if (!$r) { Response::error('Text nicht gefunden.', 404); return; }

        Response::success(['mail' => [
            'id'          => (int)$r->id,
            'offer_id'    => (int)$r->offer_id,
            'angle'       => (string)$r->angle,
            'subject'     => (string)$r->subject,
            'body_html'   => (string)($r->body_html ?? ''),
            'status'      => (string)$r->status,
            'offer_title' => (string)$r->title,
            'offer_url'   => (string)$r->url,
        ]]);
    }

    /** Angebote mit Link und Betreffzeilen. */
    private function all(int $flowId): void
    {
        $db = Database::getInstance();

        $offers = [];
        $ids = [];
        try {
            $rows = $db->query(
                "SELECT id, title, url, status, strength
                   FROM ar_year_offers WHERE flow_id = ?
                  ORDER BY strength DESC, id ASC LIMIT " . self::MAX_OFFERS,
                [$flowId]
            ) ?: [];
        } catch (\Throwable $e) {
            error_log('[ArYearMails] offers: ' . $e->getMessage());
            $rows = [];
        }
        foreach ($rows as $o) {
            $oid = (int)$o->id;
            $ids[] = $oid;
            $offers[$oid] = [
                'id'       => $oid,
                'title'    => (string)$o->title,
                'url'      => (string)$o->url,
                'status'   => (string)$o->status,
                'strength' => (int)$o->strength,
                'mails'    => [],
                'total'    => 0,
            ];
        }

        $total = 0;
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            try {
                $mails = $db->query(
                    "SELECT id, offer_id, angle, subject, status
                       FROM ar_year_mails
                      WHERE offer_id IN ({$in})
                      ORDER BY offer_id ASC, id ASC",
                    $ids
                ) ?: [];
            } catch (\Throwable $e) {
                error_log('[ArYearMails] mails: ' . $e->getMessage());
                $mails = [];
            }
            foreach ($mails as $m) {
                $oid = (int)$m->offer_id;
                if (!isset($offers[$oid])) continue;
                $offers[$oid]['total']++;
                $total++;
                // Gezaehlt wird alles, gezeigt nur der Anfang — sonst waere
                // die Liste auf dem Telefon nicht mehr zu ueberblicken.
                if (count($offers[$oid]['mails']) >= self::MAX_MAILS) continue;
                $offers[$oid]['mails'][] = [
                    'id'      => (int)$m->id,
                    'angle'   => (string)$m->angle,
                    'subject' => (string)$m->subject,
                    'status'  => (string)$m->status,
                ];
            }
        }

        Response::success([
            'offers' => array_values($offers),
            'totals' => ['offers' => count($offers), 'mails' => $total],
        ]);
    }

    private function owns(int $id, int $wid): bool
    {
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT id FROM ar_flows WHERE id = ? AND webapp_id = ? LIMIT 1", [$id, $wid]
            );
            return (bool)$r;
        } catch (\Throwable $e) {
            error_log('[ArYearMails] owns: ' . $e->getMessage());
            return false;
        }
    }
}
