<?php
/**
 * glulando.de — WlcCopyController v1.0.1 (13.08.2026)
 *
 * Leads einer bestehenden Lead-Mail-Kampagne in die Kampagne eines ANDEREN
 * Webinars uebernehmen.
 *
 * ANLASS: `wlc_recipients` haengt an `campaign_id`. Bei jedem neuen Webinar
 * stand die Kampagne deshalb auf 0 Empfaengern, obwohl dieselbe Liste bereits
 * im System lag. Einzige Quelle war der CSV-Upload — also musste der Export
 * aus Mailjet jedes Mal erneut durchlaufen werden. Das ist nicht nur laestig,
 * es ist fehleranfaellig: eine alte CSV bringt Adressen zurueck, die sich
 * inzwischen abgemeldet haben.
 *
 * KEINE EIGENE FILTERLOGIK. Die Zeilen werden an WlcImportService::import()
 * uebergeben — dieselbe Pruefung wie beim CSV-Upload:
 *   - bereits fuer DIESES Webinar angemeldet
 *   - mail_suppression (Hard Bounce, Spam-Beschwerde, blockiert)
 *   - email_unsubscribes (abgemeldet)
 *   - Dubletten, kaputte Syntax, reservierte Domains
 * Eine zweite Filterimplementierung waere die eine Stelle, die man beim
 * naechsten Rechtsthema vergisst.
 *
 * WELCHE EMPFAENGER MITKOMMEN: pending, done, converted.
 *   - `stopped` bleibt zurueck: das ist der Abmeldeklick bzw. die Sperrliste.
 *     Diese Leute erneut anzuschreiben waere ein UWG-Verstoss.
 *   - `failed` bleibt zurueck: Zustellung ist wiederholt gescheitert.
 *   - `converted` kommt MIT: die Person hat sich fuer Webinar A angemeldet,
 *     das ist ein warmer Kontakt und kein Ausschlussgrund fuer Webinar B.
 *     Hat sie sich fuer B bereits angemeldet, faengt import() das ab.
 *
 * NUR INNERHALB DERSELBEN COMMUNITY. Ein Uebertrag zwischen Tenants waere
 * eine Weitergabe personenbezogener Daten an einen Dritten — die Einwilligung
 * gilt aber nur gegenueber dem Verantwortlichen, bei dem sie erteilt wurde.
 *
 * v1.0.1: expliziter Null-Check auf die eigene Kampagne. `?->id ?? 0` haette
 *   zwar funktioniert, aber die Absicht ist so lesbar, und der Fall "Webinar
 *   hat noch gar keine Kampagne" ist hier der Normalfall, nicht die Ausnahme.
 *
 * Endpunkte (unter /api/v1/superadmin/webinars, Auth + Superadmin):
 *   GET  /{id}/leadmail/sources   Waehlbare Quell-Kampagnen mit Anzahl
 *   POST /{id}/leadmail/copy      Body: { "source_campaign_id": 1 }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WlcImportService;

class WlcCopyController
{
    /** Gleiche Obergrenze wie beim CSV-Upload. */
    private const MAX_ROWS = 20000;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /{id}/leadmail/sources */
    public function sources(array $params): void
    {
        $w = $this->webinar((int)($params['id'] ?? 0));
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }

        // Die eigene Kampagne muss aus der Auswahl fallen — sonst koennte man
        // eine Liste auf sich selbst kopieren. Existiert noch keine, ist 0 ein
        // Wert, den keine Kampagnen-ID annehmen kann.
        $mine = $this->campaign((int)$w->id);
        $own  = $mine ? (int)$mine->id : 0;

        $rows = $this->db->query(
            "SELECT c.id, c.name, c.webinar_id, wb.title AS webinar_title,
                    COUNT(r.id) AS n
             FROM wlc_campaigns c
             LEFT JOIN webinars wb ON wb.id = c.webinar_id
             LEFT JOIN wlc_recipients r
                    ON r.campaign_id = c.id
                   AND r.status IN ('pending','done','converted')
             WHERE c.webapp_id = ? AND c.id <> ?
             GROUP BY c.id, c.name, c.webinar_id, wb.title
             HAVING n > 0
             ORDER BY c.id DESC
             LIMIT 50",
            [(int)$w->webapp_id, $own]
        );

        Response::success(['sources' => array_map(fn($r) => [
            'id'      => (int)$r->id,
            'name'    => (string)$r->name,
            'webinar' => (string)($r->webinar_title ?? ''),
            'count'   => (int)$r->n,
        ], $rows ?: [])]);
    }

    /** POST /{id}/leadmail/copy — Body: { "source_campaign_id": 1 } */
    public function copy(array $params): void
    {
        $w = $this->webinar((int)($params['id'] ?? 0));
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }

        $target = $this->campaign((int)$w->id);
        if (!$target) {
            Response::error('Erst Kampagne anlegen und Texte speichern.', 422); return;
        }

        $in  = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $src = (int)($in['source_campaign_id'] ?? 0);
        if ($src <= 0) { Response::error('Bitte eine Quell-Kampagne waehlen.', 422); return; }
        if ($src === (int)$target->id) {
            Response::error('Quelle und Ziel sind dieselbe Kampagne.', 422); return;
        }

        $s = $this->db->queryOne(
            "SELECT id, name, webapp_id FROM wlc_campaigns WHERE id = ? LIMIT 1", [$src]
        );
        if (!$s) { Response::error('Quell-Kampagne nicht gefunden.', 404); return; }
        if ((int)$s->webapp_id !== (int)$w->webapp_id) {
            Response::error('Die Kampagne gehoert zu einer anderen Community.', 403); return;
        }

        $rows = $this->db->query(
            "SELECT email, name FROM wlc_recipients
             WHERE campaign_id = ? AND status IN ('pending','done','converted')
             ORDER BY id
             LIMIT " . self::MAX_ROWS,
            [$src]
        );
        if (empty($rows)) {
            Response::error('Die Quell-Kampagne hat keine uebertragbaren Empfaenger.', 422); return;
        }

        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'email' => (string)($r->email ?? ''),
                'name'  => (string)($r->name ?? ''),
            ];
        }

        $stats = (new WlcImportService())->import(
            (int)$target->id, (int)$w->webapp_id, (int)$w->id, $list
        );

        $msg = sprintf(
            '%d uebernommen, %d bereits angemeldet, %d gesperrt/abgemeldet, %d Dubletten, %d ungueltig.',
            $stats['imported'], $stats['registered'], $stats['suppressed'],
            $stats['duplicate'], $stats['invalid']
        );
        Response::success($stats, $msg);
    }

    // ───────────────────────────────────────────── Helpers

    private function webinar(int $id): ?object
    {
        if ($id <= 0) return null;
        return $this->db->queryOne(
            "SELECT id, webapp_id, title, slug FROM webinars WHERE id = ? LIMIT 1", [$id]
        );
    }

    /** Gleiche Aufloesung wie WlcAdminController: eine Kampagne je Webinar. */
    private function campaign(int $webinarId): ?object
    {
        return $this->db->queryOne(
            "SELECT id, name FROM wlc_campaigns WHERE webinar_id = ? ORDER BY id DESC LIMIT 1",
            [$webinarId]
        );
    }
}
