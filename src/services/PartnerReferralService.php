<?php
/**
 * glulando.de — Partner Referral Service v1.1
 * v1.1: validateAndTrackClick prueft jetzt zusaetzlich status='active'.
 *       Gesperrte Partner-IDs fuehren zu Null-Return => Redirect auf Startseite.
 *
 * Permanent und cookie-frei die Digistore-Affiliate-ID am User verankern.
 *
 * Kernregeln:
 *  - Einmal gesetzt, nie ueberschreibbar (App-Layer + DB-Trigger als 2-fach-Schutz).
 *  - Keine Cookies involviert — Zuordnung ausschliesslich ueber URL-Parameter.
 *  - Gilt fuer ALLE kuenftigen Kaeufe/Launches solange der User im System ist.
 *  - Kein Last-Cookie-Wins. First-ID-Wins dauerhaft.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PartnerReferralService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Wird beim User-Signup aufgerufen. Schreibt die digistore_id einmalig
     * und unveraenderlich in users.referral_digistore_id.
     */
    public function applyOnSignup(int $userId, ?string $digistoreId): void
    {
        if (!$digistoreId) {
            return;
        }

        $dsid = $this->normalize($digistoreId);
        if ($dsid === null) {
            return;
        }

        // v1.1: nur aktive Partner-IDs zaehlen fuer Signup-Verankerung
        $prereg = $this->db->queryOne(
            "SELECT id FROM affiliate_preregistrations WHERE digistore_id = ? AND status = 'active' LIMIT 1",
            [$dsid]
        );
        if (!$prereg) {
            error_log("[PartnerReferral] User #{$userId}: digistore_id '{$dsid}' nicht aktiv oder unbekannt — ignoriert.");
            return;
        }

        $result = $this->db->execute(
            "UPDATE users
                SET referral_digistore_id = ?,
                    referral_locked_at = NOW()
              WHERE id = ?
                AND (referral_digistore_id IS NULL OR referral_digistore_id = '')",
            [$dsid, $userId]
        );

        if ($result) {
            $this->incrementSignupCounter($dsid);
            error_log("[PartnerReferral] User #{$userId}: Partner-ID '{$dsid}' dauerhaft verankert.");
        }
    }

    /**
     * Wird beim Klick auf /r/{digistore_id} aufgerufen.
     * Gibt zurueck, ob ID gueltig + aktiv ist + erhoeht Click-Counter.
     */
    public function validateAndTrackClick(string $digistoreId): ?string
    {
        $dsid = $this->normalize($digistoreId);
        if ($dsid === null) {
            return null;
        }

        // v1.1: Nur aktive Partner
        $prereg = $this->db->queryOne(
            "SELECT id FROM affiliate_preregistrations WHERE digistore_id = ? AND status = 'active' LIMIT 1",
            [$dsid]
        );
        if (!$prereg) {
            return null;
        }

        $this->incrementClickCounter($dsid);
        return $dsid;
    }

    /**
     * Normalisiert die digistore_id: lowercase, trimmen, whitespace entfernen,
     * Zeichensatz pruefen. Gibt null zurueck bei ungueltigem Format.
     */
    private function normalize(string $raw): ?string
    {
        $dsid = strtolower(trim(preg_replace('/\s+/', '', $raw)));
        if (strlen($dsid) < 3 || strlen($dsid) > 100) {
            return null;
        }
        if (!preg_match('/^[a-z0-9_\-]+$/', $dsid)) {
            return null;
        }
        return $dsid;
    }

    private function incrementClickCounter(string $dsid): void
    {
        try {
            $this->db->execute(
                "UPDATE affiliate_preregistrations SET total_clicks = COALESCE(total_clicks, 0) + 1 WHERE digistore_id = ?",
                [$dsid]
            );
        } catch (\Throwable $e) {
            $this->ensureCounterColumns();
        }
    }

    private function incrementSignupCounter(string $dsid): void
    {
        try {
            $this->db->execute(
                "UPDATE affiliate_preregistrations SET total_signups = COALESCE(total_signups, 0) + 1 WHERE digistore_id = ?",
                [$dsid]
            );
        } catch (\Throwable $e) {
            $this->ensureCounterColumns();
        }
    }

    private function ensureCounterColumns(): void
    {
        try {
            $has = $this->db->queryOne(
                "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME = 'affiliate_preregistrations'
                    AND COLUMN_NAME = 'total_clicks'"
            );
            if ($has && (int)$has->cnt === 0) {
                $this->db->execute(
                    "ALTER TABLE affiliate_preregistrations
                        ADD COLUMN total_clicks INT NOT NULL DEFAULT 0,
                        ADD COLUMN total_signups INT NOT NULL DEFAULT 0"
                );
                error_log('[PartnerReferral] Counter-Spalten in affiliate_preregistrations angelegt.');
            }
        } catch (\Throwable $e) {
            error_log('[PartnerReferral] Counter-Columns konnten nicht angelegt werden: ' . $e->getMessage());
        }
    }
}
