<?php
/**
 * SuperAdminConsentController v1.1 (31.07.2026)
 * v1.1: + Typ 'course_disclaimer' (Aufklaerung vor Kursstart) und Ausgabe von
 *       ref_label — der Kurstitel zum Zeitpunkt der Bestaetigung. Ohne diesen
 *       Bezug waere der Eintrag als Nachweis wertlos, sobald ein Kurs
 *       umbenannt oder geloescht wird.
 * v1.0: Nachweis der Einwilligungen (Art. 7 Abs. 1 DSGVO — Rechenschaftspflicht).
 *
 * Liefert den Inhalt von consent_log aufbereitet: wer hat wann welche
 * Einwilligung in welcher Textversion erteilt oder widerrufen, von welcher
 * IP. Zusaetzlich der AKTUELLE Stand je Nutzer (letzter Eintrag gewinnt) —
 * das ist die Zahl, die im Streitfall zaehlt.
 *
 * Read-only. Es gibt bewusst keinen Weg, Eintraege zu aendern oder zu
 * loeschen: ein manipulierbares Einwilligungsprotokoll waere als Nachweis
 * wertlos. Bereinigt wird ausschliesslich ueber die Aufbewahrungsfrist.
 *
 * Endpoints (Auth + Superadmin):
 *   GET /superadmin/consents          Liste (Filter: type, action, q, limit, offset)
 *   GET /superadmin/consents/stats    Kennzahlen je Typ
 *   GET /superadmin/consents/export   CSV-Download (?token= im Query, GET-Auth)
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminConsentController
{
    /** Nur diese Typen sind hier relevant (Gesundheit, Kurse, KI). */
    private const TYPES = ['health_diary', 'health_nutrition', 'course_disclaimer', 'ai_disclosure', 'ai_profiling'];

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ── LISTE ──
    public function index(array $params): void
    {
        $limit  = max(1, min(200, (int)($_GET['limit'] ?? 50)));
        $offset = max(0, (int)($_GET['offset'] ?? 0));

        $where = []; $args = [];

        $type = (string)($_GET['type'] ?? '');
        if ($type !== '' && in_array($type, self::TYPES, true)) {
            $where[] = 'c.consent_type = ?'; $args[] = $type;
        } else {
            $in = implode(',', array_fill(0, count(self::TYPES), '?'));
            $where[] = "c.consent_type IN ($in)";
            foreach (self::TYPES as $t) $args[] = $t;
        }

        $action = (string)($_GET['action'] ?? '');
        if ($action === 'accepted' || $action === 'revoked') {
            $where[] = 'c.action = ?'; $args[] = $action;
        }

        $q = trim((string)($_GET['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(u.email LIKE ? OR u.name LIKE ? OR c.ref_label LIKE ?)';
            $args[] = '%' . $q . '%'; $args[] = '%' . $q . '%'; $args[] = '%' . $q . '%';
        }

        $wid = (int)($_GET['webapp_id'] ?? 0);
        if ($wid > 0) { $where[] = 'w.id = ?'; $args[] = $wid; }

        $sql = "SELECT c.id, c.created_at, c.consent_type, c.version, c.action, c.ip_address,
                       c.ref_id, c.ref_label,
                       u.id AS user_id, u.email, u.name, w.id AS webapp_id, w.name AS community
                FROM consent_log c
                LEFT JOIN users u ON u.id = c.user_id
                LEFT JOIN tenants t ON t.id = c.tenant_id
                LEFT JOIN webapps w ON w.tenant_id = t.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY c.created_at DESC, c.id DESC
                LIMIT ? OFFSET ?";
        $args[] = $limit; $args[] = $offset;

        try {
            $rows = $this->db->query($sql, $args);
        } catch (\Throwable $e) {
            error_log('[SAConsent] ' . $e->getMessage());
            Response::error('Abfrage fehlgeschlagen.', 500);
            return;
        }

        Response::success([
            'items'  => array_map(fn($r) => [
                'id'         => (int)$r->id,
                'created_at' => $r->created_at,
                'type'       => $r->consent_type,
                'version'    => $r->version,
                'action'     => $r->action,
                'ip'         => $r->ip_address,
                'ref_id'     => $r->ref_id !== null ? (int)$r->ref_id : null,
                'ref_label'  => $r->ref_label,
                'user_id'    => $r->user_id !== null ? (int)$r->user_id : null,
                'email'      => $r->email,
                'name'       => $r->name,
                'community'  => $r->community,
            ], $rows),
            'limit'  => $limit,
            'offset' => $offset,
            'types'  => self::TYPES,
        ]);
    }

    // ── KENNZAHLEN ──
    public function stats(array $params): void
    {
        $out = [];
        foreach (self::TYPES as $t) {
            $out[$t] = ['active' => 0, 'revoked' => 0, 'events' => 0];
        }

        try {
            // Alle Events je Typ
            $ev = $this->db->query(
                "SELECT consent_type, COUNT(*) AS c FROM consent_log GROUP BY consent_type"
            );
            foreach ($ev as $r) {
                if (isset($out[$r->consent_type])) $out[$r->consent_type]['events'] = (int)$r->c;
            }

            // Aktueller Stand je Nutzer: letzter Eintrag gewinnt.
            // Kurs-Aufklaerungen werden zusaetzlich je Kurs (ref_id) gezaehlt —
            // ein Mitglied kann mehrere Kurse bestaetigt haben.
            $cur = $this->db->query(
                "SELECT c.consent_type, c.action, COUNT(*) AS c
                 FROM consent_log c
                 JOIN (
                   SELECT user_id, consent_type, COALESCE(ref_id, 0) AS rid, MAX(id) AS max_id
                   FROM consent_log GROUP BY user_id, consent_type, COALESCE(ref_id, 0)
                 ) last ON last.max_id = c.id
                 GROUP BY c.consent_type, c.action"
            );
            foreach ($cur as $r) {
                if (!isset($out[$r->consent_type])) continue;
                if ($r->action === 'accepted') $out[$r->consent_type]['active']  = (int)$r->c;
                if ($r->action === 'revoked')  $out[$r->consent_type]['revoked'] = (int)$r->c;
            }
        } catch (\Throwable $e) {
            error_log('[SAConsent stats] ' . $e->getMessage());
        }

        Response::success(['stats' => $out]);
    }

    // ── CSV-EXPORT ──
    public function export(array $params): void
    {
        $in = implode(',', array_fill(0, count(self::TYPES), '?'));
        try {
            $rows = $this->db->query(
                "SELECT c.created_at, c.consent_type, c.ref_label, c.version, c.action,
                        c.ip_address, c.user_agent,
                        u.id AS user_id, u.email, u.name, w.name AS community
                 FROM consent_log c
                 LEFT JOIN users u ON u.id = c.user_id
                 LEFT JOIN tenants t ON t.id = c.tenant_id
                 LEFT JOIN webapps w ON w.tenant_id = t.id
                 WHERE c.consent_type IN ($in)
                 ORDER BY c.created_at DESC, c.id DESC
                 LIMIT 50000",
                self::TYPES
            );
        } catch (\Throwable $e) {
            error_log('[SAConsent export] ' . $e->getMessage());
            Response::error('Export fehlgeschlagen.', 500);
            return;
        }

        $file = 'einwilligungen-' . date('Y-m-d') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('Cache-Control: no-store');

        $out = fopen('php://output', 'w');
        // BOM, damit Excel die Umlaute korrekt liest
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Zeitpunkt', 'Nutzer-ID', 'Name', 'E-Mail', 'Community',
                       'Einwilligung', 'Bezug', 'Textversion', 'Aktion', 'IP-Adresse', 'Browser'], ';');
        foreach ($rows as $r) {
            fputcsv($out, [
                $r->created_at,
                $r->user_id,
                $r->name,
                $r->email,
                $r->community,
                $r->consent_type,
                $r->ref_label,
                $r->version,
                $r->action === 'accepted' ? 'erteilt' : 'widerrufen',
                $r->ip_address,
                $r->user_agent,
            ], ';');
        }
        fclose($out);
        exit;
    }
}
