<?php
/**
 * glulando.de — Ds24ReferralController v1.0 (13.08.2026)
 *
 * Liefert dem eingeloggten Mitglied die eigene, serverseitig gespeicherte
 * DS24-Partnerkennung zurueck.
 *
 * Hintergrund: Die Zuordnung entsteht beim Klick auf den Promolink und wird
 * bei der Workshop-Anmeldung dauerhaft an den User geschrieben
 * (WebinarEmbedController v1.7 -> users.referral_digistore_id). Der Kauf-Link
 * erscheint aber erst Tage spaeter in der Community. Faellt bis dahin der
 * Cookie weg (Loeschung, Geraetewechsel, Safari-ITP), holt gl-ds24-aff.js die
 * Kennung ueber diesen Endpoint zurueck und haengt sie wieder an den
 * Digistore24-Link. Damit haengt die Provision nicht mehr am Cookie.
 *
 * Bewusst minimal: nur die eigene Kennung, nur lesend, kein Fremdzugriff
 * moeglich (die user_id kommt ausschliesslich aus dem Token, nie aus dem
 * Request).
 *
 * Route (Member, Auth):  GET /api/v1/me/ds24-referral
 *   -> { success: true, data: { aff: "partnername"|null, locked_at: "..." } }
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

    /** GET /api/v1/me/ds24-referral */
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
                $raw = trim((string)($row->referral_digistore_id ?? ''));
                // Gleiche Saeuberung wie beim Schreiben — was hier rausgeht,
                // landet direkt in einer Kauf-URL.
                $raw = substr((string)preg_replace('/[^A-Za-z0-9._@\-]/', '', $raw), 0, 64);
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
}
