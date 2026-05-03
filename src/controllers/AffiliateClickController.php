<?php
/**
 * glulando.de — Affiliate Click Controller v1.1 (LITE Phase 3.4)
 * v1.1: + feedMeta() Endpoint — liefert Post/Comment → Affiliate-Map fuer
 *        Frontend-Renderer ohne Eingriff in PostController/CommentController.
 * v1.0: Klick-Tracking + Stats.
 *
 * Endpoints:
 *   GET  /api/v1/affiliate/click/{product_id}   — public, Click-Track + 302 Redirect
 *   GET  /api/v1/community/affiliate-feed-meta  — auth, Map fuer Renderer
 *   GET  /api/v1/admin/affiliate-products/{id}/stats — admin, Analytics
 *
 * DSGVO:
 *   - IP wird SHA-256 gehasht (nie roh) — nur fuer Anti-Spam-Cooldown
 *   - User-Agent auf 255 Zeichen gekuerzt
 *   - Kein Cookie-Tracking
 *
 * Conversion-Tracking (Schritt 6):
 *   DS24-IPN-Webhook liefert campaignkey beim Sale → wir setzen converted=1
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
            $url = $this->buildTrackedUrl($product->affiliate_promo_url, 'gl_' . $wid . '_' . ($postId ?: 0) . '_' . (int)$recent->id);
            header('Location: ' . $url, true, 302);
            exit;
        }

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
     * v1.1: GET /api/v1/community/affiliate-feed-meta
     * Liefert dem Frontend-Renderer eine kompakte Map:
     *   { posts: { 789: {...}, ... }, comments: { 1234: {...}, ... } }
     * Frontend (community-affiliate-button.js) injiziert dann CTA-Buttons
     * unter Posts/Comments mit data-post-id / data-comment-id.
     *
     * Webapp-Resolution via $GLOBALS['webapp_id'] (Subdomain-Middleware).
     */
    public function feedMeta(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Auth', 401); return; }

        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) {
            $row = $this->db->queryOne(
                "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
                 WHERE u.id = ? AND w.status = 'active' LIMIT 1",
                [$user->sub]
            );
            $wid = $row ? (int)$row->id : 0;
        }
        if (!$wid) { Response::success(['posts' => (object)[], 'comments' => (object)[]]); return; }

        // Alle aktiven Affiliate-Produkte cachen (max 100 — realistisch viel weniger)
        $products = [];
        $rows = $this->db->query(
            "SELECT id, name, image_url, price_eur, valid_until, affiliate_promo_url
             FROM product_catalog
             WHERE webapp_id = ? AND category = 'affiliate' AND source = 'digistore24' AND active = 1
             LIMIT 100",
            [$wid]
        );
        foreach ($rows as $p) $products[(int)$p->id] = $p;
        if (empty($products)) { Response::success(['posts' => (object)[], 'comments' => (object)[]]); return; }

        // Posts mit metadata.affiliate_product_id (letzte 30 Tage, max 200)
        $postsMap = [];
        $postRows = $this->db->query(
            "SELECT id, metadata FROM posts
             WHERE webapp_id = ? AND metadata LIKE '%affiliate_product_id%'
                   AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             ORDER BY created_at DESC LIMIT 200",
            [$wid]
        );
        foreach ($postRows as $p) {
            $meta = json_decode($p->metadata ?? 'null', true);
            if (!is_array($meta) || empty($meta['affiliate_product_id'])) continue;
            $pid = (int)$meta['affiliate_product_id'];
            if (!isset($products[$pid])) continue;
            $prod = $products[$pid];
            $postsMap[(int)$p->id] = [
                'product_id'   => $pid,
                'name'         => $prod->name,
                'image_url'    => $prod->image_url,
                'price_eur'    => (float)($prod->price_eur ?? 0),
                'valid_until'  => $prod->valid_until,
                'button_label' => $meta['affiliate_button_label'] ?? null,
            ];
        }

        // Comments aus contextual_affiliate_log (letzte 30 Tage, max 200)
        $commentsMap = [];
        $logRows = $this->db->query(
            "SELECT comment_id, product_id FROM contextual_affiliate_log
             WHERE webapp_id = ? AND comment_id IS NOT NULL
                   AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             ORDER BY created_at DESC LIMIT 200",
            [$wid]
        );
        foreach ($logRows as $l) {
            $pid = (int)$l->product_id;
            if (!isset($products[$pid])) continue;
            $prod = $products[$pid];
            $commentsMap[(int)$l->comment_id] = [
                'product_id'  => $pid,
                'name'        => $prod->name,
                'image_url'   => $prod->image_url,
                'price_eur'   => (float)($prod->price_eur ?? 0),
                'valid_until' => $prod->valid_until,
            ];
        }

        Response::success([
            'posts'    => empty($postsMap)    ? (object)[] : $postsMap,
            'comments' => empty($commentsMap) ? (object)[] : $commentsMap,
        ]);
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
