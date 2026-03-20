<?php
/**
 * FunnelAnalysisCronService v1.0
 * Taegliche KI-Analyse aller aktiven Funnels + Push bei Problemen.
 * Aufgerufen von cli/cron-daily.php via run.php
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelAnalysisCronService
{
    private Database $db;

    public function run(): array
    {
        $this->db = Database::getInstance();
        $stats = ['analyzed' => 0, 'pushed' => 0, 'failed' => 0];

        $funnels = $this->db->query(
            "SELECT f.id, f.webapp_id, f.title, f.template_type, f.status,
                    f.total_views, f.total_conversions, f.health_score
             FROM funnels f
             WHERE f.status = 'active'
             ORDER BY f.updated_at DESC"
        );

        foreach ($funnels as $f) {
            try {
                $this->analyzeFunnel($f);
                $stats['analyzed']++;
            } catch (\Throwable $e) {
                $stats['failed']++;
                echo "    Funnel #{$f->id}: " . $e->getMessage() . "\n";
            }
            usleep(500000); // Rate limit AI calls
        }

        return $stats;
    }

    private function analyzeFunnel(object $f): void
    {
        $metrics = $this->collectMetrics($f);
        $score = $this->calcScore($metrics);
        $suggestions = $this->buildSuggestions($metrics, $f);

        // Try KI analysis if AiService available and webapp has credits
        $aiSuggestions = $this->tryAiAnalysis($f, $metrics);
        if ($aiSuggestions) {
            $score = $aiSuggestions['health_score'] ?? $score;
            $suggestions = array_merge($suggestions, $aiSuggestions['suggestions'] ?? []);
        }

        // Save result
        $this->db->insert(
            "INSERT INTO funnel_analysis_results (funnel_id, analysis_date, health_score, suggestions, metrics)
             VALUES (?, CURDATE(), ?, ?, ?)
             ON DUPLICATE KEY UPDATE health_score=VALUES(health_score), suggestions=VALUES(suggestions), metrics=VALUES(metrics)",
            [$f->id, $score, json_encode($suggestions), json_encode($metrics)]
        );
        $this->db->execute("UPDATE funnels SET health_score = ? WHERE id = ?", [$score, $f->id]);

        // Push bei niedrigem Score
        if ($score < 50 && !empty($suggestions)) {
            $this->sendAdminPush($f, $score, $suggestions[0]['title'] ?? 'Funnel braucht Aufmerksamkeit');
        }
    }

    private function collectMetrics(object $f): array
    {
        $steps = $this->db->query("SELECT step_type FROM funnel_steps WHERE funnel_id = ?", [$f->id]);
        $types = array_column($steps, 'step_type');
        $emails = $this->db->queryOne(
            "SELECT COUNT(*) as cnt, SUM(stats_sent) as sent, SUM(stats_opened) as opened, SUM(stats_clicked) as clicked
             FROM funnel_email_sequences WHERE funnel_id = ?", [$f->id]
        );
        $phoneLogs = $this->db->queryOne(
            "SELECT COUNT(*) as total, SUM(CASE WHEN qualified=1 THEN 1 ELSE 0 END) as qual
             FROM funnel_phone_logs WHERE funnel_id = ?", [$f->id]
        );

        return [
            'step_count'    => count($steps),
            'step_types'    => $types,
            'has_optin'     => in_array('optin', $types),
            'has_checkout'  => in_array('checkout', $types),
            'has_email'     => in_array('email_sequence', $types),
            'has_phone'     => in_array('phone_call', $types) || in_array('call_booking', $types),
            'has_push'      => in_array('push', $types),
            'has_condition'=> in_array('condition', $types),
            'email_count'   => (int)($emails->cnt ?? 0),
            'email_sent'    => (int)($emails->sent ?? 0),
            'email_opened'  => (int)($emails->opened ?? 0),
            'email_clicked' => (int)($emails->clicked ?? 0),
            'phone_total'   => (int)($phoneLogs->total ?? 0),
            'phone_qual'    => (int)($phoneLogs->qual ?? 0),
            'views'         => (int)$f->total_views,
            'conversions'   => (int)$f->total_conversions,
            'conv_rate'     => $f->total_views > 0 ? round($f->total_conversions / $f->total_views * 100, 1) : 0,
        ];
    }

    private function calcScore(array $m): int
    {
        $s = 20;
        if ($m['step_count'] >= 3) $s += 10;
        if ($m['has_optin']) $s += 10;
        if ($m['has_checkout']) $s += 15;
        if ($m['has_email']) $s += 10;
        if ($m['email_count'] >= 3) $s += 5;
        if ($m['has_phone']) $s += 10;
        if ($m['has_push']) $s += 5;
        if ($m['has_condition']) $s += 5;
        if ($m['conv_rate'] > 5) $s += 10;
        return min(100, $s);
    }

    private function buildSuggestions(array $m, object $f): array
    {
        $s = [];
        if (!$m['has_optin']) $s[] = ['type' => 'warning', 'title' => 'Opt-in fehlt', 'description' => 'Ohne Opt-in sammelst du keine Leads. Fuege eine Opt-in Seite hinzu.'];
        if (!$m['has_checkout']) $s[] = ['type' => 'warning', 'title' => 'Kein Checkout', 'description' => 'Ohne Checkout-Step gibt es keinen Umsatz.'];
        if (!$m['has_email'] && $m['step_count'] > 2) $s[] = ['type' => 'info', 'title' => 'Email-Sequenz empfohlen', 'description' => 'Follow-up Mails steigern die Conversion um 30-50%.'];
        if ($m['email_sent'] > 50 && $m['email_opened'] > 0) {
            $openRate = $m['email_opened'] / $m['email_sent'] * 100;
            if ($openRate < 20) $s[] = ['type' => 'warning', 'title' => 'Niedrige Oeffnungsrate (' . round($openRate) . '%)', 'description' => 'Betreffzeilen optimieren. KI kann 3 Varianten vorschlagen.'];
        }
        if ($m['views'] > 100 && $m['conv_rate'] < 3) $s[] = ['type' => 'warning', 'title' => 'Conversion zu niedrig (' . $m['conv_rate'] . '%)', 'description' => 'Pruefe Headline, CTA und Social Proof auf der Salespage.'];
        if ($m['step_count'] < 3) $s[] = ['type' => 'info', 'title' => 'Funnel zu kurz', 'description' => 'Ein typischer Funnel hat 4-7 Steps fuer optimale Conversion.'];
        if (!$m['has_push']) $s[] = ['type' => 'info', 'title' => 'Push-Nachrichten fehlen', 'description' => 'Push nach Checkout-Abbruch kann 10-15% Recovery bringen.'];
        return $s;
    }

    private function tryAiAnalysis(object $f, array $m): ?array
    {
        try {
            $credits = new CreditService();
            $cost = $credits->getCost('funnel_analysis', $f->webapp_id) ?: 1;
            if (!$credits->webappHasCredits($f->webapp_id, $cost)) return null;

            $ai = new AiService();
            $prompt = "Analysiere Funnel '{$f->title}' ({$f->template_type}):\n"
                . json_encode($m, JSON_UNESCAPED_UNICODE) . "\n\n"
                . "Antworte NUR JSON: {\"health_score\":0-100,\"suggestions\":[{\"type\":\"warning|info|success\",\"title\":\"...\",\"description\":\"...\"}]}";

            $result = $ai->chat('Du bist Funnel-Analyse-Experte. NUR JSON.', [['role' => 'user', 'content' => $prompt]], '', $f->webapp_id, 0.3, 800);
            $clean = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($result['content'] ?? '')));
            $parsed = json_decode($clean, true);
            if ($parsed) {
                $credits->deductWebapp($f->webapp_id, 'funnel_analysis', "Analyse: {$f->title}");
                return $parsed;
            }
        } catch (\Throwable $e) { /* silent fallback to rule-based */ }
        return null;
    }

    private function sendAdminPush(object $f, int $score, string $msg): void
    {
        try {
            $admin = $this->db->queryOne(
                "SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 1",
                [$f->webapp_id]
            );
            if (!$admin) return;
            $push = new PushService();
            $push->sendToUser($admin->id, "Funnel \"{$f->title}\" — Score {$score}/100", $msg, '/admin/funnels/' . $f->id);
        } catch (\Throwable $e) { /* silent */ }
    }
}
