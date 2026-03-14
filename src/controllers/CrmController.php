<?php
/**
 * glulando.de — SmartCRM Controller v1.0
 * Pipeline, Lead CRUD, KI-Wizard, Lead-Analyse, Telefonie-Integration
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CrmController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════
    // PIPELINE — Kanban-Ansicht
    // ═══════════════════════════════════════════════

    public function pipeline(): void
    {
        $wid = $this->wid();
        $leads = $this->db->query(
            "SELECT * FROM crm_leads WHERE webapp_id = ? ORDER BY score DESC, created_at DESC",
            [$wid]
        );

        $stages = ['new' => [], 'contacted' => [], 'qualified' => [], 'proposal' => [], 'negotiation' => [], 'won' => [], 'lost' => []];

        foreach ($leads as $l) {
            $s = $l->stage ?? 'new';
            if (!isset($stages[$s])) $stages[$s] = [];
            $stages[$s][] = $this->fmtLead($l);
        }

        $pipeline = [];
        foreach ($stages as $k => $ls) {
            $pipeline[$k] = [
                'count' => count($ls),
                'value' => array_sum(array_column($ls, 'value_eur')),
                'leads' => $ls,
            ];
        }

        Response::success(['pipeline' => $pipeline]);
    }

    // ═══════════════════════════════════════════════
    // STATS
    // ═══════════════════════════════════════════════

    public function stats(): void
    {
        $wid = $this->wid();
        $total = $this->db->queryOne("SELECT COUNT(*) as c FROM crm_leads WHERE webapp_id = ?", [$wid]);
        $won = $this->db->queryOne("SELECT COUNT(*) as c, COALESCE(SUM(value_eur),0) as v FROM crm_leads WHERE webapp_id = ? AND stage = 'won'", [$wid]);
        $newMonth = $this->db->queryOne("SELECT COUNT(*) as c FROM crm_leads WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$wid]);
        $pipeVal = $this->db->queryOne("SELECT COALESCE(SUM(value_eur),0) as v FROM crm_leads WHERE webapp_id = ? AND stage NOT IN ('won','lost')", [$wid]);
        $conv = ((int)$total->c > 0) ? round((int)$won->c / (int)$total->c * 100) : 0;

        Response::success([
            'total' => (int) $total->c,
            'won_count' => (int) $won->c,
            'won_value' => (float) $won->v,
            'new_30d' => (int) $newMonth->c,
            'pipeline_value' => (float) $pipeVal->v,
            'conversion_rate' => $conv,
        ]);
    }

    // ═══════════════════════════════════════════════
    // LEADS — CRUD
    // ═══════════════════════════════════════════════

    public function leads(): void
    {
        $wid = $this->wid();
        $q = trim($_GET['q'] ?? '');
        $stage = trim($_GET['stage'] ?? '');
        $where = ['webapp_id = ?'];
        $bind = [$wid];
        if ($stage) { $where[] = 'stage = ?'; $bind[] = $stage; }
        if ($q) { $where[] = "(first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR company LIKE ?)"; $s = "%{$q}%"; $bind = array_merge($bind, [$s,$s,$s,$s]); }
        $rows = $this->db->query("SELECT * FROM crm_leads WHERE " . implode(' AND ', $where) . " ORDER BY score DESC, created_at DESC LIMIT 200", $bind);
        Response::success(['leads' => array_map(fn($l) => $this->fmtLead($l), $rows)]);
    }

    public function showLead(array $p): void
    {
        $l = $this->findLead($p);
        $acts = $this->db->query("SELECT * FROM crm_activities WHERE lead_id = ? ORDER BY created_at DESC LIMIT 50", [$l->id]);
        Response::success(['lead' => $this->fmtLead($l), 'activities' => array_map(fn($a) => $this->fmtAct($a), $acts)]);
    }

    public function createLead(): void
    {
        $wid = $this->wid();
        $d = $this->input();
        $email = trim($d['email'] ?? '');
        if (!$email) Response::error('E-Mail erforderlich.', 422);

        $id = $this->db->insert(
            "INSERT INTO crm_leads (webapp_id, first_name, last_name, email, phone, company, source, stage, score, value_eur, tags, notes, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())",
            [$wid, $d['first_name']??'', $d['last_name']??'', $email, $d['phone']??'', $d['company']??'', $d['source']??'manual', $d['stage']??'new', (int)($d['score']??0), (float)($d['value_eur']??0), json_encode($d['tags']??[]), $d['notes']??'']
        );

        $this->logActivity($id, $wid, 'note', 'Lead erstellt', 'Lead manuell erstellt via CRM');
        Response::success(['id' => $id], 'Lead erstellt.', 201);
    }

    public function updateLead(array $p): void
    {
        $l = $this->findLead($p);
        $d = $this->input();
        $sets = []; $vals = [];
        foreach (['first_name','last_name','email','phone','company','source','stage','notes','lost_reason'] as $f) {
            if (array_key_exists($f, $d)) { $sets[] = "{$f} = ?"; $vals[] = $d[$f]; }
        }
        if (array_key_exists('score', $d)) { $sets[] = "score = ?"; $sets[] = "score_updated_at = NOW()"; $vals[] = (int)$d['score']; }
        if (array_key_exists('value_eur', $d)) { $sets[] = "value_eur = ?"; $vals[] = (float)$d['value_eur']; }
        if (array_key_exists('tags', $d)) { $sets[] = "tags = ?"; $vals[] = json_encode($d['tags']); }
        if (array_key_exists('next_followup_at', $d)) { $sets[] = "next_followup_at = ?"; $vals[] = $d['next_followup_at']; }

        // Stage-Wechsel tracken
        if (isset($d['stage'])) {
            if ($d['stage'] === 'won' && $l->stage !== 'won') { $sets[] = "won_at = NOW()"; }
            if ($d['stage'] === 'lost' && $l->stage !== 'lost') { $sets[] = "lost_at = NOW()"; }
            $this->logActivity($l->id, $l->webapp_id, 'note', 'Stage geändert', "Stage: {$l->stage} → {$d['stage']}");
        }

        if (empty($sets)) Response::error('Keine Änderungen.', 422);
        $sets[] = "updated_at = NOW()";
        $vals[] = $l->id;
        $this->db->execute("UPDATE crm_leads SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
        Response::success(null, 'Lead aktualisiert.');
    }

    public function deleteLead(array $p): void
    {
        $l = $this->findLead($p);
        $this->db->execute("DELETE FROM crm_activities WHERE lead_id = ?", [$l->id]);
        $this->db->execute("DELETE FROM crm_leads WHERE id = ?", [$l->id]);
        Response::success(null, 'Lead gelöscht.');
    }

    public function moveStage(array $p): void
    {
        $l = $this->findLead($p);
        $d = $this->input();
        $newStage = $d['stage'] ?? '';
        $valid = ['new','contacted','qualified','proposal','negotiation','won','lost'];
        if (!in_array($newStage, $valid)) Response::error('Ungültige Stage.', 422);

        $extra = '';
        if ($newStage === 'won') $extra = ', won_at = NOW()';
        if ($newStage === 'lost') $extra = ', lost_at = NOW()';
        if ($newStage === 'contacted') $extra = ', last_contact_at = NOW()';

        $this->db->execute("UPDATE crm_leads SET stage = ?, updated_at = NOW() {$extra} WHERE id = ?", [$newStage, $l->id]);
        $this->logActivity($l->id, $l->webapp_id, 'note', 'Pipeline verschoben', "{$l->stage} → {$newStage}");
        Response::success(null, "Lead nach '{$newStage}' verschoben.");
    }

    // ═══════════════════════════════════════════════
    // ACTIVITIES
    // ═══════════════════════════════════════════════

    public function activities(array $p): void
    {
        $l = $this->findLead($p);
        $rows = $this->db->query("SELECT * FROM crm_activities WHERE lead_id = ? ORDER BY created_at DESC LIMIT 100", [$l->id]);
        Response::success(['activities' => array_map(fn($a) => $this->fmtAct($a), $rows)]);
    }

    public function addActivity(array $p): void
    {
        $l = $this->findLead($p);
        $d = $this->input();
        $type = $d['activity_type'] ?? 'note';
        $this->logActivity($l->id, $l->webapp_id, $type, $d['subject'] ?? '', $d['content'] ?? '', $d['due_at'] ?? null);
        if ($type === 'email' || $type === 'call') {
            $this->db->execute("UPDATE crm_leads SET last_contact_at = NOW(), updated_at = NOW() WHERE id = ?", [$l->id]);
        }
        Response::success(null, 'Aktivität gespeichert.', 201);
    }

    // ═══════════════════════════════════════════════
    // KI-WIZARD — Lead-Analyse + Follow-up
    // ═══════════════════════════════════════════════

    public function aiScore(array $p): void
    {
        $l = $this->findLead($p);
        $acts = $this->db->query("SELECT activity_type, subject, content, created_at FROM crm_activities WHERE lead_id = ? ORDER BY created_at DESC LIMIT 10", [$l->id]);
        $actText = implode("\n", array_map(fn($a) => "[{$a->created_at}] {$a->activity_type}: {$a->subject}", $acts));

        $prompt = "Analysiere diesen Lead und gib einen Score 0-100:\n"
            . "Name: {$l->first_name} {$l->last_name}\nEmail: {$l->email}\nFirma: {$l->company}\n"
            . "Quelle: {$l->source}\nStage: {$l->stage}\nWert: €{$l->value_eur}\nNotizen: {$l->notes}\n"
            . "Aktivitäten:\n{$actText}\n\n"
            . "Antworte NUR als JSON: {\"score\":N,\"reason\":\"...\",\"next_action\":\"...\"}";

        $result = $this->callAi($l->webapp_id, $prompt);
        $parsed = json_decode($result, true);
        $score = (int) ($parsed['score'] ?? $l->score);

        $this->db->execute("UPDATE crm_leads SET score = ?, score_updated_at = NOW(), updated_at = NOW() WHERE id = ?", [$score, $l->id]);
        $this->logActivity($l->id, $l->webapp_id, 'ai_analysis', 'KI Lead-Scoring', "Score: {$score}. " . ($parsed['reason'] ?? '') . " Nächste Aktion: " . ($parsed['next_action'] ?? ''));

        Response::success(['score' => $score, 'reason' => $parsed['reason'] ?? '', 'next_action' => $parsed['next_action'] ?? '', 'credits_used' => 1]);
    }

    public function aiEmail(array $p): void
    {
        $l = $this->findLead($p);
        $d = $this->input();
        $tone = $d['tone'] ?? 'professionell-freundlich';
        $goal = $d['goal'] ?? 'Follow-up nach Erstkontakt';

        $prompt = "Schreibe eine Email für diesen Lead:\n"
            . "Name: {$l->first_name} {$l->last_name}\nFirma: {$l->company}\n"
            . "Stage: {$l->stage}\nNotizen: {$l->notes}\n"
            . "Ton: {$tone}\nZiel: {$goal}\n\n"
            . "Antworte als JSON: {\"subject\":\"...\",\"body\":\"...\"}";

        $result = $this->callAi($l->webapp_id, $prompt);
        $parsed = json_decode($result, true);
        $this->logActivity($l->id, $l->webapp_id, 'ai_analysis', 'KI Email generiert', $parsed['subject'] ?? 'Follow-up');

        Response::success(['email' => $parsed ?? ['subject' => 'Follow-up', 'body' => $result], 'credits_used' => 1]);
    }

    public function aiAnalyse(): void
    {
        $wid = $this->wid();
        $leads = $this->db->query("SELECT * FROM crm_leads WHERE webapp_id = ? AND stage NOT IN ('won','lost') ORDER BY score DESC LIMIT 20", [$wid]);

        $summary = implode("\n", array_map(fn($l) => "- {$l->first_name} {$l->last_name} (Score:{$l->score}, Stage:{$l->stage}, €{$l->value_eur})", $leads));

        $prompt = "Analysiere diese CRM-Pipeline und gib Empfehlungen:\n{$summary}\n\n"
            . "Antworte als JSON: {\"hot_leads\":[{\"name\":\"...\",\"action\":\"...\"}], \"recommendations\":[\"...\"], \"pipeline_health\":\"...\"}";

        $result = $this->callAi($wid, $prompt);
        $parsed = json_decode($result, true);

        Response::success(['analysis' => $parsed ?? ['raw' => $result], 'credits_used' => 1]);
    }

    // ═══════════════════════════════════════════════
    // KI-TELEFONIE — Anruf-Integration
    // ═══════════════════════════════════════════════

    public function telephonySchedule(array $p): void
    {
        $l = $this->findLead($p);
        $d = $this->input();
        $scheduledAt = $d['scheduled_at'] ?? null;
        $scriptType = $d['script_type'] ?? 'qualification';

        if (!$l->phone) Response::error('Lead hat keine Telefonnummer.', 422);

        // Telefonie-Config prüfen
        $config = $this->db->queryOne("SELECT * FROM telephony_config WHERE webapp_id = ? AND active = 1", [$l->webapp_id]);
        if (!$config) Response::error('KI-Telefonie nicht konfiguriert.', 422);

        $this->logActivity($l->id, $l->webapp_id, 'call', "KI-Anruf geplant ({$scriptType})", "Geplant: " . ($scheduledAt ?? 'sofort') . " | Nummer: {$l->phone}");
        $this->db->execute("UPDATE crm_leads SET next_followup_at = ?, updated_at = NOW() WHERE id = ?", [$scheduledAt, $l->id]);

        Response::success(['scheduled' => true, 'phone' => $l->phone, 'script_type' => $scriptType]);
    }

    public function telephonyStatus(): void
    {
        $wid = $this->wid();
        $config = $this->db->queryOne("SELECT * FROM telephony_config WHERE webapp_id = ? AND active = 1", [$wid]);
        $scheduled = $this->db->query(
            "SELECT l.id, l.first_name, l.last_name, l.phone, l.next_followup_at, l.score FROM crm_leads l WHERE l.webapp_id = ? AND l.phone IS NOT NULL AND l.phone != '' AND l.stage NOT IN ('won','lost') ORDER BY l.next_followup_at ASC LIMIT 20",
            [$wid]
        );

        Response::success([
            'active' => (bool) $config,
            'provider' => $config->provider ?? null,
            'callable_leads' => array_map(fn($l) => ['id'=>$l->id, 'name'=>trim("{$l->first_name} {$l->last_name}"), 'phone'=>$l->phone, 'next_followup'=>$l->next_followup_at, 'score'=>(int)$l->score], $scheduled),
        ]);
    }

    // Import
    public function import(): void
    {
        $wid = $this->wid();
        $d = $this->input();
        $leads = $d['leads'] ?? [];
        if (!is_array($leads) || empty($leads)) Response::error('Keine Leads zum Importieren.', 422);

        $count = 0;
        foreach ($leads as $row) {
            $email = trim($row['email'] ?? '');
            if (!$email) continue;
            $exists = $this->db->queryOne("SELECT id FROM crm_leads WHERE webapp_id = ? AND email = ?", [$wid, $email]);
            if ($exists) continue;
            $this->db->insert(
                "INSERT INTO crm_leads (webapp_id, first_name, last_name, email, phone, company, source, stage, tags, notes, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),NOW())",
                [$wid, $row['first_name']??'', $row['last_name']??'', $email, $row['phone']??'', $row['company']??'', 'import', 'new', json_encode($row['tags']??[]), $row['notes']??'']
            );
            $count++;
        }
        Response::success(['imported' => $count], "{$count} Leads importiert.");
    }

    // ═══════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════

    private function wid(): int
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) Response::error('Keine WebApp.', 400);
        return (int) $wid;
    }

    private function input(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }

    private function findLead(array $p): object
    {
        $wid = $this->wid();
        $id = (int) ($p['id'] ?? 0);
        $l = $this->db->queryOne("SELECT * FROM crm_leads WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$l) Response::error('Lead nicht gefunden.', 404);
        return $l;
    }

    private function fmtLead(object $l): array
    {
        return [
            'id' => (int) $l->id,
            'first_name' => $l->first_name,
            'last_name' => $l->last_name,
            'name' => trim("{$l->first_name} {$l->last_name}"),
            'email' => $l->email,
            'phone' => $l->phone,
            'company' => $l->company,
            'source' => $l->source,
            'stage' => $l->stage,
            'score' => (int) $l->score,
            'value_eur' => (float) $l->value_eur,
            'tags' => json_decode($l->tags ?? '[]', true),
            'notes' => $l->notes,
            'last_contact_at' => $l->last_contact_at,
            'next_followup_at' => $l->next_followup_at,
            'won_at' => $l->won_at ?? null,
            'lost_at' => $l->lost_at ?? null,
            'lost_reason' => $l->lost_reason ?? null,
            'created_at' => $l->created_at,
        ];
    }

    private function fmtAct(object $a): array
    {
        return [
            'id' => (int) $a->id,
            'type' => $a->activity_type,
            'subject' => $a->subject,
            'content' => $a->content,
            'completed' => (bool) $a->completed,
            'due_at' => $a->due_at,
            'created_at' => $a->created_at,
        ];
    }

    private function logActivity(int $leadId, int $wid, string $type, string $subject, string $content, ?string $dueAt = null): void
    {
        $uid = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->insert(
            "INSERT INTO crm_activities (lead_id, webapp_id, user_id, activity_type, subject, content, completed, due_at, created_at) VALUES (?,?,?,?,?,?,1,?,NOW())",
            [$leadId, $wid, $uid, $type, $subject, $content, $dueAt]
        );
    }

    private function callAi(int $wid, string $prompt): string
    {
        $geminiKey = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini', $wid);
        if ($geminiKey) {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$geminiKey}";
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]), CURLOPT_TIMEOUT => 30]);
            $resp = curl_exec($ch);
            curl_close($ch);
            $data = json_decode($resp, true);
            $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
            if ($text) return trim(str_replace(['```json', '```'], '', $text));
        }
        return '{}';
    }
}
