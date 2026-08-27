<?php
/**
 * MemberAutoresponderHealthController v1.2 (27.08.2026)
 *
 * v1.2: FEHLER BEHOBEN + neue Kennzahlen.
 *
 *   BUGFIX COLLATION: der LEFT JOIN von contacts auf mail_suppression lief
 *   ohne COLLATE. contacts.email ist utf8mb4_unicode_ci,
 *   mail_suppression.email ist utf8mb4_general_ci — MySQL wirft
 *   "Illegal mix of collations". Der try/catch hat den Fehler geschluckt,
 *   die Sperrliste war deshalb IMMER leer, waehrend der Zaehler daneben
 *   (COUNT ohne JOIN) einen Wert zeigte. Es sah aus wie ein Ladefehler.
 *
 *   ROLLIERENDE QUOTEN: bounce/complaint kommen jetzt aus
 *   ArDeliverabilityService (30-Tage-Fenster gegen tatsaechlich gesendete
 *   Mails). Die alte Rechnung bounced/consent-Kontakte war eine
 *   Lebenszeit-Quote der Liste: sie konnte nur steigen. Die Zahlen der
 *   Liste bleiben unter `contacts` erhalten, sie beschreiben die
 *   Listenhygiene — nur eben keine Versandqualitaet.
 *
 *   ZUSTAND EINDEUTIG: `state` fasst Kontingent, Einrichtung und
 *   Aufwaermstufe zu EINEM Wort zusammen (ok|hold|paused|blocked). Vorher
 *   konnte oben "Versand laeuft" stehen, waehrend die Karte darunter
 *   "Eingefroren" meldete.
 *
 *   + Verlauf (14 Tage), Kurzstand der Absenderdomains, Suche in der
 *     Sperrliste, CSV-Export.
 *
 * v1.1: + warmup (ArWarmupService::state).
 *
 * NUR LESEND: Sperren entstehen aus echten Zustellereignissen und werden
 * hier nie aufgehoben. Ein Knopf "wieder anschreiben" waere die
 * schnellste Art, die Reputation des gemeinsamen Versandwegs zu
 * verlieren.
 *
 * MANDANTENGRENZE: alles filtert auf die webapp_id des Kontos. Die
 * Sperrliste ist systemweit eindeutig — gezeigt werden ausschliesslich
 * Adressen, die als Kontakt im eigenen Mandanten liegen.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ArDeliverabilityService;
use Glulando\Services\ArMailSender;
use Glulando\Services\ArWarmupService;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\AutoresponderStatsService;

class MemberAutoresponderHealthController
{
    private const PAGE = 25;

    /** Deckel fuer den Export. Darueber wird die Datei unbrauchbar gross. */
    private const MAX_EXPORT = 5000;

    /** GET /member/autoresponder/health */
    public function show(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $wid    = (int)$acc->webapp_id;
        $status = $this->status();
        $q      = $this->q();
        $offset = max(0, (int)($_GET['offset'] ?? 0));

        $ready  = ArMailSender::ready($acc);
        $warm   = ArWarmupService::state($acc);
        $counts = $this->counts($wid);
        $win    = ArDeliverabilityService::window($wid);
        $list   = $this->blocked($wid, $status, $q, $offset);

        Response::success([
            'mails'         => $this->mails($acc),
            'contacts'      => $counts,
            'rates'         => $this->rates($win),
            'history'       => ArDeliverabilityService::history($wid),
            'domains'       => ArDeliverabilityService::domains($wid),
            'warmup'        => $warm,
            'send_ready'    => !empty($ready['ok']),
            'state'         => $this->state($ready, $warm),
            'reason'        => (string)($ready['reason'] ?? ''),
            'blocked'       => $list['rows'],
            'blocked_total' => $list['total'],
            'query'         => $q,
            'limit'         => self::PAGE,
        ]);
    }

    /**
     * GET /member/autoresponder/health/export
     *
     * CSV als Zeichenkette im JSON, nicht als Download-Antwort: der Zugang
     * haengt am JWT im Kopf der Anfrage, ein einfacher Link traegt den
     * nicht. Das Frontend baut daraus die Datei.
     */
    public function export(array $params = []): void
    {
        $acc = $this->account();
        if (!$acc) return;

        $wid    = (int)$acc->webapp_id;
        $status = $this->status();
        $q      = $this->q();

        $rows = [];
        for ($off = 0; $off < self::MAX_EXPORT; $off += self::PAGE) {
            $page = $this->blocked($wid, $status, $q, $off);
            if (!$page['rows']) break;
            foreach ($page['rows'] as $r) $rows[] = $r;
            if (count($rows) >= (int)$page['total']) break;
        }

        Response::success([
            'csv'      => $this->csv($rows),
            'count'    => count($rows),
            'filename' => 'sperrliste-' . date('Y-m-d') . '.csv',
        ]);
    }

    // ────────────────────────────────────────────── intern

    /** Ein Wort fuer den Gesamtzustand — siehe Kopfkommentar v1.2. */
    private function state(array $ready, array $warm): string
    {
        $w = (string)($warm['status'] ?? '');
        if ($w === 'paused') return 'paused';
        if (empty($ready['ok'])) return 'blocked';
        if ($w === 'hold') return 'hold';
        return 'ok';
    }

    /** Versandkontingent des laufenden Monats. */
    private function mails(object $acc): array
    {
        $u = ArMailSender::usage($acc);
        $u['pct'] = $u['limit'] > 0
            ? min(100, (int)round($u['used'] / $u['limit'] * 100))
            : 0;
        $u['month'] = date('Y-m');
        return $u;
    }

    /**
     * Kontakte nach Status. Beschreibt die Liste, nicht den Versand —
     * die Quoten kommen aus dem 30-Tage-Fenster.
     */
    private function counts(int $webappId): array
    {
        $out = ['total' => 0, 'base' => 0, 'confirmed' => 0,
                'unsubscribed' => 0, 'bounced' => 0, 'complained' => 0];
        try {
            $r = Database::getInstance()->queryOne(
                "SELECT COUNT(*) AS total,
                        SUM(consent_at IS NOT NULL)    AS base,
                        SUM(status = 'confirmed')      AS confirmed,
                        SUM(status = 'unsubscribed')   AS unsub,
                        SUM(status = 'bounced')        AS bounced,
                        SUM(status = 'complained')     AS complained
                   FROM contacts WHERE webapp_id = ?",
                [$webappId]
            );
            if ($r) {
                $out = [
                    'total'        => (int)$r->total,
                    'base'         => (int)($r->base ?? 0),
                    'confirmed'    => (int)($r->confirmed ?? 0),
                    'unsubscribed' => (int)($r->unsub ?? 0),
                    'bounced'      => (int)($r->bounced ?? 0),
                    'complained'   => (int)($r->complained ?? 0),
                ];
            }
        } catch (\Throwable $e) {
            error_log('[ARHealth] counts: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Quoten aus dem Messfenster. null bedeutet "noch nicht messbar",
     * nicht "null Prozent".
     */
    private function rates(array $w): array
    {
        $out = [
            'bounce'         => $w['bounce'],
            'complaint'      => $w['complaint'],
            'sent'           => (int)$w['sent'],
            'bounced'        => (int)$w['bounced'],
            'complained'     => (int)$w['complained'],
            'days'           => (int)$w['days'],
            'measurable'     => (bool)$w['measurable'],
            'min_base'       => (int)$w['min_sends'],
            'warn'           => false,
            'bounce_warn'    => AutoresponderStatsService::BOUNCE_WARN,
            'complaint_warn' => AutoresponderStatsService::COMPLAINT_WARN,
        ];
        if ($out['measurable']) {
            $out['warn'] = $out['bounce'] >= AutoresponderStatsService::BOUNCE_WARN
                        || $out['complaint'] >= AutoresponderStatsService::COMPLAINT_WARN;
        }
        return $out;
    }

    /**
     * Gesperrte und abgemeldete Adressen des Mandanten, neueste zuerst.
     *
     * Der COLLATE im JOIN ist Pflicht, siehe Kopfkommentar v1.2.
     * Fehlt die Sperrzeile (Abmeldung ueber den Link ohne
     * Anbieter-Ereignis), bleibt der Grund leer — der Status allein ist
     * dann die Auskunft.
     */
    private function blocked(int $webappId, string $status, string $q, int $offset): array
    {
        $where = "c.webapp_id = ? AND c.status IN ('bounced','complained','unsubscribed')";
        $args  = [$webappId];

        if ($status !== '') {
            $where = "c.webapp_id = ? AND c.status = ?";
            $args  = [$webappId, $status];
        }
        if ($q !== '') {
            // Platzhalter entschaerfen, sonst findet die Eingabe "%" alles.
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $where .= " AND (c.email LIKE ? OR c.name LIKE ?)";
            $args[] = $like;
            $args[] = $like;
        }

        $rows  = [];
        $total = 0;
        try {
            $db = Database::getInstance();

            $t = $db->queryOne("SELECT COUNT(*) AS c FROM contacts c WHERE {$where}", $args);
            $total = $t ? (int)$t->c : 0;

            $limit = self::PAGE;
            $off   = max(0, (int)$offset);
            $res = $db->query(
                "SELECT c.id, c.email, c.name, c.status, c.updated_at,
                        s.reason AS s_reason, s.detail AS s_detail
                   FROM contacts c
                   LEFT JOIN mail_suppression s
                          ON s.email COLLATE utf8mb4_unicode_ci = c.email
                  WHERE {$where}
                  ORDER BY c.updated_at DESC
                  LIMIT {$limit} OFFSET {$off}",
                $args
            ) ?: [];

            foreach ($res as $r) {
                $rows[] = [
                    'id'     => (int)$r->id,
                    'email'  => (string)$r->email,
                    'name'   => $r->name !== null ? (string)$r->name : '',
                    'status' => (string)$r->status,
                    'at'     => $r->updated_at !== null ? (string)$r->updated_at : null,
                    'reason' => $r->s_reason !== null ? (string)$r->s_reason : '',
                    'detail' => $r->s_detail !== null ? mb_substr((string)$r->s_detail, 0, 120) : '',
                ];
            }
        } catch (\Throwable $e) {
            error_log('[ARHealth] blocked: ' . $e->getMessage());
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Semikolon und BOM: so oeffnet deutsches Excel die Datei ohne
     * Importdialog und mit richtigen Umlauten.
     */
    private function csv(array $rows): string
    {
        $out = "\xEF\xBB\xBF" . implode(';', ['E-Mail', 'Name', 'Status', 'Grund', 'Datum']) . "\r\n";
        foreach ($rows as $r) {
            $out .= implode(';', [
                $this->cell((string)$r['email']),
                $this->cell((string)$r['name']),
                $this->cell((string)$r['status']),
                $this->cell((string)$r['reason']),
                $this->cell((string)($r['at'] ?? '')),
            ]) . "\r\n";
        }
        return $out;
    }

    /**
     * Fuehrende =, +, - und @ entschaerfen: Excel wuerde solche Zellen
     * sonst als Formel ausfuehren (CSV-Injection).
     */
    private function cell(string $v): string
    {
        $v = str_replace(["\r", "\n"], ' ', $v);
        if ($v !== '' && strpos('=+-@', $v[0]) !== false) $v = "'" . $v;
        return '"' . str_replace('"', '""', $v) . '"';
    }

    private function status(): string
    {
        $s = (string)($_GET['status'] ?? '');
        return in_array($s, ['bounced', 'complained', 'unsubscribed'], true) ? $s : '';
    }

    /** Suchbegriff, roh. Entschaerft wird erst beim Bau des LIKE. */
    private function q(): string
    {
        return mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80);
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
