<?php
/**
 * glulando.de — Ds24ReferralController v1.1 (13.08.2026)
 *
 * Alles rund um die gespeicherte DS24-Partnerkennung.
 *
 * Hintergrund: Die Zuordnung entsteht beim Klick auf den Promolink und wird
 * bei der Workshop-Anmeldung dauerhaft gespeichert (WebinarEmbedController
 * v1.7 -> webinar_registrations.ds24_aff + users.referral_digistore_id).
 * Der Kauf-Link erscheint aber erst Tage spaeter in der Community. Faellt bis
 * dahin der Cookie weg (Loeschung, Geraetewechsel, Safari-ITP), holt
 * gl-ds24-aff.js die Kennung ueber mine() zurueck.
 *
 * Routen:
 *   GET /api/v1/me/ds24-referral          (Member, Auth)      mine()
 *   GET /api/v1/superadmin/partner-leads  (Superadmin, Auth)  leads()
 *
 * v1.1: + leads() — Auswertung "Leads pro Partner" fuer den Superadmin.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class Ds24ReferralController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Kennung saeubern — sie landet direkt in einer Kauf-URL. */
    private function cleanDs24(string $v): string
    {
        return substr((string)preg_replace('/[^A-Za-z0-9._@\-]/', '', trim($v)), 0, 64);
    }

    /**
     * GET /api/v1/me/ds24-referral
     * Nur die eigene Kennung. Die user_id kommt ausschliesslich aus dem Token,
     * nie aus dem Request — Fremdzugriff ist damit ausgeschlossen.
     */
    public function mine(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }

        $aff = null;
        $lockedAt = null;

        try {
            $row = $this->db->queryOne(
                "SELECT referral_digistore_id, referral_locked_at
                   FROM users WHERE id = ? LIMIT 1",
                [(int)$user->sub]
            );
            if ($row) {
                $raw = $this->cleanDs24((string)($row->referral_digistore_id ?? ''));
                if ($raw !== '') {
                    $aff = $raw;
                    $lockedAt = $row->referral_locked_at ?? null;
                }
            }
        } catch (\Throwable $e) {
            // Fail-silent: ohne Kennung greift weiterhin der DS24-eigene Cookie.
            error_log('[Ds24Referral] ' . $e->getMessage());
        }

        Response::success(['aff' => $aff, 'locked_at' => $lockedAt]);
    }

    /**
     * GET /api/v1/superadmin/partner-leads
     * Leads je DS24-Partner. Read-only.
     *
     * Zwei getrennte Abfragen statt eines JOINs ueber die E-Mail: Die
     * Lead-Ebene (webinar_registrations) und die User-Ebene (users) koennen
     * auseinanderlaufen — ein Lead ohne Community-Zugang taucht nur links auf,
     * ein per First-Touch festgeschriebener User bleibt auch dann zugeordnet,
     * wenn die Anmeldezeile geloescht wurde. Beides ist gewollt sichtbar.
     */
    public function leads(): void
    {
        $byAff = [];

        try {
            $rows = $this->db->query(
                "SELECT ds24_aff AS aff,
                        COUNT(*) AS leads,
                        SUM(CASE WHEN confirmed = 1 THEN 1 ELSE 0 END) AS confirmed,
                        SUM(CASE WHEN attended = 1 THEN 1 ELSE 0 END) AS attended,
                        MAX(created_at) AS last_lead
                   FROM webinar_registrations
                  WHERE ds24_aff IS NOT NULL AND ds24_aff <> ''
                  GROUP BY ds24_aff
                  ORDER BY leads DESC
                  LIMIT 200"
            );
            foreach ($rows as $r) {
                $aff = (string)$r->aff;
                $byAff[$aff] = [
                    'aff'       => $aff,
                    'leads'     => (int)$r->leads,
                    'confirmed' => (int)$r->confirmed,
                    'attended'  => (int)$r->attended,
                    'members'   => 0,
                    'last_lead' => $r->last_lead,
                ];
            }
        } catch (\Throwable $e) {
            error_log('[Ds24Referral] leads: ' . $e->getMessage());
        }

        try {
            $rows = $this->db->query(
                "SELECT referral_digistore_id AS aff, COUNT(*) AS members
                   FROM users
                  WHERE referral_digistore_id IS NOT NULL AND referral_digistore_id <> ''
                  GROUP BY referral_digistore_id
                  LIMIT 200"
            );
            foreach ($rows as $r) {
                $aff = (string)$r->aff;
                if (!isset($byAff[$aff])) {
                    $byAff[$aff] = [
                        'aff' => $aff, 'leads' => 0, 'confirmed' => 0,
                        'attended' => 0, 'members' => 0, 'last_lead' => null,
                    ];
                }
                $byAff[$aff]['members'] = (int)$r->members;
            }
        } catch (\Throwable $e) {
            error_log('[Ds24Referral] members: ' . $e->getMessage());
        }

        $list = array_values($byAff);
        usort($list, function ($a, $b) {
            return ($b['leads'] <=> $a['leads']) ?: ($b['members'] <=> $a['members']);
        });

        $totals = ['partners' => count($list), 'leads' => 0, 'confirmed' => 0, 'members' => 0];
        foreach ($list as $r) {
            $totals['leads']     += $r['leads'];
            $totals['confirmed'] += $r['confirmed'];
            $totals['members']   += $r['members'];
        }

        Response::success(['partners' => $list, 'totals' => $totals]);
    }
}
