<?php
/**
 * glulando.de — WpPluginAffiliateService v1.0 (20.05.2026)
 *
 * One-Click Affiliate-Onboarding fuer Plugin-Kaeufer.
 *
 * Flow:
 *   1. Bei Plugin-Kauf: getOrCreateProfile($licenseId, $email) -> share_token
 *   2. Day-14-Mail enthaelt CTA-Link: glulando.de/affiliate-signup?t={token}
 *   3. Kaeufer landet auf Public-Page, traegt DS24-ID ein -> activate()
 *   4. Affiliate-Dashboard zeigt Links fuer alle Plugins (30% Provision)
 *
 * DS24-Link-Schema:
 *   https://www.digistore24.com/redir/{product_id}/{ds24_affiliate_id}/
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginAffiliateService
{
    private const TOKEN_LEN = 24;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Profil holen oder anlegen. Wird beim License-Insert automatisch aufgerufen.
     * Idempotent via UNIQUE(license_id).
     */
    public function getOrCreateProfile(int $licenseId, string $email): ?object
    {
        if ($licenseId <= 0 || $email === '') return null;

        $existing = $this->db->queryOne(
            "SELECT * FROM wp_plugin_affiliates WHERE license_id = ? LIMIT 1",
            [$licenseId]
        );
        if ($existing) return $existing;

        $token = $this->generateUniqueToken();
        try {
            $this->db->insert(
                "INSERT INTO wp_plugin_affiliates (license_id, customer_email, share_token)
                 VALUES (?, ?, ?)",
                [$licenseId, $email, $token]
            );
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                // Race-Condition: doppeltes Insert
                return $this->db->queryOne(
                    "SELECT * FROM wp_plugin_affiliates WHERE license_id = ?",
                    [$licenseId]
                );
            }
            error_log("[WpPluginAffiliate] Insert-Fehler: " . $e->getMessage());
            return null;
        }
        return $this->db->queryOne("SELECT * FROM wp_plugin_affiliates WHERE license_id = ?", [$licenseId]);
    }

    public function getByToken(string $token): ?object
    {
        $token = trim($token);
        if ($token === '' || strlen($token) !== self::TOKEN_LEN) return null;
        return $this->db->queryOne(
            "SELECT * FROM wp_plugin_affiliates WHERE share_token = ? LIMIT 1",
            [$token]
        );
    }

    /**
     * DS24-Affiliate-ID hinterlegen + activated_at setzen.
     */
    public function activate(string $token, string $ds24Id): array
    {
        $ds24Id = trim($ds24Id);
        if (!preg_match('/^[a-zA-Z0-9_\-]{2,30}$/', $ds24Id)) {
            return ['success' => false, 'error' => 'DS24-ID ungueltig (2-30 Zeichen, a-z, 0-9, _, -)'];
        }

        $profile = $this->getByToken($token);
        if (!$profile) return ['success' => false, 'error' => 'Token ungueltig'];

        $this->db->execute(
            "UPDATE wp_plugin_affiliates
                SET ds24_affiliate_id = ?, activated_at = COALESCE(activated_at, NOW())
              WHERE id = ?",
            [$ds24Id, (int)$profile->id]
        );
        return ['success' => true, 'message' => 'Affiliate aktiviert'];
    }

    /**
     * Alle aktiven Plugins als Affiliate-Links rendern.
     */
    public function buildShareLinks(string $ds24Id): array
    {
        $plugins = $this->db->query(
            "SELECT id, slug, name, ds24_product_id, cover_url
               FROM wp_plugins
              WHERE status = 'active'
                AND ds24_product_id IS NOT NULL
                AND ds24_product_id != ''
           ORDER BY is_bundle DESC, name ASC"
        );
        return array_map(fn($p) => [
            'id'             => (int)$p->id,
            'slug'           => $p->slug,
            'name'           => $p->name,
            'cover_url'      => $p->cover_url,
            'affiliate_link' => $this->buildDs24Link((string)$p->ds24_product_id, $ds24Id),
        ], $plugins);
    }

    private function buildDs24Link(string $productId, string $ds24Id): string
    {
        return 'https://www.digistore24.com/redir/'
             . urlencode($productId) . '/'
             . urlencode($ds24Id) . '/';
    }

    private function generateUniqueToken(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $token = bin2hex(random_bytes(12)); // 24 chars
            $exists = $this->db->queryOne(
                "SELECT id FROM wp_plugin_affiliates WHERE share_token = ?",
                [$token]
            );
            if (!$exists) return $token;
        }
        // Fallback
        return substr(hash('sha256', uniqid('', true) . random_bytes(16)), 0, self::TOKEN_LEN);
    }
}
