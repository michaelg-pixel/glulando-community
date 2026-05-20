<?php
/**
 * glulando.de — WP-Plugin License Service v1.0 (20.05.2026)
 *
 * Erzeugt Lizenz-Keys fuer WordPress-Plugins nach DS24-Kauf und
 * versendet Lizenz-Mail (Mailjet) an den Kaeufer.
 *
 *  - Lizenz-Key Format: GLPL-XXXX-XXXX-XXXX-XXXX (24 Zeichen mit Dashes)
 *  - Schreibt in wp_plugin_licenses (status='active')
 *  - Sendet Mail mit Lizenz-Key, Download-Link, Anleitung
 *  - Idempotent: existierende Lizenz fuer ds24_order_id wird nicht doppelt erstellt
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginLicenseService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Erzeugt eine Lizenz fuer einen WP-Plugin-Kauf.
     * @return array{success:bool, license_key?:string, license_id?:int, error?:string}
     */
    public function createLicense(int $pluginId, string $email, string $orderId, array $ipnData = []): array
    {
        if ($pluginId <= 0 || $email === '') {
            return ['success' => false, 'error' => 'pluginId/email fehlt'];
        }

        // Idempotenz: existierende Lizenz fuer diese order_id
        if ($orderId !== '') {
            $existing = $this->db->queryOne(
                "SELECT id, license_key FROM wp_plugin_licenses WHERE ds24_order_id = ? LIMIT 1",
                [$orderId]
            );
            if ($existing) {
                error_log("[WpPluginLicense] Lizenz existiert bereits fuer Order {$orderId}");
                return [
                    'success' => true,
                    'license_key' => $existing->license_key,
                    'license_id' => (int)$existing->id,
                ];
            }
        }

        // Plugin laden
        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, current_version FROM wp_plugins WHERE id = ?",
            [$pluginId]
        );
        if (!$plugin) {
            return ['success' => false, 'error' => 'Plugin nicht gefunden'];
        }

        // User mappen (falls bereits Account)
        $userId = null;
        $user = $this->db->queryOne("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]);
        if ($user) $userId = (int)$user->id;

        // Plan aus IPN ableiten (optional)
        $plan = (string)($ipnData['product_name_intern'] ?? $ipnData['product_name'] ?? 'standard');
        $plan = mb_substr($plan, 0, 50);

        // Lizenz-Key generieren (24 Zeichen, 4-Blocks, kollisionsfest)
        $licenseKey = $this->generateUniqueLicenseKey();

        $licenseId = $this->db->insert(
            "INSERT INTO wp_plugin_licenses
                (plugin_id, license_key, user_id, customer_email, plan,
                 max_domains, ds24_order_id, status, purchased_at, activated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, 'active', NOW(), NOW())",
            [$pluginId, $licenseKey, $userId, $email, $plan, $orderId]
        );

        // Mail versenden
        $mailSent = $this->sendLicenseEmail($email, (string)$plugin->name, (string)$plugin->slug,
                                            $licenseKey, (string)($plugin->current_version ?? '1.0.0'),
                                            (string)($ipnData['address_first_name'] ?? ''));

        error_log("[WpPluginLicense] Lizenz #{$licenseId} fuer {$email} (Plugin {$plugin->slug}, Order {$orderId}) " . ($mailSent ? 'OK' : 'mail-failed'));

        return [
            'success' => true,
            'license_key' => $licenseKey,
            'license_id' => (int)$licenseId,
        ];
    }

    private function generateUniqueLicenseKey(): string
    {
        // Format: GLPL-XXXX-XXXX-XXXX-XXXX (24 Zeichen)
        // Charset ohne Verwechselungen (kein 0/O, 1/I)
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $maxLen = strlen($chars);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $blocks = [];
            for ($b = 0; $b < 4; $b++) {
                $block = '';
                for ($i = 0; $i < 4; $i++) $block .= $chars[random_int(0, $maxLen - 1)];
                $blocks[] = $block;
            }
            $key = 'GLPL-' . implode('-', $blocks);

            $exists = $this->db->queryOne("SELECT id FROM wp_plugin_licenses WHERE license_key = ?", [$key]);
            if (!$exists) return $key;
        }
        // Fallback: timestamp-suffix
        return 'GLPL-' . substr(md5(microtime(true) . random_bytes(8)), 0, 19);
    }

    private function sendLicenseEmail(string $email, string $pluginName, string $pluginSlug,
                                       string $licenseKey, string $version, string $firstName): bool
    {
        try {
            $ms = new \Glulando\Services\MailService();
            if (!$ms->isConfigured()) {
                error_log("[WpPluginLicense] Mailjet nicht konfiguriert");
                return false;
            }

            $name = trim($firstName) ?: 'Hallo';
            $loginUrl = 'https://app.glulando.de/login';
            $dankeUrl = 'https://glulando.de/plugin/danke/' . urlencode($pluginSlug);

            $subject = "\u{1F511} Deine Lizenz fuer {$pluginName}";

            $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head>"
                . "<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>"
                . "<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'><tr><td align='center'>"
                . "<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;'>"
                . "<tr><td style='background:#1E40AF;padding:20px 24px;'>"
                . "<span style='color:#fff;font-size:20px;font-weight:700;'>glulando</span></td></tr>"
                . "<tr><td style='padding:32px 24px;'>"
                . "<h1 style='margin:0 0 8px;font-size:22px;color:#1e293b;'>" . htmlspecialchars($pluginName) . "</h1>"
                . "<p style='margin:0 0 24px;font-size:14px;color:#64748b;'>Version " . htmlspecialchars($version) . "</p>"
                . "<div style='font-size:15px;line-height:1.6;color:#475569;'>"
                . "<p>Hallo {$name},</p>"
                . "<p>vielen Dank fuer deinen Kauf! Hier ist dein Lizenz-Key:</p>"
                . "<div style='background:#f8fafc;border:2px solid #1E40AF;border-radius:8px;padding:16px;margin:20px 0;text-align:center;'>"
                . "<div style='font-size:11px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;'>Dein Lizenz-Key</div>"
                . "<code style='font-size:18px;font-weight:700;color:#1e293b;letter-spacing:1px;font-family:monospace;'>{$licenseKey}</code>"
                . "</div>"
                . "<p><strong>So aktivierst du das Plugin:</strong></p>"
                . "<ol style='margin:8px 0 16px 20px;padding:0;'>"
                . "<li>WordPress-Admin oeffnen</li>"
                . "<li>Plugin installieren &amp; aktivieren</li>"
                . "<li>Im Plugin-Settings den Lizenz-Key oben einfuegen</li>"
                . "</ol>"
                . "<table cellspacing='0' cellpadding='0' style='margin:24px auto;'><tr><td style='background:#1E40AF;border-radius:6px;padding:14px 28px;'>"
                . "<a href='{$loginUrl}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>Zum Dashboard \u{2192}</a>"
                . "</td></tr></table>"
                . "<p style='font-size:13px;color:#64748b;'>Plugin-Download &amp; Status verwaltest du in deinem Glulando-Dashboard. Bei Fragen: <a href='mailto:support@glulando.de' style='color:#1E40AF;'>support@glulando.de</a></p>"
                . "</div></td></tr>"
                . "<tr><td style='padding:16px 24px;background:#f8fafc;font-size:12px;color:#94a3b8;text-align:center;'>"
                . "Abbuchung erfolgt durch Digistore24 GmbH &middot; <a href='https://glulando.de' style='color:#94a3b8;'>glulando.de</a>"
                . "</td></tr>"
                . "</table></td></tr></table></body></html>";

            return $ms->send($email, $name, $subject, $html);
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Mail-Fehler: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Suspended/refunded markieren (fuer Refund-IPN)
     */
    public function refundByOrderId(string $orderId): bool
    {
        if ($orderId === '') return false;
        $existing = $this->db->queryOne(
            "SELECT id FROM wp_plugin_licenses WHERE ds24_order_id = ? LIMIT 1",
            [$orderId]
        );
        if (!$existing) return false;

        $this->db->execute(
            "UPDATE wp_plugin_licenses SET status = 'refunded' WHERE id = ?",
            [(int)$existing->id]
        );
        error_log("[WpPluginLicense] Lizenz #{$existing->id} (Order {$orderId}) refunded");
        return true;
    }
}
