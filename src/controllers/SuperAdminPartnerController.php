<?php
/**
 * glulando.de — SuperAdmin Partner Controller v1.7
 *
 * v1.7: + LEADS je Partner (webinar_registrations.ds24_aff).
 *       Bisher stand in der Partner-Liste nur "Signups" = Community-Accounts
 *       mit verankerter Partnerkennung. Ein Partner, der 42 Workshop-Leads
 *       liefert, von denen nur ein Teil einen Account behaelt (Loeschung,
 *       Nur-Lead ohne Community-Zugang), stand dort trotzdem nahe 0 — die
 *       Leistung des Partners war damit nicht sichtbar. Beide Zahlen werden
 *       jetzt getrennt ausgeliefert:
 *           total_leads   = Workshop-Anmeldungen mit Partnerkennung
 *           total_signups = Accounts mit verankerter Partnerkennung
 *       Betrifft index(), show(), stats() und exportCsv().
 * v1.6: SIGNUPS werden live aus users.referral_digistore_id gezaehlt.
 *       Der Zaehler affiliate_preregistrations.total_signups wurde nur im
 *       Community-Registrierungsweg hochgezaehlt (PartnerReferralService).
 *       Der Workshop-Weg verankert den Partner direkt am User
 *       (WebinarEmbedController::lockReferral) und liess den Zaehler stehen —
 *       in der Partner-Liste stand daher 0, obwohl Leads da waren.
 *       Gezaehlt wird jetzt dort, wo die Wahrheit liegt: an den Usern.
 *       Die Spalte bleibt in der DB erhalten (Altbestand), wird aber nicht
 *       mehr ausgeliefert.
 * v1.5: index() liefert pro Partner zusaetzlich Klick-Kennzahlen aus
 *       partner_clicks (clicks_total, unique_ips, clicks_24h).
 * v1.4: Default-Provision 45 % (war 30 %).
 * v1.3: + clicks($id) — Einzel-Klick-Log aus partner_clicks
 * v1.2: + exportCsv() (DSGVO-Export als CSV-Download)
 * v1.1: notes NULL-Handling + commission_rate is_numeric
 *
 * Endpoints:
 *   GET    /api/v1/superadmin/partners              Liste mit Filter + Pagination
 *   GET    /api/v1/superadmin/partners/stats        Kennzahlen
 *   GET    /api/v1/superadmin/partners/export.csv   CSV-Export
 *   GET    /api/v1/superadmin/partners/{id}         Detail
 *   GET    /api/v1/superadmin/partners/{id}/clicks  Letzte 50 Einzel-Klicks
 *   PATCH  /api/v1/superadmin/partners/{id}         Status / Commission / Notes
 *   DELETE /api/v1/superadmin/partners/{id}         Harte Loeschung (DSGVO)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminPartnerController
{
    /** Standard-Provisionssatz in Prozent (siehe /partnerprogramm). */
    private const DEFAULT_RATE = 45.0;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(): void
    {
        [$whereSql, $params] = $this->buildFilter($_GET);
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $limit  = 50;
        $offset = ($page - 1) * $limit;

        $rows = $this->db->query(
            "SELECT id, name, email, digistore_id, promo_link, ip_address, user_agent,
                    status, commission_rate, consent_at, created_at,
                    total_clicks, total_signups, notes
               FROM affiliate_preregistrations
               {$whereSql}
               ORDER BY created_at DESC
               LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        $this->attachClickMetrics($rows);
        $this->attachCounts($rows);

        $total = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM affiliate_preregistrations {$whereSql}",
            $params
        );

        Response::success([
            'partners'   => $rows,
            'pagination' => [
                'page'  => $page,
                'limit' => $limit,
                'total' => (int)($total->cnt ?? 0),
            ],
        ]);
    }

    /**
     * v1.5: Klick-Kennzahlen aus partner_clicks an die Listenzeilen haengen.
     *
     * Eine Query fuer die gesamte Seite. Die IDs stammen aus dem vorherigen
     * SELECT und sind damit garantiert Integer — Inline-Liste ist hier
     * unbedenklich und vermeidet eine variable Platzhalter-Konstruktion.
     * Faellt die Query aus, bleiben die Felder auf 0; die Liste rendert
     * dann wie vor v1.5.
     */
    private function attachClickMetrics(array $rows): void
    {
        $ids = [];
        foreach ($rows as $r) {
            $r->clicks_total = 0;
            $r->unique_ips   = 0;
            $r->clicks_24h   = 0;
            $ids[] = (int)$r->id;
        }
        if (!$ids) return;

        try {
            $metrics = $this->db->query(
                "SELECT preregistration_id AS pid,
                        COUNT(*) AS total,
                        COUNT(DISTINCT ip_address) AS uips,
                        SUM(CASE WHEN created_at >= NOW() - INTERVAL 24 HOUR THEN 1 ELSE 0 END) AS h24
                   FROM partner_clicks
                  WHERE preregistration_id IN (" . implode(',', $ids) . ")
                  GROUP BY preregistration_id"
            );
        } catch (\Throwable $e) {
            error_log('[SuperAdminPartner] Klick-Kennzahlen: ' . $e->getMessage());
            return;
        }

        $byId = [];
        foreach ($metrics as $m) {
            $byId[(int)$m->pid] = $m;
        }
        foreach ($rows as $r) {
            $m = $byId[(int)$r->id] ?? null;
            if (!$m) continue;
            $r->clicks_total = (int)$m->total;
            $r->unique_ips   = (int)$m->uips;
            $r->clicks_24h   = (int)$m->h24;
        }
    }

    /**
     * v1.7: Leads UND Signups live setzen.
     * Beide Zaehler in affiliate_preregistrations sind unzuverlaessig, weil
     * sie nur in einem von mehreren Anmeldewegen erhoeht werden. Gezaehlt
     * wird deshalb direkt an der Quelle.
     */
    private function attachCounts(array $rows): void
    {
        $signups = $this->signupMap();
        $leads   = $this->leadMap();
        foreach ($rows as $r) {
            $key = strtolower((string)($r->digistore_id ?? ''));
            $r->total_signups = $signups[$key] ?? 0;
            $r->total_leads   = $leads[$key] ?? 0;
        }
    }

    /**
     * Signups je Partner: ein User zaehlt, sobald seine referral_digistore_id
     * gesetzt ist. Keine Parameter noetig — die Menge der Partner ist klein,
     * eine gruppierte Query deckt alle Seiten ab.
     *
     * @return array<string,int> digistore_id (lowercase) => Anzahl
     */
    private function signupMap(): array
    {
        $map = [];
        try {
            $rows = $this->db->query(
                "SELECT LOWER(referral_digistore_id) AS aff, COUNT(*) AS cnt
                   FROM users
                  WHERE referral_digistore_id IS NOT NULL
                    AND referral_digistore_id <> ''
                  GROUP BY LOWER(referral_digistore_id)"
            );
            foreach ($rows as $r) {
                $map[(string)$r->aff] = (int)$r->cnt;
            }
        } catch (\Throwable $e) {
            error_log('[SuperAdminPartner] Signup-Map: ' . $e->getMessage());
        }
        return $map;
    }

    /**
     * v1.7: Leads je Partner aus den Workshop-Anmeldungen.
     * Das ist die Zahl, an der die Leistung eines Partners haengt — sie bleibt
     * auch dann bestehen, wenn spaeter kein Community-Account daraus wird.
     *
     * @return array<string,int> digistore_id (lowercase) => Anzahl
     */
    private function leadMap(): array
    {
        $map = [];
        try {
            $rows = $this->db->query(
                "SELECT LOWER(ds24_aff) AS aff, COUNT(*) AS cnt
                   FROM webinar_registrations
                  WHERE ds24_aff IS NOT NULL AND ds24_aff <> ''
                  GROUP BY LOWER(ds24_aff)"
            );
            foreach ($rows as $r) {
                $map[(string)$r->aff] = (int)$r->cnt;
            }
        } catch (\Throwable $e) {
            error_log('[SuperAdminPartner] Lead-Map: ' . $e->getMessage());
        }
        return $map;
    }

    /**
     * Summiert eine Map, aber nur fuer IDs, die auch als Partner registriert
     * sind. Fremde Kennungen (Alt-Traffic, Tippfehler) fliessen nicht ein.
     */
    private function sumForKnownPartners(array $map): int
    {
        if (!$map) return 0;
        $known = [];
        try {
            $rows = $this->db->query(
                "SELECT LOWER(digistore_id) AS aff FROM affiliate_preregistrations"
            );
            foreach ($rows as $r) {
                $known[(string)$r->aff] = true;
            }
        } catch (\Throwable $e) {
            error_log('[SuperAdminPartner] Known-Partner: ' . $e->getMessage());
            return 0;
        }

        $sum = 0;
        foreach ($map as $aff => $cnt) {
            if (isset($known[$aff])) $sum += (int)$cnt;
        }
        return $sum;
    }

    public function stats(): void
    {
        $s = $this->db->queryOne(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status='active'    THEN 1 ELSE 0 END) AS active,
                    SUM(CASE WHEN status='suspended' THEN 1 ELSE 0 END) AS suspended,
                    SUM(total_clicks)  AS total_clicks,
                    AVG(commission_rate) AS avg_rate
               FROM affiliate_preregistrations"
        );

        // v1.7: Leads und Signups live — nur fuer registrierte Partner.
        $signups = $this->sumForKnownPartners($this->signupMap());
        $leads   = $this->sumForKnownPartners($this->leadMap());

        Response::success([
            'total'         => (int)($s->total ?? 0),
            'active'        => (int)($s->active ?? 0),
            'suspended'     => (int)($s->suspended ?? 0),
            'total_clicks'  => (int)($s->total_clicks ?? 0),
            'total_leads'   => $leads,
            'total_signups' => $signups,
            'avg_rate'      => round((float)($s->avg_rate ?? self::DEFAULT_RATE), 2),
            'default_rate'  => self::DEFAULT_RATE,
        ]);
    }

    public function show(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $row = $this->db->queryOne(
            "SELECT * FROM affiliate_preregistrations WHERE id = ?",
            [$id]
        );
        if (!$row) { Response::error('Partner nicht gefunden.', 404); return; }

        // v1.7: auch im Detail die echten Werte zeigen.
        $key = strtolower((string)$row->digistore_id);
        $row->total_signups = $this->signupMap()[$key] ?? 0;
        $row->total_leads   = $this->leadMap()[$key] ?? 0;

        Response::success(['partner' => $row]);
    }

    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];

        $existing = $this->db->queryOne(
            "SELECT id FROM affiliate_preregistrations WHERE id = ?",
            [$id]
        );
        if (!$existing) { Response::error('Partner nicht gefunden.', 404); return; }

        $updates = [];
        $vals = [];

        if (isset($data['status']) && in_array($data['status'], ['active', 'suspended'], true)) {
            $updates[] = 'status = ?';
            $vals[] = $data['status'];
        }

        if (array_key_exists('commission_rate', $data)) {
            if (!is_numeric($data['commission_rate'])) {
                Response::error('Commission-Rate muss eine Zahl sein.', 422);
                return;
            }
            $rate = (float)$data['commission_rate'];
            if ($rate < 0 || $rate > 100) {
                Response::error('Commission-Rate muss zwischen 0 und 100 liegen.', 422);
                return;
            }
            $updates[] = 'commission_rate = ?';
            $vals[] = round($rate, 2);
        }

        if (array_key_exists('notes', $data)) {
            $n = $data['notes'];
            $clean = (is_string($n) && trim($n) !== '') ? substr($n, 0, 2000) : null;
            $updates[] = 'notes = ?';
            $vals[] = $clean;
        }

        if (!$updates) {
            Response::error('Keine Aenderungen.', 422);
            return;
        }

        $vals[] = $id;
        $this->db->execute(
            "UPDATE affiliate_preregistrations SET " . implode(', ', $updates) . " WHERE id = ?",
            $vals
        );

        Response::success(['message' => 'Partner aktualisiert.']);
    }

    public function destroy(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $existing = $this->db->queryOne(
            "SELECT id FROM affiliate_preregistrations WHERE id = ?",
            [$id]
        );
        if (!$existing) { Response::error('Partner nicht gefunden.', 404); return; }

        // Klick-Log mit-loeschen fuer DSGVO-Konformitaet
        $this->db->execute("DELETE FROM partner_clicks WHERE preregistration_id = ?", [$id]);
        $this->db->execute("DELETE FROM affiliate_preregistrations WHERE id = ?", [$id]);
        Response::success(['message' => 'Partner geloescht.']);
    }

    /**
     * v1.3: Einzel-Klick-Log (letzte 50, neuste zuerst) + Fraud-Signale.
     */
    public function clicks(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $exists = $this->db->queryOne(
            "SELECT id FROM affiliate_preregistrations WHERE id = ?",
            [$id]
        );
        if (!$exists) { Response::error('Partner nicht gefunden.', 404); return; }

        $clicks = $this->db->query(
            "SELECT id, ip_address, user_agent, referer, utm_source, utm_medium,
                    utm_campaign, is_admin_flow, created_at
               FROM partner_clicks
              WHERE preregistration_id = ?
              ORDER BY created_at DESC
              LIMIT 50",
            [$id]
        );

        // Fraud-Signale: Anzahl unique IPs, haeufigste IP, Klicks letzte 24h
        $fraud = $this->db->queryOne(
            "SELECT COUNT(*) AS total,
                    COUNT(DISTINCT ip_address) AS unique_ips,
                    SUM(CASE WHEN created_at >= NOW() - INTERVAL 24 HOUR THEN 1 ELSE 0 END) AS last_24h
               FROM partner_clicks WHERE preregistration_id = ?",
            [$id]
        );

        $topIp = $this->db->queryOne(
            "SELECT ip_address, COUNT(*) AS cnt
               FROM partner_clicks
              WHERE preregistration_id = ? AND ip_address IS NOT NULL
              GROUP BY ip_address ORDER BY cnt DESC LIMIT 1",
            [$id]
        );

        Response::success([
            'clicks' => $clicks,
            'fraud'  => [
                'total'       => (int)($fraud->total ?? 0),
                'unique_ips'  => (int)($fraud->unique_ips ?? 0),
                'last_24h'    => (int)($fraud->last_24h ?? 0),
                'top_ip'      => $topIp ? [
                    'ip'    => $topIp->ip_address,
                    'count' => (int)$topIp->cnt,
                ] : null,
            ],
        ]);
    }

    public function exportCsv(): void
    {
        [$whereSql, $params] = $this->buildFilter($_GET);
        $rows = $this->db->query(
            "SELECT id, name, email, digistore_id, promo_link, commission_rate, status,
                    ip_address, user_agent, consent_at, created_at,
                    total_clicks, total_signups, notes
               FROM affiliate_preregistrations
               {$whereSql}
               ORDER BY created_at DESC",
            $params
        );

        $signups = $this->signupMap();
        $leads   = $this->leadMap();

        $filename = 'glulando-partner-' . date('Y-m-d') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM fuer Excel
        fputcsv($out, [
            'ID', 'Name', 'E-Mail', 'Digistore-ID', 'Promo-Link', 'Commission-%', 'Status',
            'IP', 'User-Agent', 'Consent', 'Registriert', 'Klicks', 'Leads', 'Mitglieder', 'Notizen',
        ], ';');

        foreach ($rows as $r) {
            $key = strtolower((string)$r->digistore_id);
            fputcsv($out, [
                $r->id, $r->name, $r->email, $r->digistore_id, $r->promo_link,
                $r->commission_rate, $r->status,
                $r->ip_address ?? '', $r->user_agent ?? '',
                $r->consent_at ?? '', $r->created_at ?? '',
                $r->total_clicks,
                $leads[$key] ?? 0,
                $signups[$key] ?? 0,
                $r->notes ?? '',
            ], ';');
        }
        fclose($out);
        exit;
    }

    private function buildFilter(array $get): array
    {
        $status = $get['status'] ?? null;
        $search = trim($get['q'] ?? '');

        $where  = [];
        $params = [];

        if ($status && in_array($status, ['active', 'suspended'], true)) {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        if ($search !== '') {
            $where[] = '(name LIKE ? OR email LIKE ? OR digistore_id LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like; $params[] = $like; $params[] = $like;
        }

        return [
            $where ? 'WHERE ' . implode(' AND ', $where) : '',
            $params,
        ];
    }
}
