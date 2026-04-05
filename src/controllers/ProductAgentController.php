<?php
/**
 * ProductAgentController.php v2.1 — Markt-Awareness: Lokale Preise im Agent-Kontext
 * v2.0: Agent + Member Produktabfragen, 4 Kategorien
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MarketPricingService;

class ProductAgentController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private static function dbInsert(Database $db, string $table, array $data): int
    {
        $cols = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $colStr = implode(', ', array_map(fn($c) => "`$c`", $cols));
        return $db->insert("INSERT INTO `$table` ($colStr) VALUES ($placeholders)", array_values($data));
    }

    public static function getAgentContext(int $webappId, int $userId): ?string
    {
        $db = Database::getInstance();
        $lines = [];

        // v2.1: Zielmarkt der Community laden
        $market = MarketPricingService::getWebappMarket($webappId);

        $products = $db->query(
            "SELECT id, name, description, price_eur, billing_type, billing_interval,
                    category, purchase_url, affiliate_promo_url,
                    target_audience, pain_points, benefits, ai_pitch_hint,
                    points_redeemable, points_cost, priority
             FROM `product_catalog`
             WHERE webapp_id = ? AND active = 1
               AND (valid_from IS NULL OR valid_from <= NOW())
               AND (valid_until IS NULL OR valid_until >= NOW())
             ORDER BY priority DESC, sort_order ASC LIMIT 15",
            [$webappId]
        );
        if (empty($products)) return null;

        $purchased = $db->query(
            "SELECT product_id FROM `product_user_purchases` WHERE webapp_id = ? AND user_id = ?",
            [$webappId, $userId]
        );
        $purchasedIds = array_map(fn($r) => (int) $r->product_id, $purchased);

        $pointsRow = $db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type='earn' THEN points WHEN type IN ('spend','refund') THEN -points ELSE 0 END),0) as balance
             FROM `gamification_points` WHERE webapp_id = ? AND user_id = ?",
            [$webappId, $userId]
        );
        $pointsBalance = (int) ($pointsRow->balance ?? 0);

        $catLabels = [
            'product'     => 'Produkt',
            'coaching'    => 'Coaching',
            'credit_pack' => 'Credit-Paket',
            'affiliate'   => 'Empfohlenes Produkt',
        ];

        $lines[] = "PRODUKTKATALOG \u2014 Verf\u00fcgbare Angebote:";
        $hasProducts = false;

        foreach ($products as $p) {
            if (in_array((int) $p->id, $purchasedIds)) continue;
            $hasProducts = true;
            $catLabel = $catLabels[$p->category] ?? $p->category;

            // v2.1: Markt-spezifische Preise
            $priceEur = (float) $p->price_eur;
            if ($priceEur > 0) {
                $priceStr = MarketPricingService::agentPriceLabel($priceEur, $market);
            } else {
                $priceStr = 'Kostenlos';
            }
            if ($p->billing_type === 'recurring' && $p->billing_interval) {
                $priceStr .= match($p->billing_interval) { 'month'=>'/Monat','year'=>'/Jahr',default=>'' };
            }
            $line = "\n[{$catLabel}] {$p->name} \u2014 {$priceStr}";
            if ($p->points_redeemable && $p->points_cost) $line .= " | Einloesbar fuer {$p->points_cost} Punkte";
            $lines[] = $line;
            if (!empty($p->description)) $lines[] = "  Beschreibung: " . mb_substr($p->description, 0, 150);
            if (!empty($p->target_audience)) $lines[] = "  Zielgruppe: " . $p->target_audience;
            if (!empty($p->pain_points)) $lines[] = "  Schmerzpunkte: " . mb_substr($p->pain_points, 0, 200);
            if (!empty($p->benefits)) $lines[] = "  Nutzen: " . mb_substr($p->benefits, 0, 200);
            if (!empty($p->ai_pitch_hint)) $lines[] = "  EMPFEHLUNGS-HINWEIS: " . $p->ai_pitch_hint;
            $link = $p->purchase_url ?: $p->affiliate_promo_url;
            if ($link) $lines[] = "  Link: " . $link;
        }
        if (!$hasProducts) return null;

        $coachings = $db->query(
            "SELECT title, scheduled_at, max_participants, access_level,
                    (SELECT COUNT(*) FROM `group_coaching_participants` gcp WHERE gcp.room_id = gcr.id) as cnt
             FROM `group_coaching_rooms` gcr
             WHERE gcr.webapp_id = ? AND gcr.status IN ('scheduled','live') AND gcr.scheduled_at >= NOW()
             ORDER BY gcr.scheduled_at ASC LIMIT 3",
            [$webappId]
        );
        if (!empty($coachings)) {
            $lines[] = "\nKOMMENDE GRUPPEN-COACHINGS:";
            foreach ($coachings as $c) {
                $date = date('d.m.Y H:i', strtotime($c->scheduled_at));
                $spots = max(0, (int) $c->max_participants - (int) $c->cnt);
                $lines[] = "  - {$c->title} \u2014 {$date}, {$spots} Plaetze frei" . ($c->access_level==='premium'?' [Premium]':'');
            }
        }

        $lines[] = "\nUSER: {$pointsBalance} Punkte" . (count($purchasedIds) ? ', ' . count($purchasedIds) . ' Produkte gekauft' : '');
        $lines[] = "\nREGELN: Beratend empfehlen, max 1 pro Antwort. Nutzen vor Preis. Nie aufdringlich.";
        $lines[] = "Kaufsignale: Premium-Frage\u2192Produkt, Credits knapp\u2192Credit-Paket, steckt fest\u2192Coaching, viele Punkte\u2192Einloesung.";
        $lines[] = "Nenne IMMER den Preis in der gezeigten Waehrung. Biete den Checkout-Link an.";

        return implode("\n", $lines);
    }

    public static function logRecommendation(int $webappId, int $userId, int $productId, string $agentKey, string $context = ''): int
    {
        $db = Database::getInstance();
        return self::dbInsert($db, 'product_recommendations', [
            'webapp_id' => $webappId, 'user_id' => $userId, 'product_id' => $productId,
            'agent_key' => $agentKey, 'context_summary' => mb_substr($context, 0, 500),
        ]);
    }

    public function memberProducts(array $params = []): void
    {
        $user = $GLOBALS['auth_user']; $wid = $GLOBALS['webapp_id'];
        $market = MarketPricingService::getWebappMarket($wid);

        $products = $this->db->query(
            "SELECT id, name, description, image_url, price_eur, billing_type, category,
                    purchase_url, affiliate_promo_url, points_redeemable, points_cost
             FROM `product_catalog` WHERE webapp_id = ? AND active = 1
               AND (valid_from IS NULL OR valid_from <= NOW())
               AND (valid_until IS NULL OR valid_until >= NOW())
             ORDER BY sort_order ASC, priority DESC", [$wid]);
        $purchased = $this->db->query(
            "SELECT product_id FROM `product_user_purchases` WHERE webapp_id = ? AND user_id = ?", [$wid, $user->sub]);
        $pIds = array_map(fn($r) => (int) $r->product_id, $purchased);

        $result = array_map(function($p) use ($pIds, $market) {
            $p->already_purchased = in_array((int)$p->id, $pIds);
            // v2.1: Lokalisierte Preise hinzufuegen
            if (!empty($market)) {
                $conv = MarketPricingService::convert((float)$p->price_eur, $market);
                $p->local_price = $conv['price'];
                $p->local_currency = $conv['currency'];
                $p->local_symbol = $conv['symbol'];
                $p->local_formatted = $conv['formatted'];
            }
            return $p;
        }, $products);

        Response::success(['products' => $result, 'market' => $market]);
    }

    public function redeemWithPoints(string $id = ''): void
    {
        $user = $GLOBALS['auth_user']; $wid = $GLOBALS['webapp_id']; $db = $this->db;
        $product = $db->queryOne("SELECT * FROM `product_catalog` WHERE id=? AND webapp_id=? AND active=1 AND points_redeemable=1", [(int)$id, $wid]);
        if (!$product) { Response::error('Produkt nicht einloesbar.', 404); return; }
        if (!$product->points_cost) { Response::error('Keine Punktekosten.', 422); return; }
        $already = $db->queryOne("SELECT id FROM `product_user_purchases` WHERE webapp_id=? AND user_id=? AND product_id=?", [$wid, $user->sub, (int)$id]);
        if ($already) { Response::error('Bereits eingeloest.', 409); return; }
        $bal = $db->queryOne("SELECT COALESCE(SUM(CASE WHEN type='earn' THEN points WHEN type IN ('spend','refund') THEN -points ELSE 0 END),0) as b FROM `gamification_points` WHERE webapp_id=? AND user_id=?", [$wid, $user->sub]);
        $balance = (int)($bal->b ?? 0);
        if ($balance < $product->points_cost) { Response::error("Nicht genug Punkte ({$balance}/{$product->points_cost}).", 402); return; }

        self::dbInsert($db, 'gamification_points', ['webapp_id'=>$wid,'user_id'=>$user->sub,'points'=>$product->points_cost,'type'=>'spend','reason'=>"Eingeloest: {$product->name}",'reference_type'=>'product_catalog','reference_id'=>$product->id]);
        self::dbInsert($db, 'product_user_purchases', ['webapp_id'=>$wid,'user_id'=>$user->sub,'product_id'=>$product->id,'source'=>'points']);
        if ($product->ref_reward_id) {
            $db->execute("UPDATE `gamification_rewards` SET current_redemptions=current_redemptions+1 WHERE id=?", [$product->ref_reward_id]);
            self::dbInsert($db, 'gamification_redemptions', ['webapp_id'=>$wid,'user_id'=>$user->sub,'reward_id'=>$product->ref_reward_id]);
        }
        Response::success(['product'=>$product->name,'points_spent'=>$product->points_cost,'points_remaining'=>$balance-$product->points_cost]);
    }

    public function memberTrackClick(string $id = ''): void
    {
        $user = $GLOBALS['auth_user'];
        $this->db->execute("UPDATE `product_recommendations` SET clicked_at=NOW() WHERE id=? AND user_id=? AND clicked_at IS NULL", [(int)$id, $user->sub]);
        Response::success(null, 'Klick getrackt.');
    }
}
