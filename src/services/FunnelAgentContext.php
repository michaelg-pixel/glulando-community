<?php
/**
 * FunnelAgentContext v1.0
 * Gibt dem KI-Agent Wissen ueber die Funnels des Admins/Members.
 * Wird von AgentSystemPromptBuilder eingebunden.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelAgentContext
{
    /**
     * Baut Funnel-Kontext-Block fuer den System-Prompt.
     * Fuer coach/sales/navigator: zeigt aktive Funnels mit Metriken + letzte Analyse.
     */
    public static function forAgent(int $webappId, string $agentType): string
    {
        if (!in_array($agentType, ['coach', 'sales', 'navigator', 'content'])) return '';

        $db = Database::getInstance();
        $funnels = $db->query(
            "SELECT f.id, f.title, f.template_type, f.status, f.health_score,
                    f.total_views, f.total_conversions,
                    (SELECT COUNT(*) FROM funnel_steps WHERE funnel_id = f.id) AS step_count
             FROM funnels f WHERE f.webapp_id = ? AND f.status IN ('active','draft','paused')
             ORDER BY f.status ASC, f.updated_at DESC LIMIT 10",
            [$webappId]
        );

        if (empty($funnels)) return '';

        $block = "\n\n## Funnels dieser Community\n"
            . "Der Admin hat folgende Funnels erstellt. Du kannst darauf reagieren, Verbesserungen vorschlagen und bei Fragen helfen.\n\n";

        foreach ($funnels as $f) {
            $conv = $f->total_views > 0
                ? round($f->total_conversions / $f->total_views * 100, 1) . '%'
                : 'keine Daten';
            $health = (int)$f->health_score;
            $emoji = $health >= 70 ? '&#x2705;' : ($health >= 40 ? '&#x26A0;&#xFE0F;' : '&#x274C;');

            $block .= "- **{$f->title}** ({$f->template_type}, {$f->status})\n"
                . "  Steps: {$f->step_count} | Views: {$f->total_views} | Conversion: {$conv} | Health: {$health}/100\n";

            // Letzte Analyse-Vorschlaege
            $analysis = $db->queryOne(
                "SELECT suggestions FROM funnel_analysis_results WHERE funnel_id = ? ORDER BY analysis_date DESC LIMIT 1",
                [$f->id]
            );
            if ($analysis && $analysis->suggestions) {
                $suggestions = json_decode($analysis->suggestions, true) ?: [];
                $warnings = array_filter($suggestions, fn($s) => ($s['type'] ?? '') === 'warning');
                if (!empty($warnings)) {
                    $top = array_slice($warnings, 0, 2);
                    foreach ($top as $w) {
                        $block .= "  Problem: {$w['title']} — {$w['description']}\n";
                    }
                }
            }
        }

        $block .= "\n**Dein Verhalten zu Funnels:**\n"
            . "- Wenn der Admin nach Funnel-Performance fragt, nutze die obigen Daten\n"
            . "- Schlage proaktiv Verbesserungen vor wenn der Health-Score unter 50 liegt\n"
            . "- Biete an, fehlende Steps (Email, Push, Telefonie) hinzuzufuegen\n"
            . "- Verweise auf /admin/funnels/{id} fuer Details\n"
            . "- Bei Members: erklaere welcher Funnel-Step als naechstes kommt\n";

        return $block;
    }

    /**
     * Detaillierte Funnel-Analyse fuer eine einzelne Funnel-ID.
     * Kann vom Agent on-demand abgerufen werden.
     */
    public static function detailForAgent(int $funnelId, int $webappId): ?string
    {
        $db = Database::getInstance();
        $f = $db->queryOne(
            "SELECT * FROM funnels WHERE id = ? AND webapp_id = ?", [$funnelId, $webappId]
        );
        if (!$f) return null;

        $steps = $db->query(
            "SELECT fs.title, fs.step_type, fs.step_order,
                    lp.title as page_title, lp.view_count, lp.conversion_count
             FROM funnel_steps fs
             LEFT JOIN landing_pages lp ON lp.funnel_step_id = fs.id
             WHERE fs.funnel_id = ? ORDER BY fs.step_order",
            [$funnelId]
        );
        $emails = $db->query(
            "SELECT subject, stats_sent, stats_opened, stats_clicked, delay_hours
             FROM funnel_email_sequences WHERE funnel_id = ? ORDER BY sequence_order",
            [$funnelId]
        );

        $detail = "## Funnel-Detail: {$f->title}\n"
            . "Typ: {$f->template_type} | Status: {$f->status} | Score: {$f->health_score}/100\n"
            . "Views: {$f->total_views} | Conversions: {$f->total_conversions}\n\n"
            . "### Steps:\n";

        foreach ($steps as $i => $s) {
            $views = $s->view_count ? " | Views: {$s->view_count}" : '';
            $conv = $s->conversion_count ? " | Conv: {$s->conversion_count}" : '';
            $detail .= ($i + 1) . ". [{$s->step_type}] {$s->title}{$views}{$conv}\n";
        }

        if (!empty($emails)) {
            $detail .= "\n### Email-Sequenz:\n";
            foreach ($emails as $j => $e) {
                $openRate = $e->stats_sent > 0 ? round($e->stats_opened / $e->stats_sent * 100) . '%' : '-';
                $detail .= ($j + 1) . ". \"{$e->subject}\" | Sent: {$e->stats_sent} | Open: {$openRate} | +{$e->delay_hours}h\n";
            }
        }

        return $detail;
    }
}
