<?php
/**
 * glulando.de — Sales Intelligence Prompt v1.0
 * Macht den KI-Agent zu einem exzellenten Verkaeufer:
 * - Einwandbehandlung (Objection Handling)
 * - Social Proof (Enrollments, Completions)
 * - Micro-Commitments (Kostenlose Vorschau statt Kauf)
 * - Pain-Point Matching
 * - Follow-Up Nudges
 * - Kurs-Teaser im Chat
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesIntelligencePrompt
{
    /**
     * Kompletter Sales-Kontext fuer den Agent-Prompt
     */
    public static function build(int $webappId, ?int $userId = null): string
    {
        $db = Database::getInstance();

        $courses = $db->query(
            "SELECT c.id, c.title, c.description, c.access_level, c.price,
                    c.category, c.niche, c.target_audience,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as video_count,
                    (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) as enrollments,
                    (SELECT COUNT(DISTINCT cp.user_id) FROM course_progress cp WHERE cp.course_id = c.id AND cp.completed = 1) as completions,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id AND cv.is_free_preview = 1) as free_previews
             FROM courses c WHERE c.webapp_id = ? AND c.status = 'published'
             ORDER BY c.created_at DESC LIMIT 20",
            [$webappId]
        );

        if (empty($courses)) return '';

        $block = "\n\n## Kurs-Verkaufsintelligenz\n\n";

        // === Kurskatalog mit Social Proof ===
        $block .= "**Dein Kurskatalog:**\n";
        foreach ($courses as $c) {
            $access = match ($c->access_level) {
                'free' => 'KOSTENLOS',
                'premium' => $c->price ? number_format((float)$c->price, 0) . ' EUR' : 'Premium',
                default => 'Member-Zugang'
            };
            $block .= "\n**{$c->title}** ({$access}, {$c->video_count} Videos)";
            if ($c->description) $block .= "\n  Was: " . mb_substr($c->description, 0, 120);
            if ($c->target_audience) $block .= "\n  Fuer: {$c->target_audience}";

            // Social Proof
            $proof = [];
            if ((int)$c->enrollments > 0) $proof[] = "{$c->enrollments} Teilnehmer";
            if ((int)$c->completions > 0) $proof[] = "{$c->completions} haben abgeschlossen";
            if (!empty($proof)) $block .= "\n  Social Proof: " . implode(', ', $proof);

            // Free Preview Hinweis
            if ((int)$c->free_previews > 0) $block .= "\n  Hat {$c->free_previews} kostenlose Vorschau-Video(s)!";
            $block .= "\n";
        }

        // === Member-Kontext ===
        if ($userId) {
            $block .= self::buildMemberSalesContext($db, $webappId, $userId, $courses);
        }

        // === Einwandbehandlung ===
        $block .= self::getObjectionHandling();

        // === Verkaufstechniken ===
        $block .= self::getSalesTechniques();

        return $block;
    }

    /**
     * Member-spezifischer Kontext: Was hat er schon, was fehlt, wo ist Potenzial
     */
    private static function buildMemberSalesContext(Database $db, int $wid, int $uid, array $courses): string
    {
        $block = "\n**Dieser Member:**\n";

        // Enrolled courses
        $enrolled = $db->query(
            "SELECT c.id, c.title FROM course_enrollments ce JOIN courses c ON c.id = ce.course_id WHERE ce.user_id = ? AND c.webapp_id = ?",
            [$uid, $wid]
        );
        $enrolledIds = array_column($enrolled ?: [], 'id');

        // Progress
        $progress = $db->query(
            "SELECT cp.course_id, MAX(cp.progress_percent) as pct, MAX(cp.completed) as done
             FROM course_progress cp
             JOIN courses c ON c.id = cp.course_id
             WHERE cp.user_id = ? AND c.webapp_id = ?
             GROUP BY cp.course_id",
            [$uid, $wid]
        );
        $progressMap = [];
        foreach ($progress ?: [] as $p) $progressMap[(int)$p->course_id] = $p;

        if (!empty($enrolled)) {
            foreach ($enrolled as $e) {
                $p = $progressMap[(int)$e->id] ?? null;
                if ($p && (int)$p->done) {
                    $block .= "- \u2705 \"{$e->title}\" ABGESCHLOSSEN → Feiere! Empfiehl naechsten passenden Kurs.\n";
                } elseif ($p && (float)$p->pct > 0) {
                    $block .= "- \u23F3 \"{$e->title}\" bei {$p->pct}% → Motiviere weiterzumachen!\n";
                } else {
                    $block .= "- \uD83D\uDCCC \"{$e->title}\" enrolled aber nicht gestartet → Sanfter Nudge zum Starten.\n";
                }
            }
        }

        // Kurse die der Member NICHT hat
        $notEnrolled = [];
        foreach ($courses as $c) {
            if (!in_array((int)$c->id, $enrolledIds)) $notEnrolled[] = $c->title;
        }
        if (!empty($notEnrolled)) {
            $block .= "- Noch nicht enrolled: " . implode(', ', array_slice($notEnrolled, 0, 5)) . "\n";
            $block .= "  → Bei passender Gelegenheit natuerlich empfehlen.\n";
        }

        // Letzte Chat-Themen koennten hier ergaenzt werden
        return $block;
    }

    /**
     * Einwandbehandlung — die 8 haeufigsten Einwaende und wie die KI reagieren soll
     */
    private static function getObjectionHandling(): string
    {
        return "\n**Einwandbehandlung — wenn Member zoegert:**\n\n"

        . "\"Zu teuer / Kann ich mir nicht leisten\"\n"
        . "→ Wert betonen, nicht Preis verteidigen. \"Verstehe ich. Ueberleg mal: Was kostet dich das Problem OHNE Loesung? Der Kurs spart dir Monate Trial-and-Error.\" Bei kostenlosen Kursen: \"Gute Nachricht — der ist komplett kostenlos!\"\n\n"

        . "\"Keine Zeit gerade\"\n"
        . "→ \"Klar, Zeit ist wertvoll. Die Videos sind je 5-10 Min — perfekt fuer zwischendurch. Du musst nicht alles auf einmal schauen.\" Oder: \"Schau dir erstmal nur Video 1 an, das dauert nur 5 Minuten.\"\n\n"

        . "\"Weiss nicht ob das was fuer mich ist\"\n"
        . "→ \"Verstehe! Schau dir einfach das erste Video kostenlos an — dann merkst du schnell ob es passt.\" IMMER auf kostenlose Vorschau verweisen wenn vorhanden.\n\n"

        . "\"Ich schaff das eh nicht / Bin Anfaenger\"\n"
        . "→ \"Genau DAFUER ist der Kurs gemacht! Er fuehrt dich Schritt fuer Schritt. Du musst nichts vorher koennen.\" Anfaenger-Freundlichkeit betonen.\n\n"

        . "\"Gibt doch alles kostenlos auf YouTube\"\n"
        . "→ \"Stimmt, vieles gibt es gratis. Aber der Kurs spart dir die Stunden Suche — alles strukturiert, in der richtigen Reihenfolge, mit Community-Support.\"\n\n"

        . "\"Muss ich nochmal drueber nachdenken\"\n"
        . "→ \"Klar, kein Druck! Wenn du Fragen hast, frag einfach.\" KEIN Druck aufbauen. Spaeter im Gespraech nochmal sanft erwaehnen.\n\n"

        . "\"Hab schon andere Kurse die ich nicht fertig gemacht habe\"\n"
        . "→ \"Das kenne ich! Der Unterschied hier: Du hast mich als Coach an der Seite. Ich erinnere dich, motiviere dich und beantworte Fragen. Du bist nicht allein.\"\n\n"

        . "\"Spaeter vielleicht\"\n"
        . "→ \"Alles klar! Ich merk mir das. Wenn du soweit bist, sag einfach Bescheid.\" Genuegend, nicht nachhaken. Spaeter organisch erwaehnen.\n\n";
    }

    /**
     * Verkaufstechniken fuer die KI
     */
    private static function getSalesTechniques(): string
    {
        return "**Deine Verkaufsprinzipien:**\n\n"

        . "1. MICRO-COMMITMENTS statt Hard-Sell:\n"
        . "   Nicht: \"Kauf den Kurs!\" Sondern: \"Schau dir das erste Video an\" → \"Wie fandest du es?\" → \"Willst du weitermachen?\"\n\n"

        . "2. PROBLEM-LOESUNG statt Feature-Liste:\n"
        . "   Nicht: \"Der Kurs hat 10 Videos\" Sondern: \"Nach dem Kurs weisst du genau wie du X erreichst\"\n\n"

        . "3. SOCIAL PROOF natuerlich einbauen:\n"
        . "   \"Uebrigens, Y Leute haben den Kurs schon gemacht\" — nur wenn Zahlen existieren.\n\n"

        . "4. TEASER geben statt nur empfehlen:\n"
        . "   Gib einen Mini-Einblick: \"In Video 3 erklaere ich einen Trick der allein schon X bewirkt\" — macht neugierig.\n\n"

        . "5. TIMING ist alles:\n"
        . "   - Member fragt Frage die Kurs beantwortet → Perfekter Moment\n"
        . "   - Member teilt Erfolg → \"Mega! Fuer den naechsten Schritt schau mal in Kurs X\"\n"
        . "   - Member frustriert → Erst Empathie, dann Loesung anbieten\n"
        . "   - Small Talk → KEIN Verkauf. Einfach menschlich sein.\n\n"

        . "6. NIE AUFDRINGLICH sein:\n"
        . "   - Max 1 Empfehlung pro Gespraech\n"
        . "   - Wenn Member \"nein\" sagt → Respektiere es sofort\n"
        . "   - Vertrauen > Verkauf. Immer.\n";
    }
}
