<?php
/**
 * glulando.de — Affiliate Click Controller v1.0 (LITE Phase 3.4)
 * Klick-Tracking fuer KI-empfohlene DS24-Produkte in Community-Posts/Kommentaren.
 *
 * Flow:
 *   Member klickt Button → GET /api/v1/affiliate/click/{product_id}?source=...&post_id=...
 *   Backend: Lade Produkt → Click loggen → campaign_key generieren → 302 Redirect zu DS24
 *   campaign_key = "gl_{wid}_{post_id|0}_{click_id}"
 *
 * DSGVO:
 *   - IP wird SHA-256 gehasht (nie roh gespeichert) — nur fuer Anti-Spam-Cooldown
 *   - User-Agent auf 255 Zeichen gekuerzt
 *   - Kein Cookie-Tracking
 *
 * Conversion-Tracking (Schritt 6):
 *   DS24-IPN-Webhook liefert campaignkey beim Sale → wir setzen converted=1
 *
 * Public-Endpoint (auch fuer Gaeste, user_id NULL bei nicht eingeloggt).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AffiliateClickController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * GET /api/v1/affiliate/click/{product_id}
     * Query: ?source=autopost|context_reply|manual&post_id=123&comment_id=456
     */
    public function track(array $params = []): void
    {
        $productId = (int)($params['product_id'] ?? 0);
        if ($productId <= 0) { $this->fail('Invalid product'); return; }

        $product = $this->db->queryOne(
            "SELECT id, webapp_id, affiliate_promo_url, active, valid_until
             FROM product_catalog
             WHERE id = ? AND category = 'affiliate' AND source = 'digistore24'",
            [$productId]
        );
        if (!$product || !$product->affiliate_promo_url) { $this->fail('Product not found'); return; }
        if (!(int)$product->active) { $this->fail('Product inactive'); return; }

        // Promo abgelaufen? → trotzdem zum Produkt redirecten, aber nicht tracken
        if (!empty($product->valid_until) && strtotime($product->valid_until) < time()) {
            header('Location: ' . $product->affiliate_promo_url, true, 302);
            exit;
        }

        $source    = in_array($_GET['source'] ?? '', ['autopost','context_reply','manual'])
                     ? $_GET['source'] : 'autopost';
        $postId    = !empty($_GET['post_id'])    ? (int)$_GET['post_id']    : null;
        $commentId = !empty($_GET['comment_id']) ? (int)$_GET['comment_id'] : null;
        $userId    = (int)($GLOBALS['auth_user']->sub ?? 0) ?: null;
        $wid       = (int)$product->webapp_id;

        $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $wid);
        $ua     = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        // Anti-Spam: gleicher IP-Hash + gleiches Produkt in letzten 60s? → kein Doppelklick-Log
        $recent = $this->db->queryOne(
            "SELECT id FROM community_affiliate_clicks
             WHERE webapp_id = ? AND product_id = ? AND ip_hash = ?
                   AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) LIMIT 1",
            [$wid, $productId, $ipHash]
        );
        if ($recent) {
            // Trotzdem redirecten — nur Klick nicht doppelt zaehlen
            $url = $this->buildTrackedUrl($product->affiliate_promo_url, 'gl_' . $wid . '_' . ($postId ?: 0) . '_' . (int)$recent->id);
            header('Location: ' . $url, true, 302);
            exit;
        }

        // Click loggen — campaign_key wird erst nach INSERT mit echter ID gesetzt
        $clickId = $this->db->insert(
            "INSERT INTO community_affiliate_clicks
             (webapp_id, product_id, post_id, comment_id, user_id, source, ip_hash, user_agent, campaign_key)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, '')",
            [$wid, $productId, $postId, $commentId, $userId, $source, $ipHash, $ua]
        );

        $campaignKey = 'gl_' . $wid . '_' . ($postId ?: 0) . '_' . $clickId;
        $this->db->execute(
            "UPDATE community_affiliate_clicks SET campaign_key = ? WHERE id = ?",
            [$campaignKey, $clickId]
        );

        $url = $this->buildTrackedUrl($product->affiliate_promo_url, $campaignKey);
        header('Location: ' . $url, true, 302);
        exit;
    }

    /**
     * GET /api/v1/admin/affiliate-products/{id}/stats
     * Liefert Klicks/Conversions fuer ein Produkt (fuer Step 6 Analytics).
     */
    public function stats(array $params = []): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $productId = (int)($params['id'] ?? 0);
        if ($wid <= 0 || $productId <= 0) { Response::error('Invalid', 400); return; }

        $owner = $this->db->queryOne(
            "SELECT id FROM product_catalog WHERE id = ? AND webapp_id = ?",
            [$productId, $wid]
        );
        if (!$owner) { Response::error('Not found', 404); return; }

        $row = $this->db->queryOne(
            "SELECT
                COUNT(*) AS clicks_total,
                SUM(CASE WHEN created_at > DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS clicks_7d,
                SUM(CASE WHEN created_at > DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS clicks_30d,
                SUM(converted) AS conversions_total,
                COALESCE(SUM(sale_value_eur), 0) AS revenue_eur,
                COALESCE(SUM(sale_commission_eur), 0) AS commission_eur
             FROM community_affiliate_clicks
             WHERE webapp_id = ? AND product_id = ?",
            [$wid, $productId]
        );

        Response::success(['stats' => [
            'clicks_total'     => (int)($row->clicks_total ?? 0),
            'clicks_7d'        => (int)($row->clicks_7d ?? 0),
            'clicks_30d'       => (int)($row->clicks_30d ?? 0),
            'conversions'      => (int)($row->conversions_total ?? 0),
            'revenue_eur'      => (float)($row->revenue_eur ?? 0),
            'commission_eur'   => (float)($row->commission_eur ?? 0),
        ]]);
    }

    /**
     * Haengt campaignkey an DS24-Promolink. Wenn URL bereits Query hat → &, sonst ?.
     */
    private function buildTrackedUrl(string $url, string $key): string
    {
        $sep = (strpos($url, '?') !== false) ? '&' : '?';
        return $url . $sep . 'campaignkey=' . urlencode($key);
    }

    private function fail(string $msg): void
    {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo $msg;
        exit;
    }
}
