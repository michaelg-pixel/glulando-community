<?php
/**
 * glulando.de — Product Recommendation Service v1.1
 *
 * v1.1 (2026-05-09):
 *   - MIN_RELEVANCE 0.5 -> 1.2 (verhindert Empfehlungen bei nur Base-Score)
 *   - Hard-Filter: mind. 1 echter Keyword-Treffer Pflicht
 *   - Trust-Buildup: bei optionalem $postId muss User mind. 3 eigene Comments
 *     im Post-Thread haben bevor die erste Empfehlung gezeigt wird.
 *   - Behebt: KI empfiehlt Klick-Tipp bei Instagram-Frage / zu fruehe Pitches.
 *
 * v1.0:
 *   - Relevanz-Scoring basierend auf Member-Kontext
 *   - Rate-Limiting: max 1 Empfehlung pro Tag pro Member
 *   - Revenue-Event-Tracking fuer ROI-Dashboard
 *   - Filtert bereits gekaufte Produkte
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ProductRecommendationService
{
    private Database $db;

    private const MAX_PER_DAY = 1;
    private const MIN_RELEVANCE = 1.2;
    private const MIN_THREAD_DEPTH = 3; // User muss >= 3 eigene Comments im Thread haben

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Beste Produkt-Empfehlung fuer den aktuellen Kontext.
     * Returnt null wenn Rate-Limit erreicht, Trust nicht aufgebaut, oder kein passendes Produkt.
     *
     * @param int|null $postId  Optional: Post-Thread-ID fuer Trust-Buildup-Check.
     */
    public function getBestMatch(int $wid, int $userId, string $conversationContext = '', ?int $postId = null): ?array
    {
        // Rate-Limit: max 1 pro Tag
        $todayCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM agent_revenue_events WHERE webapp_id = ? AND user_id = ? AND event_type = 'product_recommendation_shown' AND created_at >= CURDATE()",
            [$wid, $userId]
        );
        if (($todayCount->cnt ?? 0) >= self::MAX_PER_DAY) return null;

        // v1.1: Trust-Buildup — User muss mind. N eigene Comments im Post-Thread haben.
        // (Nur wenn $postId uebergeben wurde; Bubble-Aufrufe ohne PostId bleiben unbeeinflusst.)
        if ($postId !== null && $postId > 0) {
            $depth = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM comments WHERE post_id = ? AND user_id = ? AND (is_ai_reply IS NULL OR is_ai_reply = 0)",
                [$postId, $userId]
            );
            if (($depth->cnt ?? 0) < self::MIN_THREAD_DEPTH) {
                return null; // Noch zu frueh fuer Empfehlung — erst Vertrauen aufbauen.
            }
        }

        // Aktive Produkte laden
        $products = $this->db->query(
            "SELECT id, name, description, price_eur, category, purchase_url,
                    affiliate_promo_url, target_audience, pain_points, benefits,
                    ai_pitch_hint, priority, commission_percent
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1
             AND (valid_from IS NULL OR valid_from <= NOW())
             AND (valid_until IS NULL OR valid_until >= NOW())
             ORDER BY priority DESC LIMIT 20",
            [$wid]
        );
        if (empty($products)) return null;

        // Bereits gekauft filtern
        $purchased = $this->db->query(
            "SELECT product_id FROM product_user_purchases WHERE webapp_id = ? AND user_id = ?",
            [$wid, $userId]
        );
        $purchasedIds = array_map(fn($r) => (int)$r->product_id, $purchased);

        // Kuerzlich empfohlen filtern (letzte 7 Tage)
        $recentRecs = $this->db->query(
            "SELECT product_id FROM product_recommendations WHERE webapp_id = ? AND user_id = ? AND recommended_at > DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$wid, $userId]
        );
        $recentIds = array_map(fn($r) => (int)$r->product_id, $recentRecs);

        // Scoring
        $scored = [];
        $lowerCtx = mb_strtolower($conversationContext);

        foreach ($products as $p) {
            if (in_array((int)$p->id, $purchasedIds)) continue;

            $score = ((int)$p->priority) / 10; // Base: 0.0 - 1.0

            // Keyword-Match mit target_audience + pain_points
            $matchText = mb_strtolower(($p->target_audience ?? '') . ' ' . ($p->pain_points ?? '') . ' ' . ($p->benefits ?? ''));
            $keywords = array_filter(preg_split('/[\s,;]+/', $matchText), fn($w) => mb_strlen($w) > 3);
            $hits = 0;
            foreach ($keywords as $kw) {
                if (mb_strpos($lowerCtx, $kw) !== false) $hits++;
            }

            // v1.1: HARD-FILTER — ohne mind. 1 echten Keyword-Treffer keine Empfehlung.
            if ($hits === 0) continue;

            if (count($keywords) > 0) {
                $score += min(0.5, ($hits / count($keywords)) * 2);
            }

            // Bonus fuer Coaching wenn User frustriert/unsicher
            if ($p->category === 'coaching' && preg_match('/(frustr|unsicher|schaff|hilfe|problem)/i', $conversationContext)) {
                $score += 0.3;
            }

            // Bonus fuer Credit-Pakete wenn Credits knapp
            if ($p->category === 'credit_pack') {
                $balance = (new CreditService())->getBalance($userId, $wid);
                if ($balance < 5) $score += 0.4;
                else $score -= 0.3; // Weniger relevant wenn genug Credits
            }

            // Malus wenn kuerzlich empfohlen
            if (in_array((int)$p->id, $recentIds)) $score -= 0.5;

            if ($score >= self::MIN_RELEVANCE) {
                $scored[] = ['product' => $p, 'score' => round($score, 2)];
            }
        }

        if (empty($scored)) return null;

        // Bestes Produkt
        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        $best = $scored[0];
        $p = $best['product'];

        return [
            'id'          => (int)$p->id,
            'name'        => $p->name,
            'description' => $p->description,
            'price_eur'   => (float)$p->price_eur,
            'category'    => $p->category,
            'url'         => $p->purchase_url ?: $p->affiliate_promo_url,
            'is_affiliate' => !empty($p->affiliate_promo_url) && empty($p->purchase_url),
            'pitch_hint'  => $p->ai_pitch_hint,
            'relevance'   => $best['score'],
        ];
    }

    /**
     * Prompt-Block fuer eine einzelne Empfehlung.
     */
    public function getRecommendationPromptBlock(array $product): string
    {
        $lines = ["PRODUKT-EMPFEHLUNG (wenn passend in dieser Antwort erwaehnen):"];
        $lines[] = "Name: {$product['name']}";
        if ($product['price_eur'] > 0) {
            $lines[] = "Preis: " . number_format($product['price_eur'], 2, ',', '.') . " EUR";
        }
        if (!empty($product['description'])) {
            $lines[] = "Was: " . mb_substr($product['description'], 0, 150);
        }
        if (!empty($product['pitch_hint'])) {
            $lines[] = "Empfehlungs-Tipp: " . $product['pitch_hint'];
        }
        if (!empty($product['url'])) {
            $lines[] = "Link: " . $product['url'];
        }
        $lines[] = "\nREGELN:";
        $lines[] = "- Empfehle NUR wenn es natuerlich in die Antwort passt.";
        $lines[] = "- Nutzen vor Preis. Nie aufdringlich oder werblich.";
        $lines[] = "- Max 1-2 Saetze zur Empfehlung, eingebettet in die Antwort.";
        $lines[] = "- Wenn es nicht passt: NICHT erwaehnen.";
        $lines[] = "- WICHTIG: Den Link IMMER VOLLSTAENDIG ausschreiben + direkt dahinter \" (Werbung)\".";

        return implode("\n", $lines);
    }

    /**
     * Revenue-Event loggen (Empfehlung gezeigt).
     */
    public function trackRecommendationShown(int $wid, int $userId, int $productId, float $relevance): void
    {
        $this->db->insert(
            "INSERT INTO product_recommendations (webapp_id, user_id, product_id, agent_key, context_summary) VALUES (?, ?, ?, 'bubble', ?)",
            [$wid, $userId, $productId, "Relevanz: {$relevance}"]
        );

        $this->db->insert(
            "INSERT INTO agent_revenue_events (webapp_id, user_id, product_id, event_type, metadata) VALUES (?, ?, ?, 'product_recommendation_shown', ?)",
            [$wid, $userId, $productId, json_encode(['relevance' => $relevance, 'source' => 'bubble'])]
        );
    }

    /**
     * Klick tracken.
     */
    public function trackClick(int $wid, int $userId, int $productId): void
    {
        $this->db->execute(
            "UPDATE product_recommendations SET clicked_at = NOW() WHERE webapp_id = ? AND user_id = ? AND product_id = ? AND clicked_at IS NULL ORDER BY recommended_at DESC LIMIT 1",
            [$wid, $userId, $productId]
        );

        $this->db->insert(
            "INSERT INTO agent_revenue_events (webapp_id, user_id, product_id, event_type) VALUES (?, ?, ?, 'product_recommendation_clicked')",
            [$wid, $userId, $productId]
        );
    }

    /**
     * Verkauf tracken (wird von Webhook aufgerufen).
     */
    public function trackSale(int $wid, int $userId, int $productId, float $revenueEur): void
    {
        $this->db->execute(
            "UPDATE product_recommendations SET purchased_at = NOW(), purchase_value_eur = ? WHERE webapp_id = ? AND user_id = ? AND product_id = ? AND purchased_at IS NULL ORDER BY recommended_at DESC LIMIT 1",
            [$revenueEur, $wid, $userId, $productId]
        );

        $this->db->insert(
            "INSERT INTO agent_revenue_events (webapp_id, user_id, product_id, event_type, revenue_eur) VALUES (?, ?, ?, 'product_sold_via_bubble', ?)",
            [$wid, $userId, $productId, $revenueEur]
        );
    }

    /**
     * Revenue-Event generisch loggen (fuer andere Event-Types).
     */
    public static function logEvent(int $wid, string $type, ?int $userId = null, ?int $productId = null, float $revenue = 0, int $credits = 0, array $meta = []): void
    {
        $db = Database::getInstance();
        $db->insert(
            "INSERT INTO agent_revenue_events (webapp_id, user_id, product_id, event_type, revenue_eur, credits_used, metadata) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$wid, $userId, $productId, $type, $revenue, $credits, !empty($meta) ? json_encode($meta) : null]
        );
    }
}
