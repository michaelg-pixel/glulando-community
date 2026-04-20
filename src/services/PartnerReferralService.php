<?php
/**
 * glulando.de — Partner Referral Service v1.0
 *
 * Permanent und cookie-frei die Digistore-Affiliate-ID am User verankern.
 *
 * Kernregeln:
 *  - Einmal gesetzt, nie überschreibbar (App-Layer + DB-Trigger als 2-fach-Schutz).
 *  - Keine Cookies involviert — Zuordnung ausschließlich über URL-Parameter.
 *  - Gilt für ALLE künftigen Käufe/Launches solange der User im System ist.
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
     * und unveränderlich in users.referral_digistore_id.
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

        // Validierung: Nur IDs akzeptieren, die als Partner registriert sind
        $prereg = $this->db->queryOne(
            "SELECT id FROM affiliate_preregistrations WHERE digistore_id = ? LIMIT 1",
            [$dsid]
        );
        if (!$prereg) {
            error_log("[PartnerReferral] User #{$userId}: digistore_id '{$dsid}' nicht in affiliate_preregistrations gefunden — ignoriert.");
            return;
        }

        // App-Layer-Schutz: nur wenn noch nicht gesetzt (zusätzlich zum DB-Trigger)
        $result = $this->db->execute(
            "UPDATE users
                SET referral_digistore_id = ?,
                    referral_locked_at = NOW()
              WHERE id = ?
                AND (referral_digistore_id IS NULL OR referral_digistore_id = '')",
            [$dsid, $userId]
        );

        if ($result) {
            // Conversion-Counter in affiliate_preregistrations erhöhen (best effort)
            $this->incrementSignupCounter($dsid);
            error_log("[PartnerReferral] User #{$userId}: Partner-ID '{$dsid}' dauerhaft verankert.");
        }
    }

    /**
     * Wird beim Klick auf /r/{digistore_id} aufgerufen.
     * Gibt zurück, ob ID gültig ist + erhöht Click-Counter.
     */
    public function validateAndTrackClick(string $digistoreId): ?string
    {
        $dsid = $this->normalize($digistoreId);
        if ($dsid === null) {
            return null;
        }

        $prereg = $this->db->queryOne(
            "SELECT id FROM affiliate_preregistrations WHERE digistore_id = ? LIMIT 1",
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
     * Zeichensatz prüfen. Gibt null zurück bei ungültigem Format.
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

    /**
     * Counter-Spalten werden lazy angelegt (falls noch nicht vorhanden).
     * Fehler werden geschluckt — Tracking darf Signup nie blockieren.
     */
    private function incrementClickCounter(string $dsid): void
    {
        try {
            $this->db->execute(
                "UPDATE affiliate_preregistrations SET total_clicks = COALESCE(total_clicks, 0) + 1 WHERE digistore_id = ?",
                [$dsid]
            );
        } catch (\Throwable $e) {
            // Spalte existiert evtl. nicht — kein Problem, einmalig anlegen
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

    /**
     * Legt Counter-Spalten einmalig an (falls fehlend). Idempotent.
     */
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
