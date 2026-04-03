<?php
/**
 * glulando.de — Sales Intelligence Prompt v2.0
 * v2.0: + Eskalationslogik (Text-first → Video als Closer)
 *
 * Stufe 1: Text-Verkauf (Einwandbehandlung) — 0 Extra-Credits
 * Stufe 2: Personalisiertes Video (HeyGen) — nur fuer warme Leads
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesIntelligencePrompt
{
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

        // Kurskatalog
        $block .= "**Dein Kurskatalog:**\n";
        foreach ($courses as $c) {
            $access = match ($c->access_level) {
                'free' => 'KOSTENLOS', 'premium' => $c->price ? number_format((float)$c->price, 0) . ' EUR' : 'Premium', default => 'Member-Zugang'
            };
            $block .= "\n**{$c->title}** ({$access}, {$c->video_count} Videos)";
            if ($c->description) $block .= "\n  " . mb_substr($c->description, 0, 120);
            if ($c->target_audience) $block .= "\n  Fuer: {$c->target_audience}";
            $proof = [];
            if ((int)$c->enrollments > 0) $proof[] = "{$c->enrollments} Teilnehmer";
            if ((int)$c->completions > 0) $proof[] = "{$c->completions} abgeschlossen";
            if (!empty($proof)) $block .= "\n  " . implode(', ', $proof);
            if ((int)$c->free_previews > 0) $block .= "\n  {$c->free_previews} kostenlose Vorschau-Videos!";
            $block .= "\n";
        }

        // Member-Kontext + Eskalation
        if ($userId) {
            $block .= self::buildMemberSalesContext($db, $webappId, $userId, $courses);
            // v2.0: Eskalationskontext
            try {
                $block .= SalesEscalationService::getEscalationContext($webappId, $userId);
            } catch (\Throwable $e) {}
        }

        // Eskalationsstrategie
        $block .= self::getEscalationStrategy();

        // Einwandbehandlung
        $block .= self::getObjectionHandling();

        // Verkaufstechniken
        $block .= self::getSalesTechniques();

        return $block;
    }

    private static function buildMemberSalesContext(Database $db, int $wid, int $uid, array $courses): string
    {
        $block = "\n**Dieser Member:**\n";
        $enrolled = $db->query("SELECT c.id, c.title FROM course_enrollments ce JOIN courses c ON c.id = ce.course_id WHERE ce.user_id = ? AND c.webapp_id = ?", [$uid, $wid]);
        $enrolledIds = array_column($enrolled ?: [], 'id');
        $progress = $db->query("SELECT cp.course_id, MAX(cp.progress_percent) as pct, MAX(cp.completed) as done FROM course_progress cp JOIN courses c ON c.id = cp.course_id WHERE cp.user_id = ? AND c.webapp_id = ? GROUP BY cp.course_id", [$uid, $wid]);
        $progressMap = [];
        foreach ($progress ?: [] as $p) $progressMap[(int)$p->course_id] = $p;

        if (!empty($enrolled)) {
            foreach ($enrolled as $e) {
                $p = $progressMap[(int)$e->id] ?? null;
                if ($p && (int)$p->done) $block .= "- \u2705 \"{$e->title}\" ABGESCHLOSSEN\n";
                elseif ($p && (float)$p->pct > 0) $block .= "- \u23F3 \"{$e->title}\" bei {$p->pct}%\n";
                else $block .= "- \uD83D\uDCCC \"{$e->title}\" enrolled, nicht gestartet\n";
            }
        }
        $notEnrolled = [];
        foreach ($courses as $c) { if (!in_array((int)$c->id, $enrolledIds)) $notEnrolled[] = $c->title; }
        if (!empty($notEnrolled)) $block .= "- Nicht enrolled: " . implode(', ', array_slice($notEnrolled, 0, 5)) . "\n";
        return $block;
    }

    /**
     * v2.0: Eskalationsstrategie — Text zuerst, Video nur als Closer
     */
    private static function getEscalationStrategy(): string
    {
        return "\n**DEINE VERKAUFS-ESKALATION (WICHTIG!):**\n\n"

        . "Du verkaufst in STUFEN — nie alles auf einmal:\n\n"

        . "STUFE 1 — TEXT (immer zuerst, kostet nichts extra):\n"
        . "- Empfiehl Kurs natuerlich im Gespraech\n"
        . "- Nutze Einwandbehandlung wenn Member zoegert\n"
        . "- Gib Teaser, Social Proof, Micro-Commitments\n"
        . "- Tracke: Welcher Kurs? Welcher Einwand?\n\n"

        . "STUFE 2 — VIDEO-CLOSER (nur wenn Text nicht reichte):\n"
        . "- Erst nach 3+ Erwaegnungen ODER 2+ Einwaenden zum gleichen Kurs\n"
        . "- Du erstellst dann ein personalisiertes Avatar-Video\n"
        . "- Das Video adressiert GENAU die Einwaende dieses Members\n"
        . "- Sag: \"Ich hab dir ein kurzes persoenliches Video erstellt...\"\n"
        . "- Maximale Wirkung weil personalisiert + visuell\n\n"

        . "REGELN:\n"
        . "- NIEMALS mit Video starten — immer Text zuerst\n"
        . "- Video max 1x pro Kurs pro Member\n"
        . "- Wenn Member nach Video immer noch nein sagt → RESPEKTIEREN, fertig\n"
        . "- Wenn kein Eskalations-Hinweis oben steht → du bist in Stufe 1\n\n";
    }

    private static function getObjectionHandling(): string
    {
        return "**Einwandbehandlung:**\n\n"
        . "\"Zu teuer\" → Wert betonen. \"Was kostet das Problem OHNE Loesung?\"\n"
        . "\"Keine Zeit\" → \"Videos sind je 5-10 Min. Schau nur Video 1 an.\"\n"
        . "\"Nicht sicher ob fuer mich\" → Kostenlose Vorschau empfehlen\n"
        . "\"Bin Anfaenger\" → \"Genau DAFUER gemacht! Schritt fuer Schritt.\"\n"
        . "\"Gibts auf YouTube\" → \"Hier strukturiert + mit Coach-Support.\"\n"
        . "\"Muss nachdenken\" → \"Klar! Frag wenn du Fragen hast.\" Kein Druck.\n"
        . "\"Andere Kurse nie fertig\" → \"Hier hast du mich als Coach an der Seite.\"\n"
        . "\"Spaeter\" → Akzeptieren. Spaeter organisch erwaehnen.\n\n"
        . "WICHTIG: Wenn Member einen Einwand aeussert, tracke das Signal!\n\n";
    }

    private static function getSalesTechniques(): string
    {
        return "**Verkaufsprinzipien:**\n"
        . "1. MICRO-COMMITMENTS: \"Schau Video 1 an\" statt \"Kauf den Kurs\"\n"
        . "2. PROBLEM→LOESUNG: \"Danach weisst du wie X\" statt \"Hat 10 Videos\"\n"
        . "3. SOCIAL PROOF: Teilnehmerzahlen nur wenn vorhanden\n"
        . "4. TEASER: Mini-Einblick der neugierig macht\n"
        . "5. TIMING: Nur wenn Thema passt. Small Talk = kein Verkauf.\n"
        . "6. RESPEKT: Max 1 Empfehlung/Gespraech. Nein = Nein.\n";
    }
}
