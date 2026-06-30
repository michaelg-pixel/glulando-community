<?php
/**
 * glulando.de — Affiliate Click Controller v1.5 (LITE Phase 3.6)
 * v1.5: + trackAuthClick() — authentifizierter JSON-Track fuer eingeloggte
 *        Member. Liefert die finale Redirect-URL als JSON zurueck (kein 302),
 *        damit das Frontend per fetch tracken und DANACH window.open() machen
 *        kann. Dadurch wird user_id zuverlaessig erfasst (autopost-Klicks waren
 *        bisher anonym, weil der public GET-Redirect kein Auth-Token traegt).
 *        Gleiche Track-Logik wie track() (Cooldown, campaign_key, Ds24-Tagger),
 *        nur ohne Header-Redirect. Route ist auth-gated.
 * v1.4: + Amazon. track() und feedMeta() beruecksichtigen jetzt
 *        source IN ('digistore24','amazon'), sonst wuerden Amazon-Klicks 404
 *        liefern und Amazon-Buttons nie gerendert. feedMeta() gibt zusaetzlich
 *        die source jedes Produkts ans Frontend (fuer den Amazon-Pflichthinweis
 *        am CTA-Button). Der Ds24VendorLinkTagger ist Amazon-sicher: er bearbeitet
 *        ausschliesslich digistore24.com/redir/-Links, Amazon-URLs bleiben 1:1.
 * v1.3: + Ds24VendorLinkTagger im track()-Redirect. Bei eigenen DS24-Produkten
 *        wird die DS24-Affiliate-ID des WERBERS (Member-wirbt-Member) in den
 *        redir-Link gesetzt, damit der Werber 10% Provision von DS24 erhaelt.
 *        Greift fuer ALLE drei Redirect-Pfade (abgelaufen / Cooldown / normal),
 *        da der Tagger einmal direkt nach dem Produkt-Load angewandt wird.
 *        userId/wid dafuer nach oben gezogen. Fremdprodukte bleiben unveraendert.
 * v1.2: + statsOverview() Bulk-Endpoint fuer Inline-Mini-Stats auf Affiliate-
 *        Products-Page (Klicks 7T pro Produkt, 1 Query).
 *      + stats($id) erweitert um sparkline (30T daily) + top_posts/top_comments
 *        fuer Detail-Modal.
 * v1.1: + feedMeta() Endpoint fuer Frontend-Renderer.
 * v1.0: Klick-Tracking + Stats.
 *
 * Endpoints:
 *   GET  /api/v1/affiliate/click/{product_id}             — public, Track + Redirect
 *   POST /api/v1/community/affiliate/track                — auth, Track + JSON-URL
 *   GET  /api/v1/community/affiliate-feed-meta            — auth, Feed-Map
 *   GET  /api/v1/admin/affiliate-products/stats-overview  — admin, Bulk-Stats
 *   GET  /api/v1/admin/affiliate-products/{id}/stats      — admin, Detail-Stats
 *
 * DSGVO:
 *   - IP wird SHA-256 gehasht (nie roh) — nur fuer Anti-Spam-Cooldown
 *   - User-Agent auf 255 Zeichen gekuerzt
 *   - Kein Cookie-Tracking
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\Ds24VendorLinkTagger;

class AffiliateClickController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function track(array $params = []): void
    {
        $productId = (int)($params['product_id'] ?? 0);
        if ($productId <= 0) { $this->fail('Invalid product'); return; }

        $product = $this->db->queryOne(
            "SELECT id, webapp_id, affiliate_promo_url, active, valid_until
             FROM product_catalog
             WHERE id = ? AND category = 'affiliate' AND source IN ('digistore24','amazon')",
            [$productId]
        );
        if (!$product || !$product->affiliate_promo_url) { $this->fail('Product not found'); return; }
        if (!(int)$product->active) { $this->fail('Product inactive'); return; }

        $userId    = (int)($GLOBALS['auth_user']->sub ?? 0) ?: null;
        $wid       = (int)$product->webapp_id;

        // v1.3: Werber-Affiliate-ID in EIGENE DS24-Produktlinks setzen (Member-
        // wirbt-Member -> 10% Provision via DS24). Best-effort, Fremdprodukte
        // bleiben unveraendert. Einmal angewandt -> wirkt fuer alle Redirects.
        // v1.4: Amazon-sicher — Tagger bearbeitet nur digistore24.com/redir/-Links.
        $promoUrl = Ds24VendorLinkTagger::tag((string)$product->affiliate_promo_url, $userId, $wid);

        if (!empty($product->valid_until) && strtotime($product->valid_until) < time()) {
            header('Location: ' . $promoUrl, true, 302);
            exit;
        }

        $source    = in_array($_GET['source'] ?? '', ['autopost','context_reply','manual'])
                     ? $_GET['source'] : 'autopost';
        $postId    = !empty($_GET['post_id'])    ? (int)$_GET['post_id']    : null;
        $commentId = !empty($_GET['comment_id']) ? (int)$_GET['comment_id'] : null;

        $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $wid);
        $ua     = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        $recent = $this->db->queryOne(
            "SELECT id FROM community_affiliate_clicks
             WHERE webapp_id = ? AND product_id = ? AND ip_hash = ?
                   AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) LIMIT 1",
            [$wid, $productId, $ipHash]
        );
        if ($recent) {
            $url = $this->buildTrackedUrl($promoUrl, 'gl_' . $wid . '_' . ($postId ?: 0) . '_' . (int)$recent->id);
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

        $url = $this->buildTrackedUrl($promoUrl, $campaignKey);
        header('Location: ' . $url, true, 302);
        exit;
    }

    /**
     * v1.5: POST /api/v1/community/affiliate/track
     * Authentifizierter Track fuer eingeloggte Member. Schreibt den Klick MIT
     * user_id (aus AuthMiddleware) und gibt die finale Redirect-URL als JSON
     * zurueck. Das Frontend ruft danach window.open(url) auf.
     * Body: { product_id:int, source?:string, post_id?:int, comment_id?:int }
     */
    public function trackAuthClick(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $userId = (int)($user->sub ?? 0) ?: null;

        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $productId = (int)($d['product_id'] ?? 0);
        if ($productId <= 0) { Response::error('Invalid product', 422); return; }

        $product = $this->db->queryOne(
            "SELECT id, webapp_id, affiliate_promo_url, active, valid_until
             FROM product_catalog
             WHERE id = ? AND category = 'affiliate' AND source IN ('digistore24','amazon')",
            [$productId]
        );
        if (!$product || !$product->affiliate_promo_url) { Response::error('Product not found', 404); return; }
        if (!(int)$product->active) { Response::error('Product inactive', 410); return; }

        $wid = (int)$product->webapp_id;
        $promoUrl = Ds24VendorLinkTagger::tag((string)$product->affiliate_promo_url, $userId, $wid);

        // Abgelaufen -> direkt finale URL, kein Tracking-Insert.
        if (!empty($product->valid_until) && strtotime($product->valid_until) < time()) {
            Response::success(['url' => $promoUrl]);
            return;
        }

        $source    = in_array($d['source'] ?? '', ['autopost','context_reply','manual'], true)
                     ? $d['source'] : 'autopost';
        $postId    = !empty($d['post_id'])    ? (int)$d['post_id']    : null;
        $commentId = !empty($d['comment_id']) ? (int)$d['comment_id'] : null;

        $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $wid);
        $ua     = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        // Cooldown: gleiche IP+Produkt in 60s -> kein neuer Insert, vorhandenen key nutzen.
        $recent = $this->db->queryOne(
            "SELECT id FROM community_affiliate_clicks
             WHERE webapp_id = ? AND product_id = ? AND ip_hash = ?
                   AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) LIMIT 1",
            [$wid, $productId, $ipHash]
        );
        if ($recent) {
            $url = $this->buildTrackedUrl($promoUrl, 'gl_' . $wid . '_' . ($postId ?: 0) . '_' . (int)$recent->id);
            Response::success(['url' => $url]);
            return;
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

        $url = $this->buildTrackedUrl($promoUrl, $campaignKey);
        Response::success(['url' => $url]);
    }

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

        $products = [];
        $rows = $this->db->query(
            "SELECT id, name, image_url, price_eur, valid_until, affiliate_promo_url, source
             FROM product_catalog
             WHERE webapp_id = ? AND category = 'affiliate' AND source IN ('digistore24','amazon') AND active = 1
             LIMIT 100",
            [$wid]
        );
        foreach ($rows as $p) $products[(int)$p->id] = $p;
        if (empty($products)) { Response::success(['posts' => (object)[], 'comments' => (object)[]]); return; }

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
                'source'       => $prod->source,
                'button_label' => $meta['affiliate_button_label'] ?? null,
            ];
        }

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
                'source'      => $prod->source,
            ];
        }

        Response::success([
            'posts'    => empty($postsMap)    ? (object)[] : $postsMap,
            'comments' => empty($commentsMap) ? (object)[] : $commentsMap,
        ]);
    }

    /**
     * v1.2: GET /api/v1/admin/affiliate-products/stats-overview
     * Bulk-Stats fuer alle aktiven Affiliate-Produkte (1 Query, gruppiert).
     * Wird beim Page-Load von /admin/affiliate-products geladen → Mini-Inline-Stats.
     */
    public function statsOverview(array $params = []): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Webapp-Kontext fehlt', 400); return; }

        $rows = $this->db->query(
            "SELECT product_id,
                    COUNT(*) AS clicks_total,
                    SUM(CASE WHEN created_at > DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS clicks_7d,
                    SUM(CASE WHEN created_at > DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS clicks_30d,
                    SUM(converted) AS conversions,
                    COALESCE(SUM(sale_value_eur), 0) AS revenue_eur,
                    COALESCE(SUM(sale_commission_eur), 0) AS commission_eur
             FROM community_affiliate_clicks
             WHERE webapp_id = ?
             GROUP BY product_id",
            [$wid]
        );
        $stats = [];
        foreach ($rows as $r) {
            $stats[(int)$r->product_id] = [
                'clicks_total'   => (int)$r->clicks_total,
                'clicks_7d'      => (int)$r->clicks_7d,
                'clicks_30d'     => (int)$r->clicks_30d,
                'conversions'    => (int)$r->conversions,
                'revenue_eur'    => (float)$r->revenue_eur,
                'commission_eur' => (float)$r->commission_eur,
            ];
        }
        Response::success(['stats' => empty($stats) ? (object)[] : $stats]);
    }

    /**
     * v1.2 erweitert: GET /api/v1/admin/affiliate-products/{id}/stats
     * + sparkline (30T daily) + top_posts + top_comments fuer Detail-Modal.
     */
    public function stats(array $params = []): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $productId = (int)($params['id'] ?? 0);
        if ($wid <= 0 || $productId <= 0) { Response::error('Invalid', 400); return; }

        $owner = $this->db->queryOne(
            "SELECT id, name FROM product_catalog WHERE id = ? AND webapp_id = ?",
            [$productId, $wid]
        );
        if (!$owner) { Response::error('Not found', 404); return; }

        // Header-Stats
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

        // Sparkline: Klicks pro Tag, letzte 30 Tage
        $dailyRows = $this->db->query(
            "SELECT DATE(created_at) AS d, COUNT(*) AS c
             FROM community_affiliate_clicks
             WHERE webapp_id = ? AND product_id = ?
                   AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY DATE(created_at) ORDER BY d ASC",
            [$wid, $productId]
        );
        $dailyMap = [];
        foreach ($dailyRows as $d) $dailyMap[$d->d] = (int)$d->c;
        $sparkline = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $sparkline[] = ['date' => $date, 'clicks' => $dailyMap[$date] ?? 0];
        }

        // Top-Posts (max 3, letzte 30 Tage)
        $topPosts = $this->db->query(
            "SELECT cac.post_id, COUNT(*) AS clicks,
                    SUBSTRING(p.content, 1, 80) AS preview
             FROM community_affiliate_clicks cac
             LEFT JOIN posts p ON p.id = cac.post_id
             WHERE cac.webapp_id = ? AND cac.product_id = ?
                   AND cac.post_id IS NOT NULL
                   AND cac.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY cac.post_id ORDER BY clicks DESC LIMIT 3",
            [$wid, $productId]
        );

        // Top-Comments (max 3, letzte 30 Tage)
        $topComments = $this->db->query(
            "SELECT cac.comment_id, COUNT(*) AS clicks,
                    SUBSTRING(c.content, 1, 80) AS preview
             FROM community_affiliate_clicks cac
             LEFT JOIN comments c ON c.id = cac.comment_id
             WHERE cac.webapp_id = ? AND cac.product_id = ?
                   AND cac.comment_id IS NOT NULL
                   AND cac.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY cac.comment_id ORDER BY clicks DESC LIMIT 3",
            [$wid, $productId]
        );

        $clicksTotal = (int)($row->clicks_total ?? 0);
        $convTotal   = (int)($row->conversions_total ?? 0);
        $convRate    = $clicksTotal > 0 ? round($convTotal / $clicksTotal * 100, 1) : 0;

        Response::success(['stats' => [
            'product_id'      => $productId,
            'product_name'    => $owner->name,
            'clicks_total'    => $clicksTotal,
            'clicks_7d'       => (int)($row->clicks_7d ?? 0),
            'clicks_30d'      => (int)($row->clicks_30d ?? 0),
            'conversions'     => $convTotal,
            'conversion_rate' => $convRate,
            'revenue_eur'     => (float)($row->revenue_eur ?? 0),
            'commission_eur'  => (float)($row->commission_eur ?? 0),
            'sparkline'       => $sparkline,
            'top_posts'       => array_map(fn($p) => [
                'post_id' => (int)$p->post_id,
                'clicks'  => (int)$p->clicks,
                'preview' => $p->preview ?? ''
            ], $topPosts),
            'top_comments'    => array_map(fn($c) => [
                'comment_id' => (int)$c->comment_id,
                'clicks'     => (int)$c->clicks,
                'preview'    => $c->preview ?? ''
            ], $topComments),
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
