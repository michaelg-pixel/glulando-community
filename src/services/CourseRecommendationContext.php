<?php
/**
 * glulando.de — Course Recommendation Context v1.0
 * Liefert Kurs-Informationen fuer KI-Prompts in Community Auto-Replies
 * Wird von CommunityAiController.buildAiReply + buildAiComment genutzt
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseRecommendationContext
{
    /**
     * Baut einen Kontext-Block mit verfuegbaren Kursen fuer die KI
     * Wird in System-Prompt injiziert
     */
    public static function getContextBlock(int $webappId): string
    {
        $db = Database::getInstance();

        // Publishte Kurse mit Video-Anzahl
        $courses = $db->query(
            "SELECT c.id, c.title, c.description, c.access_level, c.price, c.category,
                    c.niche, c.target_audience,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as video_count,
                    c.salespage_id
             FROM courses c
             WHERE c.webapp_id = ? AND c.status = 'published'
             ORDER BY c.created_at DESC LIMIT 20",
            [$webappId]
        );

        if (empty($courses)) return '';

        $lines = [];
        foreach ($courses as $c) {
            $access = match ($c->access_level) {
                'free' => 'kostenlos',
                'premium' => $c->price ? number_format((float)$c->price, 0) . "\xE2\x82\xAC" : 'Premium',
                default => 'Member'
            };
            $line = "- \"{$c->title}\" ({$c->video_count} Videos, {$access})";
            if ($c->category) $line .= " [{$c->category}]";
            if ($c->description) $line .= " — " . mb_substr($c->description, 0, 80);
            $lines[] = $line;
        }

        $block = "\n\nVERFUEGBARE VIDEOKURSE (empfiehl wenn thematisch passend):";
        $block .= "\n" . implode("\n", $lines);
        $block .= "\n\nWICHTIG: Empfiehl Kurse nur wenn der Kommentar thematisch dazu passt.";
        $block .= "\nBeispiel: \"Schau dir mal unseren Kurs 'XYZ' an, da geht es genau darum \xF0\x9F\x91\x8D\"";
        $block .= "\nNie aufdringlich. Maximal 1 Kurs pro Antwort. Oft ist KEIN Kurs-Tipp noetig.";

        return $block;
    }

    /**
     * Baut Produkt + Kurs-Kontext kombiniert
     */
    public static function getFullProductContext(int $webappId): string
    {
        $db = Database::getInstance();
        $parts = [];

        // Produkte aus product_catalog
        $products = $db->query(
            "SELECT name, price_display FROM product_catalog WHERE webapp_id = ? AND active = 1 LIMIT 5",
            [$webappId]
        );
        if (!empty($products)) {
            $parts[] = "Produkte: " . implode(", ", array_map(fn($p) => "{$p->name} ({$p->price_display})", $products));
        }

        // Kurse
        $courseBlock = self::getContextBlock($webappId);
        if ($courseBlock) $parts[] = $courseBlock;

        return implode("\n", $parts);
    }
}
