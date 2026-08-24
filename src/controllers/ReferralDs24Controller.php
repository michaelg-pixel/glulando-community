<?php
/**
 * glulando — ReferralDs24Controller v1.3 (24.08.2026)
 *
 * v1.3 UX: suggest() schlug auch Produkte vor, die gar nicht verkauft werden
 *   koennen — Kurse im Status draft und den Community-Zugang, obwohl
 *   member_paid_enabled = 0 ist. Ergebnis: Die Warnliste zeigte "3 Produkte
 *   noch nicht freigegeben", obwohl kein einziges davon jemals eine Provision
 *   ausloesen kann. Eine Warnung, die auf nichts zeigt, wird ignoriert — und
 *   dann faellt auch die echte nicht mehr auf. Jetzt nur noch:
 *     - Kurse mit status = 'published'
 *     - Community-Zugang nur bei member_paid_enabled = 1
 * v1.2 BUGFIX: Der Affiliate-Anmeldelink wurde abgelehnt, obwohl er korrekt
 *   war. Zwei Ursachen: (a) Digistore24-Signup-Links enthalten ALLE Produkt-
 *   IDs kommagetrennt im Pfad und werden dadurch schnell laenger als die alte
 *   Grenze von 500 Zeichen; (b) FILTER_VALIDATE_URL kippt bei Zeichen, die
 *   beim Copy&Paste mitkommen (Leerzeichen, Zeilenumbruch, Umlaute im
 *   Namens-Segment). Jetzt: Whitespace wird entfernt, Grenze 1000 Zeichen
 *   (Spalte per ALTER auf VARCHAR(1000)), Pruefung nur noch auf https +
 *   plausible Domain. Ausserdem getrennte Fehlermeldungen, damit erkennbar
 *   ist, WAS nicht stimmt.
 * v1.1: + suggest() — sammelt alle DS24-Produkt-IDs, die in DIESER Community
 *   tatsaechlich hinterlegt sind (Kurse, Bundles, Premium-Spaces, Tools,
 *   Gruppen-Coachings, Terminprodukte, Community-Zugang). Grund: Die Liste
 *   ds24_product_ids musste bisher von Hand gepflegt werden. Legt der Admin
 *   ein neues Produkt an und vergisst den Eintrag, greift der
 *   Ds24VendorLinkTagger dort nicht — der Werber bekommt stillschweigend
 *   keine Provision, und niemand merkt es. Mit suggest() zeigt die UI die
 *   fehlenden IDs an und uebernimmt sie per Klick.
 *   WICHTIG: Das loest nur die Haelfte. Die Produkte muessen zusaetzlich bei
 *   Digistore24 im Einladungslink des Vendors enthalten sein, sonst besteht
 *   gar keine Partnerschaft. Darauf weist die UI hin.
 * v1.0: Produkt-IDs, Provisionssatz (Anzeige), Affiliate-Anmeldelink.
 *
 * Endpunkte:
 *   GET   /api/v1/admin/referral/ds24          (Auth + Role admin)
 *   GET   /api/v1/admin/referral/ds24-suggest
 *   PATCH /api/v1/admin/referral/ds24
 *   GET   /api/v1/referral/ds24-info           (Member)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ReferralDs24Controller
{
    /** Obergrenze laut Vorgabe: hoehere Saetze sind praktisch nie sinnvoll. */
    private const MAX_PERCENT = 50;

    /** Muss zur Spaltenbreite passen: referral_settings.ds24_signup_url VARCHAR(1000). */
    private const MAX_URL_LEN = 1000;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN
    // ═══════════════════════════════════════════════════════════

    /** GET /api/v1/admin/referral/ds24 */
    public function adminGet(array $params = []): void
    {
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $s = $this->db->queryOne(
            "SELECT ds24_product_ids, ds24_commission_percent, ds24_signup_url
             FROM referral_settings WHERE webapp_id = ?",
            [$wid]
        );

        Response::success([
            'product_ids'        => $s->ds24_product_ids ?? '',
            'commission_percent' => (int) ($s->ds24_commission_percent ?? 10),
            'signup_url'         => $s->ds24_signup_url ?? '',
            'max_percent'        => self::MAX_PERCENT,
        ]);
    }

    /**
     * GET /api/v1/admin/referral/ds24-suggest
     * Alle in dieser Community hinterlegten UND verkaufbaren DS24-Produkte
     * + Hinweis, welche davon noch nicht freigegeben sind.
     */
    public function suggest(array $params = []): void
    {
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $s = $this->db->queryOne(
            "SELECT ds24_product_ids FROM referral_settings WHERE webapp_id = ?",
            [$wid]
        );
        $current = [];
        foreach (explode(',', (string) ($s->ds24_product_ids ?? '')) as $v) {
            $v = trim($v);
            if ($v !== '') $current[] = $v;
        }

        // Quelle => Beschriftung. Alle Tabellen sind webapp-gebunden.
        // v1.3: Nur was auch tatsaechlich verkauft werden kann.
        $sources = [
            ['sql' => "SELECT digistore_product_id AS pid, title AS label FROM courses
                        WHERE webapp_id = ? AND status = 'published'
                          AND digistore_product_id IS NOT NULL AND digistore_product_id <> ''",
             'type' => 'Kurs'],
            ['sql' => "SELECT digistore_product_id AS pid, name AS label FROM course_bundles
                        WHERE webapp_id = ? AND digistore_product_id IS NOT NULL AND digistore_product_id <> ''",
             'type' => 'Bundle'],
            ['sql' => "SELECT digistore_product_id AS pid, name AS label FROM community_spaces
                        WHERE webapp_id = ? AND digistore_product_id IS NOT NULL AND digistore_product_id <> ''",
             'type' => 'Space'],
            ['sql' => "SELECT digistore_product_id AS pid, title AS label FROM generated_tools
                        WHERE webapp_id = ? AND digistore_product_id IS NOT NULL AND digistore_product_id <> ''",
             'type' => 'Tool'],
            ['sql' => "SELECT digistore_product_id AS pid, title AS label FROM group_coaching_rooms
                        WHERE webapp_id = ? AND digistore_product_id IS NOT NULL AND digistore_product_id <> ''",
             'type' => 'Gruppen-Coaching'],
            ['sql' => "SELECT digistore_product_id AS pid, title AS label FROM booking_slots
                        WHERE webapp_id = ? AND digistore_product_id IS NOT NULL AND digistore_product_id <> ''",
             'type' => 'Termin'],
            ['sql' => "SELECT member_digistore_product_id AS pid, 'Community-Zugang' AS label
                         FROM webapp_access_settings
                        WHERE webapp_id = ? AND member_paid_enabled = 1
                          AND member_digistore_product_id IS NOT NULL
                          AND member_digistore_product_id <> ''",
             'type' => 'Community'],
        ];

        $found = [];   // pid => ['id','label','type']
        foreach ($sources as $src) {
            try {
                foreach ($this->db->query($src['sql'], [$wid]) as $r) {
                    $pid = trim((string) $r->pid);
                    if ($pid === '' || !preg_match('/^[0-9]{3,12}$/', $pid)) continue;
                    if (isset($found[$pid])) continue;
                    $found[$pid] = [
                        'id'    => $pid,
                        'label' => trim((string) ($r->label ?? '')) ?: 'Ohne Titel',
                        'type'  => $src['type'],
                    ];
                }
            } catch (\Throwable $e) {
                // Eine fehlende/umbenannte Tabelle darf den Vorschlag nicht kippen.
                error_log('[ReferralDs24] suggest ' . $src['type'] . ': ' . $e->getMessage());
            }
        }

        $items   = array_values($found);
        $missing = [];
        foreach ($items as $i) {
            if (!in_array($i['id'], $current, true)) $missing[] = $i['id'];
        }

        Response::success([
            'items'       => $items,
            'current'     => $current,
            'missing'     => $missing,
            'all_ids'     => implode(',', array_keys($found)),
        ]);
    }

    /**
     * PATCH /api/v1/admin/referral/ds24
     * Body: { product_ids, commission_percent, signup_url }
     */
    public function adminSave(array $params = []): void
    {
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $d = json_decode(file_get_contents('php://input'), true) ?: [];

        // Produkt-IDs: nur Ziffern, kommagetrennt, doppelte raus.
        $ids     = [];
        $skipped = [];
        foreach (explode(',', (string) ($d['product_ids'] ?? '')) as $raw) {
            $v = trim($raw);
            if ($v === '') continue;
            if (!preg_match('/^[0-9]{3,12}$/', $v)) { $skipped[] = $v; continue; }
            if (!in_array($v, $ids, true)) $ids[] = $v;
        }
        if (count($ids) > 50) $ids = array_slice($ids, 0, 50);
        $idsStr = implode(',', $ids);
        if (mb_strlen($idsStr) > 500) { Response::error('Zu viele Produkt-IDs.', 422); return; }

        // Prozentsatz: 0-50.
        $pct = (int) ($d['commission_percent'] ?? 10);
        if ($pct < 0 || $pct > self::MAX_PERCENT) {
            Response::error('Provision muss zwischen 0 und ' . self::MAX_PERCENT . ' % liegen.', 422);
            return;
        }

        // Anmeldelink: nur https. Bewusst tolerant — DS24-Signup-Links
        // enthalten alle Produkt-IDs kommagetrennt im Pfad und teils einen
        // Namens-Zusatz. Eine strenge RFC-Pruefung (FILTER_VALIDATE_URL) hat
        // korrekte Links abgelehnt.
        $url = trim((string) ($d['signup_url'] ?? ''));
        if ($url !== '') {
            // Copy&Paste bringt gern Zeilenumbrueche/Leerzeichen mit.
            $url = preg_replace('/\s+/u', '', $url);

            if (mb_strlen($url) > self::MAX_URL_LEN) {
                Response::error('Anmeldelink ist zu lang (max. ' . self::MAX_URL_LEN . ' Zeichen).', 422);
                return;
            }
            if (!preg_match('#^https://[a-z0-9\-]+(\.[a-z0-9\-]+)+(/|\?|$)#iu', $url)) {
                Response::error('Anmeldelink muss mit https:// und einer gueltigen Domain beginnen.', 422);
                return;
            }
        }

        $exists = $this->db->queryOne("SELECT webapp_id FROM referral_settings WHERE webapp_id = ?", [$wid]);
        if ($exists) {
            $this->db->execute(
                "UPDATE referral_settings
                    SET ds24_product_ids = ?, ds24_commission_percent = ?, ds24_signup_url = ?
                  WHERE webapp_id = ?",
                [$idsStr !== '' ? $idsStr : null, $pct, $url !== '' ? $url : null, $wid]
            );
        } else {
            $this->db->execute(
                "INSERT INTO referral_settings
                    (webapp_id, ds24_product_ids, ds24_commission_percent, ds24_signup_url)
                 VALUES (?, ?, ?, ?)",
                [$wid, $idsStr !== '' ? $idsStr : null, $pct, $url !== '' ? $url : null]
            );
        }

        Response::success([
            'product_ids'        => $idsStr,
            'commission_percent' => $pct,
            'signup_url'         => $url,
            'skipped'            => $skipped,
        ], empty($skipped)
            ? 'DS24-Partnerprogramm gespeichert.'
            : 'Gespeichert. Ungueltige Produkt-IDs wurden verworfen (nur Ziffern erlaubt).');
    }

    // ═══════════════════════════════════════════════════════════
    // MEMBER
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/referral/ds24-info
     * Prozentsatz + Anmeldelink fuer das Member-Modal, damit dort nicht
     * laenger eine fest verdrahtete 10 steht.
     */
    public function memberInfo(array $params = []): void
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) { Response::error('Nicht autorisiert', 401); return; }
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $s = $this->db->queryOne(
            "SELECT ds24_commission_percent, ds24_signup_url, ds24_product_ids
             FROM referral_settings WHERE webapp_id = ?",
            [$wid]
        );

        $pct = (int) ($s->ds24_commission_percent ?? 10);
        $url = trim((string) ($s->ds24_signup_url ?? ''));

        Response::success([
            'commission_percent' => $pct,
            'signup_url'         => $url !== '' ? $url : null,
            // Ohne freigegebene Produkte greift der Tagger nicht — das Modal
            // zeigt dann einen ehrlicheren Hinweis statt Provision zu
            // versprechen, die nie ankommt.
            'active'             => trim((string) ($s->ds24_product_ids ?? '')) !== '',
        ]);
    }
}
