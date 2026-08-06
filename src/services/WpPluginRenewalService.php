<?php
/**
 * glulando.de — WP-Plugin Renewal Service v1.0 (06.08.2026)
 *
 * Jahreslizenz-Modell:
 *  - Jede gekaufte Plugin-Lizenz laeuft nach 12 Monaten ab (expires_at).
 *  - Laeuft sie ab, setzt WpPluginLicenseController den Status auf 'expired'
 *    → Plugin sperrt sich selbst (is_valid() === false).
 *  - Kauft der Kunde dasselbe Produkt erneut ueber DS24, wird die BESTEHENDE
 *    Lizenz (gleicher Key!) um 12 Monate verlaengert und reaktiviert —
 *    statt einen neuen Key auszustellen.
 *
 * Alle Datums-Rechnungen laufen in MySQL (NOW()/DATE_ADD), nicht in PHP,
 * weil PHP-Web auf Europe/Berlin und MySQL auf UTC laeuft.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginRenewalService
{
    /** Laufzeit einer Lizenz in Monaten. */
    private const TERM_MONTHS = 12;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Sucht eine verlaengerbare Lizenz (gleiches Plugin + gleiche E-Mail).
     * Trials sind ausgenommen — ein Trial-Upgrade erzeugt eine echte Lizenz.
     */
    public function findRenewable(int $pluginId, string $email): ?object
    {
        if ($pluginId <= 0 || $email === '') return null;

        $row = $this->db->queryOne(
            "SELECT id, license_key, status, expires_at, ds24_order_id,
                    last_renewal_order_id, renewal_count, customer_email, plugin_id
               FROM wp_plugin_licenses
              WHERE plugin_id = ?
                AND customer_email = ?
                AND status IN ('active','expired','suspended','pending')
                AND (plan IS NULL OR plan <> 'trial')
              ORDER BY id DESC
              LIMIT 1",
            [$pluginId, strtolower(trim($email))]
        );

        return $row ?: null;
    }

    /**
     * Verlaengert die bestehende Lizenz um 12 Monate.
     *
     * Idempotent: dieselbe order_id verlaengert nie zweimal.
     *
     * @return array{renewed:bool, reason?:string, license_key?:string,
     *               license_id?:int, expires_at?:string}
     */
    public function renew(int $pluginId, string $email, string $orderId): array
    {
        $lic = $this->findRenewable($pluginId, $email);
        if (!$lic) return ['renewed' => false, 'reason' => 'no_license'];

        $orderId = trim($orderId);

        // IPN-Retry des Erstkaufs -> keine Verlaengerung
        if ($orderId !== '' && $orderId === (string)($lic->ds24_order_id ?? '')) {
            return ['renewed' => false, 'reason' => 'initial_order'];
        }
        // Verlaengerung mit dieser Order lief schon
        if ($orderId !== '' && $orderId === (string)($lic->last_renewal_order_id ?? '')) {
            return ['renewed' => true, 'reason' => 'already_renewed',
                    'license_key' => (string)$lic->license_key,
                    'license_id'  => (int)$lic->id,
                    'expires_at'  => (string)($lic->expires_at ?? '')];
        }

        $term = self::TERM_MONTHS;

        try {
            $this->db->execute(
                "UPDATE wp_plugin_licenses
                    SET expires_at = DATE_ADD(
                            GREATEST(COALESCE(expires_at, NOW()), NOW()),
                            INTERVAL {$term} MONTH),
                        status                = 'active',
                        activated_at          = COALESCE(activated_at, NOW()),
                        cancelled_at          = NULL,
                        renewed_at            = NOW(),
                        renewal_count         = renewal_count + 1,
                        last_renewal_order_id = ?
                  WHERE id = ?",
                [mb_substr($orderId, 0, 100), (int)$lic->id]
            );
        } catch (\Throwable $e) {
            error_log('[WpPluginRenewal] Update-Fehler (Lizenz ' . (int)$lic->id . '): ' . $e->getMessage());
            return ['renewed' => false, 'reason' => 'db_error'];
        }

        $fresh = $this->db->queryOne(
            "SELECT expires_at FROM wp_plugin_licenses WHERE id = ?",
            [(int)$lic->id]
        );
        $expiresAt = (string)($fresh->expires_at ?? '');

        $plugin = $this->db->queryOne(
            "SELECT name, slug FROM wp_plugins WHERE id = ? LIMIT 1",
            [$pluginId]
        );

        $this->sendRenewalEmail(
            (string)$lic->customer_email,
            (string)($plugin->name ?? 'Plugin'),
            (string)$lic->license_key,
            $expiresAt
        );

        error_log("[WpPluginRenewal] Lizenz {$lic->license_key} verlaengert bis {$expiresAt} (Order {$orderId})");

        return ['renewed' => true, 'license_key' => (string)$lic->license_key,
                'license_id' => (int)$lic->id, 'expires_at' => $expiresAt];
    }

    /**
     * Setzt bei einer frisch angelegten Lizenz die 12-Monats-Laufzeit,
     * falls kein expires_at gesetzt wurde. Trials bleiben unangetastet.
     */
    public function ensureTermExpiry(int $licenseId): bool
    {
        if ($licenseId <= 0) return false;
        $term = self::TERM_MONTHS;

        try {
            $this->db->execute(
                "UPDATE wp_plugin_licenses
                    SET expires_at = DATE_ADD(COALESCE(purchased_at, NOW()), INTERVAL {$term} MONTH)
                  WHERE id = ?
                    AND expires_at IS NULL
                    AND (plan IS NULL OR plan <> 'trial')",
                [$licenseId]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[WpPluginRenewal] ensureTermExpiry-Fehler: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Cron-Helper: markiert faellige Lizenzen als 'expired'.
     * Der Verify-Endpoint macht das ohnehin lazy — das hier haelt die
     * Admin-Uebersicht sauber, auch wenn eine Site nie wieder pingt.
     */
    public function expireDueLicenses(): int
    {
        try {
            $this->db->execute(
                "UPDATE wp_plugin_licenses
                    SET status = 'expired'
                  WHERE status = 'active'
                    AND expires_at IS NOT NULL
                    AND expires_at < NOW()"
            );
            $row = $this->db->queryOne(
                "SELECT COUNT(*) AS c FROM wp_plugin_licenses
                  WHERE status = 'expired' AND expires_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"
            );
            return (int)($row->c ?? 0);
        } catch (\Throwable $e) {
            error_log('[WpPluginRenewal] expireDueLicenses-Fehler: ' . $e->getMessage());
            return 0;
        }
    }

    private function sendRenewalEmail(string $email, string $pluginName,
                                       string $licenseKey, string $expiresAt): bool
    {
        if ($email === '') return false;

        try {
            $ms = new MailService();
            if (!$ms->isConfigured()) return false;

            $pluginEsc = htmlspecialchars($pluginName, ENT_QUOTES, 'UTF-8');
            $keyEsc    = htmlspecialchars($licenseKey, ENT_QUOTES, 'UTF-8');
            $validTill = $expiresAt !== '' ? date('d.m.Y', strtotime($expiresAt)) : '';
            $tillEsc   = htmlspecialchars($validTill, ENT_QUOTES, 'UTF-8');
            $subject   = "\u{2705} Lizenz verl\u{00e4}ngert: " . str_replace(["\r", "\n"], '', $pluginName);

            $html = "<!DOCTYPE html><html><body style='margin:0;background:#f4f4f5;font-family:sans-serif'>"
                . "<table width='100%' style='background:#f4f4f5;padding:32px 16px'><tr><td align='center'>"
                . "<table width='560' style='background:#fff;border-radius:8px;overflow:hidden'>"
                . "<tr><td style='background:#059669;padding:20px 24px;color:#fff;font-size:20px;font-weight:700'>Lizenz verl\u{00e4}ngert</td></tr>"
                . "<tr><td style='padding:32px 24px;font-size:15px;line-height:1.6;color:#475569'>"
                . "<h1 style='margin:0 0 16px;font-size:22px;color:#1e293b'>{$pluginEsc}</h1>"
                . "<p>Deine Lizenz ist wieder aktiv \u{2014} <strong>dein bestehender Key bleibt g\u{00fc}ltig</strong>. "
                . "Du musst in WordPress nichts \u{00e4}ndern.</p>"
                . "<div style='background:#f8fafc;border:2px solid #059669;border-radius:8px;padding:16px;margin:20px 0;text-align:center'>"
                . "<div style='font-size:11px;color:#94a3b8;text-transform:uppercase'>Dein Lizenz-Key</div>"
                . "<code style='font-size:18px;font-weight:700;color:#1e293b;font-family:monospace'>{$keyEsc}</code></div>"
                . "<p style='background:#ecfdf5;border-left:3px solid #059669;padding:10px 14px;font-size:14px;color:#065f46'>"
                . "G\u{00fc}ltig bis: <strong>{$tillEsc}</strong></p>"
                . "<p style='font-size:13px;color:#64748b'>Falls das Plugin noch gesperrt anzeigt: WordPress \u{2192} Einstellungen "
                . "\u{2192} Lizenz \u{2192} <em>Jetzt erneut pr\u{00fc}fen</em>.</p>"
                . "<p style='font-size:13px;color:#64748b'>Fragen? <a href='mailto:support@glulando.de'>support@glulando.de</a></p>"
                . "</td></tr></table></td></tr></table></body></html>";

            return $ms->send($email, 'Hallo', $subject, $html);
        } catch (\Throwable $e) {
            error_log('[WpPluginRenewal] Mail-Fehler: ' . $e->getMessage());
            return false;
        }
    }
}
