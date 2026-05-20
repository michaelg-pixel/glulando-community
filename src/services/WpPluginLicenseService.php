<?php
/**
 * glulando.de — WP-Plugin License Service v1.2 (20.05.2026)
 *
 * v1.2 (20.05.2026): + createTrial() — 7-Tage Trial-Lizenz
 *                    + sendTrialEmail() — Kompakte Trial-Mail mit Countdown
 *                    + Anti-Abuse: max. 1 Trial pro Email+Plugin
 * v1.1 Bugfixes:
 *  - BUG #3: htmlspecialchars fuer alle dynamischen Felder im Mail-HTML
 *  - BUG #9: Race-Condition-Schutz via INSERT ... ON DUPLICATE KEY
 *  - Mail-Versand laeuft nur bei NEU erstellter Lizenz, nicht bei doppeltem IPN
 *
 * Erzeugt Lizenz-Keys fuer WordPress-Plugins (regulaer + Trial) und
 * versendet die jeweilige Mail (Mailjet) an den Kaeufer.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginLicenseService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /* ────────────────────────────────────────────────────────────────
       REGULAERE LIZENZ (nach DS24-Kauf)
       ──────────────────────────────────────────────────────────────── */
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
                return ['success' => true, 'license_key' => $existing->license_key,
                        'license_id' => (int)$existing->id, 'was_new' => false];
            }
        }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, current_version FROM wp_plugins WHERE id = ?",
            [$pluginId]
        );
        if (!$plugin) return ['success' => false, 'error' => 'Plugin nicht gefunden'];

        $userId = null;
        $user = $this->db->queryOne("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]);
        if ($user) $userId = (int)$user->id;

        $plan = (string)($ipnData['product_name_intern'] ?? $ipnData['product_name'] ?? 'standard');
        $plan = mb_substr($plan, 0, 50);

        $licenseKey = $this->generateUniqueLicenseKey();

        try {
            $licenseId = $this->db->insert(
                "INSERT INTO wp_plugin_licenses
                    (plugin_id, license_key, user_id, customer_email, plan,
                     max_domains, ds24_order_id, status, purchased_at, activated_at)
                 VALUES (?, ?, ?, ?, ?, 1, ?, 'active', NOW(), NOW())",
                [$pluginId, $licenseKey, $userId, $email, $plan, $orderId]
            );
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000' || str_contains($e->getMessage(), 'Duplicate')) {
                $existing = $this->db->queryOne(
                    "SELECT id, license_key FROM wp_plugin_licenses WHERE ds24_order_id = ? LIMIT 1",
                    [$orderId]
                );
                if ($existing) {
                    return ['success' => true, 'license_key' => $existing->license_key,
                            'license_id' => (int)$existing->id, 'was_new' => false];
                }
            }
            error_log("[WpPluginLicense] DB-Fehler: " . $e->getMessage());
            return ['success' => false, 'error' => 'DB-Fehler bei Lizenz-Erstellung'];
        }

        $this->sendLicenseEmail(
            $email, (string)$plugin->name, (string)$plugin->slug, $licenseKey,
            (string)($plugin->current_version ?? '1.0.0'),
            (string)($ipnData['address_first_name'] ?? '')
        );

        return ['success' => true, 'license_key' => $licenseKey,
                'license_id' => (int)$licenseId, 'was_new' => true];
    }

    /* ────────────────────────────────────────────────────────────────
       TRIAL-LIZENZ (7 Tage gratis testen) — v1.2
       ──────────────────────────────────────────────────────────────── */
    public function createTrial(int $pluginId, string $email): array
    {
        $email = strtolower(trim($email));
        if ($pluginId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Plugin oder Email ungueltig'];
        }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, current_version FROM wp_plugins WHERE id = ?",
            [$pluginId]
        );
        if (!$plugin) return ['success' => false, 'error' => 'Plugin nicht gefunden'];

        // Anti-Abuse: max. 1 Trial pro Email+Plugin (egal welcher Status)
        $existing = $this->db->queryOne(
            "SELECT id, license_key, status, expires_at FROM wp_plugin_licenses
              WHERE plugin_id = ? AND customer_email = ? AND plan = 'trial'
              ORDER BY id DESC LIMIT 1",
            [$pluginId, $email]
        );
        if ($existing) {
            return ['success' => false, 'error' => 'Trial bereits vergeben',
                    'license_key' => $existing->license_key,
                    'expires_at' => $existing->expires_at,
                    'status' => $existing->status];
        }

        $userId = null;
        $user = $this->db->queryOne("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]);
        if ($user) $userId = (int)$user->id;

        $licenseKey = $this->generateUniqueLicenseKey();

        try {
            $licenseId = $this->db->insert(
                "INSERT INTO wp_plugin_licenses
                    (plugin_id, license_key, user_id, customer_email, plan,
                     max_domains, status, purchased_at, activated_at, expires_at)
                 VALUES (?, ?, ?, ?, 'trial', 1, 'active', NOW(), NOW(),
                         DATE_ADD(NOW(), INTERVAL 7 DAY))",
                [$pluginId, $licenseKey, $userId, $email]
            );
        } catch (\PDOException $e) {
            error_log("[WpPluginLicense] Trial-DB-Fehler: " . $e->getMessage());
            return ['success' => false, 'error' => 'DB-Fehler bei Trial-Erstellung'];
        }

        $expiresAt = date('Y-m-d H:i:s', strtotime('+7 days'));
        $this->sendTrialEmail(
            $email, (string)$plugin->name, (string)$plugin->slug,
            $licenseKey, (string)($plugin->current_version ?? '1.0.0'), $expiresAt
        );

        error_log("[WpPluginLicense] Trial #{$licenseId} fuer {$email} (Plugin {$plugin->slug})");
        return ['success' => true, 'license_key' => $licenseKey,
                'license_id' => (int)$licenseId, 'expires_at' => $expiresAt];
    }

    private function generateUniqueLicenseKey(): string
    {
        $chars  = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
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
        return 'GLPL-' . substr(md5(microtime(true) . random_bytes(8)), 0, 19);
    }

    private function sendLicenseEmail(string $email, string $pluginName, string $pluginSlug,
                                       string $licenseKey, string $version, string $firstName): bool
    {
        try {
            $ms = new \Glulando\Services\MailService();
            if (!$ms->isConfigured()) return false;

            $nameRaw   = trim($firstName) ?: 'Hallo';
            $nameEsc   = htmlspecialchars($nameRaw, ENT_QUOTES, 'UTF-8');
            $pluginEsc = htmlspecialchars($pluginName, ENT_QUOTES, 'UTF-8');
            $versionEsc= htmlspecialchars($version, ENT_QUOTES, 'UTF-8');
            $keyEsc    = htmlspecialchars($licenseKey, ENT_QUOTES, 'UTF-8');
            $loginUrl  = 'https://app.glulando.de/login';
            $subject = "\u{1F511} Deine Lizenz fuer " . str_replace(["\r","\n"], '', $pluginName);

            $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head>"
                . "<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>"
                . "<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'><tr><td align='center'>"
                . "<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;'>"
                . "<tr><td style='background:#1E40AF;padding:20px 24px;'><span style='color:#fff;font-size:20px;font-weight:700;'>glulando</span></td></tr>"
                . "<tr><td style='padding:32px 24px;'>"
                . "<h1 style='margin:0 0 8px;font-size:22px;color:#1e293b;'>{$pluginEsc}</h1>"
                . "<p style='margin:0 0 24px;font-size:14px;color:#64748b;'>Version {$versionEsc}</p>"
                . "<div style='font-size:15px;line-height:1.6;color:#475569;'>"
                . "<p>Hallo {$nameEsc},</p><p>vielen Dank fuer deinen Kauf! Hier ist dein Lizenz-Key:</p>"
                . "<div style='background:#f8fafc;border:2px solid #1E40AF;border-radius:8px;padding:16px;margin:20px 0;text-align:center;'>"
                . "<div style='font-size:11px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;'>Dein Lizenz-Key</div>"
                . "<code style='font-size:18px;font-weight:700;color:#1e293b;letter-spacing:1px;font-family:monospace;'>{$keyEsc}</code></div>"
                . "<p><strong>So aktivierst du das Plugin:</strong></p>"
                . "<ol style='margin:8px 0 16px 20px;padding:0;'><li>WordPress-Admin oeffnen</li>"
                . "<li>Plugin installieren &amp; aktivieren</li><li>Im Plugin-Settings den Lizenz-Key oben einfuegen</li></ol>"
                . "<table cellspacing='0' cellpadding='0' style='margin:24px auto;'><tr><td style='background:#1E40AF;border-radius:6px;padding:14px 28px;'>"
                . "<a href='{$loginUrl}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>Zum Dashboard \u{2192}</a></td></tr></table>"
                . "<p style='font-size:13px;color:#64748b;'>Bei Fragen: <a href='mailto:support@glulando.de' style='color:#1E40AF;'>support@glulando.de</a></p>"
                . "</div></td></tr>"
                . "<tr><td style='padding:16px 24px;background:#f8fafc;font-size:12px;color:#94a3b8;text-align:center;'>"
                . "Abbuchung erfolgt durch Digistore24 GmbH &middot; <a href='https://glulando.de' style='color:#94a3b8;'>glulando.de</a>"
                . "</td></tr></table></td></tr></table></body></html>";

            return $ms->send($email, $nameRaw, $subject, $html);
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Mail-Fehler: " . $e->getMessage());
            return false;
        }
    }

    /**
     * v1.2: Kompakte Trial-Mail mit Ablaufdatum + Upgrade-CTA
     */
    private function sendTrialEmail(string $email, string $pluginName, string $pluginSlug,
                                     string $licenseKey, string $version, string $expiresAt): bool
    {
        try {
            $ms = new \Glulando\Services\MailService();
            if (!$ms->isConfigured()) return false;

            $pluginEsc = htmlspecialchars($pluginName, ENT_QUOTES, 'UTF-8');
            $keyEsc    = htmlspecialchars($licenseKey, ENT_QUOTES, 'UTF-8');
            $expiresFmt = date('d.m.Y H:i', strtotime($expiresAt));
            $subject = "\u{1F381} 7-Tage Test gestartet: " . str_replace(["\r","\n"], '', $pluginName);

            $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head>"
                . "<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>"
                . "<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'><tr><td align='center'>"
                . "<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;'>"
                . "<tr><td style='background:#10b981;padding:20px 24px;'><span style='color:#fff;font-size:20px;font-weight:700;'>\u{1F381} 7 Tage gratis</span></td></tr>"
                . "<tr><td style='padding:32px 24px;'>"
                . "<h1 style='margin:0 0 8px;font-size:22px;color:#1e293b;'>{$pluginEsc}</h1>"
                . "<p style='margin:0 0 20px;font-size:14px;color:#64748b;'>Dein Test-Zugang ist aktiv.</p>"
                . "<div style='background:#f8fafc;border:2px solid #10b981;border-radius:8px;padding:16px;margin:20px 0;text-align:center;'>"
                . "<div style='font-size:11px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;'>Dein Trial-Key</div>"
                . "<code style='font-size:18px;font-weight:700;color:#1e293b;letter-spacing:1px;font-family:monospace;'>{$keyEsc}</code></div>"
                . "<p style='background:#fef3c7;border-left:3px solid #f59e0b;padding:10px 14px;margin:16px 0;font-size:14px;color:#92400e;'>"
                . "\u{23F0} <strong>Test laeuft ab:</strong> {$expiresFmt}</p>"
                . "<p style='font-size:14px;color:#475569;line-height:1.6;'><strong>Naechste Schritte:</strong></p>"
                . "<ol style='margin:8px 0 20px 20px;padding:0;font-size:14px;color:#475569;line-height:1.7;'>"
                . "<li>Plugin in WordPress installieren &amp; aktivieren</li>"
                . "<li>Lizenz-Key oben in den Plugin-Settings einfuegen</li>"
                . "<li>7 Tage alle Features testen \u2014 keine Zahlungsdaten noetig</li></ol>"
                . "<p style='font-size:14px;color:#475569;'>Gefaellt es dir? <a href='https://glulando.de/plugin/{$pluginSlug}' style='color:#10b981;font-weight:600;'>Jetzt Vollversion sichern \u{2192}</a></p>"
                . "</td></tr>"
                . "<tr><td style='padding:16px 24px;background:#f8fafc;font-size:12px;color:#94a3b8;text-align:center;'>"
                . "<a href='https://glulando.de' style='color:#94a3b8;'>glulando.de</a> \u00b7 Fragen? <a href='mailto:support@glulando.de' style='color:#94a3b8;'>support@glulando.de</a>"
                . "</td></tr></table></td></tr></table></body></html>";

            return $ms->send($email, 'Hallo', $subject, $html);
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Trial-Mail-Fehler: " . $e->getMessage());
            return false;
        }
    }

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
