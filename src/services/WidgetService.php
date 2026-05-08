<?php
/**
 * WidgetService v1.1
 * v1.1: + widget_type Whitelist-Check in trackClick (verhindert beliebige
 *       campaign_key-Werte in der DB).
 * v1.0: Render-Logik fuer 5 Widget-Typen, ausgelagert um den
 *       CommunityWidgetController unter 300 Zeilen zu halten.
 *
 * Methoden geben null zurueck wenn das Widget keine Daten anzeigen kann
 * (z.B. keine Affiliate-Produkte vorhanden) -> Renderer blendet es aus.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class WidgetService
{
    /** Erlaubte widget_type-Werte fuer Click-Tracking */
    private const TRACKABLE_TYPES = [
        'recommendation',
        'bestsellers',
        'deal_of_the_day',
        'recommendation_carousel',
    ];

    /** Top-3 Affiliate-Produkte als Liste */
    public static function bestsellers(Database $db, int $wid): ?array
    {
        $rows = $db->query(
            "SELECT id, name, image_url, price_eur, currency,
                    COALESCE(affiliate_promo_url, purchase_url) AS url
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1
               AND (category = 'affiliate' OR source = 'digistore24')
             ORDER BY (featured_until IS NULL OR featured_until > NOW()) DESC,
                      price_eur DESC
             LIMIT 3",
            [$wid]
        );
        if (!$rows) return null;
        $items = array_map(fn($p) => [
            'id'    => (int)$p->id,
            'name'  => $p->name,
            'image' => $p->image_url,
            'price' => (float)$p->price_eur,
            'currency' => $p->currency ?: 'eur',
            'url'   => $p->url,
        ], $rows);
        return ['items' => $items];
    }

    /** Tagesdeal: 1 Produkt + Countdown bis Mitternacht (lokaler Server-TZ) */
    public static function dealOfTheDay(Database $db, int $wid, array $cfg): ?array
    {
        $count = $db->queryOne(
            "SELECT COUNT(*) AS c FROM product_catalog WHERE webapp_id = ? AND active = 1
             AND (category = 'affiliate' OR source = 'digistore24')",
            [$wid]
        );
        $total = (int)($count->c ?? 0);
        if ($total === 0) return null;
        $offset = (int)date('z') % $total;
        $p = $db->queryOne(
            "SELECT id, name, description, image_url, price_eur, currency,
                    COALESCE(affiliate_promo_url, purchase_url) AS url
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1
               AND (category = 'affiliate' OR source = 'digistore24')
             ORDER BY id ASC LIMIT 1 OFFSET ?",
            [$wid, $offset]
        );
        if (!$p) return null;
        $endsAt = strtotime('tomorrow') - 1;
        $discount = (int)($cfg['discount_pct'] ?? 0);
        return [
            'id'        => (int)$p->id,
            'name'      => $p->name,
            'description' => $p->description,
            'image'     => $p->image_url,
            'price'     => (float)$p->price_eur,
            'currency'  => $p->currency ?: 'eur',
            'url'       => $p->url,
            'ends_at'   => $endsAt,
            'discount_pct' => $discount > 0 && $discount < 90 ? $discount : null,
        ];
    }

    /** 3 Affiliate-Produkte rotierend (Carousel) */
    public static function recommendationCarousel(Database $db, int $wid): ?array
    {
        $rows = $db->query(
            "SELECT id, name, image_url, price_eur, currency,
                    COALESCE(affiliate_promo_url, purchase_url) AS url
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1
               AND (category = 'affiliate' OR source = 'digistore24')
             ORDER BY RAND() LIMIT 3",
            [$wid]
        );
        if (!$rows) return null;
        $items = array_map(fn($p) => [
            'id'    => (int)$p->id,
            'name'  => $p->name,
            'image' => $p->image_url,
            'price' => (float)$p->price_eur,
            'currency' => $p->currency ?: 'eur',
            'url'   => $p->url,
        ], $rows);
        return ['items' => $items];
    }

    /**
     * Eigene Premium-Spaces des Admins als CTA.
     * Zeigt bis zu 3 paid Spaces, sortiert nach Mitgliederzahl.
     * 100% Marge fuer den Admin (kein Affiliate-Anteil).
     */
    public static function paidSpacesCta(Database $db, int $wid, int $uid): ?array
    {
        $rows = $db->query(
            "SELECT s.id, s.name, s.slug, s.description, s.icon, s.image_url,
                    s.price_eur, s.price_interval, s.access_type,
                    (SELECT COUNT(*) FROM community_space_members m WHERE m.space_id = s.id) AS member_count
             FROM community_spaces s
             WHERE s.webapp_id = ?
               AND s.access_type = 'paid'
               AND (s.is_archived IS NULL OR s.is_archived = 0)
               AND s.status = 'active'
               AND NOT EXISTS (
                   SELECT 1 FROM community_space_members m2
                   WHERE m2.space_id = s.id AND m2.user_id = ?
               )
             ORDER BY member_count DESC, s.sort_order ASC
             LIMIT 3",
            [$wid, $uid]
        );
        if (!$rows) return null;
        $items = array_map(fn($s) => [
            'id'    => (int)$s->id,
            'name'  => $s->name,
            'slug'  => $s->slug,
            'description' => $s->description,
            'icon'  => $s->icon,
            'image' => $s->image_url,
            'price' => (float)$s->price_eur,
            'interval' => $s->price_interval,
            'members'  => (int)$s->member_count,
            'url'   => '/spaces/' . $s->slug,
        ], $rows);
        return ['items' => $items];
    }

    /** Top-3 Posts der letzten 7 Tage nach Engagement (Likes + Kommentare) */
    public static function trendingPosts(Database $db, int $wid): ?array
    {
        $rows = $db->query(
            "SELECT p.id, p.content, p.likes_count, p.comments_count, p.created_at,
                    COALESCE(p.display_name_override, u.first_name, u.name) AS author
             FROM posts p
             LEFT JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ?
               AND p.archived_at IS NULL
               AND p.moderation_status = 'approved'
               AND p.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY (COALESCE(p.likes_count,0) + COALESCE(p.comments_count,0) * 2) DESC,
                      p.created_at DESC
             LIMIT 3",
            [$wid]
        );
        if (!$rows) return null;
        $items = array_map(function($p) {
            $snippet = trim((string)$p->content);
            if (mb_strlen($snippet) > 90) $snippet = mb_substr($snippet, 0, 88) . "\u{2026}";
            return [
                'id'       => (int)$p->id,
                'snippet'  => $snippet ?: '(Medien-Post)',
                'likes'    => (int)$p->likes_count,
                'comments' => (int)$p->comments_count,
                'author'   => $p->author ?: '?',
            ];
        }, $rows);
        return ['items' => $items];
    }

    /**
     * Click-Tracking: schreibt einen Eintrag in community_affiliate_clicks
     * mit source='widget'. Whitelist-validiert.
     */
    public static function trackClick(Database $db, int $wid, int $productId, ?int $userId, string $widgetType): bool
    {
        if ($productId <= 0) return false;
        // v1.1: Whitelist-Check - nur erlaubte Widget-Typen tracken
        if (!in_array($widgetType, self::TRACKABLE_TYPES, true)) return false;

        $exists = $db->queryOne(
            "SELECT id FROM product_catalog WHERE id = ? AND webapp_id = ?",
            [$productId, $wid]
        );
        if (!$exists) return false;
        $ipHash = !empty($_SERVER['REMOTE_ADDR'])
            ? hash('sha256', $_SERVER['REMOTE_ADDR'] . '|' . $wid)
            : null;
        $ua = isset($_SERVER['HTTP_USER_AGENT'])
            ? mb_substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255)
            : null;
        $db->execute(
            "INSERT INTO community_affiliate_clicks
             (webapp_id, product_id, user_id, source, ip_hash, user_agent, campaign_key, converted)
             VALUES (?, ?, ?, 'widget', ?, ?, ?, 0)",
            [$wid, $productId, $userId ?: null, $ipHash, $ua, 'widget_' . $widgetType]
        );
        return true;
    }
}
