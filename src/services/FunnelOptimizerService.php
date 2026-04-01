<?php
/**
 * glulando.de — Funnel Optimizer Service v1.0
 * Feature 9: KI analysiert Funnel-Daten und generiert konkrete Text/Design-Aenderungen.
 * Erweitert die bestehende FunnelAnalysisCronService mit actionable Fixes.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelOptimizerService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Konkrete Optimierungsvorschlaege fuer einen Funnel generieren */
    public function optimize(int $wid, int $funnelId): ?array
    {
        $funnel = $this->db->queryOne(
            "SELECT f.*, (SELECT COUNT(*) FROM funnel_steps WHERE funnel_id = f.id) as step_count
             FROM funnels f WHERE f.id = ? AND f.webapp_id = ?", [$funnelId, $wid]
        );
        if (!$funnel) return null;

        $steps = $this->db->query(
            "SELECT fs.id, fs.step_type, fs.title, fs.landing_page_id,
                    fs.stats_visits, fs.stats_conversions, fs.stats_bounce_rate
             FROM funnel_steps fs WHERE fs.funnel_id = ? ORDER BY fs.sort_order", [$funnelId]
        );

        // Landing-Page-Texte laden (fuer Text-Optimierung)
        $pageTexts = [];
        foreach ($steps as $s) {
            if ($s->landing_page_id) {
                $page = $this->db->queryOne("SELECT headline, subheadline, cta_text, body_html FROM landing_pages WHERE id = ?", [$s->landing_page_id]);
                if ($page) $pageTexts[$s->id] = ['headline' => $page->headline, 'subheadline' => $page->subheadline, 'cta' => $page->cta_text, 'body' => mb_substr(strip_tags($page->body_html ?? ''), 0, 300)];
            }
        }

        // Email-Stats
        $emails = $this->db->query(
            "SELECT id, subject, stats_sent, stats_opened, stats_clicked FROM funnel_email_sequences WHERE funnel_id = ?", [$funnelId]
        );

        // Letzte Analyse laden
        $lastAnalysis = $this->db->queryOne(
            "SELECT health_score, suggestions, metrics FROM funnel_analysis_results WHERE funnel_id = ? ORDER BY created_at DESC LIMIT 1", [$funnelId]
        );

        // KI-Optimierung anfordern
        $sys = "Du bist ein Conversion-Optimierungs-Experte. Generiere KONKRETE, sofort umsetzbare Aenderungen. Auf Deutsch. NUR JSON.";
        $prompt = "Funnel: \"{$funnel->title}\" (Typ: {$funnel->template_type})\n"
            . "Health-Score: " . ($lastAnalysis->health_score ?? '?') . "/100\n"
            . "Views: {$funnel->total_views}, Conversions: {$funnel->total_conversions}\n\n"
            . "Steps:\n" . json_encode(array_map(fn($s) => ['type' => $s->step_type, 'title' => $s->title, 'visits' => $s->stats_visits, 'conversions' => $s->stats_conversions, 'bounce' => $s->stats_bounce_rate], $steps))
            . "\n\nSeiten-Texte:\n" . json_encode($pageTexts, JSON_UNESCAPED_UNICODE)
            . "\n\nEmails:\n" . json_encode(array_map(fn($e) => ['subject' => $e->subject, 'sent' => $e->stats_sent, 'opened' => $e->stats_opened, 'clicked' => $e->stats_clicked], $emails))
            . "\n\nGeneriere konkrete Optimierungen. Fuer jede Landing-Page: alternative Headlines, CTAs, Subheadlines. Fuer Emails: alternative Betreffzeilen."
            . "\n\nJSON: {\"overall_assessment\":\"...\",\"conversion_bottleneck\":\"...\","
            . "\"page_fixes\":[{\"step_id\":1,\"current_headline\":\"...\",\"suggested_headline\":\"...\",\"current_cta\":\"...\",\"suggested_cta\":\"...\",\"reasoning\":\"...\"}],"
            . "\"email_fixes\":[{\"email_id\":1,\"current_subject\":\"...\",\"suggested_subjects\":[\"...\",\"...\"],\"reasoning\":\"...\"}],"
            . "\"structural_fixes\":[{\"fix\":\"...\",\"impact\":\"hoch|mittel\",\"effort\":\"gering|mittel\"}],"
            . "\"estimated_improvement\":\"...\"}";

        $result = AiServiceHelper::callJson($wid, $sys, $prompt);
        if (!$result) return null;

        // Fix-Vorschlaege speichern
        try {
            $this->db->insert(
                "INSERT INTO funnel_analysis_results (funnel_id, analysis_date, health_score, suggestions, metrics)
                 VALUES (?, CURDATE(), ?, ?, ?)
                 ON DUPLICATE KEY UPDATE suggestions=VALUES(suggestions), metrics=VALUES(metrics)",
                [$funnelId, $lastAnalysis->health_score ?? 50,
                 json_encode($result, JSON_UNESCAPED_UNICODE),
                 json_encode(['type' => 'ai_optimization', 'page_fixes' => count($result['page_fixes'] ?? []), 'email_fixes' => count($result['email_fixes'] ?? [])])]
            );
        } catch (\Throwable $e) {}

        return $result;
    }

    /** Einzelnen Fix anwenden (Headline/CTA/Subject aendern) */
    public function applyFix(int $wid, array $fix): bool
    {
        $type = $fix['type'] ?? '';

        if ($type === 'headline' && !empty($fix['step_id']) && !empty($fix['new_value'])) {
            $step = $this->db->queryOne("SELECT landing_page_id FROM funnel_steps WHERE id = ? AND funnel_id IN (SELECT id FROM funnels WHERE webapp_id = ?)", [$fix['step_id'], $wid]);
            if ($step && $step->landing_page_id) {
                $this->db->execute("UPDATE landing_pages SET headline = ? WHERE id = ?", [$fix['new_value'], $step->landing_page_id]);
                return true;
            }
        }

        if ($type === 'cta' && !empty($fix['step_id']) && !empty($fix['new_value'])) {
            $step = $this->db->queryOne("SELECT landing_page_id FROM funnel_steps WHERE id = ? AND funnel_id IN (SELECT id FROM funnels WHERE webapp_id = ?)", [$fix['step_id'], $wid]);
            if ($step && $step->landing_page_id) {
                $this->db->execute("UPDATE landing_pages SET cta_text = ? WHERE id = ?", [$fix['new_value'], $step->landing_page_id]);
                return true;
            }
        }

        if ($type === 'email_subject' && !empty($fix['email_id']) && !empty($fix['new_value'])) {
            $this->db->execute(
                "UPDATE funnel_email_sequences SET subject = ? WHERE id = ? AND funnel_id IN (SELECT id FROM funnels WHERE webapp_id = ?)",
                [$fix['new_value'], $fix['email_id'], $wid]
            );
            return true;
        }

        return false;
    }

    /** Quick-Report: Alle Funnels mit Score + Top-Fix */
    public function quickReport(int $wid): array
    {
        $funnels = $this->db->query(
            "SELECT f.id, f.title, f.health_score, f.total_views, f.total_conversions,
                    (SELECT suggestions FROM funnel_analysis_results WHERE funnel_id = f.id ORDER BY created_at DESC LIMIT 1) as last_suggestions
             FROM funnels f WHERE f.webapp_id = ? AND f.status = 'active'
             ORDER BY f.health_score ASC", [$wid]
        );

        return array_map(function($f) {
            $suggestions = json_decode($f->last_suggestions ?? '[]', true);
            $topFix = null;
            if (is_array($suggestions) && !empty($suggestions[0]['title'])) $topFix = $suggestions[0]['title'];
            elseif (is_array($suggestions) && !empty($suggestions['conversion_bottleneck'])) $topFix = $suggestions['conversion_bottleneck'];

            $convRate = $f->total_views > 0 ? round($f->total_conversions / $f->total_views * 100, 1) : 0;
            return [
                'id' => (int)$f->id, 'title' => $f->title, 'score' => (int)$f->health_score,
                'views' => (int)$f->total_views, 'conversions' => (int)$f->total_conversions,
                'conv_rate' => $convRate, 'top_fix' => $topFix,
            ];
        }, $funnels);
    }
}
