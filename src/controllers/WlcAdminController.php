<?php
/**
 * glulando.de — WlcAdminController v1.5 (03.09.2026)
 *
 * Verwaltung der Workshop-Lead-Kampagnen: kalte Liste hochladen, Sequenz
 * pflegen, starten/pausieren.
 *
 * Endpunkte (unter /api/v1/superadmin/webinars, Auth + Superadmin):
 *   GET    /leadmail/webinars      Auswahlliste ALLER Webinare
 *   GET    /{id}/leadmail          Kampagne + Statistik zum Webinar
 *   POST   /{id}/leadmail          Kampagne anlegen/aktualisieren
 *   POST   /{id}/leadmail/import   CSV einlesen (Feld "csv" im JSON-Body)
 *   PATCH  /leadmail/{cid}         Status (running/paused)
 *   DELETE /leadmail/{cid}         Kampagne + Empfaenger loeschen
 *
 * v1.5: DS24-Kauf-Verknuepfung. Je Kampagne pflegbar:
 *       - ds24_product_id: kauft ein Empfaenger dieses Digistore24-Produkt,
 *         setzt der WlcPurchaseService (Cron) ihn auf 'converted' — keine
 *         weiteren Mails dieser Sequenz.
 *       - next_campaign_id: Folgekampagne, in die der Kaeufer danach
 *         automatisch eingereiht wird (step=0, pending).
 *       - next_campaign_delay_hours: Wartezeit bis zur ersten Mail der
 *         Folgekampagne (0 = sofort, max. 90 Tage). Versandfenster regelt
 *         weiterhin der WlcRunner.
 *       show() liefert zusaetzlich 'campaigns' (alle Kampagnen) fuer das
 *       Folgekampagnen-Dropdown im Editor.
 *
 * v1.4: Die Ziel-Seite ist je Kampagne pflegbar (`landing_url`). Nicht jeder
 *       Workshop meldet ueber /webinarraum/{slug} an — bei OptinPilot laeuft
 *       die Anmeldung ueber eine eigene Partnerseite. Bleibt das Feld leer,
 *       gilt weiterhin der automatisch gebaute Webinarraum-Link, damit
 *       bestehende Kampagnen unveraendert weiterlaufen. Nur https, damit in
 *       einer Werbemail kein ungesicherter Link landet.
 *
 * v1.3: show() liefert die echte Anmelde-URL des Webinars mit
 *       (landing_url). Die Vorschau im Editor soll den Link zeigen, auf dem
 *       der Empfaenger tatsaechlich landet — eine im Frontend
 *       zusammengebaute URL waere geraten: der Admin sitzt auf einem anderen
 *       Host als die Community, deren Subdomain hier aufgeloest wird.
 *       Im echten Versand steht an der Stelle /wlc/go?t=… (Klickzaehlung),
 *       das leitet auf genau diese Adresse weiter.
 *
 * v1.2: + webinars() — eigene Auswahlliste OHNE Filter auf die aktuell
 *       gewaehlte Community. SuperAdminWebinarController::index() filtert auf
 *       $GLOBALS['webapp_id'] (aus users.active_webapp_id). Stand der
 *       Switcher auf einer Community ohne Webinare, war das Auswahlfeld leer
 *       und nichts erklaerte, warum. Fuer eine Kampagne ist die
 *       Community-Zuordnung ohnehin unerheblich: die webapp_id wird aus dem
 *       gewaehlten Webinar uebernommen. Die Route liegt hinter Auth +
 *       Superadmin, es entsteht also keine Tenant-Luecke.
 *
 * v1.1: + `only_if` je Schritt (always | no_open | no_click), max. 10 Mails.
 * v1.0.1: created_by aus $GLOBALS['auth_user'] (AuthMiddleware setzt nur den).
 *
 * BEWUSST EINE KAMPAGNE JE WEBINAR: zwei parallele Kampagnen auf dieselbe
 * Liste wuerden denselben Leuten zwei Sequenzen schicken. Ein erneuter Upload
 * haengt sich an die bestehende Kampagne an, Dubletten faengt der
 * UNIQUE-Index (campaign_id, email) ab.
 *
 * KEIN VERSAND IM CONTROLLER. Alles laeuft ueber den Minuten-Cron
 * (WlcRunnerService) — sonst haengt der Browser des Admins am Mailversand
 * und ein Timeout hinterlaesst eine halb verschickte Kampagne.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WlcImportService;
use Glulando\Services\WlcTemplates;

class WlcAdminController
{
    private const MAX_CSV_BYTES = 6291456; // 6 MB Rohtext
    private const MAX_STEPS = 10;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * GET /leadmail/webinars — Auswahlliste ueber alle Communities.
     * Eigene Community zuerst, damit die haeufigsten Faelle oben stehen.
     */
    public function webinars(array $params = []): void
    {
        $current = (int)($GLOBALS['webapp_id'] ?? 0);
        $rows = $this->db->query(
            "SELECT w.id, w.title, w.slug, w.webapp_id, wa.name AS community
             FROM webinars w
             LEFT JOIN webapps wa ON wa.id = w.webapp_id
             WHERE w.status <> 'ended'
             ORDER BY (w.webapp_id = ?) DESC, w.id DESC
             LIMIT 200",
            [$current]
        );

        Response::success(['webinars' => array_map(fn($r) => [
            'id'        => (int)$r->id,
            'title'     => (string)$r->title,
            'slug'      => (string)$r->slug,
            'webapp_id' => (int)$r->webapp_id,
            'community' => (string)($r->community ?? ''),
        ], $rows ?: [])]);
    }

    /** GET /{id}/leadmail */
    public function show(array $params): void
    {
        $w = $this->webinar((int)($params['id'] ?? 0));
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }

        $c = $this->campaign((int)$w->id);
        $stats = ['pending' => 0, 'done' => 0, 'converted' => 0, 'stopped' => 0, 'failed' => 0];
        $clicks = 0;
        $opens = 0;

        if ($c) {
            $rows = $this->db->query(
                "SELECT status, COUNT(*) AS n, SUM(clicks) AS c, SUM(opens) AS o
                 FROM wlc_recipients WHERE campaign_id = ? GROUP BY status",
                [(int)$c->id]
            );
            foreach ($rows as $r) {
                $stats[(string)$r->status] = (int)$r->n;
                $clicks += (int)$r->c;
                $opens  += (int)$r->o;
            }
        }

        // Gezeigt wird IMMER das echte Ziel: eigene URL, sonst der
        // automatisch gebaute Webinarraum-Link.
        $fallback = $this->landingUrl($w);
        $custom   = $c ? trim((string)($c->landing_url ?? '')) : '';

        // v1.5: Alle Kampagnen fuer das Folgekampagnen-Dropdown (die eigene
        // filtert das Frontend heraus).
        $all = $this->db->query(
            "SELECT c.id, c.name, c.webinar_id, w2.title AS webinar
             FROM wlc_campaigns c
             LEFT JOIN webinars w2 ON w2.id = c.webinar_id
             ORDER BY c.id DESC LIMIT 200"
        );

        Response::success([
            'webinar'  => [
                'id'               => (int)$w->id,
                'title'            => $w->title,
                'slug'             => $w->slug,
                'landing_url'      => $custom !== '' ? $custom : $fallback,
                'landing_default'  => $fallback,
            ],
            'campaign' => $c ? [
                'id'             => (int)$c->id,
                'name'           => $c->name,
                'status'         => $c->status,
                'send_from_hour' => (int)$c->send_from_hour,
                'send_to_hour'   => (int)$c->send_to_hour,
                'hourly_limit'   => (int)$c->hourly_limit,
                'landing_url'    => $custom,
                'ds24_product_id'           => (string)($c->ds24_product_id ?? ''),
                'next_campaign_id'          => (int)($c->next_campaign_id ?? 0),
                'next_campaign_delay_hours' => (int)($c->next_campaign_delay_hours ?? 0),
                'total'          => (int)$c->total_recipients,
                'sent'           => (int)$c->sent_count,
                'converted'      => (int)$c->converted_count,
                'failed'         => (int)$c->failed_count,
                'steps'          => $this->decodeSteps($c->steps),
            ] : null,
            'campaigns'  => array_map(fn($r) => [
                'id'         => (int)$r->id,
                'name'       => (string)$r->name,
                'webinar_id' => (int)$r->webinar_id,
                'webinar'    => (string)($r->webinar ?? ''),
            ], $all ?: []),
            'stats'      => $stats,
            'clicks'     => $clicks,
            'opens'      => $opens,
            'defaults'   => WlcTemplates::defaults(),
            'conditions' => WlcTemplates::CONDITIONS,
        ]);
    }

    /** POST /{id}/leadmail */
    public function save(array $params): void
    {
        $w = $this->webinar((int)($params['id'] ?? 0));
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }

        $in    = $this->input();
        $name  = mb_substr(trim((string)($in['name'] ?? '')) ?: ('Lead-Mails: ' . $w->title), 0, 190);
        $from  = max(0, min(23, (int)($in['send_from_hour'] ?? 9)));
        $to    = max(0, min(23, (int)($in['send_to_hour'] ?? 20)));
        $limit = max(10, min(2000, (int)($in['hourly_limit'] ?? 120)));

        $land = $this->cleanUrl($in['landing_url'] ?? '');
        if ($land === false) {
            Response::error('Die Ziel-Seite muss mit https:// beginnen.', 422); return;
        }

        // v1.5: DS24-Kauf-Verknuepfung. Produkt-ID: nur ID-taugliche Zeichen,
        // sonst 422 — ein Tippfehler wuerde die Kauf-Erkennung still lahmlegen.
        $prod = trim((string)($in['ds24_product_id'] ?? ''));
        if ($prod !== '' && !preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $prod)) {
            Response::error('DS24-Produkt-ID darf nur Buchstaben, Zahlen, - und _ enthalten.', 422); return;
        }
        $nextId = max(0, (int)($in['next_campaign_id'] ?? 0));
        $delay  = max(0, min(2160, (int)($in['next_campaign_delay_hours'] ?? 0)));

        $steps = $this->cleanSteps($in['steps'] ?? null);
        if (empty($steps)) { Response::error('Mindestens eine Mail mit Betreff und Inhalt noetig.', 422); return; }

        $json = json_encode($steps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $c = $this->campaign((int)$w->id);

        // v1.5: Folgekampagne muss existieren und darf nicht die eigene sein.
        if ($nextId > 0) {
            if ($c && $nextId === (int)$c->id) {
                Response::error('Folgekampagne darf nicht die Kampagne selbst sein.', 422); return;
            }
            $ex = $this->db->queryOne("SELECT id FROM wlc_campaigns WHERE id = ?", [$nextId]);
            if (!$ex) { Response::error('Folgekampagne nicht gefunden.', 404); return; }
        }

        if ($c) {
            $this->db->execute(
                "UPDATE wlc_campaigns
                 SET name = ?, steps = ?, send_from_hour = ?, send_to_hour = ?, hourly_limit = ?,
                     landing_url = ?, ds24_product_id = ?, next_campaign_id = ?,
                     next_campaign_delay_hours = ?
                 WHERE id = ?",
                [$name, $json, $from, $to, $limit, $land,
                 $prod !== '' ? $prod : null, $nextId > 0 ? $nextId : null, $delay, (int)$c->id]
            );
            $id = (int)$c->id;
        } else {
            // webapp_id kommt aus dem WEBINAR, nicht aus dem Community-
            // Switcher — sonst laege die Kampagne in einer fremden Community.
            $id = (int)$this->db->insert(
                "INSERT INTO wlc_campaigns
                   (webapp_id, webinar_id, created_by, name, status, source, steps,
                    send_from_hour, send_to_hour, hourly_limit, landing_url,
                    ds24_product_id, next_campaign_id, next_campaign_delay_hours)
                 VALUES (?,?,?,?,'draft','csv',?,?,?,?,?,?,?,?)",
                [(int)$w->webapp_id, (int)$w->id, $this->userId(), $name, $json, $from, $to, $limit, $land,
                 $prod !== '' ? $prod : null, $nextId > 0 ? $nextId : null, $delay]
            );
        }
        Response::success(['campaign_id' => $id, 'steps' => count($steps)], 'Gespeichert.');
    }

    /** POST /{id}/leadmail/import — Body: { "csv": "email;name\n..." } */
    public function import(array $params): void
    {
        $w = $this->webinar((int)($params['id'] ?? 0));
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }

        $c = $this->campaign((int)$w->id);
        if (!$c) { Response::error('Erst Kampagne anlegen und Texte speichern.', 422); return; }

        $in  = $this->input();
        $csv = (string)($in['csv'] ?? '');
        if ($csv === '') { Response::error('Keine CSV-Daten empfangen.', 422); return; }
        if (strlen($csv) > self::MAX_CSV_BYTES) {
            Response::error('Datei zu gross (max. 6 MB). Bitte aufteilen.', 413); return;
        }

        $svc = new WlcImportService();
        $parsed = $svc->parse($csv);
        if ($parsed['error'] !== null) { Response::error($parsed['error'], 422); return; }

        $stats = $svc->import((int)$c->id, (int)$w->webapp_id, (int)$w->id, $parsed['rows']);

        $msg = sprintf(
            '%d importiert, %d bereits angemeldet, %d gesperrt/abgemeldet, %d Dubletten, %d ungueltig.',
            $stats['imported'], $stats['registered'], $stats['suppressed'],
            $stats['duplicate'], $stats['invalid']
        );
        Response::success($stats, $msg);
    }

    /** PATCH /leadmail/{cid} — Body: { "status": "running" | "paused" } */
    public function setStatus(array $params): void
    {
        $cid = (int)($params['cid'] ?? 0);
        $c = $this->db->queryOne("SELECT id, status, steps FROM wlc_campaigns WHERE id = ?", [$cid]);
        if (!$c) { Response::error('Kampagne nicht gefunden.', 404); return; }

        $in = $this->input();
        $status = (string)($in['status'] ?? '');
        if (!in_array($status, ['running', 'paused'], true)) {
            Response::error('Status muss running oder paused sein.', 422); return;
        }

        if ($status === 'running') {
            // Scharfschalten ohne Texte oder ohne Empfaenger waere Leerlauf —
            // der Admin haette den Eindruck, es liefe etwas.
            if (empty($this->decodeSteps($c->steps))) {
                Response::error('Kampagne hat keine Mails.', 422); return;
            }
            $n = $this->db->queryOne(
                "SELECT COUNT(*) AS n FROM wlc_recipients WHERE campaign_id = ? AND status = 'pending'",
                [$cid]
            );
            if (!$n || (int)$n->n === 0) {
                Response::error('Keine offenen Empfaenger — bitte erst Liste hochladen.', 422); return;
            }
        }

        $this->db->execute("UPDATE wlc_campaigns SET status = ? WHERE id = ?", [$status, $cid]);
        Response::success(['status' => $status], $status === 'running' ? 'Kampagne laeuft.' : 'Pausiert.');
    }

    /** DELETE /leadmail/{cid} */
    public function destroy(array $params): void
    {
        $cid = (int)($params['cid'] ?? 0);
        $c = $this->db->queryOne("SELECT id FROM wlc_campaigns WHERE id = ?", [$cid]);
        if (!$c) { Response::error('Kampagne nicht gefunden.', 404); return; }

        $this->db->execute("DELETE FROM wlc_recipients WHERE campaign_id = ?", [$cid]);
        $this->db->execute("DELETE FROM wlc_campaigns WHERE id = ?", [$cid]);
        // v1.5: Verweise anderer Kampagnen auf die geloeschte Folgekampagne kappen.
        $this->db->execute("UPDATE wlc_campaigns SET next_campaign_id = NULL WHERE next_campaign_id = ?", [$cid]);
        Response::success(null, 'Kampagne geloescht.');
    }

    // ───────────────────────────────────────────── Helpers

    private function webinar(int $id): ?object
    {
        if ($id <= 0) return null;
        return $this->db->queryOne(
            "SELECT w.id, w.webapp_id, w.title, w.slug, wa.subdomain
             FROM webinars w
             LEFT JOIN webapps wa ON wa.id = w.webapp_id
             WHERE w.id = ? LIMIT 1",
            [$id]
        );
    }

    /**
     * Eigene Ziel-URL pruefen. Leer ist erlaubt (dann gilt der Standard).
     * Nur https — ein http-Link in einer Werbemail wird von Filtern
     * abgewertet und bricht die Vorbelegung ueber /wlc/go auf.
     *
     * @return string|false  '' = kein eigenes Ziel, false = ungueltig
     */
    private function cleanUrl($raw)
    {
        $u = trim((string)$raw);
        if ($u === '') return '';
        if (mb_strlen($u) > 255) return false;
        if (!preg_match('#^https://[^\s"\'<>]+$#i', $u)) return false;
        return $u;
    }

    /**
     * Anmeldeseite des Webinars auf der Subdomain seiner Community.
     * Gleiche Aufloesung wie in WlcRunnerService::host() und WlcGoController —
     * die drei muessen dieselbe Adresse ergeben, sonst zeigt die Vorschau
     * etwas anderes als die versendete Mail.
     */
    private function landingUrl(object $w): string
    {
        $sub = strtolower(trim((string)($w->subdomain ?? '')));
        $host = ($sub === '' || $sub === 'glulando' || $sub === 'www')
            ? 'glulando.de' : "{$sub}.glulando.de";
        return 'https://' . $host . '/webinarraum/' . rawurlencode((string)$w->slug);
    }

    private function campaign(int $webinarId): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM wlc_campaigns WHERE webinar_id = ? ORDER BY id DESC LIMIT 1", [$webinarId]
        );
    }

    /**
     * Schritte normalisieren. Offsets werden aufsteigend erzwungen — eine
     * Mail, die frueher faellig ist als ihre Vorgaengerin, wuerde im Runner
     * einen negativen Abstand ergeben.
     *
     * only_if: unbekannte Werte fallen auf 'always' zurueck. Lieber eine Mail
     * zu viel als eine still verschluckte Sequenz.
     *
     * @return array<int,array{offset_hours:int,only_if:string,subject:string,html:string}>
     */
    private function cleanSteps($raw): array
    {
        if (!is_array($raw)) return [];
        $out = [];
        $last = -1;
        foreach (array_values($raw) as $s) {
            if (count($out) >= self::MAX_STEPS) break;
            if (!is_array($s)) continue;
            $subject = mb_substr(trim((string)($s['subject'] ?? '')), 0, 300);
            $html    = trim((string)($s['html'] ?? ''));
            if ($subject === '' || $html === '') continue;
            if (mb_strlen($html) > 60000) $html = mb_substr($html, 0, 60000);

            $off = (int)($s['offset_hours'] ?? 0);
            $off = max(0, min(2160, $off)); // max. 90 Tage
            if ($off <= $last) $off = $last + 1;
            $last = $off;

            $cond = (string)($s['only_if'] ?? 'always');
            if (!in_array($cond, WlcTemplates::CONDITIONS, true)) $cond = 'always';

            $out[] = [
                'offset_hours' => $off,
                'only_if'      => $cond,
                'subject'      => $subject,
                'html'         => $html,
            ];
        }
        return $out;
    }

    private function decodeSteps($raw): array
    {
        if (is_array($raw)) return array_values($raw);
        if (!is_string($raw) || $raw === '') return [];
        $d = json_decode($raw, true);
        return is_array($d) ? array_values($d) : [];
    }

    /** AuthMiddleware legt den Token-Payload in $GLOBALS['auth_user'] ab. */
    private function userId(): ?int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $uid = 0;
        if (is_object($u))    { $uid = (int)($u->id ?? $u->sub ?? 0); }
        elseif (is_array($u)) { $uid = (int)($u['id'] ?? $u['sub'] ?? 0); }
        return $uid > 0 ? $uid : null;
    }

    private function input(): array
    {
        return json_decode((string)file_get_contents('php://input'), true) ?: [];
    }
}
