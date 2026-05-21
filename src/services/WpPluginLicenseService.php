<?php
/**
 * glulando.de — WP-Plugin License Service v1.8 (21.05.2026)
 *
 * v1.8 (21.05.2026): createTrial() + createSingleLicense() geben jetzt
 *   'email_sent' (bool) im Erfolgs-Result zurueck. Vorher wurde der
 *   Rueckgabewert von sendTrialEmail()/sendLicenseEmail() ignoriert ->
 *   bei Mailjet-Ablehnung (Absender nicht verifiziert, Key-Problem) wurde
 *   die Lizenz als voller Erfolg gemeldet, OHNE dass jemand merkte, dass
 *   keine Mail rausging. Jetzt kann der Aufrufer (Trial-UI/IPN) warnen.
 *   email_sent=true bedeutet: Mailjet hat den Versand akzeptiert (nicht,
 *   dass die Mail im Posteingang landete — Spam/Filter bleibt moeglich).
 * v1.7 (21.05.2026): + Download-Button in License-, Bundle- und Trial-Mail.
 *   - Zeigt lizenzgebundenen .zip-Download-Link (?k=license_key) NUR an,
 *     wenn fuer das Plugin eine zip_path hinterlegt ist.
 *   - Download-Endpoint: GET /api/v1/wp-plugin/download/{id}?k={key}
 * v1.6 (20.05.2026): + Auto-Affiliate-Profil bei License-Create
 *   - getOrCreateProfile() wird nach Onboarding-Schedule aufgerufen
 *   - share_token verfuegbar fuer One-Click Affiliate-Signup
 * v1.5: + Onboarding-Sequence Hook
 * v1.4.1 Bugfix: \u{1F4AC} in double-quoted Segment
 * v1.4: + Support-Space-Link in allen 3 Mail-Varianten
 * v1.3: + Bundle-Support
 * v1.2: + createTrial() + sendTrialEmail()
 * v1.1: htmlspecialchars + Race-Condition-Schutz
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginLicenseService
{
    private const COMMUNITY_BASE_URL = 'https://community.glulando.de';

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function createLicense(int $pluginId, string $email, string $orderId, array $ipnData = []): array
    {
        if ($pluginId <= 0 || $email === '') {
            return ['success' => false, 'error' => 'pluginId/email fehlt'];
        }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, current_version, is_bundle, bundled_plugin_ids,
                    support_space_id, zip_path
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

        $supportLink  = $this->buildSupportLink($plugin->support_space_id ?? null);
        $downloadLink = $this->buildDownloadLink((int)$plugin->id, $plugin->zip_path ?? null, $licenseKey);

        $emailSent = $this->sendLicenseEmail($email, (string)$plugin->name, (string)$plugin->slug,
            $licenseKey, (string)($plugin->current_version ?? '1.0.0'),
            (string)($ipnData['address_first_name'] ?? ''), $supportLink, $downloadLink);

        // v1.5: Onboarding-Sequence schedulen
        try { (new WpPluginOnboardingService())->scheduleSequence((int)$licenseId); }
        catch (\Throwable $e) { error_log("[WpPluginLicense] Onboarding-Schedule-Fehler: " . $e->getMessage()); }

        // v1.6: Auto-Affiliate-Profil anlegen (One-Click Affiliate)
        try { (new WpPluginAffiliateService())->getOrCreateProfile((int)$licenseId, $email); }
        catch (\Throwable $e) { error_log("[WpPluginLicense] Affiliate-Profile-Fehler: " . $e->getMessage()); }

        return ['success' => true, 'license_key' => $licenseKey,
                'license_id' => (int)$licenseId, 'was_new' => true,
                'email_sent' => $emailSent];
    }

    private function createBundleLicenses(object $bundle, array $itemIds, string $email,
                                            string $orderId, array $ipnData): array
    {
        if ($orderId !== '') {
            $existing = $this->db->query(
                "SELECT id, license_key FROM wp_plugin_licenses
                  WHERE ds24_order_id LIKE ? ORDER BY id ASC",
                [$orderId . '-b%']
            );
            if (!empty($existing)) {
                return ['success' => true, 'was_new' => false, 'bundle' => true,
                        'license_keys' => array_map(fn($e) => $e->license_key, $existing),
                        'count' => count($existing)];
            }
        }

        $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
        $items = $this->db->query(
            "SELECT id, slug, name, current_version, support_space_id, zip_path FROM wp_plugins
              WHERE id IN ($placeholders)",
            $itemIds
        );
        if (empty($items)) return ['success' => false, 'error' => 'Bundle-Items nicht gefunden'];

        $userId = null;
        $user = $this->db->queryOne("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]);
        if ($user) $userId = (int)$user->id;

        $plan = mb_substr((string)($ipnData['product_name_intern'] ?? $ipnData['product_name'] ?? 'bundle'), 0, 50);
        $createdLicenses = [];
        $firstLicenseId = null;
        $idx = 0;

        foreach ($items as $item) {
            $idx++;
            $licenseKey = $this->generateUniqueLicenseKey();
            $subOrderId = $orderId !== '' ? ($orderId . '-b' . $idx) : '';

            try {
                $licId = $this->db->insert(
                    "INSERT INTO wp_plugin_licenses
                        (plugin_id, license_key, user_id, customer_email, plan,
                         max_domains, ds24_order_id, status, purchased_at, activated_at)
                     VALUES (?, ?, ?, ?, ?, 1, ?, 'active', NOW(), NOW())",
                    [(int)$item->id, $licenseKey, $userId, $email, $plan, $subOrderId]
                );
                if ($firstLicenseId === null) $firstLicenseId = (int)$licId;
            } catch (\PDOException $e) {
                error_log("[WpPluginLicense] Bundle-Item-DB-Fehler ({$item->slug}): " . $e->getMessage());
                continue;
            }

            $createdLicenses[] = [
                'plugin_name'   => (string)$item->name,
                'plugin_slug'   => (string)$item->slug,
                'license_key'   => $licenseKey,
                'version'       => (string)($item->current_version ?? '1.0.0'),
                'support_link'  => $this->buildSupportLink($item->support_space_id ?? null),
                'download_link' => $this->buildDownloadLink((int)$item->id, $item->zip_path ?? null, $licenseKey),
            ];
        }

        if (empty($createdLicenses)) {
            return ['success' => false, 'error' => 'Keine Lizenz erstellbar'];
        }

        $this->sendBundleEmail($email, (string)$bundle->name, $createdLicenses,
            (string)($ipnData['address_first_name'] ?? ''));

        if ($firstLicenseId) {
            // v1.5: Onboarding-Sequence NUR EINMAL pro Bundle
            try { (new WpPluginOnboardingService())->scheduleSequence($firstLicenseId); }
            catch (\Throwable $e) { error_log("[WpPluginLicense] Onboarding-Schedule-Fehler (Bundle): " . $e->getMessage()); }

            // v1.6: Auto-Affiliate-Profil auf erste Bundle-Item-Lizenz
            try { (new WpPluginAffiliateService())->getOrCreateProfile($firstLicenseId, $email); }
            catch (\Throwable $e) { error_log("[WpPluginLicense] Affiliate-Profile-Fehler (Bundle): " . $e->getMessage()); }
        }

        error_log("[WpPluginLicense] Bundle '{$bundle->slug}' ({$idx} Lizenzen) fuer {$email}");
        return ['success' => true, 'was_new' => true, 'bundle' => true,
                'license_keys' => array_map(fn($l) => $l['license_key'], $createdLicenses),
                'count' => count($createdLicenses)];
    }

    public function createTrial(int $pluginId, string $email): array
    {
        $email = strtolower(trim($email));
        if ($pluginId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Plugin oder Email ungueltig'];
        }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, current_version, is_bundle, support_space_id, zip_path
               FROM wp_plugins WHERE id = ?",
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
        $supportLink  = $this->buildSupportLink($plugin->support_space_id ?? null);
        $downloadLink = $this->buildDownloadLink((int)$plugin->id, $plugin->zip_path ?? null, $licenseKey);

        $emailSent = $this->sendTrialEmail($email, (string)$plugin->name, (string)$plugin->slug,
            $licenseKey, (string)($plugin->current_version ?? '1.0.0'), $expiresAt,
            $supportLink, $downloadLink);

        // Trial bekommt KEINE Onboarding-Sequence und KEIN Affiliate-Profil

        return ['success' => true, 'license_key' => $licenseKey,
                'license_id' => (int)$licenseId, 'expires_at' => $expiresAt,
                'email_sent' => $emailSent];
    }

    public function refundByOrderId(string $orderId): bool
    {
        if ($orderId === '') return false;
        $rows = $this->db->query(
            "SELECT id FROM wp_plugin_licenses
              WHERE ds24_order_id = ? OR ds24_order_id LIKE ?",
            [$orderId, $orderId . '-b%']
        );
        if (empty($rows)) return false;

        $onbSvc = new WpPluginOnboardingService();
        foreach ($rows as $r) {
            $this->db->execute("UPDATE wp_plugin_licenses SET status = 'refunded' WHERE id = ?", [(int)$r->id]);
            try { $onbSvc->cancelSequence((int)$r->id); } catch (\Throwable $e) {}
        }
        error_log("[WpPluginLicense] " . count($rows) . " Lizenz(en) (Order {$orderId}) refunded");
        return true;
    }

    private function buildSupportLink($spaceId): ?string
    {
        if (!$spaceId) return null;
        $spaceId = (int)$spaceId;
        if ($spaceId <= 0) return null;

        $row = $this->db->queryOne(
            "SELECT id FROM community_spaces
              WHERE id = ? AND status = 'active'
                AND (is_archived = 0 OR is_archived IS NULL) LIMIT 1",
            [$spaceId]
        );
        if (!$row) return null;

        return self::COMMUNITY_BASE_URL . '/spaces/' . $spaceId;
    }

    /**
     * v1.7: Lizenzgebundener .zip-Download-Link — nur wenn Datei hinterlegt.
     */
    private function buildDownloadLink(int $pluginId, $zipPath, string $licenseKey): ?string
    {
        if ($pluginId <= 0 || empty($zipPath) || $licenseKey === '') return null;
        return self::COMMUNITY_BASE_URL . '/api/v1/wp-plugin/download/' . $pluginId
             . '?k=' . urlencode($licenseKey);
    }

    private function renderSupportBlock(?string $url): string
    {
        if (!$url) return '';
        $urlEsc = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        return "<div style='background:#eef2ff;border:1px solid #c7d2fe;border-radius:8px;padding:14px;margin:16px 0;text-align:center'>"
             . "<div style='font-size:13px;color:#3730a3;margin-bottom:8px;line-height:1.5'>"
             . "\u{1F4AC} <strong>Fragen?</strong> Stelle sie im exklusiven Plugin-Q&amp;A-Bereich. "
             . "KI-Coach antwortet innerhalb von Minuten."
             . "</div>"
             . "<a href='{$urlEsc}' style='display:inline-block;background:#4f46e5;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:9px 18px;border-radius:6px'>"
             . "Zum Q&amp;A-Bereich \u{2192}</a>"
             . "</div>";
    }

    /**
     * v1.7: Prominenter Download-Button fuer die .zip-Datei.
     */
    private function renderDownloadBlock(?string $url): string
    {
        if (!$url) return '';
        $urlEsc = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        return "<div style='text-align:center;margin:22px 0'>"
             . "<a href='{$urlEsc}' style='display:inline-block;background:#1E40AF;color:#fff;text-decoration:none;font-weight:700;font-size:15px;padding:13px 28px;border-radius:8px'>"
             . "\u{2B07} Plugin herunterladen (.zip)</a>"
             . "<div style='font-size:11px;color:#94a3b8;margin-top:8px'>Direkt-Download \u2014 funktioniert nur mit deiner aktiven Lizenz.</div>"
             . "</div>";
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
                                       string $licenseKey, string $version, string $firstName,
                                       ?string $supportLink = null, ?string $downloadLink = null): bool
    {
        try {
            $ms = new \Glulando\Services\MailService();
            if (!$ms->isConfigured()) return false;

            $nameRaw   = trim($firstName) ?: 'Hallo';
            $nameEsc   = htmlspecialchars($nameRaw, ENT_QUOTES, 'UTF-8');
            $pluginEsc = htmlspecialchars($pluginName, ENT_QUOTES, 'UTF-8');
            $keyEsc    = htmlspecialchars($licenseKey, ENT_QUOTES, 'UTF-8');
            $subject = "\u{1F511} Deine Lizenz fuer " . str_replace(["\r","\n"], '', $pluginName);
            $supportBlock  = $this->renderSupportBlock($supportLink);
            $downloadBlock = $this->renderDownloadBlock($downloadLink);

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
                . $downloadBlock
                . "<p style='font-size:13px;color:#64748b'>WordPress \u2192 Plugins \u2192 Neu hinzufuegen \u2192 Plugin hochladen \u2192 .zip ausw\u00e4hlen. Danach Lizenz-Key in den Plugin-Einstellungen eintragen.</p>"
                . $supportBlock
                . "<p style='font-size:13px;color:#64748b'>Bei technischen Problemen: <a href='mailto:support@glulando.de'>support@glulando.de</a></p>"
                . "</td></tr></table></td></tr></table></body></html>";

            return $ms->send($email, $nameRaw, $subject, $html);
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Mail-Fehler: " . $e->getMessage());
            return false;
        }
    }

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
            $hasAnySupport = false;
            foreach ($licenses as $l) {
                $pn = htmlspecialchars($l['plugin_name'], ENT_QUOTES, 'UTF-8');
                $pk = htmlspecialchars($l['license_key'], ENT_QUOTES, 'UTF-8');
                $supLink = $l['support_link'] ?? null;
                $dlLink  = $l['download_link'] ?? null;
                $linksHtml = '';
                if ($dlLink) {
                    $dlUrlEsc = htmlspecialchars($dlLink, ENT_QUOTES, 'UTF-8');
                    $linksHtml .= "<a href=\"{$dlUrlEsc}\" style=\"font-size:11px;color:#1E40AF;text-decoration:none;font-weight:600;margin-left:10px\">\u{2B07} .zip</a>";
                }
                if ($supLink) {
                    $supUrlEsc = htmlspecialchars($supLink, ENT_QUOTES, 'UTF-8');
                    $linksHtml .= "<a href=\"{$supUrlEsc}\" style=\"font-size:11px;color:#4f46e5;text-decoration:none;margin-left:10px\">\u{1F4AC} Q&amp;A</a>";
                    $hasAnySupport = true;
                }
                $rows .= "<div style='background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:12px;margin:8px 0'>"
                       . "<div style='display:flex;justify-content:space-between;align-items:center;margin-bottom:4px'>"
                       . "<div style='font-weight:600;font-size:14px;color:#1e293b'>{$pn}</div>"
                       . "<div>{$linksHtml}</div></div>"
                       . "<code style='font-size:14px;color:#1E40AF;font-family:monospace'>{$pk}</code></div>";
            }

            $supportHint = $hasAnySupport
                ? "<p style='font-size:13px;color:#64748b;margin-top:14px'>\u{1F4AC} <strong>Fragen?</strong> Jedes Plugin hat einen eigenen Q&amp;A-Bereich \u2014 klicke auf den Link rechts neben dem Plugin-Namen.</p>"
                : '';

            $html = "<!DOCTYPE html><html><body style='margin:0;background:#f4f4f5;font-family:sans-serif;'>"
                . "<table width='100%' style='background:#f4f4f5;padding:32px 16px'><tr><td align='center'>"
                . "<table width='580' style='background:#fff;border-radius:8px;overflow:hidden'>"
                . "<tr><td style='background:#8b5cf6;padding:20px 24px;color:#fff;font-size:20px;font-weight:700'>\u{1F389} {$bundleEsc}</td></tr>"
                . "<tr><td style='padding:32px 24px;font-size:15px;line-height:1.6;color:#475569'>"
                . "<p>Hallo {$nameEsc},</p>"
                . "<p>vielen Dank fuer deinen Bundle-Kauf! Du erh\u00e4ltst <strong>{$count} Lizenzen</strong> \u2014 .zip-Download und Key je Plugin:</p>"
                . "<div style='margin:18px 0'>{$rows}</div>"
                . "<p style='font-size:13px;color:#64748b'>WordPress \u2192 Plugins \u2192 hochladen \u2192 Key eintragen. Jede Lizenz funktioniert eigenstaendig.</p>"
                . $supportHint
                . "<p style='font-size:13px;color:#64748b;margin-top:14px'>Bei technischen Problemen: <a href='mailto:support@glulando.de'>support@glulando.de</a></p>"
                . "</td></tr></table></td></tr></table></body></html>";

            return $ms->send($email, $nameRaw, $subject, $html);
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Bundle-Mail-Fehler: " . $e->getMessage());
            return false;
        }
    }

    private function sendTrialEmail(string $email, string $pluginName, string $pluginSlug,
                                     string $licenseKey, string $version, string $expiresAt,
                                     ?string $supportLink = null, ?string $downloadLink = null): bool
    {
        try {
            $ms = new \Glulando\Services\MailService();
            if (!$ms->isConfigured()) return false;

            $pluginEsc = htmlspecialchars($pluginName, ENT_QUOTES, 'UTF-8');
            $keyEsc    = htmlspecialchars($licenseKey, ENT_QUOTES, 'UTF-8');
            $expiresFmt = date('d.m.Y H:i', strtotime($expiresAt));
            $subject = "\u{1F381} 7-Tage Test gestartet: " . str_replace(["\r","\n"], '', $pluginName);
            $supportBlock  = $this->renderSupportBlock($supportLink);
            $downloadBlock = $this->renderDownloadBlock($downloadLink);

            $html = "<!DOCTYPE html><html><body style='margin:0;background:#f4f4f5;font-family:sans-serif;'>"
                . "<table width='100%' style='background:#f4f4f5;padding:32px 16px'><tr><td align='center'>"
                . "<table width='560' style='background:#fff;border-radius:8px;overflow:hidden'>"
                . "<tr><td style='background:#10b981;padding:20px 24px;color:#fff;font-size:20px;font-weight:700'>\u{1F381} 7 Tage gratis</td></tr>"
                . "<tr><td style='padding:32px 24px;font-size:15px;line-height:1.6;color:#475569'>"
                . "<h1 style='margin:0 0 12px;font-size:22px;color:#1e293b'>{$pluginEsc}</h1>"
                . "<div style='background:#f8fafc;border:2px solid #10b981;border-radius:8px;padding:16px;margin:20px 0;text-align:center'>"
                . "<div style='font-size:11px;color:#94a3b8;text-transform:uppercase'>Dein Trial-Key</div>"
                . "<code style='font-size:18px;font-weight:700;color:#1e293b;font-family:monospace'>{$keyEsc}</code></div>"
                . $downloadBlock
                . "<p style='background:#fef3c7;border-left:3px solid #f59e0b;padding:10px 14px;font-size:14px;color:#92400e'>"
                . "\u{23F0} <strong>Laeuft ab:</strong> {$expiresFmt}</p>"
                . $supportBlock
                . "<p style='font-size:14px'>Gefaellt es dir? <a href='https://glulando.de/plugin/{$pluginSlug}' style='color:#10b981;font-weight:600'>Jetzt Vollversion sichern \u{2192}</a></p>"
                . "</td></tr></table></td></tr></table></body></html>";

            return $ms->send($email, 'Hallo', $subject, $html);
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Trial-Mail-Fehler: " . $e->getMessage());
            return false;
        }
    }
}
