<?php
/**
 * glulando.de — Course Pricing Strategy v1.0
 * Gibt der KI bei Massen-Kurserstellung die Preisstruktur mit.
 * Die KI passt Video-Anzahl + Tiefe an die Preisstufe an.
 *
 * Verteilung bei 100 Kursen (Pyramide):
 *   40x Kompakt (27€)    — Einstieg, Lead-Magnete
 *   25x Standard (47€)   — Solide Grundkurse
 *   15x Premium (97€)    — Ausfuehrliche Kurse
 *   8x Masterclass (197€)
 *   5x Expert (297€)     — Tiefes Expertenwissen
 *   3x Business (397€)   — Komplett-Programme
 *   2x Elite (497€)      — Flaggschiff-Kurse
 *   1x Platin (799€)     — Premium mit Bonus
 *   1x Diamond (999€)    — All-inclusive VIP
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CoursePricingStrategy
{
    /**
     * Gibt dem KI-Nischen-Finder die Preisstruktur als Prompt-Block
     * Wird in NicheResearchController.generateSuggestions() genutzt
     */
    public static function getPromptBlock(int $webappId): string
    {
        $db = Database::getInstance();
        $tiers = $db->query(
            "SELECT name, price_eur FROM course_price_tiers WHERE webapp_id = ? AND active = 1 ORDER BY price_eur ASC",
            [$webappId]
        );

        if (empty($tiers)) return '';

        $block = "\n\nPREISSTRUKTUR — Passe jeden Kurs an eine Stufe an:\n";
        $distribution = self::getDistribution(count($tiers));

        foreach ($tiers as $i => $t) {
            $pct = $distribution[$i] ?? 5;
            $videos = self::getVideoRange($i, count($tiers));
            $depth = self::getDepthLabel($i, count($tiers));
            $block .= "- {$t->name} ({$t->price_eur}EUR): {$videos} Videos, {$depth} — ca. {$pct}% der Kurse\n";
        }

        $block .= "\nWICHTIG:\n";
        $block .= "- Guenstige Kurse (27-47EUR): Kurz, konkret, 1 Problem loesen. Einstiegshuerden senken.\n";
        $block .= "- Mittlere Kurse (97-197EUR): Ausfuehrlich, mehrere Module, Schritt-fuer-Schritt.\n";
        $block .= "- Teure Kurse (297-497EUR): Komplett-Programme, Fortgeschritten, Business-Level.\n";
        $block .= "- Platin/Diamond (799-999EUR): Flaggschiff, extrem tiefgehend, mit Bonus-Material.\n";
        $block .= "- Setze 'chapters' im JSON entsprechend der Stufe!\n";
        $block .= "- Setze 'price_suggestion' passend zur Stufe!\n";

        return $block;
    }

    /**
     * Verteilung: Pyramide — viele guenstige, wenige teure
     */
    private static function getDistribution(int $tierCount): array
    {
        return match ($tierCount) {
            9 => [40, 25, 15, 8, 5, 3, 2, 1, 1],
            7 => [35, 25, 15, 10, 7, 5, 3],
            5 => [35, 25, 20, 12, 8],
            4 => [40, 30, 20, 10],
            default => array_fill(0, $tierCount, (int)(100 / $tierCount)),
        };
    }

    /**
     * Video-Anzahl pro Stufe
     */
    private static function getVideoRange(int $tierIdx, int $total): string
    {
        $ranges = [
            '2-3', '4-5', '5-8', '8-12', '12-18', '18-25', '25-35', '35-45', '40-60'
        ];
        return $ranges[$tierIdx] ?? '5-10';
    }

    /**
     * Tiefe/Qualitaet pro Stufe
     */
    private static function getDepthLabel(int $tierIdx, int $total): string
    {
        $labels = [
            'Einfuehrung, 1 konkretes Problem loesen',
            'Grundlagen-Kurs, solides Fundament',
            'Ausfuehrlich, mehrere Aspekte abdecken',
            'Masterclass mit Modulen + Praxisbeispiele',
            'Experten-Tiefe, Fortgeschrittene Strategien',
            'Business-Komplettkurs, A-Z Anleitung',
            'Flaggschiff-Programm, Premium-Qualitaet',
            'Platin: alles + Bonus-PDFs + Checklisten',
            'Diamond: All-inclusive VIP, hoechstes Level',
        ];
        return $labels[$tierIdx] ?? 'Standard-Kurs';
    }

    /**
     * Ordnet einen Kurs automatisch der richtigen Stufe zu
     * basierend auf chapters-Zahl aus dem KI-Vorschlag
     */
    public static function suggestTier(int $webappId, int $chapters, float $suggestedPrice = 0): ?int
    {
        $db = Database::getInstance();
        $tiers = $db->query(
            "SELECT id, price_eur FROM course_price_tiers WHERE webapp_id = ? AND active = 1 ORDER BY price_eur ASC",
            [$webappId]
        );
        if (empty($tiers)) return null;

        // Preis-basiert wenn vorhanden
        if ($suggestedPrice > 0) {
            $best = null; $bestDiff = PHP_INT_MAX;
            foreach ($tiers as $t) {
                $diff = abs((float)$t->price_eur - $suggestedPrice);
                if ($diff < $bestDiff) { $bestDiff = $diff; $best = $t; }
            }
            return $best ? (int)$best->id : null;
        }

        // Video-basiert
        $thresholds = [3, 5, 8, 12, 18, 25, 35, 45, 9999];
        foreach ($thresholds as $i => $max) {
            if ($chapters <= $max && isset($tiers[$i])) return (int)$tiers[$i]->id;
        }
        return (int)$tiers[count($tiers) - 1]->id;
    }
}
