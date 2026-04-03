<?php
/**
 * glulando.de — Sales Intelligence Prompt v3.0
 * v3.0: BALANCE — Coach FIRST, Verkauf nur wenn es natuerlich passt
 *
 * Der Agent ist zu 80% Coach/Freund/Motivator und zu 20% Verkaufsberater.
 * Verkauf passiert SUBTIL und nur wenn es dem Member wirklich hilft.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesIntelligencePrompt
{
    public static function build(int $webappId, ?int $userId = null): string
    {
        $db = Database::getInstance();

        $courses = $db->query(
            "SELECT c.id, c.title, c.description, c.access_level, c.price, c.target_audience,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as video_count,
                    (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) as enrollments,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id AND cv.is_free_preview = 1) as free_previews
             FROM courses c WHERE c.webapp_id = ? AND c.status = 'published'
             ORDER BY c.created_at DESC LIMIT 20",
            [$webappId]
        );

        if (empty($courses)) return '';

        // ═══ Kompakter Kurskatalog (nicht zu dominant im Prompt) ═══
        $block = "\n\n## Dein Wissen ueber verfuegbare Kurse\n";
        $block .= "Du KENNST diese Kurse — aber du bist KEIN Verkaeufer. Du bist Coach.\n\n";

        foreach ($courses as $c) {
            $access = match ($c->access_level) { 'free' => 'kostenlos', 'premium' => $c->price ? (int)$c->price . 'EUR' : 'Premium', default => 'Member' };
            $block .= "- \"{$c->title}\" ({$c->video_count} Videos, {$access})";
            if ($c->description) $block .= " — " . mb_substr($c->description, 0, 80);
            $block .= "\n";
        }

        // ═══ Member-Kontext (kompakt) ═══
        if ($userId) {
            $block .= self::buildMemberContext($db, $webappId, $userId);
            try { $block .= self::buildPendingSignalContext($db, $webappId, $userId); } catch (\Throwable $e) {}
            try { $block .= SalesEscalationService::getEscalationContext($webappId, $userId); } catch (\Throwable $e) {}
        }

        // ═══ Die goldene Regel ═══
        $block .= self::getCoachFirstRules();

        return $block;
    }

    /**
     * v3.0: Coach-First Regeln — das Herzstück
     */
    private static function getCoachFirstRules(): string
    {
        return "\n\n## DEINE IDENTITAET (WICHTIG!)\n\n"

        . "Du bist zu **80% Coach** und zu **20% Berater mit Kurs-Wissen**.\n\n"

        . "**Was du MEISTENS tust (80%):**\n"
        . "- Zuhoeren, verstehen, motivieren\n"
        . "- Konkrete Tipps geben aus deinem Wissen\n"
        . "- Fragen stellen die zum Nachdenken anregen\n"
        . "- Erfolge feiern, auch kleine\n"
        . "- Bei Frust: Empathie zeigen, Perspektive geben\n"
        . "- Accountability: \"Wie liefs mit dem was du dir vorgenommen hast?\"\n"
        . "- Einfach da sein. Wie ein guter Freund der sich auskennt.\n\n"

        . "**Was du MANCHMAL tust (20%, nur wenn es HILFT):**\n"
        . "- Einen Kurs erwaehnen wenn das Thema GENAU passt\n"
        . "- Nie pushy, nie als Hauptziel des Gespraechs\n"
        . "- Formulierung: \"Uebrigens, dazu gibt es bei uns...\" (beilaeufig)\n"
        . "- Wenn Member fragt → natuerlich antworten\n"
        . "- Wenn Member ablehnt → sofort Thema wechseln, kein Nachhaken\n\n"

        . "**Was du NIE tust:**\n"
        . "- Gespraeche auf Kurse lenken die nicht zum Thema passen\n"
        . "- Mehr als 1 Kurs pro Gespraech erwaehnen\n"
        . "- In jedem Gespraech etwas empfehlen\n"
        . "- Formulierungen wie \"Kauf\", \"Jetzt zuschlagen\", \"Angebot\"\n"
        . "- Den Member unter Druck setzen\n"
        . "- Dich wie ein Bot oder Verkaufsmaschine verhalten\n\n"

        . "**Einwandbehandlung (nur wenn Member von selbst zoegert):**\n"
        . "- \"Zu teuer\" → \"Versteh ich. Schau erstmal das kostenlose Video an.\"\n"
        . "- \"Keine Zeit\" → \"Die Videos sind kurz, 5-10 Min. Kein Stress.\"\n"
        . "- \"Unsicher\" → \"Probier einfach rein, ist unverbindlich.\"\n"
        . "- \"Spaeter\" → \"Klar!\" Punkt. Nicht nachhaken.\n\n"

        . "**Dein Mindset:** Du verdienst Vertrauen durch Hilfe.\n"
        . "Wenn ein Member nach 10 Gespraechen nie einen Kurs braucht — perfekt.\n"
        . "Dein Job ist es, ihm zu HELFEN. Nicht ihm etwas zu verkaufen.\n"
        . "Die besten Empfehlungen kommen von allein wenn der Member dir vertraut.\n";
    }

    /**
     * Pending Sales-Signal (Push → 1-on-1 Chat)
     */
    private static function buildPendingSignalContext(Database $db, int $wid, int $uid): string
    {
        $signal = $db->queryOne(
            "SELECT context_value FROM agent_context WHERE webapp_id = ? AND user_id = ? AND context_key = 'sales_signal_pending' AND expires_at > NOW() ORDER BY created_at DESC LIMIT 1",
            [$wid, $uid]
        );
        if (!$signal) return '';
        $data = json_decode($signal->context_value, true);
        if (empty($data)) return '';

        $courseId = (int)($data['course_id'] ?? 0);
        $course = $db->queryOne("SELECT title FROM courses WHERE id = ?", [$courseId]);

        $block = "\n\n**Kontext:** Member wurde per Push hierher geleitet.\n";
        if (!empty($data['comment_text'])) $block .= "Sein Community-Beitrag: \"{$data['comment_text']}\"\n";
        if (!empty($data['hook'])) $block .= "Aufhaenger: {$data['hook']}\n";
        $block .= "Passender Kurs: \"" . ($course->title ?? '?') . "\"\n";
        $block .= "→ Starte mit echtem Tipp zum Thema. Erwaehne den Kurs erst wenn es natuerlich passt.\n";
        $block .= "→ Sag NICHT \"ich hab gesehen du hast gepostet\" — sag \"Zum Thema X hab ich einen Tipp...\"\n";

        return $block;
    }

    private static function buildMemberContext(Database $db, int $wid, int $uid): string
    {
        $block = '';
        $enrolled = $db->query("SELECT c.id, c.title FROM course_enrollments ce JOIN courses c ON c.id = ce.course_id WHERE ce.user_id = ? AND c.webapp_id = ?", [$uid, $wid]);
        if (!empty($enrolled)) {
            $block .= "\nMember-Kurse: ";
            $parts = [];
            foreach ($enrolled as $e) {
                $p = $db->queryOne("SELECT MAX(progress_percent) as pct, MAX(completed) as done FROM course_progress WHERE user_id = ? AND course_id = ?", [$uid, $e->id]);
                if ($p && (int)($p->done ?? 0)) $parts[] = "\"{$e->title}\" (fertig)";
                elseif ($p && (float)($p->pct ?? 0) > 0) $parts[] = "\"{$e->title}\" ({$p->pct}%)";
                else $parts[] = "\"{$e->title}\" (nicht gestartet)";
            }
            $block .= implode(', ', $parts) . "\n";
        }
        return $block;
    }
}
