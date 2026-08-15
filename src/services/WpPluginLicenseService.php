<?php
/**
 * glulando.de — WP-Plugin License Service v2.2 (15.08.2026)
 *
 * v2.2 (15.08.2026) FIX: enrollLinkedCourse() beruecksichtigt jetzt den
 *   Preview-Scope (Anfuettern). Bisher galt: existiert bereits ein aktives
 *   Enrollment -> return false. Seit course_enrollments.scope existiert, kann
 *   dieses Enrollment aber ein blosser "Einblick" sein (Willkommensgeschenk
 *   vom Typ preview_{courseId}, nur die Vorschau-Lektionen). Ein Plugin-
 *   Kaeufer, der denselben Kurs vorher geschenkt bekommen hatte, waere damit
 *   trotz Kauf auf den Gratis-Lektionen haengen geblieben. Jetzt wird ein
 *   preview-Enrollment auf scope='full' + source='wp_plugin' hochgestuft;
 *   ein bestehender Vollzugang bleibt unveraendert (weiterhin idempotent).
 *   Der INSERT setzt scope='full' explizit. Nur diese eine Methode wurde
 *   geaendert — Lizenzschluessel, Mails und alle uebrigen Pfade sind
 *   unveraendert.
 * v2.1 (06.08.2026): + Bonus-Kurs-Block in License- und Bundle-Mail.
 * v2.0 (12.06.2026): + Auto-Enrollment in den verknuepften Videokurs.
 *   Wenn ein Plugin via linked_course_id auf einen publizierten Kurs
 *   verweist, bekommt der Kaeufer beim Lizenz-Anlegen automatisch ein
 *   course_enrollment (source='wp_plugin', status='active') — ABER nur,
 *   wenn der User-Account zu diesem Zeitpunkt schon existiert (user_id).
 *   Im DOI-Flow holt der EmailVerifyController das Enrollment nach.
 * v1.9 (21.05.2026): FIX Umlaute/Sonderzeichen in allen Mail-Texten.
 * v1.8 (21.05.2026): createTrial()/createSingleLicense() liefern 'email_sent'.
 * v1.7 (21.05.2026): + Download-Button in License-, Bundle- und Trial-Mail.
 * v1.6 (20.05.2026): + Auto-Affiliate-Profil bei License-Create.
 * v1.5: + Onboarding-Sequence Hook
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

        // v2.0: Auto-Enrollment in verknuepften Kurs (nur wenn User schon da).
        if ($userId) {
            try { $this->enrollLinkedCourse((int)$plugin->id, $userId); }
            catch (\Throwable $e) { error_log("[WpPluginLicense] Auto-Enroll-Fehler: " . $e->getMessage()); }
        }

        $supportLink  = $this->buildSupportLink($plugin->support_space_id ?? null);
        $downloadLink = $this->buildDownloadLink((int)$plugin->id, $plugin->zip_path ?? null, $licenseKey);
        // v2.1: Bonus-Kurs-Hinweis (leer wenn kein verknuepfter Kurs).
        $courseBlock  = $this->renderCourseBlock([(int)$plugin->id]);

        $emailSent = $this->sendLicenseEmail($email, (string)$plugin->name, (string)$plugin->slug,
            $licenseKey, (string)($plugin->current_version ?? '1.0.0'),
            (string)($ipnData['address_first_name'] ?? ''), $supportLink, $downloadLink, $courseBlock);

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
        $createdPluginIds = [];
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

            // v2.0: Auto-Enrollment je Bundle-Item (nur wenn User schon da).
            if ($userId) {
                try { $this->enrollLinkedCourse((int)$item->id, $userId); }
                catch (\Throwable $e) { error_log("[WpPluginLicense] Bundle-Auto-Enroll-Fehler ({$item->slug}): " . $e->getMessage()); }
            }

            $createdPluginIds[] = (int)$item->id;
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

        // v2.1: Bonus-Kurse ueber alle tatsaechlich lizenzierten Bundle-Items.
        $courseBlock = $this->renderCourseBlock($createdPluginIds);

        $this->sendBundleEmail($email, (string)$bundle->name, $createdLicenses,
            (string)($ipnData['address_first_name'] ?? ''), $courseBlock);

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

    /**
     * v2.0: Legt fuer einen User ein course_enrollment des via
     * wp_plugins.linked_course_id verknuepften Kurses an — idempotent.
     *
     * v2.2: + Preview-Scope. Ein bestehendes Enrollment mit scope='preview'
     * ist KEIN Vollzugang, sondern der "Einblick" aus dem Referral-
     * Willkommensgeschenk. Wer das Plugin kauft, hat den Kurs bezahlt und
     * muss ihn komplett bekommen — deshalb wird in diesem Fall auf
     * scope='full' hochgestuft statt still zurueckzukehren. Ein vorhandener
     * Vollzugang bleibt unangetastet.
     *
     * Bedingungen: Plugin hat linked_course_id, Kurs ist published.
     * Wird von zwei Pfaden geteilt: Lizenz-Kauf (User existiert schon) und
     * EmailVerifyController (DOI-Flow, User entsteht erst nach Kauf).
     *
     * @return bool true wenn ein NEUES Enrollment angelegt wurde.
     */
    public function enrollLinkedCourse(int $pluginId, int $userId): bool
    {
        if ($pluginId <= 0 || $userId <= 0) return false;

        $course = $this->db->queryOne(
            "SELECT c.id, c.webapp_id
               FROM wp_plugins p
               JOIN courses c ON c.id = p.linked_course_id
              WHERE p.id = ?
                AND p.linked_course_id IS NOT NULL
                AND c.status = 'published'
              LIMIT 1",
            [$pluginId]
        );
        if (!$course) return false;

        $courseId = (int)$course->id;
        $webappId = (int)$course->webapp_id;

        $existing = $this->db->queryOne(
            "SELECT id, scope FROM course_enrollments
              WHERE course_id = ? AND user_id = ? AND status = 'active'
              LIMIT 1",
            [$courseId, $userId]
        );
        if ($existing) {
            // v2.2: Nur ein Einblick vorhanden -> auf Vollzugang hochstufen.
            if ((string)($existing->scope ?? 'full') === 'preview') {
                try {
                    $this->db->execute(
                        "UPDATE course_enrollments
                            SET scope = 'full', source = 'wp_plugin'
                          WHERE id = ?",
                        [(int)$existing->id]
                    );
                    error_log("[WpPluginLicense] Preview -> Vollzugang: User {$userId} -> Kurs {$courseId} (Plugin {$pluginId})");
                } catch (\Throwable $e) {
                    error_log("[WpPluginLicense] Scope-Upgrade-Fehler (User {$userId}, Kurs {$courseId}): " . $e->getMessage());
                }
            }
            return false; // kein NEUES Enrollment -> idempotent
        }

        try {
            $this->db->insert(
                "INSERT INTO course_enrollments
                    (user_id, course_id, webapp_id, source, scope, status, enrolled_at, created_at)
                 VALUES (?, ?, ?, 'wp_plugin', 'full', 'active', NOW(), NOW())",
                [$userId, $courseId, $webappId]
            );
            error_log("[WpPluginLicense] Auto-Enroll: User {$userId} -> Kurs {$courseId} (Plugin {$pluginId})");
            return true;
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Enroll-Insert-Fehler (User {$userId}, Kurs {$courseId}): " . $e->getMessage());
            return false;
        }
    }

    /**
     * v2.1: HTML-Block "Bonus-Videokurs inklusive" fuer die Kauf-Mails.
     *
     * Liefert '' wenn keines der uebergebenen Plugins einen publizierten
     * Kurs verknuepft hat. Fail-silent bei DB-Fehler -> Mail geht dann
     * unveraendert raus. Link zeigt auf den Player, identisch zu
     * WpPluginMemberController (/courses/{slug}/learn).
     *
     * @param int[] $pluginIds
     */
    private function renderCourseBlock(array $pluginIds): string
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $pluginIds))));
        if (empty($ids)) return '';

        try {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $rows = $this->db->query(
                "SELECT DISTINCT c.id, c.slug, c.title
                   FROM wp_plugins p
                   JOIN courses c ON c.id = p.linked_course_id
                  WHERE p.id IN ($ph)
                    AND p.linked_course_id IS NOT NULL
                    AND c.status = 'published'",
                $ids
            );
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Kurs-Block-Fehler: " . $e->getMessage());
            return '';
        }
        if (empty($rows)) return '';

        $items = '';
        foreach ($rows as $r) {
            $titleEsc = htmlspecialchars((string)$r->title, ENT_QUOTES, 'UTF-8');
            $url      = self::COMMUNITY_BASE_URL . '/courses/' . rawurlencode((string)$r->slug) . '/learn';
            $urlEsc   = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            $items .= "<div style='margin:12px 0 0'>"
                    . "<div style='font-weight:600;font-size:14px;color:#1e293b;margin-bottom:8px'>{$titleEsc}</div>"
                    . "<a href='{$urlEsc}' style='display:inline-block;background:#7e22ce;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:10px 20px;border-radius:6px'>"
                    . "Kurs starten \u{2192}</a>"
                    . "</div>";
        }

        $headline = count($rows) > 1 ? 'Bonus-Videokurse inklusive' : 'Bonus-Videokurs inklusive';

        return "<div style='background:#faf5ff;border:1px solid #d8b4fe;border-radius:8px;padding:16px;margin:20px 0;text-align:center'>"
             . "<div style='font-size:13px;font-weight:700;color:#7e22ce'>\u{1F393} {$headline}</div>"
             . "<div style='font-size:12.5px;color:#7e22ce;line-height:1.5;margin-top:4px'>"
             . "Bereits f\u{00fc}r dich freigeschaltet \u{2014} du findest ihn jederzeit unter \u{201E}Meine Plugins\u{201C}."
             . "</div>"
             . $items
             . "</div>";
    }

    public function createTrial(int $pluginId, string $email): array
    {
        $email = strtolower(trim($email));
        if ($pluginId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Plugin oder Email ungueltig'];
        }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, current_version, is_bundle, support_space_id,
                    zip_path, ds24_product_id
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
        $upgradeUrl   = $this->buildUpgradeUrl($plugin->ds24_product_id ?? null, (string)$plugin->slug);

        $emailSent = $this->sendTrialEmail($email, (string)$plugin->name, (string)$plugin->slug,
            $licenseKey, (string)($plugin->current_version ?? '1.0.0'), $expiresAt,
            $supportLink, $downloadLink, $upgradeUrl);

        // Trial bekommt KEINE Onboarding-Sequence und KEIN Affiliate-Profil
        // und KEIN Kurs-Enrollment (nur Vollkauf schaltet den Bonus-Kurs frei).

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

    /**
     * v1.9: Upgrade-/Vollversion-Link. Bevorzugt den DS24-Checkout des Plugins
     *       (digistore24.com/product/{id}), Fallback auf die Plugin-Landingpage.
     */
    private function buildUpgradeUrl(?string $ds24ProductId, string $slug): string
    {
        $pid = trim((string)($ds24ProductId ?? ''));
        if ($pid !== '') {
            return 'https://www.digistore24.com/product/' . rawurlencode($pid);
        }
        return 'https://glulando.de/plugin/' . rawurlencode($slug);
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
             . "<div style='font-size:11px;color:#94a3b8;margin-top:8px'>Direkt-Download \u{2014} funktioniert nur mit deiner aktiven Lizenz.</div>"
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
                                       ?string $supportLink = null, ?string $downloadLink = null,
                                       string $courseBlock = ''): bool
    {
        try {
            $ms = new \Glulando\Services\MailService();
            if (!$ms->isConfigured()) return false;

            $nameRaw   = trim($firstName) ?: 'Hallo';
            $nameEsc   = htmlspecialchars($nameRaw, ENT_QUOTES, 'UTF-8');
            $pluginEsc = htmlspecialchars($pluginName, ENT_QUOTES, 'UTF-8');
            $keyEsc    = htmlspecialchars($licenseKey, ENT_QUOTES, 'UTF-8');
            $subject = "\u{1F511} Deine Lizenz f\u{00fc}r " . str_replace(["\r","\n"], '', $pluginName);
            $supportBlock  = $this->renderSupportBlock($supportLink);
            $downloadBlock = $this->renderDownloadBlock($downloadLink);

            $html = "<!DOCTYPE html><html><body style='margin:0;background:#f4f4f5;font-family:sans-serif;'>"
                . "<table width='100%' style='background:#f4f4f5;padding:32px 16px'><tr><td align='center'>"
                . "<table width='560' style='background:#fff;border-radius:8px;overflow:hidden'>"
                . "<tr><td style='background:#1E40AF;padding:20px 24px;color:#fff;font-size:20px;font-weight:700'>glulando</td></tr>"
                . "<tr><td style='padding:32px 24px;font-size:15px;line-height:1.6;color:#475569'>"
                . "<h1 style='margin:0 0 16px;font-size:22px;color:#1e293b'>{$pluginEsc}</h1>"
                . "<p>Hallo {$nameEsc}, vielen Dank f\u{00fc}r deinen Kauf!</p>"
                . "<div style='background:#f8fafc;border:2px solid #1E40AF;border-radius:8px;padding:16px;margin:20px 0;text-align:center'>"
                . "<div style='font-size:11px;color:#94a3b8;text-transform:uppercase'>Dein Lizenz-Key</div>"
                . "<code style='font-size:18px;font-weight:700;color:#1e293b;font-family:monospace'>{$keyEsc}</code></div>"
                . $downloadBlock
                . "<p style='font-size:13px;color:#64748b'>WordPress \u{2192} Plugins \u{2192} Neu hinzuf\u{00fc}gen \u{2192} Plugin hochladen \u{2192} .zip ausw\u{00e4}hlen. Danach Lizenz-Key in den Plugin-Einstellungen eintragen.</p>"
                . $courseBlock
                . $supportBlock
                . "<p style='font-size:13px;color:#64748b'>Bei technischen Problemen: <a href='mailto:support@glulando.de'>support@glulando.de</a></p>"
                . "</td></tr></table></td></tr></table></body></html>";

            return $ms->send($email, $nameRaw, $subject, $html);
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Mail-Fehler: " . $e->getMessage());
            return false;
        }
    }

    private function sendBundleEmail(string $email, string $bundleName, array $licenses,
                                      string $firstName, string $courseBlock = ''): bool
    {
        try {
            $ms = new \Glulando\Services\MailService();
            if (!$ms->isConfigured()) return false;

            $nameRaw    = trim($firstName) ?: 'Hallo';
            $nameEsc    = htmlspecialchars($nameRaw, ENT_QUOTES, 'UTF-8');
            $bundleEsc  = htmlspecialchars($bundleName, ENT_QUOTES, 'UTF-8');
            $count      = count($licenses);
            $subject    = "\u{1F389} {$count} Lizenzen \u{2014} " . str_replace(["\r","\n"], '', $bundleName);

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
                ? "<p style='font-size:13px;color:#64748b;margin-top:14px'>\u{1F4AC} <strong>Fragen?</strong> Jedes Plugin hat einen eigenen Q&amp;A-Bereich \u{2014} klicke auf den Link rechts neben dem Plugin-Namen.</p>"
                : '';

            $html = "<!DOCTYPE html><html><body style='margin:0;background:#f4f4f5;font-family:sans-serif;'>"
                . "<table width='100%' style='background:#f4f4f5;padding:32px 16px'><tr><td align='center'>"
                . "<table width='580' style='background:#fff;border-radius:8px;overflow:hidden'>"
                . "<tr><td style='background:#8b5cf6;padding:20px 24px;color:#fff;font-size:20px;font-weight:700'>\u{1F389} {$bundleEsc}</td></tr>"
                . "<tr><td style='padding:32px 24px;font-size:15px;line-height:1.6;color:#475569'>"
                . "<p>Hallo {$nameEsc},</p>"
                . "<p>vielen Dank f\u{00fc}r deinen Bundle-Kauf! Du erh\u{00e4}ltst <strong>{$count} Lizenzen</strong> \u{2014} .zip-Download und Key je Plugin:</p>"
                . "<div style='margin:18px 0'>{$rows}</div>"
                . "<p style='font-size:13px;color:#64748b'>WordPress \u{2192} Plugins \u{2192} hochladen \u{2192} Key eintragen. Jede Lizenz funktioniert eigenst\u{00e4}ndig.</p>"
                . $courseBlock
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
                                     ?string $supportLink = null, ?string $downloadLink = null,
                                     ?string $upgradeUrl = null): bool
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

            $upgrade    = $upgradeUrl ?: ('https://glulando.de/plugin/' . $pluginSlug);
            $upgradeEsc = htmlspecialchars($upgrade, ENT_QUOTES, 'UTF-8');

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
                . "\u{23F0} <strong>L\u{00e4}uft ab:</strong> {$expiresFmt}</p>"
                . $supportBlock
                . "<p style='font-size:14px'>Gef\u{00e4}llt es dir? <a href='{$upgradeEsc}' style='color:#10b981;font-weight:600'>Jetzt Vollversion sichern \u{2192}</a></p>"
                . "</td></tr></table></td></tr></table></body></html>";

            return $ms->send($email, 'Hallo', $subject, $html);
        } catch (\Throwable $e) {
            error_log("[WpPluginLicense] Trial-Mail-Fehler: " . $e->getMessage());
            return false;
        }
    }
}
