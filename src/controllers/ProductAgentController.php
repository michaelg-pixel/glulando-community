<?php
/**
 * ProductAgentController.php — Agent-seitige Produktabfragen + Punkte-Einloesung
 * Wird vom ChatController fuer intelligente Empfehlungen genutzt
 * Member-Endpunkte: Punkte einloesen, Produkte ansehen, Klick tracken
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ProductAgentController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Liefert dem KI-Agent den kompletten Sales-Kontext fuer System-Prompt
     * Wird intern von ChatController::buildSalesContext() aufgerufen
     */
    public static function getAgentContext(int $webappId, int $userId): ?string
    {
        $db = Database::getInstance();
        $lines = [];

        // 1. Aktive Produkte laden (zeitlich gueltig, nach Prioritaet)
        $products = $db->query(
            "SELECT id, name, description, price_eur, billing_type, billing_interval,
                    category, source, purchase_url, affiliate_promo_url,
                    target_audience, pain_points, benefits, ai_pitch_hint,
                    points_redeemable, points_cost, priority
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1
               AND (valid_from IS NULL OR valid_from <= NOW())
               AND (valid_until IS NULL OR valid_until >= NOW())
             ORDER BY priority DESC, sort_order ASC
             LIMIT 15",
            [$webappId]
        );

        if (empty($products)) { return null; }

        // 2. Was hat der User schon gekauft? (Exclusion)
        $purchased = $db->query(
            "SELECT product_id FROM product_user_purchases WHERE webapp_id = ? AND user_id = ?",
            [$webappId, $userId]
        );
        $purchasedIds = array_map(fn($r) => (int) $r->product_id, $purchased);

        // 3. Punkte-Balance
        $pointsRow = $db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type = 'earn' THEN points WHEN type IN ('spend','refund') THEN -points ELSE 0 END), 0) as balance
             FROM gamification_points WHERE webapp_id = ? AND user_id = ?",
            [$webappId, $userId]
        );
        $pointsBalance = (int) ($pointsRow->balance ?? 0);

        $catLabels = [
            'own_product' => 'Eigenes Produkt', 'affiliate' => 'Empfohlenes Produkt',
            'credit_pack' => 'Credit-Paket', 'course' => 'Kurs', 'coaching' => 'Coaching',
            'webinar' => 'Webinar', 'digital_product' => 'Digitales Produkt',
        ];

        $lines[] = "PRODUKTKATALOG — Verfuegbare Angebote:";
        $hasProducts = false;

        foreach ($products as $p) {
            // Exclusion: bereits gekauft
            if (in_array((int) $p->id, $purchasedIds)) { continue; }

            $hasProducts = true;
            $catLabel = $catLabels[$p->category] ?? $p->category;
            $priceStr = (float) $p->price_eur > 0
                ? number_format((float) $p->price_eur, 2, ',', '.') . ' EUR'
                : 'Kostenlos';

            if ($p->billing_type === 'recurring' && $p->billing_interval) {
                $iMap = ['month' => '/Monat', 'year' => '/Jahr', 'week' => '/Woche'];
                $priceStr .= $iMap[$p->billing_interval] ?? '';
            }

            $line = "\n[{$catLabel}] {$p->name} — {$priceStr}";
            if ($p->points_redeemable && $p->points_cost) {
                $line .= " | Einloesbar fuer {$p->points_cost} Punkte";
            }
            $lines[] = $line;

            if (!empty($p->description)) {
                $lines[] = "  Beschreibung: " . mb_substr($p->description, 0, 150);
            }
            if (!empty($p->target_audience)) {
                $lines[] = "  Zielgruppe: " . $p->target_audience;
            }
            if (!empty($p->pain_points)) {
                $lines[] = "  Schmerzpunkte: " . mb_substr($p->pain_points, 0, 200);
            }
            if (!empty($p->benefits)) {
                $lines[] = "  Nutzen: " . mb_substr($p->benefits, 0, 200);
            }
            if (!empty($p->ai_pitch_hint)) {
                $lines[] = "  EMPFEHLUNGS-HINWEIS: " . $p->ai_pitch_hint;
            }
            if ($p->category === 'affiliate' && !empty($p->affiliate_promo_url)) {
                $lines[] = "  Link: " . $p->affiliate_promo_url;
            }
        }

        if (!$hasProducts) { return null; }

        // 4. Kommende Gruppen-Coachings
        $coachings = $db->query(
            "SELECT title, scheduled_at, duration_minutes, max_participants, access_level,
                    (SELECT COUNT(*) FROM group_coaching_participants gcp WHERE gcp.room_id = gcr.id) as cnt
             FROM group_coaching_rooms gcr
             WHERE gcr.webapp_id = ? AND gcr.status IN ('scheduled','live') AND gcr.scheduled_at >= NOW()
             ORDER BY gcr.scheduled_at ASC LIMIT 3",
            [$webappId]
        );

        if (!empty($coachings)) {
            $lines[] = "\nKOMMENDE GRUPPEN-COACHINGS:";
            foreach ($coachings as $c) {
                $date = date('d.m.Y H:i', strtotime($c->scheduled_at));
                $spots = max(0, (int) $c->max_participants - (int) $c->cnt);
                $lvl = $c->access_level === 'premium' ? ' [Premium]' : '';
                $lines[] = "  - {$c->title} — {$date} Uhr, {$spots} Plaetze frei{$lvl}";
            }
        }

        // 5. User-Status
        $lines[] = "\nUSER-STATUS:";
        $lines[] = "- Punkte-Guthaben: {$pointsBalance} Punkte";
        if (count($purchasedIds) > 0) {
            $lines[] = "- Bereits gekaufte Produkte: " . count($purchasedIds) . " (werden NICHT empfohlen)";
        }

        // 6. Kaufsignal-Regeln
        $lines[] = "\nKAUFSIGNAL-ERKENNUNG:";
        $lines[] = "- User fragt nach Premium/exklusiven Inhalten → Mitgliedschaft oder Kurs empfehlen";
        $lines[] = "- User will mehr KI nutzen, Credits knapp → Credit-Paket empfehlen";
        $lines[] = "- User steckt fest, braucht Hilfe → Coaching empfehlen";
        $lines[] = "- User zeigt hohes Engagement → naechstes Level oder Coaching";
        $lines[] = "- User fragt nach Preisen → konkret antworten mit obigen Produkten";
        $lines[] = "- User hat viele Punkte → auf Punkte-Einloesung hinweisen";
        $lines[] = "- User erwaehnt ein Problem das zu einem Produkt passt → pain_points matchen";

        $lines[] = "\nSALES-REGELN:";
        $lines[] = "- Beratend, nie aufdringlich. Max 1 Empfehlung pro Antwort.";
        $lines[] = "- Nutzen VOR Preis nennen. Affiliate-Links natuerlich einbauen.";
        $lines[] = "- Bei Affiliate: Sage 'Ich empfehle dir...', NICHT 'Wir verkaufen...'.";
        $lines[] = "- Wenn User kein Interesse zeigt, sofort respektieren.";
        $lines[] = "- Verpacke natuerlich: 'Uebrigens, da gaebe es...' statt 'Kaufe jetzt...'";
        $lines[] = "- Bei Punkte-Produkten: 'Du hast genug Punkte — du koenntest dir X einloesen!'";

        return implode("\n", $lines);
    }

    /**
     * Speichert eine Agent-Empfehlung (wird vom ChatController gerufen)
     */
    public static function logRecommendation(int $webappId, int $userId, int $productId, string $agentKey, string $context = ''): int
    {
        $db = Database::getInstance();
        return $db->insert('product_recommendations', [
            'webapp_id' => $webappId,
            'user_id' => $userId,
            'product_id' => $productId,
            'agent_key' => $agentKey,
            'context_summary' => mb_substr($context, 0, 500),
        ]);
    }

    // ═══ MEMBER: Verfuegbare Produkte ansehen ═══
    public function memberProducts(array $params = []): void
    {
        $user = $GLOBALS['auth_user'];
        $wid = $GLOBALS['webapp_id'];

        $products = $this->db->query(
            "SELECT id, name, description, image_url, price_eur, billing_type, category,
                    purchase_url, affiliate_promo_url, points_redeemable, points_cost
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1
               AND (valid_from IS NULL OR valid_from <= NOW())
               AND (valid_until IS NULL OR valid_until >= NOW())
             ORDER BY sort_order ASC, priority DESC",
            [$wid]
        );

        // Bereits gekauft markieren
        $purchased = $this->db->query(
            "SELECT product_id FROM product_user_purchases WHERE webapp_id = ? AND user_id = ?",
            [$wid, $user->sub]
        );
        $purchasedIds = array_map(fn($r) => (int) $r->product_id, $purchased);

        $result = array_map(function ($p) use ($purchasedIds) {
            $p->already_purchased = in_array((int) $p->id, $purchasedIds);
            return $p;
        }, $products);

        Response::success(['products' => $result]);
    }

    // ═══ MEMBER: Produkt mit Punkten einloesen ═══
    public function redeemWithPoints(string $id = ''): void
    {
        $user = $GLOBALS['auth_user'];
        $wid = $GLOBALS['webapp_id'];

        $product = $this->db->queryOne(
            "SELECT * FROM product_catalog WHERE id = ? AND webapp_id = ? AND active = 1 AND points_redeemable = 1",
            [(int) $id, $wid]
        );
        if (!$product) { Response::error('Produkt nicht einloesbar.', 404); }
        if (!$product->points_cost) { Response::error('Keine Punktekosten definiert.', 422); }

        // Bereits gekauft?
        $already = $this->db->queryOne(
            "SELECT id FROM product_user_purchases WHERE webapp_id = ? AND user_id = ? AND product_id = ?",
            [$wid, $user->sub, (int) $id]
        );
        if ($already) { Response::error('Du hast dieses Produkt bereits.', 409); }

        // Punkte pruefen
        $bal = $this->db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type='earn' THEN points WHEN type IN ('spend','refund') THEN -points ELSE 0 END),0) as b
             FROM gamification_points WHERE webapp_id = ? AND user_id = ?",
            [$wid, $user->sub]
        );
        $balance = (int) ($bal->b ?? 0);

        if ($balance < $product->points_cost) {
            Response::error("Nicht genug Punkte. Du hast {$balance}, brauchst {$product->points_cost}.", 402);
        }

        // Punkte abziehen
        $this->db->insert('gamification_points', [
            'webapp_id' => $wid, 'user_id' => $user->sub,
            'points' => $product->points_cost, 'type' => 'spend',
            'reason' => "Produkt eingeloest: {$product->name}",
            'reference_type' => 'product_catalog', 'reference_id' => $product->id,
        ]);

        // Kauf registrieren
        $this->db->insert('product_user_purchases', [
            'webapp_id' => $wid, 'user_id' => $user->sub,
            'product_id' => $product->id, 'source' => 'points',
        ]);

        // Gamification Reward einloesen wenn verknuepft
        if ($product->ref_reward_id) {
            $this->db->execute(
                "UPDATE gamification_rewards SET current_redemptions = current_redemptions + 1 WHERE id = ?",
                [$product->ref_reward_id]
            );
            $this->db->insert('gamification_redemptions', [
                'webapp_id' => $wid, 'user_id' => $user->sub,
                'reward_id' => $product->ref_reward_id,
            ]);
        }

        $newBal = $balance - $product->points_cost;
        Response::success([
            'product' => $product->name,
            'points_spent' => $product->points_cost,
            'points_remaining' => $newBal,
        ], "Erfolgreich eingeloest: {$product->name}");
    }

    // ═══ MEMBER: Klick auf Empfehlung tracken ═══
    public function memberTrackClick(string $id = ''): void
    {
        $user = $GLOBALS['auth_user'];
        $this->db->execute(
            "UPDATE product_recommendations SET clicked_at = NOW() WHERE id = ? AND user_id = ? AND clicked_at IS NULL",
            [(int) $id, $user->sub]
        );
        Response::success(null, 'Klick getrackt.');
    }
}
