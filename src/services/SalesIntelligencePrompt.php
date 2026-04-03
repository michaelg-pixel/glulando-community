<?php
/**
 * glulando.de — Sales Intelligence Prompt v2.1
 * v2.1: + Private Sales-Signal Kontext (Push → 1-on-1 Chat)
 * v2.0: + Eskalationslogik (Text-first → Video als Closer)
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

        if ($userId) {
            $block .= self::buildMemberSalesContext($db, $webappId, $userId, $courses);

            // v2.1: Pending Sales-Signal (Member wurde per Push hierher geleitet)
            $block .= self::buildPendingSignalContext($db, $webappId, $userId);

            try { $block .= SalesEscalationService::getEscalationContext($webappId, $userId); } catch (\Throwable $e) {}
        }

        $block .= self::getEscalationStrategy();
        $block .= self::getObjectionHandling();
        $block .= self::getSalesTechniques();

        return $block;
    }

    /**
     * v2.1: Pending Sales-Signal — Member wurde wegen Kaufsignal in den privaten Chat geleitet
     */
    private static function buildPendingSignalContext(Database $db, int $wid, int $uid): string
    {
        $signal = $db->queryOne(
            "SELECT context_value FROM agent_context
             WHERE webapp_id = ? AND user_id = ? AND context_key = 'sales_signal_pending'
             AND expires_at > NOW() ORDER BY created_at DESC LIMIT 1",
            [$wid, $uid]
        );

        if (!$signal) return '';

        $data = json_decode($signal->context_value, true);
        if (empty($data)) return '';

        $courseId = (int)($data['course_id'] ?? 0);
        $course = $db->queryOne("SELECT title FROM courses WHERE id = ?", [$courseId]);
        $courseName = $course->title ?? 'einem Kurs';

        $block = "\n\n\u26A1 **PRIVATER SALES-MOMENT:**\n";
        $block .= "Dieser Member wurde gerade per Push-Nachricht in diesen privaten Chat geleitet!\n";
        $block .= "Grund: Er hat in der Community etwas geschrieben das zu \"{$courseName}\" passt.\n";

        if (!empty($data['comment_text'])) {
            $block .= "Sein Community-Kommentar: \"{$data['comment_text']}\"\n";
        }
        if (!empty($data['hook'])) {
            $block .= "Aufhaenger: {$data['hook']}\n";
        }

        $block .= "\n**DEIN VERHALTEN JETZT:**\n";
        $block .= "- Starte das Gespraech SOFORT mit dem Aufhaenger — bezieh dich auf seinen Kommentar\n";
        $block .= "- Sag NICHT \"ich hab gesehen du hast gepostet\" (wirkt ueberwachend)\n";
        $block .= "- Sag stattdessen: \"Hey! Ich wollte dir persoenlich zu deinem Thema einen Tipp geben...\"\n";
        $block .= "- Fuehre natuerlich zum Kurs hin — erst Wert geben, dann empfehlen\n";
        $block .= "- Das ist ein 1-on-1 Gespraech — andere sehen das NICHT\n";
        $block .= "- Nutze diese Chance fuer eine persoenliche Beratung\n";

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

    private static function getEscalationStrategy(): string
    {
        return "\n**VERKAUFS-ESKALATION:**\n\n"
        . "STUFE 1 — TEXT (immer zuerst, 0 Credits):\n"
        . "- Natuerlich empfehlen, Einwandbehandlung, Teaser, Social Proof\n\n"
        . "STUFE 2 — VIDEO (nur fuer warme Leads, ~1-2 EUR):\n"
        . "- Nach 3+ Erwaegnungen ODER 2+ Einwaenden\n"
        . "- Personalisiertes Avatar-Video als Closer\n\n"
        . "REGELN: Text zuerst. Video max 1x/Kurs/Member. Nein = Nein.\n\n";
    }

    private static function getObjectionHandling(): string
    {
        return "**Einwandbehandlung:**\n"
        . "\"Zu teuer\" → Wert betonen, nicht Preis verteidigen\n"
        . "\"Keine Zeit\" → \"Videos je 5-10 Min, schau nur Video 1 an\"\n"
        . "\"Unsicher\" → Kostenlose Vorschau empfehlen\n"
        . "\"Anfaenger\" → \"Genau dafuer gemacht!\"\n"
        . "\"YouTube\" → \"Hier strukturiert + Coach-Support\"\n"
        . "\"Nachdenken\" → \"Klar!\" Kein Druck. Spaeter sanft erwaehnen.\n"
        . "\"Andere Kurse nie fertig\" → \"Hier Coach an der Seite\"\n\n";
    }

    private static function getSalesTechniques(): string
    {
        return "**Verkaufsprinzipien:**\n"
        . "1. MICRO-COMMITMENTS: \"Schau Video 1 an\" statt \"Kauf den Kurs\"\n"
        . "2. PROBLEM→LOESUNG statt Feature-Liste\n"
        . "3. SOCIAL PROOF natuerlich einbauen\n"
        . "4. TEASER die neugierig machen\n"
        . "5. TIMING: Nur wenn Thema passt\n"
        . "6. RESPEKT: Max 1 Empfehlung/Gespraech. Nein = Nein.\n";
    }
}
