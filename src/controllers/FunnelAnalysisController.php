<?php
/**
 * glulando.de — Funnel Analysis Controller v1.0
 * KI-Monitor: Health Score, taegliche Analyse, Optimierungsvorschlaege
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class FunnelAnalysisController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /funnels/{id}/analysis */
    public function current(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $latest = $this->db->queryOne(
            "SELECT * FROM funnel_analysis_results WHERE funnel_id = ? ORDER BY analysis_date DESC LIMIT 1",
            [$funnel->id]
        );

        if (!$latest) {
            Response::success(['analysis' => null, 'message' => 'Noch keine Analyse vorhanden.']);
            return;
        }

        Response::success([
            'analysis' => [
                'id' => $latest->id,
                'date' => $latest->analysis_date,
                'health_score' => (int)$latest->health_score,
                'suggestions' => json_decode($latest->suggestions ?? '[]', true),
                'metrics' => json_decode($latest->metrics ?? '{}', true),
            ],
        ]);
    }

    /** GET /funnels/{id}/analysis/history */
    public function history(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $results = $this->db->query(
            "SELECT analysis_date, health_score FROM funnel_analysis_results 
             WHERE funnel_id = ? ORDER BY analysis_date DESC LIMIT 30",
            [$funnel->id]
        );
        Response::success(['history' => $results]);
    }

    /** POST /funnels/{id}/analysis/run — Analyse jetzt ausfuehren */
    public function run(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $wid = $GLOBALS['webapp_id'] ?? 0;

        // Metriken sammeln
        $metrics = $this->collectMetrics($funnel);

        // KI-Analyse
        $ai = new AiService();
        $prompt = "Analysiere diesen Marketing-Funnel und gib Optimierungsvorschlaege.

Funnel: {$funnel->title}
Template: {$funnel->template_type}
Status: {$funnel->status}

Metriken:
" . json_encode($metrics, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "

Antworte NUR mit JSON:
{
  \"health_score\": 0-100,
  \"suggestions\": [
    {\"type\":\"warning|info|success\",\"title\":\"...\",\"description\":\"...\",\"action\":\"...\"}
  ]
}

Bewerte: Vollstaendigkeit (alle Steps?), Conversion-Potenzial, Email-Frequenz, fehlende Elemente.";

        try {
            $result = $ai->chat(
                'Du bist ein Funnel-Analyse-Experte. NUR JSON.',
                [['role' => 'user', 'content' => $prompt]],
                '', $wid, 0.5, 1000
            );
            $parsed = $this->parseJson($result['content'] ?? '');
            $score = $parsed['health_score'] ?? $this->calcBasicScore($metrics);
            $suggestions = $parsed['suggestions'] ?? [];
        } catch (\Throwable $e) {
            $score = $this->calcBasicScore($metrics);
            $suggestions = [];
        }

        // Speichern
        $this->db->insert(
            "INSERT INTO funnel_analysis_results (funnel_id, analysis_date, health_score, suggestions, metrics)
             VALUES (?, CURDATE(), ?, ?, ?)",
            [$funnel->id, $score, json_encode($suggestions), json_encode($metrics)]
        );

        // Health Score am Funnel updaten
        $this->db->execute("UPDATE funnels SET health_score = ? WHERE id = ?", [$score, $funnel->id]);

        Response::success([
            'health_score' => $score,
            'suggestions' => $suggestions,
            'metrics' => $metrics,
        ], 'Analyse abgeschlossen.');
    }

    // ─── Metriken sammeln ────────────────────────────

    private function collectMetrics(object $funnel): array
    {
        $steps = $this->db->query("SELECT * FROM funnel_steps WHERE funnel_id = ?", [$funnel->id]);
        $emails = $this->db->query("SELECT * FROM funnel_email_sequences WHERE funnel_id = ?", [$funnel->id]);
        $pushes = $this->db->query("SELECT * FROM push_funnel_triggers WHERE funnel_id = ?", [$funnel->id]);
        $phoneLogs = $this->db->queryOne(
            "SELECT COUNT(*) as total, SUM(CASE WHEN qualified=1 THEN 1 ELSE 0 END) as qualified
             FROM funnel_phone_logs WHERE funnel_id = ?", [$funnel->id]
        );

        $stepTypes = [];
        foreach ($steps as $s) { $stepTypes[] = $s->step_type; }

        $emailStats = ['count' => count($emails), 'total_sent' => 0, 'total_opened' => 0, 'total_clicked' => 0];
        foreach ($emails as $e) {
            $emailStats['total_sent'] += (int)$e->stats_sent;
            $emailStats['total_opened'] += (int)$e->stats_opened;
            $emailStats['total_clicked'] += (int)$e->stats_clicked;
        }

        return [
            'step_count' => count($steps),
            'step_types' => $stepTypes,
            'has_optin' => in_array('optin', $stepTypes),
            'has_checkout' => in_array('checkout', $stepTypes),
            'has_email' => in_array('email_sequence', $stepTypes),
            'has_phone' => in_array('phone_call', $stepTypes) || in_array('call_booking', $stepTypes),
            'has_push' => in_array('push', $stepTypes),
            'email_stats' => $emailStats,
            'push_count' => count($pushes),
            'phone_calls' => (int)($phoneLogs->total ?? 0),
            'phone_qualified' => (int)($phoneLogs->qualified ?? 0),
            'total_views' => (int)$funnel->total_views,
            'total_conversions' => (int)$funnel->total_conversions,
        ];
    }

    private function calcBasicScore(array $m): int
    {
        $score = 20; // Basis
        if ($m['step_count'] >= 3) $score += 15;
        if ($m['has_optin']) $score += 10;
        if ($m['has_checkout']) $score += 15;
        if ($m['has_email']) $score += 15;
        if ($m['has_phone']) $score += 10;
        if ($m['has_push']) $score += 5;
        if ($m['email_stats']['count'] >= 3) $score += 10;
        return min(100, $score);
    }

    // ─── Helpers ─────────────────────────────────────

    private function parseJson(string $c): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($clean, true);
        if (!$p && preg_match('/[\[\{][\s\S]*[\]\}]/m', $clean, $m)) $p = json_decode($m[0], true);
        return $p;
    }

    private function loadFunnel(array $params): object
    {
        $id = (int)($params['id'] ?? 0);
        $webapp = $this->webapp();
        $f = $this->db->queryOne("SELECT * FROM funnels WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$f) { Response::error('Funnel nicht gefunden.', 404); exit; }
        return $f;
    }

    private function user(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(): object { $u = $this->user(); $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
}
