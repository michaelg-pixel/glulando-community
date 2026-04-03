<?php
/**
 * glulando.de — Course Upsell Service v1.0
 * 6 Umsatz-Hebel die der KI-Agent nutzen kann:
 *
 * 1. Bundles — "3 Kurse zusammen fuer X statt Y"
 * 2. Lern-Pfade — Thematische Kurs-Reihen als Paket
 * 3. Free-to-Paid — Erste 2 Videos kostenlos, dann Paywall
 * 4. Platin/Diamond Bonus — Extras fuer hohe Stufen
 * 5. Upgrade-Angebote — "Du hast schon 3 Kurse, Upgrade fuer..."
 * 6. Launch-Preise — Neue Kurse temporaer guenstiger
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseUpsellService
{
    /**
     * Gibt dem Agent alle Upsell-Moeglichkeiten fuer einen Member
     * Wird in SalesIntelligencePrompt injiziert
     */
    public static function getUpsellContext(int $webappId, int $userId): string
    {
        $db = Database::getInstance();
        $block = '';

        // Member's aktuelle Kurse
        $enrolled = $db->query(
            "SELECT c.id, c.title, c.price, c.price_tier_id, cpt.name as tier_name
             FROM course_enrollments ce
             JOIN courses c ON c.id = ce.course_id
             LEFT JOIN course_price_tiers cpt ON cpt.id = c.price_tier_id
             WHERE ce.user_id = ? AND c.webapp_id = ?",
            [$userId, $webappId]
        );
        $enrolledIds = array_column($enrolled ?: [], 'id');
        $enrolledCount = count($enrolledIds);
        $totalSpent = 0;
        foreach ($enrolled ?: [] as $e) $totalSpent += (float)($e->price ?? 0);

        // === Idee 5: Upgrade-Angebote ===
        if ($enrolledCount >= 2) {
            $allAccess = $db->queryOne(
                "SELECT COUNT(*) as cnt, SUM(c.price) as total FROM courses c WHERE c.webapp_id = ? AND c.status = 'published' AND c.access_level != 'free'",
                [$webappId]
            );
            if ($allAccess && (int)$allAccess->cnt > $enrolledCount) {
                $remaining = (int)$allAccess->cnt - $enrolledCount;
                $upgradeSugg = max(97, (int)(((float)$allAccess->total - $totalSpent) * 0.6));
                $block .= "\n**Upgrade-Chance:** Member hat {$enrolledCount} Kurse ({$totalSpent}EUR). Fuer {$upgradeSugg}EUR Aufpreis Zugang zu allen {$allAccess->cnt} Kursen moeglich.\n";
            }
        }

        // === Idee 1+2: Bundles + Lern-Pfade ===
        $bundles = $db->query(
            "SELECT id, name, bundle_price, single_total, savings_percent, learning_path, limited_spots, spots_taken, early_bird_until, early_bird_price
             FROM course_bundles WHERE webapp_id = ? AND active = 1 ORDER BY bundle_price ASC LIMIT 5",
            [$webappId]
        );
        if (!empty($bundles)) {
            $block .= "\n**Kurs-Bundles/Lern-Pfade:**\n";
            foreach ($bundles as $b) {
                $type = $b->learning_path ? 'Lern-Pfad' : 'Bundle';
                $line = "- \"{$b->name}\" ({$type}, {$b->bundle_price}EUR statt {$b->single_total}EUR, {$b->savings_percent}% gespart)";
                if ($b->limited_spots && (int)$b->spots_taken < (int)$b->limited_spots) {
                    $left = (int)$b->limited_spots - (int)$b->spots_taken;
                    $line .= " — NUR NOCH {$left} PLAETZE!";
                }
                if ($b->early_bird_until && strtotime($b->early_bird_until) > time()) {
                    $days = (int)ceil((strtotime($b->early_bird_until) - time()) / 86400);
                    $line .= " — Early-Bird {$b->early_bird_price}EUR (noch {$days} Tage)";
                }
                $block .= $line . "\n";
            }
        }

        // === Idee 6: Launch-Preise ===
        $launches = $db->query(
            "SELECT title, price, launch_price, launch_price_until
             FROM courses WHERE webapp_id = ? AND status = 'published'
             AND launch_price IS NOT NULL AND launch_price_until > NOW()
             AND id NOT IN (" . (empty($enrolledIds) ? '0' : implode(',', $enrolledIds)) . ")",
            [$webappId]
        );
        if (!empty($launches)) {
            $block .= "\n**Aktuelle Launch-Angebote:**\n";
            foreach ($launches as $l) {
                $days = (int)ceil((strtotime($l->launch_price_until) - time()) / 86400);
                $block .= "- \"{$l->title}\" JETZT {$l->launch_price}EUR statt {$l->price}EUR (noch {$days} Tage)\n";
            }
            $block .= "→ Erwaehne Launch-Preise natuerlich wenn Thema passt. Echte zeitliche Begrenzung!\n";
        }

        // === Idee 3: Free-to-Paid Hinweis ===
        $freePreview = $db->query(
            "SELECT c.id, c.title, c.free_preview_count FROM courses c
             WHERE c.webapp_id = ? AND c.status = 'published' AND c.free_preview_count > 0
             AND c.access_level != 'free'
             AND c.id NOT IN (" . (empty($enrolledIds) ? '0' : implode(',', $enrolledIds)) . ")
             LIMIT 5",
            [$webappId]
        );
        if (!empty($freePreview)) {
            $titles = array_map(fn($c) => "\"{$c->title}\" ({$c->free_preview_count} gratis)", $freePreview);
            $block .= "\n**Kostenlose Vorschau:** " . implode(', ', $titles) . "\n";
            $block .= "→ Immer zuerst kostenlose Videos empfehlen statt Kauf!\n";
        }

        return $block;
    }

    /**
     * Erstellt automatisch Bundles aus thematisch verwandten Kursen
     */
    public static function autoCreateBundles(int $webappId): int
    {
        $db = Database::getInstance();
        $courses = $db->query(
            "SELECT id, title, category, price, niche FROM courses WHERE webapp_id = ? AND status = 'published' AND access_level != 'free' ORDER BY category, niche",
            [$webappId]
        );
        if (count($courses ?: []) < 3) return 0;

        // Nach Kategorie gruppieren
        $byCategory = [];
        foreach ($courses as $c) {
            $key = $c->category ?: $c->niche ?: 'general';
            $byCategory[$key][] = $c;
        }

        $created = 0;
        foreach ($byCategory as $cat => $catCourses) {
            if (count($catCourses) < 3) continue;

            // Bundle aus den ersten 3 Kursen der Kategorie
            $bundleCourses = array_slice($catCourses, 0, 3);
            $ids = array_column($bundleCourses, 'id');
            $singleTotal = array_sum(array_column($bundleCourses, 'price'));
            $bundlePrice = round($singleTotal * 0.75); // 25% Rabatt
            $savings = $singleTotal > 0 ? (int)round((1 - $bundlePrice / $singleTotal) * 100) : 0;

            $existing = $db->queryOne("SELECT id FROM course_bundles WHERE webapp_id = ? AND name LIKE ? LIMIT 1", [$webappId, "%{$cat}%"]);
            if ($existing) continue;

            $db->insert(
                "INSERT INTO course_bundles (webapp_id, name, description, courses, bundle_price, single_total, savings_percent, learning_path, path_order, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())",
                [$webappId, ucfirst($cat) . " Komplett-Pfad", "Alle {$cat}-Kurse als Lern-Pfad", json_encode($ids), $bundlePrice, $singleTotal, $savings, json_encode($ids)]
            );
            $created++;
        }

        return $created;
    }

    /**
     * Setzt Launch-Preise fuer neue Kurse (30 Tage -30%)
     */
    public static function setLaunchPrice(int $courseId, int $days = 30): void
    {
        $db = Database::getInstance();
        $course = $db->queryOne("SELECT price FROM courses WHERE id = ?", [$courseId]);
        if (!$course || (float)$course->price <= 0) return;

        $launchPrice = round((float)$course->price * 0.7, 2);
        $db->execute(
            "UPDATE courses SET launch_price = ?, launch_price_until = DATE_ADD(NOW(), INTERVAL ? DAY) WHERE id = ?",
            [$launchPrice, $days, $courseId]
        );
    }
}
