<?php
/**
 * ContentPerformanceAgentContext v1.0
 * Gibt dem KI-Agent (Bubble) Wissen ueber Content-Performance.
 *
 * Wird in AgentSystemPromptBuilder als neue Schicht eingefuegt.
 * Zeigt dem Admin proaktiv:
 *   - Top-Performer und Unterperformer
 *   - Nischen-Vergleiche und Benchmarks
 *   - Datenbasierte Empfehlungen
 *   - Warnungen bei Problemen
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContentPerformanceAgentContext
{
    /**
     * Baut den Kontext-Block fuer den Agent System Prompt.
     * Nur fuer Admin-Agents (coach, navigator, content, sales).
     */
    public static function forAgent(int $webappId, string $agentType): string
    {
        if (!in_array($agentType, ['coach', 'navigator', 'content', 'sales'])) return '';

        $db = Database::getInstance();
        $block = '';

        // 1. Content-Uebersicht holen
        $overview = self::getContentOverview($db, $webappId);
        if (empty($overview)) return '';

        $block .= "\n\n## Content-Performance dieser Community\n";

        // 2. Top-Performer zeigen
        $tops = self::getTopPerformers($db, $webappId);
        if (!empty($tops)) {
            $block .= "\n### Top-Performer:\n";
            foreach ($tops as $t) {
                $block .= "- {$t['icon']} **{$t['title']}** ({$t['type']}): {$t['metric']}\n";
            }
        }

        // 3. Unterperformer + Warnungen
        $warnings = self::getWarnings($db, $webappId);
        if (!empty($warnings)) {
            $block .= "\n### Achtung — braucht Aufmerksamkeit:\n";
            foreach ($warnings as $w) {
                $block .= "- {$w}\n";
            }
        }

        // 4. Nischen-Vergleich
        $benchmarks = self::getNicheBenchmarks($db, $webappId);
        if (!empty($benchmarks)) {
            $block .= "\n### Nischen-Vergleich:\n";
            foreach ($benchmarks as $b) {
                $block .= "- {$b}\n";
            }
        }

        // 5. Datenbasierte Empfehlungen
        $tips = self::getSmartTips($db, $webappId);
        if (!empty($tips)) {
            $block .= "\n### Datenbasierte Empfehlungen:\n";
            foreach ($tips as $tip) {
                $block .= "- {$tip}\n";
            }
        }

        // 6. Verhaltensregeln fuer den Agent
        $block .= "\n**Dein Verhalten zu Content-Performance:**\n"
            . "- Erwaehne Performance-Daten wenn der Admin nach Ergebnissen fragt\n"
            . "- Bei Unterperformern: schlage konkrete Verbesserungen vor\n"
            . "- Bei Top-Performern: feiere den Erfolg und schlage vor, das Muster zu wiederholen\n"
            . "- Wenn Admin neuen Content plant: empfehle bewaehrte Strukturen aus den Daten\n"
            . "- Nenne immer konkrete Zahlen — keine vagen Aussagen\n"
            . "- Bei Fragen zu Conversion/Completion verweise auf echte Daten\n";

        return $block;
    }

    // ═══════════════════════════════════════════════════════════

    private static function getContentOverview(Database $db, int $webappId): array
    {
        $stats = $db->queryOne(
            "SELECT
                COUNT(CASE WHEN content_type='course' THEN 1 END) as courses,
                COUNT(CASE WHEN content_type='webinar' THEN 1 END) as webinars,
                COUNT(CASE WHEN content_type='vsl' THEN 1 END) as vsls,
                COUNT(CASE WHEN content_type='funnel' THEN 1 END) as funnels
             FROM content_performance WHERE webapp_id = ?",
            [$webappId]
        );
        if (!$stats) return [];

        $total = (int)$stats->courses + (int)$stats->webinars
               + (int)$stats->vsls + (int)$stats->funnels;
        return $total > 0 ? [
            'courses' => (int)$stats->courses,
            'webinars' => (int)$stats->webinars,
            'vsls' => (int)$stats->vsls,
            'funnels' => (int)$stats->funnels,
            'total' => $total,
        ] : [];
    }

    private static function getTopPerformers(Database $db, int $webappId): array
    {
        $tops = [];

        // Bester Kurs (Completion)
        $bestCourse = $db->queryOne(
            "SELECT cp.content_id, cp.completion_rate, cp.avg_watch_percent,
                    c.title
             FROM content_performance cp
             LEFT JOIN courses c ON c.id = cp.content_id
             WHERE cp.webapp_id = ? AND cp.content_type = 'course'
               AND cp.completion_rate IS NOT NULL
             ORDER BY cp.completion_rate DESC LIMIT 1",
            [$webappId]
        );
        if ($bestCourse && $bestCourse->completion_rate > 0) {
            $tops[] = [
                'icon' => '🎓', 'type' => 'Kurs',
                'title' => $bestCourse->title ?: "Kurs #{$bestCourse->content_id}",
                'metric' => "{$bestCourse->completion_rate}% Completion, {$bestCourse->avg_watch_percent}% Watch",
            ];
        }

        // Bestes Webinar (Conversion)
        $bestWebinar = $db->queryOne(
            "SELECT cp.content_id, cp.conversion_rate, cp.avg_watch_percent,
                    w.title
             FROM content_performance cp
             LEFT JOIN webinars w ON w.id = cp.content_id
             WHERE cp.webapp_id = ? AND cp.content_type = 'webinar'
               AND cp.conversion_rate IS NOT NULL
             ORDER BY cp.conversion_rate DESC LIMIT 1",
            [$webappId]
        );
        if ($bestWebinar && $bestWebinar->conversion_rate > 0) {
            $tops[] = [
                'icon' => '📺', 'type' => 'Webinar',
                'title' => $bestWebinar->title ?: "Webinar #{$bestWebinar->content_id}",
                'metric' => "{$bestWebinar->conversion_rate}% Conversion",
            ];
        }

        // Bester Funnel (Conversion + Revenue)
        $bestFunnel = $db->queryOne(
            "SELECT cp.content_id, cp.conversion_rate, cp.revenue_generated,
                    cp.total_views, f.title
             FROM content_performance cp
             LEFT JOIN funnels f ON f.id = cp.content_id
             WHERE cp.webapp_id = ? AND cp.content_type = 'funnel'
               AND cp.conversion_rate IS NOT NULL AND cp.total_views >= 10
             ORDER BY cp.conversion_rate DESC LIMIT 1",
            [$webappId]
        );
        if ($bestFunnel && $bestFunnel->conversion_rate > 0) {
            $rev = $bestFunnel->revenue_generated > 0
                ? ", EUR " . round($bestFunnel->revenue_generated) . " Umsatz" : '';
            $tops[] = [
                'icon' => '🎯', 'type' => 'Funnel',
                'title' => $bestFunnel->title ?: "Funnel #{$bestFunnel->content_id}",
                'metric' => "{$bestFunnel->conversion_rate}% Conversion, {$bestFunnel->total_views} Views{$rev}",
            ];
        }

        return $tops;
    }

    private static function getWarnings(Database $db, int $webappId): array
    {
        $warnings = [];

        // Kurse mit niedriger Completion
        $lowCourses = $db->query(
            "SELECT cp.content_id, cp.completion_rate, c.title
             FROM content_performance cp
             LEFT JOIN courses c ON c.id = cp.content_id
             WHERE cp.webapp_id = ? AND cp.content_type = 'course'
               AND cp.completion_rate IS NOT NULL AND cp.completion_rate < 30
               AND cp.total_views >= 5
             ORDER BY cp.completion_rate ASC LIMIT 2",
            [$webappId]
        );
        foreach ($lowCourses as $lc) {
            $name = $lc->title ?: "Kurs #{$lc->content_id}";
            $warnings[] = "🎓 \"{$name}\" hat nur {$lc->completion_rate}% Completion "
                . "— Module kuerzen oder Engagement-Elemente einbauen?";
        }

        // Webinare mit niedrigem Watch-Prozent
        $lowWebinars = $db->query(
            "SELECT cp.content_id, cp.avg_watch_percent, cp.conversion_rate, w.title
             FROM content_performance cp
             LEFT JOIN webinars w ON w.id = cp.content_id
             WHERE cp.webapp_id = ? AND cp.content_type = 'webinar'
               AND cp.avg_watch_percent IS NOT NULL AND cp.avg_watch_percent < 40
               AND cp.total_views >= 5
             ORDER BY cp.avg_watch_percent ASC LIMIT 2",
            [$webappId]
        );
        foreach ($lowWebinars as $lw) {
            $name = $lw->title ?: "Webinar #{$lw->content_id}";
            $warnings[] = "📺 \"{$name}\" wird nur zu {$lw->avg_watch_percent}% geschaut "
                . "— Hook staerker machen oder Laenge kuerzen?";
        }

        // Funnels mit niedriger Conversion bei genuegend Traffic
        $lowFunnels = $db->query(
            "SELECT cp.content_id, cp.conversion_rate, cp.total_views, f.title
             FROM content_performance cp
             LEFT JOIN funnels f ON f.id = cp.content_id
             WHERE cp.webapp_id = ? AND cp.content_type = 'funnel'
               AND cp.conversion_rate IS NOT NULL AND cp.conversion_rate < 2
               AND cp.total_views >= 50
             ORDER BY cp.conversion_rate ASC LIMIT 2",
            [$webappId]
        );
        foreach ($lowFunnels as $lf) {
            $name = $lf->title ?: "Funnel #{$lf->content_id}";
            $warnings[] = "🎯 \"{$name}\" hat nur {$lf->conversion_rate}% Conversion "
                . "bei {$lf->total_views} Views — Headline, CTA oder Angebot pruefen?";
        }

        return array_slice($warnings, 0, 4);
    }

    private static function getNicheBenchmarks(Database $db, int $webappId): array
    {
        $wa = $db->queryOne("SELECT niche FROM webapps WHERE id = ?", [$webappId]);
        $niche = strtolower(trim($wa->niche ?? ''));
        if (empty($niche)) return [];

        $benchmarks = [];

        // Admin-Durchschnitt vs Nischen-Durchschnitt
        $adminAvg = $db->queryOne(
            "SELECT AVG(completion_rate) as avg_comp, AVG(conversion_rate) as avg_conv
             FROM content_performance
             WHERE webapp_id = ? AND (completion_rate IS NOT NULL OR conversion_rate IS NOT NULL)",
            [$webappId]
        );
        $nicheAvg = $db->queryOne(
            "SELECT AVG(completion_rate) as avg_comp, AVG(conversion_rate) as avg_conv
             FROM content_performance
             WHERE niche = ? AND webapp_id != ?
               AND (completion_rate IS NOT NULL OR conversion_rate IS NOT NULL)",
            [$niche, $webappId]
        );

        if ($adminAvg && $nicheAvg) {
            $adminComp = round((float)($adminAvg->avg_comp ?? 0), 1);
            $nicheComp = round((float)($nicheAvg->avg_comp ?? 0), 1);
            $adminConv = round((float)($adminAvg->avg_conv ?? 0), 1);
            $nicheConv = round((float)($nicheAvg->avg_conv ?? 0), 1);

            if ($nicheComp > 0 && $adminComp > 0) {
                $diff = round($adminComp - $nicheComp, 1);
                $emoji = $diff >= 0 ? '📈' : '📉';
                $label = $diff >= 0 ? 'ueber' : 'unter';
                $benchmarks[] = "{$emoji} Kurs-Completion: {$adminComp}% "
                    . "(Nische '{$niche}': {$nicheComp}% — du liegst {$diff}% {$label} Durchschnitt)";
            }
            if ($nicheConv > 0 && $adminConv > 0) {
                $diff = round($adminConv - $nicheConv, 1);
                $emoji = $diff >= 0 ? '📈' : '📉';
                $label = $diff >= 0 ? 'ueber' : 'unter';
                $benchmarks[] = "{$emoji} Conversion: {$adminConv}% "
                    . "(Nische '{$niche}': {$nicheConv}% — {$diff}% {$label} Durchschnitt)";
            }
        }

        return $benchmarks;
    }

    private static function getSmartTips(Database $db, int $webappId): array
    {
        $tips = [];
        $wa = $db->queryOne("SELECT niche FROM webapps WHERE id = ?", [$webappId]);
        $niche = strtolower(trim($wa->niche ?? ''));

        // Tipp 1: Mindset-Module
        $withMindset = $db->queryOne(
            "SELECT AVG(completion_rate) as avg_comp FROM content_performance
             WHERE content_type = 'course' AND has_mindset_module = 1
               AND completion_rate IS NOT NULL AND niche = ?",
            [$niche ?: 'general']
        );
        $withoutMindset = $db->queryOne(
            "SELECT AVG(completion_rate) as avg_comp FROM content_performance
             WHERE content_type = 'course' AND has_mindset_module = 0
               AND completion_rate IS NOT NULL AND niche = ?",
            [$niche ?: 'general']
        );

        $wm = (float)($withMindset->avg_comp ?? 0);
        $wom = (float)($withoutMindset->avg_comp ?? 0);
        if ($wm > 0 && $wom > 0 && ($wm - $wom) > 5) {
            $diff = round($wm - $wom, 1);
            $tips[] = "Kurse mit Mindset-Modul am Anfang haben {$diff}% hoehere Completion "
                . "— bei neuen Kursen immer einbauen!";
        }

        // Tipp 2: Optimales Pitch-Ratio
        $bestRatio = $db->queryOne(
            "SELECT content_pitch_ratio, AVG(conversion_rate) as avg_conv
             FROM content_performance
             WHERE content_type = 'webinar' AND conversion_rate IS NOT NULL
               AND content_pitch_ratio IS NOT NULL AND niche = ?
             GROUP BY content_pitch_ratio
             ORDER BY avg_conv DESC LIMIT 1",
            [$niche ?: 'general']
        );
        if ($bestRatio && (float)$bestRatio->avg_conv > 0) {
            $contentPct = round((float)$bestRatio->content_pitch_ratio * 100);
            $pitchPct = 100 - $contentPct;
            $tips[] = "Bestes Webinar-Timing in deiner Nische: {$contentPct}% Content, "
                . "{$pitchPct}% Pitch — CTA nicht zu frueh zeigen!";
        }

        // Tipp 3: Funnel-Typ Empfehlung
        $bestFunnelType = $db->queryOne(
            "SELECT funnel_template_type, AVG(conversion_rate) as avg_conv,
                    COUNT(*) as cnt
             FROM content_performance
             WHERE content_type = 'funnel' AND conversion_rate IS NOT NULL
               AND niche = ?
             GROUP BY funnel_template_type
             HAVING cnt >= 2
             ORDER BY avg_conv DESC LIMIT 1",
            [$niche ?: 'general']
        );
        if ($bestFunnelType && (float)$bestFunnelType->avg_conv > 0) {
            $tips[] = "'{$bestFunnelType->funnel_template_type}'-Funnels performen "
                . "am besten in deiner Nische ({$bestFunnelType->avg_conv}% Conversion).";
        }

        return array_slice($tips, 0, 3);
    }
}
