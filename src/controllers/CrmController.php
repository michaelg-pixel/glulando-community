<?php
/**
 * glulando.de — SmartCRM Controller v1.2
 * v1.2: sendEmail() mit MailService, triggerCall() mit TelephonyController
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CrmController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    // ═══════ PIPELINE ═══════
    public function pipeline(): void
    {
        $wid = $this->wid();
        $leads = $this->db->query("SELECT * FROM crm_leads WHERE webapp_id = ? ORDER BY score DESC, created_at DESC", [$wid]);
        $stages = ['new'=>[],'contacted'=>[],'qualified'=>[],'proposal'=>[],'negotiation'=>[],'won'=>[],'lost'=>[]];
        foreach ($leads as $l) { $s = $l->stage ?? 'new'; if (!isset($stages[$s])) $stages[$s] = []; $stages[$s][] = $this->fmtLead($l); }
        $pipeline = [];
        foreach ($stages as $k => $ls) { $pipeline[$k] = ['count'=>count($ls), 'value'=>array_sum(array_column($ls,'value_eur')), 'leads'=>$ls]; }
        Response::success(['pipeline' => $pipeline]);
    }

    // ═══════ STATS ═══════
    public function stats(): void
    {
        $wid = $this->wid();
        $total = $this->db->queryOne("SELECT COUNT(*) as c FROM crm_leads WHERE webapp_id = ?", [$wid]);
        $won = $this->db->queryOne("SELECT COUNT(*) as c, COALESCE(SUM(value_eur),0) as v FROM crm_leads WHERE webapp_id = ? AND stage = 'won'", [$wid]);
        $pipeVal = $this->db->queryOne("SELECT COALESCE(SUM(value_eur),0) as v FROM crm_leads WHERE webapp_id = ? AND stage NOT IN ('won','lost')", [$wid]);
        $conv = ((int)$total->c > 0) ? round((int)$won->c / (int)$total->c * 100) : 0;
        Response::success(['total'=>(int)$total->c,'won_count'=>(int)$won->c,'won_value'=>(float)$won->v,'pipeline_value'=>(float)$pipeVal->v,'conversion_rate'=>$conv]);
    }

    // ═══════ LEADS CRUD ═══════
    public function leads(): void
    {
        $wid = $this->wid(); $q = trim($_GET['q'] ?? ''); $stage = trim($_GET['stage'] ?? '');
        $where = ['webapp_id = ?']; $bind = [$wid];
        if ($stage) { $where[] = 'stage = ?'; $bind[] = $stage; }
        if ($q) { $where[] = "(first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR company LIKE ?)"; $s = "%{$q}%"; $bind = array_merge($bind, [$s,$s,$s,$s]); }
        $rows = $this->db->query("SELECT * FROM crm_leads WHERE " . implode(' AND ', $where) . " ORDER BY score DESC LIMIT 200", $bind);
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
        $wid = $this->wid(); $d = $this->input();
        $email = trim($d['email'] ?? ''); if (!$email) Response::error('E-Mail erforderlich.', 422);
        $id = $this->db->insert("INSERT INTO crm_leads (webapp_id, first_name, last_name, email, phone, company, source, stage, score, value_eur, tags, notes, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())",
            [$wid, $d['first_name']??'', $d['last_name']??'', $email, $d['phone']??'', $d['company']??'', $d['source']??'manual', $d['stage']??'new', (int)($d['score']??0), (float)($d['value_eur']??0), json_encode($d['tags']??[]), $d['notes']??'']);
        $this->logActivity($id, $wid, 'note', 'Lead erstellt', 'Manuell erstellt via CRM');
        Response::success(['id' => $id], 'Lead erstellt.', 201);
    }

    public function updateLead(array $p): void
    {
        $l = $this->findLead($p); $d = $this->input(); $sets = []; $vals = [];
        foreach (['first_name','last_name','email','phone','company','source','stage','notes','lost_reason'] as $f) {
            if (array_key_exists($f, $d)) { $sets[] = "{$f} = ?"; $vals[] = $d[$f]; }
        }
        if (array_key_exists('score', $d)) { $sets[] = "score = ?"; $sets[] = "score_updated_at = NOW()"; $vals[] = (int)$d['score']; }
        if (array_key_exists('value_eur', $d)) { $sets[] = "value_eur = ?"; $vals[] = (float)$d['value_eur']; }
        if (array_key_exists('tags', $d)) { $sets[] = "tags = ?"; $vals[] = json_encode($d['tags']); }
        if (isset($d['stage'])) {
            if ($d['stage']==='won'&&$l->stage!=='won') $sets[] = "won_at = NOW()";
            if ($d['stage']==='lost'&&$l->stage!=='lost') $sets[] = "lost_at = NOW()";
            $this->logActivity($l->id, $l->webapp_id, 'note', 'Stage geaendert', "{$l->stage} -> {$d['stage']}");
        }
        if (empty($sets)) Response::error('Keine Aenderungen.', 422);
        $sets[] = "updated_at = NOW()"; $vals[] = $l->id;
        $this->db->execute("UPDATE crm_leads SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
        Response::success(null, 'Lead aktualisiert.');
    }

    public function deleteLead(array $p): void
    {
        $l = $this->findLead($p);
        $this->db->execute("DELETE FROM crm_activities WHERE lead_id = ?", [$l->id]);
        $this->db->execute("DELETE FROM crm_leads WHERE id = ?", [$l->id]);
        Response::success(null, 'Lead geloescht.');
    }

    public function moveStage(array $p): void
    {
        $l = $this->findLead($p); $ns = ($this->input())['stage'] ?? '';
        if (!in_array($ns, ['new','contacted','qualified','proposal','negotiation','won','lost'])) Response::error('Ungueltige Stage.', 422);
        $extra = match($ns) { 'won'=>', won_at = NOW()', 'lost'=>', lost_at = NOW()', 'contacted'=>', last_contact_at = NOW()', default=>'' };
        $this->db->execute("UPDATE crm_leads SET stage = ?, updated_at = NOW() {$extra} WHERE id = ?", [$ns, $l->id]);
        $this->logActivity($l->id, $l->webapp_id, 'note', 'Pipeline verschoben', "{$l->stage} -> {$ns}");
        Response::success(null, "Lead nach '{$ns}' verschoben.");
    }

    // ═══════ ACTIVITIES ═══════
    public function activities(array $p): void
    {
        $l = $this->findLead($p);
        $rows = $this->db->query("SELECT * FROM crm_activities WHERE lead_id = ? ORDER BY created_at DESC LIMIT 100", [$l->id]);
        Response::success(['activities' => array_map(fn($a) => $this->fmtAct($a), $rows)]);
    }

    public function addActivity(array $p): void
    {
        $l = $this->findLead($p); $d = $this->input(); $type = $d['activity_type'] ?? 'note';
        $this->logActivity($l->id, $l->webapp_id, $type, $d['subject']??'', $d['content']??'', $d['due_at']??null);
        if (in_array($type,['email','call'])) $this->db->execute("UPDATE crm_leads SET last_contact_at = NOW(), updated_at = NOW() WHERE id = ?", [$l->id]);
        Response::success(null, 'Aktivitaet gespeichert.', 201);
    }

    // ═══════ KI-WIZARD ═══════
    public function aiScore(array $p): void
    {
        $l = $this->findLead($p);
        $acts = $this->db->query("SELECT activity_type, subject, created_at FROM crm_activities WHERE lead_id = ? ORDER BY created_at DESC LIMIT 10", [$l->id]);
        $actText = implode("\n", array_map(fn($a) => "[{$a->created_at}] {$a->activity_type}: {$a->subject}", $acts));
        $prompt = "Analysiere diesen Lead und gib einen Score 0-100:\nName: {$l->first_name} {$l->last_name}\nEmail: {$l->email}\nFirma: {$l->company}\nQuelle: {$l->source}\nStage: {$l->stage}\nWert: EUR{$l->value_eur}\nNotizen: {$l->notes}\nAktivitaeten:\n{$actText}\n\nAntworte NUR als JSON: {\"score\":N,\"reason\":\"...\",\"next_action\":\"...\"}";
        $result = $this->callAi($l->webapp_id, $prompt);
        $parsed = json_decode($result, true); $score = (int)($parsed['score'] ?? $l->score);
        $this->db->execute("UPDATE crm_leads SET score = ?, score_updated_at = NOW(), updated_at = NOW() WHERE id = ?", [$score, $l->id]);
        $this->logActivity($l->id, $l->webapp_id, 'ai_analysis', 'KI Lead-Scoring', "Score: {$score}. ".($parsed['reason']??''));
        Response::success(['score'=>$score, 'reason'=>$parsed['reason']??'', 'next_action'=>$parsed['next_action']??'']);
    }

    public function aiEmail(array $p): void
    {
        $l = $this->findLead($p); $d = $this->input();
        $prompt = "Schreibe eine Email fuer diesen Lead:\nName: {$l->first_name} {$l->last_name}\nFirma: {$l->company}\nStage: {$l->stage}\nNotizen: {$l->notes}\nTon: ".($d['tone']??'professionell-freundlich')."\nZiel: ".($d['goal']??'Follow-up')."\n\nAntworte NUR als JSON: {\"subject\":\"...\",\"body\":\"...\"}";
        $result = $this->callAi($l->webapp_id, $prompt);
        $parsed = json_decode($result, true);
        $this->logActivity($l->id, $l->webapp_id, 'ai_analysis', 'KI Email generiert', $parsed['subject'] ?? 'Follow-up');
        Response::success(['email'=>$parsed ?? ['subject'=>'Follow-up','body'=>$result], 'lead_email'=>$l->email, 'lead_name'=>trim("{$l->first_name} {$l->last_name}")]);
    }

    /** POST /crm/leads/{id}/send-email — Email direkt senden via MailService */
    public function sendEmail(array $p): void
    {
        $l = $this->findLead($p); $d = $this->input();
        $subject = trim($d['subject'] ?? ''); $body = trim($d['body'] ?? '');
        if (!$subject || !$body) Response::error('Betreff und Text erforderlich.', 422);

        $mail = new \Glulando\Services\MailService();
        if (!$mail->isConfigured()) Response::error('Mailjet nicht konfiguriert. Bitte MAILJET_API_KEY in .env hinterlegen.', 422);

        $name = trim("{$l->first_name} {$l->last_name}");
        $htmlBody = nl2br(htmlspecialchars($body));
        $sent = $mail->send($l->email, $name, $subject, $htmlBody);

        if ($sent) {
            $this->logActivity($l->id, $l->webapp_id, 'email', "Email: {$subject}", "Gesendet an {$l->email}");
            $this->db->execute("UPDATE crm_leads SET last_contact_at = NOW(), updated_at = NOW() WHERE id = ?", [$l->id]);
            // Auto-move von 'new' zu 'contacted'
            if ($l->stage === 'new') {
                $this->db->execute("UPDATE crm_leads SET stage = 'contacted' WHERE id = ?", [$l->id]);
            }
            Response::success(['sent'=>true], 'Email gesendet!');
        } else {
            Response::error('Email konnte nicht gesendet werden.', 500);
        }
    }

    /** POST /crm/leads/{id}/trigger-call — Echten Anruf via TelephonyController starten */
    public function triggerCall(array $p): void
    {
        $l = $this->findLead($p);
        if (!$l->phone) Response::error('Lead hat keine Telefonnummer.', 422);

        // Prüfe Plattform-Telefonie
        $enabled = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'telephony_enabled'")?->value ?? 'false';
        if ($enabled !== 'true') Response::error('KI-Telefonie ist nicht aktiviert.', 422);

        $apiKeyEnc = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'telephony_api_key_enc'")?->value ?? '';
        $provider = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'telephony_provider'")?->value ?? '';
        if (!$apiKeyEnc || !$provider) Response::error('Telefonie-Provider nicht konfiguriert.', 422);

        $providers = ['retell'=>\Glulando\Services\Adapters\RetellAdapter::class, 'vapi'=>\Glulando\Services\Adapters\VapiAdapter::class, 'bland'=>\Glulando\Services\Adapters\BlandAdapter::class];
        if (!isset($providers[$provider])) Response::error("Unbekannter Provider: {$provider}", 422);

        // Webapp-Settings laden
        $wid = $this->wid();
        $settings = $this->db->query("SELECT setting_key, setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key LIKE 'telephony_%'", [$wid]);
        $ws = []; foreach ($settings as $s) $ws[$s->setting_key] = $s->setting_value;

        $agentName = $ws['telephony_agent_name'] ?? 'KI-Assistent';
        $name = trim("{$l->first_name} {$l->last_name}");
        $context = "Du rufst {$name} an. Firma: {$l->company}. Stage: {$l->stage}. Notizen: {$l->notes}.\n" . ($ws['telephony_prompt'] ?? '');

        try {
            $adapter = new ($providers[$provider])(base64_decode($apiKeyEnc));
            $result = $adapter->createCall([
                'to_number' => $l->phone,
                'agent_id' => $ws['telephony_agent_id'] ?? '',
                'from_number' => $ws['telephony_from_number'] ?? '',
                'context' => "Sage: 'Hallo, hier ist {$agentName}.' " . $context,
                'metadata' => ['lead_id' => $l->id, 'webapp_id' => $wid],
            ]);
        } catch (\Throwable $e) {
            Response::error('Anruf fehlgeschlagen: ' . $e->getMessage(), 502);
            return;
        }

        $this->logActivity($l->id, $wid, 'call', "KI-Anruf gestartet", "Provider: {$provider}, Nummer: {$l->phone}");
        $this->db->execute("UPDATE crm_leads SET last_contact_at = NOW(), updated_at = NOW() WHERE id = ?", [$l->id]);
        if ($l->stage === 'new') $this->db->execute("UPDATE crm_leads SET stage = 'contacted' WHERE id = ?", [$l->id]);

        Response::success(['call_id'=>$result['call_id']??'', 'status'=>$result['status']??'initiated'], 'Anruf gestartet!');
    }

    public function aiAnalyse(): void
    {
        $wid = $this->wid();
        $leads = $this->db->query("SELECT * FROM crm_leads WHERE webapp_id = ? AND stage NOT IN ('won','lost') ORDER BY score DESC LIMIT 20", [$wid]);
        $summary = implode("\n", array_map(fn($l) => "- {$l->first_name} {$l->last_name} (Score:{$l->score}, Stage:{$l->stage}, EUR{$l->value_eur})", $leads));
        $prompt = "Analysiere diese CRM-Pipeline und gib Empfehlungen:\n{$summary}\n\nAntworte NUR als JSON: {\"hot_leads\":[{\"name\":\"...\",\"action\":\"...\"}], \"recommendations\":[\"...\"], \"pipeline_health\":\"...\"}";
        $result = $this->callAi($wid, $prompt);
        $parsed = json_decode($result, true);
        Response::success(['analysis' => $parsed ?? ['pipeline_health'=>$result, 'recommendations'=>[]]]);
    }

    // ═══════ TELEFONIE STATUS ═══════
    public function telephonySchedule(array $p): void { $this->triggerCall($p); }

    public function telephonyStatus(): void
    {
        $wid = $this->wid();
        $enabled = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'telephony_enabled'")?->value ?? 'false';
        $provider = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'telephony_provider'")?->value ?? '';
        $scheduled = $this->db->query("SELECT id, first_name, last_name, phone, next_followup_at, score FROM crm_leads WHERE webapp_id = ? AND phone IS NOT NULL AND phone != '' AND stage NOT IN ('won','lost') ORDER BY score DESC LIMIT 20", [$wid]);
        Response::success([
            'active' => $enabled === 'true' && !empty($provider), 'provider' => $provider,
            'callable_leads' => array_map(fn($l) => ['id'=>(int)$l->id, 'name'=>trim("{$l->first_name} {$l->last_name}"), 'phone'=>$l->phone, 'score'=>(int)$l->score], $scheduled),
        ]);
    }

    public function import(): void
    {
        $wid = $this->wid(); $leads = ($this->input())['leads'] ?? [];
        if (!is_array($leads) || empty($leads)) Response::error('Keine Leads.', 422);
        $count = 0;
        foreach ($leads as $row) {
            $email = trim($row['email'] ?? ''); if (!$email) continue;
            if ($this->db->queryOne("SELECT id FROM crm_leads WHERE webapp_id = ? AND email = ?", [$wid, $email])) continue;
            $this->db->insert("INSERT INTO crm_leads (webapp_id, first_name, last_name, email, phone, company, source, stage, tags, notes, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW(),NOW())",
                [$wid, $row['first_name']??'', $row['last_name']??'', $email, $row['phone']??'', $row['company']??'', 'import', 'new', json_encode($row['tags']??[]), $row['notes']??'']);
            $count++;
        }
        Response::success(['imported'=>$count], "{$count} Leads importiert.");
    }

    // ═══════ HELPERS ═══════
    private function wid(): int
    {
        if (!empty($GLOBALS['webapp_id'])) return (int)$GLOBALS['webapp_id'];
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); exit; }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        $GLOBALS['webapp_id'] = (int)$w->id; return (int)$w->id;
    }
    private function input(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
    private function findLead(array $p): object
    {
        $wid = $this->wid(); $l = $this->db->queryOne("SELECT * FROM crm_leads WHERE id = ? AND webapp_id = ?", [(int)($p['id']??0), $wid]);
        if (!$l) { Response::error('Lead nicht gefunden.', 404); exit; } return $l;
    }
    private function fmtLead(object $l): array
    {
        return ['id'=>(int)$l->id,'first_name'=>$l->first_name,'last_name'=>$l->last_name,'name'=>trim("{$l->first_name} {$l->last_name}"),'email'=>$l->email,'phone'=>$l->phone,'company'=>$l->company,'source'=>$l->source,'stage'=>$l->stage,'score'=>(int)$l->score,'value_eur'=>(float)$l->value_eur,'tags'=>json_decode($l->tags??'[]',true),'notes'=>$l->notes,'last_contact_at'=>$l->last_contact_at,'next_followup_at'=>$l->next_followup_at,'won_at'=>$l->won_at??null,'lost_at'=>$l->lost_at??null,'created_at'=>$l->created_at];
    }
    private function fmtAct(object $a): array
    {
        return ['id'=>(int)$a->id,'type'=>$a->activity_type,'subject'=>$a->subject,'content'=>$a->content,'completed'=>(bool)$a->completed,'due_at'=>$a->due_at,'created_at'=>$a->created_at];
    }
    private function logActivity(int $lid, int $wid, string $type, string $sub, string $cont, ?string $due=null): void
    {
        $uid = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->insert("INSERT INTO crm_activities (lead_id, webapp_id, user_id, activity_type, subject, content, completed, due_at, created_at) VALUES (?,?,?,?,?,?,1,?,NOW())", [$lid,$wid,$uid,$type,$sub,$cont,$due]);
    }
    private function callAi(int $wid, string $prompt): string
    {
        try {
            $key = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini', $wid);
            $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$key}");
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_TIMEOUT=>30, CURLOPT_HTTPHEADER=>['Content-Type: application/json'], CURLOPT_POSTFIELDS=>json_encode(['contents'=>[['parts'=>[['text'=>$prompt]]]]])]);
            $resp = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
            if ($code === 200) { $d = json_decode($resp,true); $t = $d['candidates'][0]['content']['parts'][0]['text'] ?? ''; if ($t) return trim(str_replace(['```json','```'],'',$t)); }
            error_log("CRM callAi Gemini HTTP {$code}");
        } catch (\Throwable $e) { error_log("CRM callAi: ".$e->getMessage()); }
        try {
            $key = \Glulando\Helpers\IntegrationKeyHelper::getKey('openai', $wid);
            $ch = curl_init('https://api.openai.com/v1/chat/completions');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_TIMEOUT=>30, CURLOPT_HTTPHEADER=>['Content-Type: application/json',"Authorization: Bearer {$key}"], CURLOPT_POSTFIELDS=>json_encode(['model'=>'gpt-4o-mini','messages'=>[['role'=>'user','content'=>$prompt]],'max_tokens'=>800])]);
            $resp = curl_exec($ch); curl_close($ch); $d = json_decode($resp,true); $t = $d['choices'][0]['message']['content'] ?? '';
            if ($t) return trim(str_replace(['```json','```'],'',$t));
        } catch (\Throwable $e) { error_log("CRM callAi OAI: ".$e->getMessage()); }
        return '{"error":"KI nicht verfuegbar"}';
    }
}
