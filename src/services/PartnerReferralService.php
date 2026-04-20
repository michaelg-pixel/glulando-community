<?php
/**
 * glulando.de — Partner Referral Service v1.2
 * v1.2: Einzel-Klicks werden in partner_clicks geloggt (mit IP/UA/Referer/UTM).
 *       Counter in affiliate_preregistrations.total_clicks bleibt als Summe.
 *       Fehler beim Klick-Log fuehren NIE zum Fehlschlag des Redirects.
 * v1.1: validateAndTrackClick prueft jetzt zusaetzlich status='active'.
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

    public function applyOnSignup(int $userId, ?string $digistoreId): void
    {
        if (!$digistoreId) {
            return;
        }

        $dsid = $this->normalize($digistoreId);
        if ($dsid === null) {
            return;
        }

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
     * v1.2: Validiert ID, schreibt Einzel-Klick in partner_clicks und erhoeht Counter.
     */
    public function validateAndTrackClick(string $digistoreId): ?string
    {
        $dsid = $this->normalize($digistoreId);
        if ($dsid === null) {
            return null;
        }

        $prereg = $this->db->queryOne(
            "SELECT id FROM affiliate_preregistrations WHERE digistore_id = ? AND status = 'active' LIMIT 1",
            [$dsid]
        );
        if (!$prereg) {
            return null;
        }

        $this->logClick((int)$prereg->id, $dsid);
        $this->incrementClickCounter($dsid);
        return $dsid;
    }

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
     * v1.2: Einzel-Klick in partner_clicks schreiben. Best-effort — keine Exceptions.
     */
    private function logClick(int $preregId, string $dsid): void
    {
        try {
            $ip       = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? null;
            $ua       = isset($_SERVER['HTTP_USER_AGENT']) ? substr($_SERVER['HTTP_USER_AGENT'], 0, 500) : null;
            $referer  = isset($_SERVER['HTTP_REFERER']) ? substr($_SERVER['HTTP_REFERER'], 0, 500) : null;
            $src      = isset($_GET['utm_source'])   ? substr((string)$_GET['utm_source'], 0, 100)   : null;
            $med      = isset($_GET['utm_medium'])   ? substr((string)$_GET['utm_medium'], 0, 100)   : null;
            $camp     = isset($_GET['utm_campaign']) ? substr((string)$_GET['utm_campaign'], 0, 100) : null;
            $isAdmin  = (!empty($_GET['a']) || !empty($_GET['admin'])) ? 1 : 0;

            $this->db->execute(
                "INSERT INTO partner_clicks
                    (preregistration_id, digistore_id, ip_address, user_agent, referer,
                     utm_source, utm_medium, utm_campaign, is_admin_flow)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$preregId, $dsid, $ip, $ua, $referer, $src, $med, $camp, $isAdmin]
            );
        } catch (\Throwable $e) {
            error_log('[PartnerReferral] logClick Fehler: ' . $e->getMessage());
        }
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
