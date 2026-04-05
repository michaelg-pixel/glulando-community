<?php
/**
 * glulando.de — DynamicPricingContext v1.1
 * v1.1: FIX course_enrollments hat kein progress-Feld
 * Liefert Verhaltens-Signale + Preisspannen fuer KI-gesteuerte Preisfindung
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class DynamicPricingContext
{
    public static function build(int $webappId, int $userId): string
    {
        $db = Database::getInstance();
        $s = self::collectSignals($db, $webappId, $userId);
        $lines = [];

        $lines[] = "DYNAMISCHES PRICING \u2014 Member-Profil:";
        $lines[] = "  Intent: {$s['intent']} | Engagement: {$s['engagement_label']} ({$s['messages_30d']} Nachrichten/30T)";
        $lines[] = "  Mitglied seit: {$s['days_member']} Tagen | Kurse eingeschrieben: {$s['courses_enrolled']}";
        $lines[] = "  Kaeufe: {$s['purchase_count']} ({$s['total_spent_label']}) | Punkte: {$s['points']}";
        if ($s['monthly_goal']) $lines[] = "  Monatsziel: {$s['monthly_goal']} EUR";
        if ($s['last_purchase_days'] !== null) $lines[] = "  Letzter Kauf: vor {$s['last_purchase_days']} Tagen";

        $lines[] = "\nPREIS-REGELN (du bestimmst den Preis innerhalb der Spanne):";
        $lines[] = "  - Jedes Produkt hat [Min..Max] \u2014 du waehlst den optimalen Preis";
        $lines[] = "  - Explorer/Neues Mitglied \u2192 unteres Drittel (Einstieg erleichtern)";
        $lines[] = "  - Buyer-Intent, aktiv, fragt gezielt \u2192 oberes Drittel (Wert ist klar)";
        $lines[] = "  - Hochengagiert, noch nie gekauft \u2192 Mitte + Bonus erwaehnen";
        $lines[] = "  - Inaktiv/zurueckgekehrt \u2192 unteres Drittel (Comeback-Angebot)";
        $lines[] = "  - Stammkunde (3+ Kaeufe) \u2192 10% Treuebonus anbieten";
        $lines[] = "  - WICHTIG: Nenne deinen Preis selbstsicher, nie die Spanne zeigen";
        $lines[] = "  - Rabatte als persoenliches/exklusives Angebot rahmen";

        return implode("\n", $lines);
    }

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

    public static function rangeLabel(float $basePrice, string $market): string
    {
        $r = self::priceRange($basePrice, $market);
        return "[{$r['symbol']}{$r['min']}..{$r['symbol']}{$r['max']}]";
    }

    private static function collectSignals(Database $db, int $wid, int $uid): array
    {
        $profile = $db->queryOne(
            "SELECT intent, experience_level, monthly_goal_eur FROM user_intent_profiles WHERE user_id = ?", [$uid]
        );
        $intent = $profile->intent ?? 'explorer';
        $monthlyGoal = $profile->monthly_goal_eur ?? null;

        $user = $db->queryOne("SELECT created_at FROM users WHERE id = ?", [$uid]);
        $daysMember = $user ? max(1, (int)((time() - strtotime($user->created_at)) / 86400)) : 1;

        $msgRow = $db->queryOne(
            "SELECT COUNT(*) as cnt FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$wid, $uid]
        );
        $msgs30 = (int)($msgRow->cnt ?? 0);

        $purchRow = $db->queryOne(
            "SELECT COUNT(*) as cnt, MAX(created_at) as last_at FROM product_user_purchases WHERE webapp_id = ? AND user_id = ?",
            [$wid, $uid]
        );
        $purchCount = (int)($purchRow->cnt ?? 0);
        $lastPurchDays = $purchRow->last_at ? max(0, (int)((time() - strtotime($purchRow->last_at)) / 86400)) : null;

        $spendRow = $db->queryOne(
            "SELECT COALESCE(SUM(pc.price_eur), 0) as total FROM product_user_purchases pup
             JOIN product_catalog pc ON pc.id = pup.product_id
             WHERE pup.webapp_id = ? AND pup.user_id = ?",
            [$wid, $uid]
        );
        $totalSpent = (float)($spendRow->total ?? 0);

        // v1.1: Nur Enrollments zaehlen, kein progress-Feld
        $courseRow = $db->queryOne(
            "SELECT COUNT(*) as enrolled FROM course_enrollments WHERE webapp_id = ? AND user_id = ? AND status = 'active'",
            [$wid, $uid]
        );
        $enrolled = (int)($courseRow->enrolled ?? 0);

        $ptsRow = $db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type='earn' THEN points ELSE -points END),0) as b
             FROM gamification_points WHERE webapp_id = ? AND user_id = ?",
            [$wid, $uid]
        );
        $points = max(0, (int)($ptsRow->b ?? 0));

        $engLabel = 'niedrig';
        if ($msgs30 >= 50) $engLabel = 'sehr hoch';
        elseif ($msgs30 >= 20) $engLabel = 'hoch';
        elseif ($msgs30 >= 5) $engLabel = 'mittel';

        $spentLabel = $totalSpent > 0 ? number_format($totalSpent, 0) . ' EUR' : 'noch nichts';

        return [
            'intent' => $intent, 'days_member' => $daysMember,
            'messages_30d' => $msgs30, 'engagement_label' => $engLabel,
            'purchase_count' => $purchCount, 'last_purchase_days' => $lastPurchDays,
            'total_spent_label' => $spentLabel, 'courses_enrolled' => $enrolled,
            'points' => $points, 'monthly_goal' => $monthlyGoal,
        ];
    }

    private static function roundNice(float $v): float
    {
        if ($v > 1000) return round($v / 100) * 100;
        if ($v > 100) return round($v / 10) * 10;
        return round($v);
    }
}
