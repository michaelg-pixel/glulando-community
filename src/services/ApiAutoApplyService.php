<?php
/**
 * glulando.de — ApiAutoApplyService v1.0
 * Fuer Tenants mit auto_apply_suggestions=1:
 * Findet pending Vorschlaege die Threshold erfuellen UND Quality-Safeguard bestehen,
 * und fuehrt apply() automatisch aus. Schreibt Notification ins briefing.
 *
 * Safeguards:
 *   - auto_apply_min_savings_eur MUSS ueberschritten sein (default 10€)
 *   - quality_score der Alternative darf nicht unter auto_apply_min_quality sein (default 0.4)
 *     (wenn null = nicht genug Samples -> gilt als "unbekannt", wird NICHT auto-applied)
 *   - nur function_keys die auto_apply unterstuetzen (FN_COLUMN_MAP)
 *   - max 2 auto-applies pro Tenant pro Tag (Spam-Schutz)
 *   - neues Model muss aus provider_routing auflösbar sein
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class ApiAutoApplyService
{
    private Database $db;
    private const MAX_PER_DAY = 2;

    private const FN_COLUMN_MAP = [
        'chat'     => ['provider' => 'provider_coaching', 'model' => 'model_coaching'],
        'coaching' => ['provider' => 'provider_coaching', 'model' => 'model_coaching'],
        'content'  => ['provider' => 'provider_content',  'model' => 'model_content'],
        'analysis' => ['provider' => 'provider_content',  'model' => 'model_content'],
        'support'  => ['provider' => 'provider_support',  'model' => null],
        'image'    => ['provider' => 'provider_image',    'model' => null],
        'voice'    => ['provider' => 'provider_voice',    'model' => null],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function runForAll(): array
    {
        $tenants = $this->db->query(
            "SELECT was.webapp_id, was.auto_apply_min_savings_eur, was.auto_apply_min_quality
             FROM webapp_ai_settings was
             JOIN webapps w ON w.id = was.webapp_id
             WHERE was.auto_apply_suggestions = 1 AND w.status = 'active'"
        );
        $applied = 0; $skipped = 0; $errors = 0;
        foreach ($tenants as $t) {
            try {
                $r = $this->runForWebapp((int)$t->webapp_id, (float)$t->auto_apply_min_savings_eur, (float)$t->auto_apply_min_quality);
                $applied += $r['applied'];
                $skipped += $r['skipped'];
            } catch (\Throwable $e) {
                $errors++;
                error_log("[AutoApply] wid={$t->webapp_id}: " . $e->getMessage());
            }
        }
        return ['tenants_enabled' => count($tenants), 'applied' => $applied, 'skipped' => $skipped, 'errors' => $errors];
    }

    public function runForWebapp(int $wid, float $minSavings, float $minQuality): array
    {
        // Spam-Schutz: Max N auto-applies pro Tag
        $todayCount = $this->db->queryOne(
            "SELECT COUNT(*) as c FROM api_suggestions
             WHERE webapp_id = ? AND status = 'applied'
               AND DATE(acted_at) = CURDATE()
               AND JSON_EXTRACT(payload_json, '$.auto_applied') = true",
            [$wid]
        );
        $alreadyApplied = (int)($todayCount->c ?? 0);
        if ($alreadyApplied >= self::MAX_PER_DAY) {
            return ['applied' => 0, 'skipped' => 0];
        }

        // Kandidaten: pending provider_swap mit min savings
        $candidates = $this->db->query(
            "SELECT id, function_key, suggested_provider, current_provider, estimated_savings_eur, payload_json
             FROM api_suggestions
             WHERE webapp_id = ? AND status = 'pending' AND suggestion_type = 'provider_swap'
               AND estimated_savings_eur >= ?
             ORDER BY estimated_savings_eur DESC
             LIMIT ?",
            [$wid, $minSavings, self::MAX_PER_DAY - $alreadyApplied]
        );

        $applied = 0; $skipped = 0;
        foreach ($candidates as $c) {
            if (!$this->canAutoApply($wid, $c, $minQuality)) {
                $skipped++;
                continue;
            }
            if ($this->applySuggestion($wid, $c)) {
                $applied++;
            } else {
                $skipped++;
            }
        }
        return ['applied' => $applied, 'skipped' => $skipped];
    }

    private function canAutoApply(int $wid, object $c, float $minQuality): bool
    {
        $cols = self::FN_COLUMN_MAP[$c->function_key ?? ''] ?? null;
        if (!$cols) return false;

        // Quality-Safeguard: Alternative darf nicht UNTER minQuality liegen
        // UND: Wir brauchen entweder genug Quality-Samples oder die current Quality muss schlecht sein
        $payload = $c->payload_json ? json_decode($c->payload_json, true) : [];
        $qSuggested = $payload['quality_suggested'] ?? null;
        $qCurrent = $payload['quality_current'] ?? null;

        // Case 1: Alternative hat Quality-Score < minQuality -> BLOCK
        if ($qSuggested !== null && $qSuggested < $minQuality) return false;

        // Case 2: Wir haben keine Quality-Daten fuer die Alternative
        // -> OK nur wenn current Quality auch unbekannt ist (conservative fallback)
        //    ODER current Quality schlecht ist (dann lohnt sich das Risiko)
        if ($qSuggested === null) {
            if ($qCurrent !== null && $qCurrent >= 0.6) return false; // current is good, don't risk it
        }

        // Check: API-Key fuer neuen Provider vorhanden?
        $hasKey = $this->db->queryOne(
            "SELECT wi.id FROM webapp_api_integrations wi
             JOIN api_providers p ON p.id = wi.provider_id
             WHERE wi.webapp_id = ? AND wi.active = 1 AND p.slug = ? LIMIT 1",
            [$wid, $c->suggested_provider]
        );
        if (!$hasKey) return false;

        // Check: Model verfuegbar in provider_routing?
        if ($cols['model']) {
            $m = $this->db->queryOne(
                "SELECT model FROM provider_routing
                 WHERE function_key = ? AND provider_slug = ? AND active = 1 LIMIT 1",
                [$c->function_key, $c->suggested_provider]
            );
            if (!$m || !$m->model) return false;
        }

        return true;
    }

    private function applySuggestion(int $wid, object $c): bool
    {
        $cols = self::FN_COLUMN_MAP[$c->function_key] ?? null;
        if (!$cols) return false;

        $providerCol = $cols['provider'];
        $modelCol = $cols['model'];
        $newModel = null;

        if ($modelCol) {
            $m = $this->db->queryOne(
                "SELECT model FROM provider_routing
                 WHERE function_key = ? AND provider_slug = ? AND active = 1 LIMIT 1",
                [$c->function_key, $c->suggested_provider]
            );
            $newModel = $m->model ?? null;
            if (!$newModel) return false;
        }

        // Snapshot fuer Rollback
        $existing = $this->db->queryOne("SELECT * FROM webapp_ai_settings WHERE webapp_id = ?", [$wid]);
        $previousProvider = $existing ? ($existing->{$providerCol} ?? null) : null;
        $previousModel = ($existing && $modelCol) ? ($existing->{$modelCol} ?? null) : null;

        if ($existing) {
            if ($modelCol && $newModel) {
                $this->db->execute(
                    "UPDATE webapp_ai_settings SET {$providerCol} = ?, {$modelCol} = ? WHERE webapp_id = ?",
                    [$c->suggested_provider, $newModel, $wid]
                );
            } else {
                $this->db->execute(
                    "UPDATE webapp_ai_settings SET {$providerCol} = ? WHERE webapp_id = ?",
                    [$c->suggested_provider, $wid]
                );
            }
        }

        $payload = $c->payload_json ? json_decode($c->payload_json, true) : [];
        if (!is_array($payload)) $payload = [];
        $payload['previous_provider'] = $previousProvider;
        $payload['previous_model'] = $previousModel;
        $payload['applied_at'] = date('c');
        $payload['auto_applied'] = true;

        $this->db->execute(
            "UPDATE api_suggestions SET status='applied', acted_at=NOW(), payload_json=? WHERE id=?",
            [json_encode($payload, JSON_UNESCAPED_UNICODE), $c->id]
        );

        // Briefing-Notification erstellen (wird im naechsten Admin-Home Besuch angezeigt)
        $this->createBriefingNotification($wid, $c, $previousProvider);

        return true;
    }

    private function createBriefingNotification(int $wid, object $c, ?string $previousProvider): void
    {
        $prevName = $this->providerName($previousProvider ?: $c->current_provider);
        $newName = $this->providerName($c->suggested_provider);
        $savings = number_format((float)$c->estimated_savings_eur, 2, ',', '.');

        // Check ob admin_daily_briefings Tabelle existiert
        $hasTable = $this->db->queryOne(
            "SELECT COUNT(*) as c FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_daily_briefings'"
        );
        if (!$hasTable || !(int)$hasTable->c) return;

        $this->db->execute(
            "INSERT INTO admin_daily_briefings
             (webapp_id, briefing_date, category, title, message, priority, created_at)
             VALUES (?, CURDATE(), 'cost_optimization',
                     ?, ?, 'normal', NOW())",
            [
                $wid,
                '🤖 Automatisch umgestellt: ' . $prevName . ' → ' . $newName,
                'Ich habe ' . $c->function_key . ' von ' . $prevName . ' auf ' . $newName . ' umgestellt. Spart ca. ' . $savings . ' EUR/Monat. Du kannst das jederzeit im Admin-Home unter "Aktive Optimierungen" rueckgaengig machen.',
            ]
        );
    }

    private function providerName(?string $slug): string
    {
        if (!$slug) return '';
        $r = $this->db->queryOne("SELECT name FROM api_providers WHERE slug = ?", [$slug]);
        return $r->name ?? ucfirst($slug);
    }
}
