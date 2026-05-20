<?php
/**
 * glulando.de — WP-Plugin License Service v1.3 (20.05.2026)
 *
 * v1.3 (20.05.2026): + Bundle-Support
 *                    createLicense() erkennt is_bundle=1 und erstellt
 *                    Lizenzen fuer ALLE enthaltenen Plugins (ds24_order_id
 *                    bekommt Suffix '-b{n}' fuer Eindeutigkeit).
 *                    + sendBundleEmail() — 1 Mail mit allen Keys.
 *                    + refundByOrderId() refunded auch Bundle-Items.
 * v1.2: + createTrial() + sendTrialEmail() — 7-Tage Trial.
 * v1.1: htmlspecialchars + Race-Condition-Schutz fuer ds24_order_id.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginLicenseService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /* ────────────────────────────────────────────────────────────────
       DISPATCHER — Single oder Bundle?
       ──────────────────────────────────────────────────────────────── */
    public function createLicense(int $pluginId, string $email, string $orderId, array $ipnData = []): array
    {
        if ($pluginId <= 0 || $email === '') {
            return ['success' => false, 'error' => 'pluginId/email fehlt'];
        }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, current_version, is_bundle, bundled_plugin_ids
               FROM wp_plugins WHERE id = ?",
            [$pluginId]
        );
        if (!$plugin) return ['success' => false, 'error' => 'Plugin nicht gefunden'];

        $isBundle = (int)($plugin->is_bundle ?? 0) === 1;
        if ($isBundle) {
            $ids = json_decode((string)($plugin->bundled_plugin_ids ?? ''), true);
            if (!is_array($ids) || empty($ids)) {
                return ['success' => false, 'error' => 'Bundle hat keine Items'];
            }
            return $this->createBundleLicenses($plugin, $ids, $email, $orderId, $ipnData);
        }
        return $this->createSingleLicense($plugin, $email, $orderId, $ipnData);
    }

    /* ────────────────────────────────────────────────────────────────
       SINGLE-PLUGIN-LIZENZ
       ──────────────────────────────────────────────────────────────── */
    private function createSingleLicense(object $plugin, string $email, string $orderId, array $ipnData): array
    {
        if ($orderId !== '') {
            $existing = $this->db->queryOne(
                "SELECT id, license_key FROM wp_plugin_licenses WHERE ds24_order_id = ? LIMIT 1",
                [$orderId]
            );
            if ($existing) {
                return ['success' => true, 'license_key' => $existing->license_key,
                        'license_id' => (int)$existing->id, 'was_new' => false];
            }
        }

        $userId = null;
        $user = $this->db->queryOne("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]);
        if ($user) $userId = (int)$user->id;

        $plan = mb_substr((string)($ipnData['product_name_intern'] ?? $ipnData['product_name'] ?? 'standard'), 0, 50);
        $licenseKey = $this->generateUniqueLicenseKey();

        try {
            $licenseId = $this->db->insert(
                "INSERT INTO wp_plugin_licenses
                    (plugin_id, license_key, user_id, customer_email, plan,
                     max_domains, ds24_order_id, status, purchased_at, activated_at)
                 VALUES (?, ?, ?, ?, ?, 1, ?, 'active', NOW(), NOW())",
                [(int)$plugin->id, $licenseKey, $userId, $email, $plan, $orderId]
            );
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000' || str_contains($e->getMessage(), 'Duplicate')) {
                $existing = $this->db->queryOne(
                    "SELECT id, license_key FROM wp_plugin_licenses WHERE ds24_order_id = ? LIMIT 1",
                    [$orderId]
                );
                if ($existing) return ['success' => true, 'license_key' => $existing->license_key,
                                       'license_id' => (int)$existing->id, 'was_new' => false];
            }
            error_log("[WpPluginLicense] DB-Fehler: " . $e->getMessage());
            return ['success' => false, 'error' => 'DB-Fehler bei Lizenz-Erstellung'];
        }

        $this->sendLicenseEmail($email, (string)$plugin->name, (string)$plugin->slug,
            $licenseKey, (string)($plugin->current_version ?? '1.0.0'),
            (string)($ipnData['address_first_name'] ?? ''));

        return ['success' => true, 'license_key' => $licenseKey,
                'license_id' => (int)$licenseId, 'was_new' => true];
    }

    /* ────────────────────────────────────────────────────────────────
       BUNDLE-LIZENZEN (v1.3)
       Erstellt fuer jedes bundle-item eine eigene Lizenz mit
       ds24_order_id = '{orderId}-b{idx}' (Eindeutigkeit + Refund-tracing).
       Sendet 1 zusammenfassende Mail mit allen Keys.
       ──────────────────────────────────────────────────────────────── */
    private function createBundleLicenses(object $bundle, array $itemIds, string $email,
                                            string $orderId, array $ipnData): array
    {
        // Idempotenz: existierende Bundle-Lizenzen fuer diese order_id
        if ($orderId !== '') {
            $existing = $this->db->query(
                "SELECT id, license_key FROM wp_plugin_licenses
                  WHERE ds24_order_id LIKE ? ORDER BY id ASC",
                [$orderId . '-b%']
            );
            if (!empty($existing)) {
                return ['success' => true, 'was_new' => false,
                        'bundle' => true,
                        'license_keys' => array_map(fn($e) => $e->license_key, $existing),
                        'count' => count($existing)];
            }
        }

        // Plugins laden
        $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
        $items = $this->db->query(
            "SELECT id, slug, name, current_version FROM wp_plugins
              WHERE id IN ($placeholders)",
            $itemIds
        );
        if (empty($items)) return ['success' => false, 'error' => 'Bundle-Items nicht gefunden'];

        $userId = null;
        $user = $this->db->queryOne("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]);
        if ($user) $userId = (int)$user->id;

        $plan = mb_substr((string)($ipnData['product_name_intern'] ?? $ipnData['product_name'] ?? 'bundle'), 0, 50);
        $createdLicenses = []; // [{plugin_name, license_key}, ...]
        $idx = 0;

        foreach ($items as $item) {
            $idx++;
            $licenseKey = $this->generateUniqueLicenseKey();
            $subOrderId = $orderId !== '' ? ($orderId . '-b' . $idx) : '';

            try {
                $this->db->insert(
                    "INSERT INTO wp_plugin_licenses
                        (plugin_id, license_key, user_id, customer_email, plan,
                         max_domains, ds24_order_id, status, purchased_at, activated_at)
                     VALUES (?, ?, ?, ?, ?, 1, ?, 'active', NOW(), NOW())",
                    [(int)$item->id, $licenseKey, $userId, $email, $plan, $subOrderId]
                );
            } catch (\PDOException $e) {
                error_log("[WpPluginLicense] Bundle-Item-DB-Fehler ({$item->slug}): " . $e->getMessage());
                continue;
            }

            $createdLicenses[] = [
                'plugin_name' => (string)$item->name,
                'plugin_slug' => (string)$item->slug,
                'license_key' => $licenseKey,
                'version'     => (string)($item->current_version ?? '1.0.0'),
            ];
        }

        if (empty($createdLicenses)) {
            return ['success' => false, 'error' => 'Keine Lizenz erstellbar'];
        }

        $this->sendBundleEmail($email, (string)$bundle->name, $createdLicenses,
            (string)($ipnData['address_first_name'] ?? ''));

        error_log("[WpPluginLicense] Bundle '{$bundle->slug}' ({$idx} Lizenzen) fuer {$email}");
        return ['success' => true, 'was_new' => true, 'bundle' => true,
                'license_keys' => array_map(fn($l) => $l['license_key'], $createdLicenses),
                'count' => count($createdLicenses)];
    }

    /* ────────────────────────────────────────────────────────────────
       TRIAL-LIZENZ (v1.2) — Bundles bekommen KEINE Trial
       ──────────────────────────────────────────────────────────────── */
    public function createTrial(int $pluginId, string $email): array
    {
        $email = strtolower(trim($email));
        if ($pluginId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Plugin oder Email ungueltig'];
        }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, current_version, is_bundle FROM wp_plugins WHERE id = ?",
            [$pluginId]
        );
        if (!$plugin) return ['success' => false, 'error' => 'Plugin nicht gefunden'];
        if ((int)($plugin->is_bundle ?? 0) === 1) {
            return ['success' => false, 'error' => 'Bundles koennen nicht als Trial vergeben werden'];
        }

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
        $this->sendTrialEmail($email, (string)$plugin->name, (string)$plugin->slug,
            $licenseKey, (string)($plugin->current_version ?? '1.0.0'), $expiresAt);

        return ['success' => true, 'license_key' => $licenseKey,
                'license_id' => (int)$licenseId, 'expires_at' => $expiresAt];
    }

    /* ────────────────────────────────────────────────────────────────
       REFUND — v1.3: refunded auch Bundle-Items
       ──────────────────────────────────────────────────────────────── */
    public function refundByOrderId(string $orderId): bool
    {
        if ($orderId === '') return false;
        $rows = $this->db->query(
            "SELECT id FROM wp_plugin_licenses
              WHERE ds24_order_id = ? OR ds24_order_id LIKE ?",
            [$orderId, $orderId . '-b%']
        );
        if (empty($rows)) return false;
        foreach ($rows as $r) {
            $this->db->execute("UPDATE wp_plugin_licenses SET status = 'refunded' WHERE id = ?", [(int)$r->id]);
        }
        error_log("[WpPluginLicense] " . count($rows) . " Lizenz(en) (Order {$orderId}) refunded");
        return true;
    }

    /* ────────────────────────────────────────────────────────────────
       KEY-GENERATOR + MAIL-VERSAND
       ──────────────────────────────────────────────────────────────── */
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
            $keyEsc    = htmlspecialchars($licenseKey, ENT_QUOTES, 'UTF-8');
            $subject = "\u{1F511} Deine Lizenz fuer " . str_replace(["\r","\n"], '', $pluginName);

            $html = "<!DOCTYPE html><html><body style='margin:0;background:#f4f4f5;font-family:sans-serif;'>"
                . "<table width='100%' style='background:#f4f4f5;padding:32px 16px'><tr><td align='center'>"
                . "<table width='560' style='background:#fff;border-radius:8px;overflow:hidden'>"
                . "<tr><td style='background:#1E40AF;padding:20px 24px;color:#fff;font-size:20px;font-weight:700'>glulando</td></tr>"
                . "<tr><td style='padding:32px 24px;font-size:15px;line-height:1.6;color:#475569'>"
                . "<h1 style='margin:0 0 16px;font-size:22px;color:#1e293b'>{$pluginEsc}</h1>"
                . "<p>Hallo {$nameEsc}, vielen Dank fuer deinen Kauf!</p>"
                . "<div style='background:#f8fafc;border:2px solid #1E40AF;border-radius:8px;padding:16px;margin:20px 0;text-align:center'>"
                . "<div style='font-size:11px;color:#94a3b8;text-transform:uppercase'>Dein Lizenz-Key</div>"
                . "<code style='font-size:18px;font-weight:700;color:#1e293b;font-family:monospace'>{$keyEsc}</code></div>"
                . "<p style='font-size:13px;color:#64748b'>WordPress \u2192 Plugin installieren \u2192 Key in Settings einfuegen. Fragen? <a href='mailto:support@glulando.de'>support@glulando.de</a></p>"
                . "</td></tr></table></td></tr></table></body></html>";

            return $ms->send($email, $nameRaw, $subject, $html);
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Mail-Fehler: " . $e->getMessage());
            return false;
        }
    }

    /**
     * v1.3: Bundle-Mail — 1 Mail mit allen Keys auf einen Blick
     */
    private function sendBundleEmail(string $email, string $bundleName, array $licenses, string $firstName): bool
    {
        try {
            $ms = new \Glulando\Services\MailService();
            if (!$ms->isConfigured()) return false;

            $nameRaw    = trim($firstName) ?: 'Hallo';
            $nameEsc    = htmlspecialchars($nameRaw, ENT_QUOTES, 'UTF-8');
            $bundleEsc  = htmlspecialchars($bundleName, ENT_QUOTES, 'UTF-8');
            $count      = count($licenses);
            $subject    = "\u{1F389} {$count} Lizenzen \u2014 " . str_replace(["\r","\n"], '', $bundleName);

            $rows = '';
            foreach ($licenses as $l) {
                $pn = htmlspecialchars($l['plugin_name'], ENT_QUOTES, 'UTF-8');
                $pk = htmlspecialchars($l['license_key'], ENT_QUOTES, 'UTF-8');
                $rows .= "<div style='background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:12px;margin:8px 0'>"
                       . "<div style='font-weight:600;font-size:14px;color:#1e293b;margin-bottom:4px'>{$pn}</div>"
                       . "<code style='font-size:14px;color:#1E40AF;font-family:monospace'>{$pk}</code></div>";
            }

            $html = "<!DOCTYPE html><html><body style='margin:0;background:#f4f4f5;font-family:sans-serif;'>"
                . "<table width='100%' style='background:#f4f4f5;padding:32px 16px'><tr><td align='center'>"
                . "<table width='580' style='background:#fff;border-radius:8px;overflow:hidden'>"
                . "<tr><td style='background:#8b5cf6;padding:20px 24px;color:#fff;font-size:20px;font-weight:700'>\u{1F389} {$bundleEsc}</td></tr>"
                . "<tr><td style='padding:32px 24px;font-size:15px;line-height:1.6;color:#475569'>"
                . "<p>Hallo {$nameEsc},</p>"
                . "<p>vielen Dank fuer deinen Bundle-Kauf! Du erh\u00e4ltst <strong>{$count} Lizenzen</strong> in einem Paket:</p>"
                . "<div style='margin:18px 0'>{$rows}</div>"
                . "<p style='font-size:13px;color:#64748b'>Jede Lizenz funktioniert eigenstaendig in WordPress. Plugin installieren \u2192 jeweiligen Key in Settings einfuegen.</p>"
                . "<p style='font-size:13px;color:#64748b'>Fragen? <a href='mailto:support@glulando.de'>support@glulando.de</a></p>"
                . "</td></tr></table></td></tr></table></body></html>";

            return $ms->send($email, $nameRaw, $subject, $html);
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Bundle-Mail-Fehler: " . $e->getMessage());
            return false;
        }
    }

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

            $html = "<!DOCTYPE html><html><body style='margin:0;background:#f4f4f5;font-family:sans-serif;'>"
                . "<table width='100%' style='background:#f4f4f5;padding:32px 16px'><tr><td align='center'>"
                . "<table width='560' style='background:#fff;border-radius:8px;overflow:hidden'>"
                . "<tr><td style='background:#10b981;padding:20px 24px;color:#fff;font-size:20px;font-weight:700'>\u{1F381} 7 Tage gratis</td></tr>"
                . "<tr><td style='padding:32px 24px;font-size:15px;line-height:1.6;color:#475569'>"
                . "<h1 style='margin:0 0 12px;font-size:22px;color:#1e293b'>{$pluginEsc}</h1>"
                . "<div style='background:#f8fafc;border:2px solid #10b981;border-radius:8px;padding:16px;margin:20px 0;text-align:center'>"
                . "<div style='font-size:11px;color:#94a3b8;text-transform:uppercase'>Dein Trial-Key</div>"
                . "<code style='font-size:18px;font-weight:700;color:#1e293b;font-family:monospace'>{$keyEsc}</code></div>"
                . "<p style='background:#fef3c7;border-left:3px solid #f59e0b;padding:10px 14px;font-size:14px;color:#92400e'>"
                . "\u{23F0} <strong>Laeuft ab:</strong> {$expiresFmt}</p>"
                . "<p style='font-size:14px'>Gefaellt es dir? <a href='https://glulando.de/plugin/{$pluginSlug}' style='color:#10b981;font-weight:600'>Jetzt Vollversion sichern \u{2192}</a></p>"
                . "</td></tr></table></td></tr></table></body></html>";

            return $ms->send($email, 'Hallo', $subject, $html);
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Trial-Mail-Fehler: " . $e->getMessage());
            return false;
        }
    }
}
