<?php
/**
 * glulando.de — ApiBudgetTracker v1.0
 * Trackt monatliche API-Kosten pro Tenant, berechnet Projektionen,
 * erstellt api_suggestions vom Typ 'budget_alert' wenn Grenzen ueberschritten.
 *
 * Speichert pro webapp + month (+ optional provider_slug) einen Snapshot.
 * provider_slug = '_all_' fuer "alle Provider zusammen".
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class ApiBudgetTracker
{
    private Database $db;
    private const CREDIT_TO_EUR = 0.008; // 1 credit ~= 0.008 EUR (avg across providers)
    private const COMBINED_SLUG = '_all_';
    private const PROJECTION_THRESHOLD_PCT = 120; // projected > 120% of last month = alert
    private const ALERT_COOLDOWN_DAYS = 7;

    public function __construct() { $this->db = Database::getInstance(); }

    public function runForAll(int $maxWebapps = 200): array
    {
        $wids = $this->db->query(
            "SELECT id FROM webapps WHERE status='active' ORDER BY id ASC LIMIT ?",
            [$maxWebapps]
        );
        $updated = 0; $alerted = 0; $errors = 0;
        foreach ($wids as $w) {
            try {
                $r = $this->runForWebapp((int)$w->id);
                $updated += $r['updated'];
                $alerted += $r['alerted'];
            } catch (\Throwable $e) {
                $errors++;
                error_log("[BudgetTracker] wid={$w->id}: " . $e->getMessage());
            }
        }
        return ['webapps' => count($wids), 'updated' => $updated, 'alerted' => $alerted, 'errors' => $errors];
    }

    public function runForWebapp(int $wid): array
    {
        $month = date('Y-m');
        $updated = 0;
        $alerted = 0;

        // Combined: alle Provider zusammen
        $spent = $this->computeSpent($wid, null);
        $projection = $this->computeProjection($spent);
        $this->upsertSnapshot($wid, self::COMBINED_SLUG, $month, $spent, $projection);
        $updated++;

        // Last month combined for comparison
        $lastMonthSpent = $this->getSpentForMonth($wid, null, date('Y-m', strtotime('first day of last month')));

        // Alert if projection > threshold of last month
        if ($this->shouldAlert($wid, $spent, $projection, $lastMonthSpent)) {
            if ($this->createBudgetAlert($wid, $spent, $projection, $lastMonthSpent)) {
                $alerted++;
                $this->db->execute(
                    "UPDATE api_budget_tracking SET alert_sent_at = NOW()
                     WHERE webapp_id = ? AND provider_slug = ? AND period_month = ?",
                    [$wid, self::COMBINED_SLUG, $month]
                );
            }
        }
        return ['updated' => $updated, 'alerted' => $alerted];
    }

    /** Sum credits used this month (optionally per provider) */
    private function computeSpent(int $wid, ?string $providerSlug): array
    {
        $where = "webapp_id = ? AND type IN ('usage','debit') AND DATE_FORMAT(created_at, '%Y-%m') = DATE_FORMAT(NOW(), '%Y-%m')";
        $params = [$wid];

        $r = $this->db->queryOne(
            "SELECT SUM(ABS(amount)) as credits, MIN(DATE(created_at)) as first_day
             FROM credit_transactions WHERE {$where}",
            $params
        );
        $credits = (int)($r->credits ?? 0);
        $eur = round($credits * self::CREDIT_TO_EUR, 2);
        $firstDay = $r->first_day ?? date('Y-m-01');
        return ['credits' => $credits, 'eur' => $eur, 'first_day' => $firstDay];
    }

    /** Extrapolate monthly cost based on days-so-far vs days-in-month */
    private function computeProjection(array $spent): float
    {
        if ($spent['credits'] === 0) return 0.0;
        $today = (int)date('j');
        $daysInMonth = (int)date('t');
        if ($today <= 0) return $spent['eur'];
        $dailyAvg = $spent['eur'] / max(1, $today);
        return round($dailyAvg * $daysInMonth, 2);
    }

    private function upsertSnapshot(int $wid, string $providerSlug, string $month, array $spent, float $projection): void
    {
        $existing = $this->db->queryOne(
            "SELECT id, budget_eur, alert_threshold_pct FROM api_budget_tracking
             WHERE webapp_id = ? AND provider_slug = ? AND period_month = ?",
            [$wid, $providerSlug, $month]
        );
        if ($existing) {
            $this->db->execute(
                "UPDATE api_budget_tracking
                 SET spent_credits = ?, spent_eur = ?, projection_eur = ?
                 WHERE id = ?",
                [$spent['credits'], $spent['eur'], $projection, $existing->id]
            );
        } else {
            $this->db->execute(
                "INSERT INTO api_budget_tracking
                 (webapp_id, provider_slug, period_month, spent_credits, spent_eur, projection_eur)
                 VALUES (?, ?, ?, ?, ?, ?)",
                [$wid, $providerSlug, $month, $spent['credits'], $spent['eur'], $projection]
            );
        }
    }

    private function getSpentForMonth(int $wid, ?string $providerSlug, string $month): float
    {
        $slug = $providerSlug ?? self::COMBINED_SLUG;
        $r = $this->db->queryOne(
            "SELECT spent_eur FROM api_budget_tracking
             WHERE webapp_id = ? AND provider_slug = ? AND period_month = ?",
            [$wid, $slug, $month]
        );
        return $r ? (float)$r->spent_eur : 0.0;
    }

    private function shouldAlert(int $wid, array $spent, float $projection, float $lastMonth): bool
    {
        // Cooldown: not more than 1 alert per 7 days
        $row = $this->db->queryOne(
            "SELECT alert_sent_at FROM api_budget_tracking
             WHERE webapp_id = ? AND provider_slug = ? AND period_month = ?",
            [$wid, self::COMBINED_SLUG, date('Y-m')]
        );
        if ($row && $row->alert_sent_at) {
            $age = time() - strtotime($row->alert_sent_at);
            if ($age < self::ALERT_COOLDOWN_DAYS * 86400) return false;
        }

        // Signal 1: Fixed budget exceeded (not implemented yet — user can set via UI later)
        if ($row && !empty($row->budget_eur) && $spent['eur'] >= ($row->budget_eur * ($row->alert_threshold_pct ?? 80) / 100)) {
            return true;
        }

        // Signal 2: Projection >> last month (if we have last month data)
        if ($lastMonth >= 5.0 && $projection > ($lastMonth * self::PROJECTION_THRESHOLD_PCT / 100)) {
            return true;
        }

        // Signal 3: Projection >> 50€/month (absolute threshold for new tenants with no history)
        if ($lastMonth < 5.0 && $projection >= 50.0) {
            return true;
        }

        return false;
    }

    private function createBudgetAlert(int $wid, array $spent, float $projection, float $lastMonth): bool
    {
        // Dedup: if same 'budget_alert' exists in last 7 days -> skip
        $dup = $this->db->queryOne(
            "SELECT id FROM api_suggestions
             WHERE webapp_id = ? AND suggestion_type = 'budget_alert'
               AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY id DESC LIMIT 1",
            [$wid]
        );
        if ($dup) return false;

        $title = '⚠️ Kosten-Projektion: ~' . number_format($projection, 2, ',', '.') . ' EUR diesen Monat';
        $reason = 'Du hast bereits ' . number_format($spent['eur'], 2, ',', '.') . ' EUR verbraucht (' . $spent['credits'] . ' Credits).';
        if ($lastMonth > 0) {
            $diff = round(($projection - $lastMonth) / max(0.01, $lastMonth) * 100);
            $reason .= ' Letzter Monat: ' . number_format($lastMonth, 2, ',', '.') . ' EUR. Prognose: ' . ($diff > 0 ? '+' : '') . $diff . '%.';
        } else {
            $reason .= ' Bei diesem Tempo wirst du den Monat bei ~' . number_format($projection, 2, ',', '.') . ' EUR abschliessen.';
        }
        $reason .= ' Schau dir an, welche API-Funktionen das Meiste verbrauchen und ob es guenstigere Alternativen gibt.';

        $this->db->execute(
            "INSERT INTO api_suggestions
             (webapp_id, suggestion_type, category, title, reason, estimated_savings_eur, confidence, payload_json, status)
             VALUES (?, 'budget_alert', 'cost', ?, ?, ?, 80, ?, 'pending')",
            [
                $wid, $title, $reason,
                max(0, $projection - ($lastMonth > 0 ? $lastMonth : 30.0)),
                json_encode([
                    'spent_eur' => $spent['eur'],
                    'spent_credits' => $spent['credits'],
                    'projection_eur' => $projection,
                    'last_month_eur' => $lastMonth,
                    'month' => date('Y-m'),
                ], JSON_UNESCAPED_UNICODE),
            ]
        );
        return true;
    }
}
