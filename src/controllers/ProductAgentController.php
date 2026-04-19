<?php
/**
 * ProductAgentController.php v2.3 — Sales-Agent-aware Context
 * v2.3: getAgentContext respektiert Sales-Agent-Feature:
 *       - Wenn sales_agent=1 UND aufrufender Agent != 'sales':
 *         Coach/Support/Navigator sehen Produkte OHNE Link/Preis,
 *         mit klarer Anweisung: "Nicht pitchen, an Sales-Agent verweisen"
 *       - Wenn aufrufender Agent = 'sales': return null (SalesAgentContext uebernimmt)
 *       - Wenn sales_agent=0: Verhalten wie bisher
 * v2.2: Dynamic Pricing: KI bestimmt Preis
 * v2.1: Markt-spezifische Preise
 * v2.0: Agent + Member Produktabfragen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MarketPricingService;
use Glulando\Services\DynamicPricingContext;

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

    /**
     * v2.3: 3-Wege-Verhalten je nach Kontext:
     *   a) Sales-Agent aktiv + Caller != 'sales'  -> Referral-Modus (kein Link/Preis, an Sales verweisen)
     *   b) Caller = 'sales'                        -> null (SalesAgentContext liefert volle Info)
     *   c) Sales-Agent inaktiv                     -> Vollversion (Legacy-Verhalten)
     */
    public static function getAgentContext(int $webappId, int $userId, string $callingAgent = 'coach'): ?string
    {
        $db = Database::getInstance();

        // Check: ist Sales-Agent-Feature aktiv?
        $flag = $db->queryOne(
            "SELECT enabled FROM feature_flags WHERE webapp_id = ? AND feature = 'sales_agent'",
            [$webappId]
        );
        $salesAgentActive = $flag && (int)$flag->enabled === 1;

        // b) Sales-Agent selbst ruft auf → SalesAgentContext uebernimmt, hier null
        if ($callingAgent === 'sales' && $salesAgentActive) {
            return null;
        }

        $lines = [];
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

        // a) Referral-Modus: Coach/Support darf kennen, aber nicht pitchen
        if ($salesAgentActive) {
            return self::buildReferralModeContext($products, $purchasedIds, $callingAgent);
        }

        // c) Legacy-Verhalten (kein Sales-Agent aktiv)
        return self::buildFullContext($webappId, $userId, $products, $purchasedIds, $market);
    }

    /**
     * v2.3: Abgespeckter Kontext wenn Sales-Agent aktiv ist.
     * Coach/Support kennt Produkte, darf sie im Gespraech erwaehnen, aber:
     *  - KEIN Link
     *  - KEIN konkreter Preis
     *  - KEINE Pitch-Hints
     *  - Verweis auf Sales-Agent bei Detail-Fragen
     */
    private static function buildReferralModeContext(array $products, array $purchasedIds, string $callingAgent): ?string
    {
        $lines = ["\nPRODUKTE (nur Orientierung \u2014 NICHT pitchen!):"];
        $hasProducts = false;

        foreach ($products as $p) {
            if (in_array((int)$p->id, $purchasedIds)) continue;
            $hasProducts = true;
            $line = "- {$p->name}";
            if (!empty($p->target_audience)) $line .= " (fuer: " . mb_substr($p->target_audience, 0, 80) . ")";
            $lines[] = $line;
        }
        if (!$hasProducts) return null;

        $lines[] = "\nREGELN fuer dich als " . strtoupper($callingAgent) . ":";
        $lines[] = "- Du darfst erwaehnen DASS es Kurse/Coachings gibt wenn es thematisch passt.";
        $lines[] = "- Du darfst NIE den Preis nennen oder einen Kauflink schicken.";
        $lines[] = "- Bei Interesse oder Preis-/Kauf-Fragen: verweise natuerlich an den Verkaufsagent.";
        $lines[] = "- Beispiel: \"Dazu haetten wir passende Inhalte \u2014 frag gerne nach Details, dann schick ich dir alles zu.\"";
        $lines[] = "- Der Verkaufsagent uebernimmt Preis, Beratung und Checkout automatisch.";
        $lines[] = "- KEIN Upselling, KEIN Affiliate-Push, KEINE Dringlichkeit erzeugen.";

        return implode("\n", $lines);
    }

    /**
     * v2.3: Volles Pitching-Verhalten (Legacy) wenn Sales-Agent nicht aktiv ist.
     */
    private static function buildFullContext(int $webappId, int $userId, array $products,
                                             array $purchasedIds, array $market): ?string
    {
        $lines = [];
        $lines[] = DynamicPricingContext::build($webappId, $userId);

        $catLabels = [
            'product' => 'Produkt', 'coaching' => 'Coaching',
            'credit_pack' => 'Credit-Paket', 'affiliate' => 'Empfohlenes Produkt',
        ];

        $lines[] = "\nPRODUKTKATALOG \u2014 Verf\u00fcgbare Angebote:";
        $hasProducts = false;

        foreach ($products as $p) {
            if (in_array((int) $p->id, $purchasedIds)) continue;
            $hasProducts = true;
            $catLabel = $catLabels[$p->category] ?? $p->category;
            $priceEur = (float) $p->price_eur;

            if ($priceEur > 0) {
                $rangeStr = DynamicPricingContext::rangeLabel($priceEur, $market);
            } else {
                $rangeStr = 'Kostenlos';
            }
            if ($p->billing_type === 'recurring' && $p->billing_interval) {
                $rangeStr .= match($p->billing_interval) { 'month'=>'/Mo','year'=>'/J',default=>'' };
            }
            $line = "\n[{$catLabel}] {$p->name} \u2014 Spanne: {$rangeStr}";
            if ($p->points_redeemable && $p->points_cost) $line .= " | {$p->points_cost} Pkt";
            $lines[] = $line;
            if (!empty($p->description)) $lines[] = "  " . mb_substr($p->description, 0, 120);
            if (!empty($p->target_audience)) $lines[] = "  Fuer: " . $p->target_audience;
            if (!empty($p->benefits)) $lines[] = "  Nutzen: " . mb_substr($p->benefits, 0, 150);
            if (!empty($p->ai_pitch_hint)) $lines[] = "  HINT: " . $p->ai_pitch_hint;
            $link = $p->purchase_url ?: $p->affiliate_promo_url;
            if ($link) $lines[] = "  Link: " . $link;
        }
        if (!$hasProducts) return null;

        $db = Database::getInstance();
        $coachings = $db->query(
            "SELECT title, scheduled_at, max_participants, access_level,
                    (SELECT COUNT(*) FROM `group_coaching_participants` gcp WHERE gcp.room_id = gcr.id) as cnt
             FROM `group_coaching_rooms` gcr
             WHERE gcr.webapp_id = ? AND gcr.status IN ('scheduled','live') AND gcr.scheduled_at >= NOW()
             ORDER BY gcr.scheduled_at ASC LIMIT 3",
            [$webappId]
        );
        if (!empty($coachings)) {
            $lines[] = "\nGRUPPEN-COACHINGS:";
            foreach ($coachings as $c) {
                $date = date('d.m. H:i', strtotime($c->scheduled_at));
                $spots = max(0, (int) $c->max_participants - (int) $c->cnt);
                $lines[] = "  {$c->title} \u2014 {$date}, {$spots} frei" . ($c->access_level==='premium'?' [Premium]':'');
            }
        }

        $lines[] = "\nVERKAUFS-REGELN:";
        $lines[] = "- Max 1 Empfehlung pro Antwort, beratend, nie aufdringlich";
        $lines[] = "- Nenne deinen gewaehlten Preis selbstsicher, nie die Spanne";
        $lines[] = "- Rahme Rabatte als persoenliches/exklusives Angebot";
        $lines[] = "- Kaufsignale: Frage nach Premium/Features/Preis \u2192 empfehlen";

        return implode("\n", $lines);
    }

    public static function logRecommendation(int $wid, int $uid, int $pid, string $key, string $ctx = ''): int
    {
        $db = Database::getInstance();
        return self::dbInsert($db, 'product_recommendations', [
            'webapp_id' => $wid, 'user_id' => $uid, 'product_id' => $pid,
            'agent_key' => $key, 'context_summary' => mb_substr($ctx, 0, 500),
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
            if (!empty($market)) {
                $conv = MarketPricingService::convert((float)$p->price_eur, $market);
                $p->local_price = $conv['price'];
                $p->local_currency = $conv['currency'];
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
