<?php
/**
 * FunnelAgentContext v1.1
 * v1.1: + HealthChecker-Warnungen + Email-Stats + "vergessen" Detection
 * Gibt dem KI-Agent Wissen ueber die Funnels des Admins/Members.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelAgentContext
{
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

        $block = "\n\n## Funnels dieser Community\n";

        foreach ($funnels as $f) {
            $conv = $f->total_views > 0
                ? round($f->total_conversions / $f->total_views * 100, 1) . '%'
                : 'keine Daten';

            $block .= "\n### {$f->title} ({$f->template_type}, {$f->status})\n"
                . "Steps: {$f->step_count} | Views: {$f->total_views} | Conversion: {$conv} | Health: {$f->health_score}/100\n";

            // HealthChecker: Was fehlt?
            try {
                $health = FunnelHealthChecker::check((int)$f->id, $webappId);
                if (!empty($health['missing'])) {
                    $block .= "**FEHLT:** " . implode(', ', $health['missing']) . "\n";
                }
                if (!empty($health['warnings'])) {
                    foreach (array_slice($health['warnings'], 0, 2) as $w) {
                        $block .= "Problem: {$w}\n";
                    }
                }
                if (!empty($health['tips'])) {
                    $block .= "Tipp: " . $health['tips'][0] . "\n";
                }
                $block .= "Vollstaendigkeit: {$health['completeness']}%\n";
            } catch (\Throwable $e) { /* silent */ }

            // Email-Stats wenn vorhanden
            $emailStats = $db->queryOne(
                "SELECT SUM(stats_sent) as sent, SUM(stats_opened) as opened, SUM(stats_clicked) as clicked
                 FROM funnel_email_sequences WHERE funnel_id = ?", [$f->id]
            );
            if ($emailStats && (int)($emailStats->sent ?? 0) > 0) {
                $openRate = round(($emailStats->opened ?? 0) / $emailStats->sent * 100, 1);
                $clickRate = round(($emailStats->clicked ?? 0) / $emailStats->sent * 100, 1);
                $block .= "Emails: {$emailStats->sent} gesendet | Oeffnungsrate: {$openRate}% | Klickrate: {$clickRate}%\n";
            }
        }

        $block .= "\n**Dein Verhalten zu Funnels:**\n"
            . "- Wenn etwas FEHLT, weise den Admin proaktiv und freundlich darauf hin\n"
            . "- Gib konkrete Handlungsempfehlungen, nicht nur Problembeschreibungen\n"
            . "- Bei niedrigem Health-Score: schlage die wichtigste Verbesserung vor\n"
            . "- Bei Email-Problemen: biete an, Betreffzeilen zu optimieren oder neue Mails zu generieren\n"
            . "- Conversion unter 3%: analysiere den Funnel-Flow und identifiziere den Schwachpunkt\n"
            . "- Verweise auf /admin/funnels/{id} fuer Details\n";

        return $block;
    }

    public static function detailForAgent(int $funnelId, int $webappId): ?string
    {
        $db = Database::getInstance();
        $f = $db->queryOne("SELECT * FROM funnels WHERE id = ? AND webapp_id = ?", [$funnelId, $webappId]);
        if (!$f) return null;

        $steps = $db->query(
            "SELECT fs.title, fs.step_type, fs.step_order,
                    lp.title as page_title, lp.view_count, lp.conversion_count
             FROM funnel_steps fs
             LEFT JOIN landing_pages lp ON lp.funnel_step_id = fs.id
             WHERE fs.funnel_id = ? ORDER BY fs.step_order", [$funnelId]
        );
        $emails = $db->query(
            "SELECT subject, stats_sent, stats_opened, stats_clicked, delay_hours
             FROM funnel_email_sequences WHERE funnel_id = ? ORDER BY sequence_order", [$funnelId]
        );

        $detail = "## Funnel-Detail: {$f->title}\n"
            . "Typ: {$f->template_type} | Status: {$f->status} | Score: {$f->health_score}/100\n\n"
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

        // Health Check
        try {
            $health = FunnelHealthChecker::check($funnelId, $webappId);
            if (!empty($health['warnings']) || !empty($health['tips'])) {
                $detail .= "\n### Probleme & Tipps:\n";
                foreach ($health['warnings'] as $w) $detail .= "- WARNUNG: {$w}\n";
                foreach ($health['tips'] as $t) $detail .= "- TIPP: {$t}\n";
            }
        } catch (\Throwable $e) { /* silent */ }

        return $detail;
    }
}
