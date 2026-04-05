<?php
/**
 * glulando.de — DynamicPricingContext v1.0
 * Liefert Verhaltens-Signale + Preisspannen fuer KI-gesteuerte Preisfindung
 * Die KI entscheidet den optimalen Preis basierend auf Member-Verhalten
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class DynamicPricingContext
{
    /**
     * Erstellt den Pricing-Kontext fuer den KI-Agenten
     */
    public static function build(int $webappId, int $userId): string
    {
        $db = Database::getInstance();
        $signals = self::collectSignals($db, $webappId, $userId);
        $lines = [];

        $lines[] = "DYNAMISCHES PRICING — Member-Profil:";
        $lines[] = "  Intent: {$signals['intent']}";
        $lines[] = "  Engagement: {$signals['engagement_label']} ({$signals['messages_30d']} Nachrichten/30T)";
        $lines[] = "  Mitglied seit: {$signals['days_member']} Tagen";
        $lines[] = "  Bisherige Kaeufe: {$signals['purchase_count']} ({$signals['total_spent_label']})";
        $lines[] = "  Kursfortschritt: {$signals['courses_completed']}/{$signals['courses_enrolled']} abgeschlossen";
        $lines[] = "  Punkte: {$signals['points']}";
        if ($signals['monthly_goal']) {
            $lines[] = "  Monatsziel: {$signals['monthly_goal']} EUR";
        }
        if ($signals['last_purchase_days'] !== null) {
            $lines[] = "  Letzter Kauf: vor {$signals['last_purchase_days']} Tagen";
        }

        $lines[] = "\nPREIS-REGELN (du bestimmst den Preis innerhalb der Spanne):";
        $lines[] = "  - Jedes Produkt hat [Min..Max] — du waehlst den optimalen Preis";
        $lines[] = "  - Explorer/Neues Mitglied → unteres Drittel (Einstieg erleichtern)";
        $lines[] = "  - Buyer-Intent, aktiv, fragt gezielt → oberes Drittel (Wert ist klar)";
        $lines[] = "  - Hochengagiert, noch nie gekauft → Mitte + Bonus erwaehnen";
        $lines[] = "  - Inaktiv/zurueckgekehrt → unteres Drittel (Comeback-Angebot)";
        $lines[] = "  - Bereits Stammkunde (3+ Kaeufe) → 10% Treuebonus anbieten";
        $lines[] = "  - WICHTIG: Nenne den gewahlten Preis selbstsicher, nie den Bereich";
        $lines[] = "  - Wenn du einen Rabatt gibst, rahme ihn als persoenliches Angebot";

        return implode("\n", $lines);
    }

    /**
     * Berechnet die Preisspanne fuer ein Produkt
     */
    public static function priceRange(float $basePrice, string $market): array
    {
        $converted = MarketPricingService::convert($basePrice, $market);
        $base = $converted['price'];

        return [
            'min'    => self::roundNice($base * 0.5),
            'base'   => $base,
            'max'    => self::roundNice($base * 1.2),
            'symbol' => $converted['symbol'],
        ];
    }

    /**
     * Formatiert Preisspanne fuer den Agent-Kontext
     */
    public static function rangeLabel(float $basePrice, string $market): string
    {
        $r = self::priceRange($basePrice, $market);
        return "[{$r['symbol']}{$r['min']}..{$r['symbol']}{$r['max']}]";
    }

    private static function collectSignals(Database $db, int $wid, int $uid): array
    {
        // Intent
        $profile = $db->queryOne(
            "SELECT intent, experience_level, monthly_goal_eur FROM user_intent_profiles WHERE user_id = ?", [$uid]
        );
        $intent = $profile->intent ?? 'explorer';
        $monthlyGoal = $profile->monthly_goal_eur ?? null;

        // Member seit
        $user = $db->queryOne("SELECT created_at FROM users WHERE id = ?", [$uid]);
        $daysMember = $user ? max(1, (int)((time() - strtotime($user->created_at)) / 86400)) : 1;

        // Nachrichten letzte 30 Tage
        $msgRow = $db->queryOne(
            "SELECT COUNT(*) as cnt FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$wid, $uid]
        );
        $msgs30 = (int)($msgRow->cnt ?? 0);

        // Kaeufe
        $purchRow = $db->queryOne(
            "SELECT COUNT(*) as cnt, MAX(created_at) as last_at FROM product_user_purchases WHERE webapp_id = ? AND user_id = ?",
            [$wid, $uid]
        );
        $purchCount = (int)($purchRow->cnt ?? 0);
        $lastPurchDays = $purchRow->last_at ? max(0, (int)((time() - strtotime($purchRow->last_at)) / 86400)) : null;

        // Gesamt-Spend
        $spendRow = $db->queryOne(
            "SELECT COALESCE(SUM(pc.price_eur), 0) as total FROM product_user_purchases pup
             JOIN product_catalog pc ON pc.id = pup.product_id
             WHERE pup.webapp_id = ? AND pup.user_id = ?",
            [$wid, $uid]
        );
        $totalSpent = (float)($spendRow->total ?? 0);

        // Kursfortschritt
        $courseRow = $db->queryOne(
            "SELECT COUNT(*) as enrolled,
                    SUM(CASE WHEN progress >= 100 THEN 1 ELSE 0 END) as completed
             FROM course_enrollments WHERE webapp_id = ? AND user_id = ?",
            [$wid, $uid]
        );
        $enrolled = (int)($courseRow->enrolled ?? 0);
        $completed = (int)($courseRow->completed ?? 0);

        // Punkte
        $ptsRow = $db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type='earn' THEN points ELSE -points END),0) as b
             FROM gamification_points WHERE webapp_id = ? AND user_id = ?",
            [$wid, $uid]
        );
        $points = max(0, (int)($ptsRow->b ?? 0));

        // Engagement-Label
        $engLabel = 'niedrig';
        if ($msgs30 >= 50) $engLabel = 'sehr hoch';
        elseif ($msgs30 >= 20) $engLabel = 'hoch';
        elseif ($msgs30 >= 5) $engLabel = 'mittel';

        $spentLabel = $totalSpent > 0 ? number_format($totalSpent, 0) . ' EUR' : 'noch nichts';

        return [
            'intent'            => $intent,
            'days_member'       => $daysMember,
            'messages_30d'      => $msgs30,
            'engagement_label'  => $engLabel,
            'purchase_count'    => $purchCount,
            'last_purchase_days'=> $lastPurchDays,
            'total_spent_label' => $spentLabel,
            'courses_enrolled'  => $enrolled,
            'courses_completed' => $completed,
            'points'            => $points,
            'monthly_goal'      => $monthlyGoal,
        ];
    }

    private static function roundNice(float $v): float
    {
        if ($v > 1000) return round($v / 100) * 100;
        if ($v > 100) return round($v / 10) * 10;
        return round($v);
    }
}
