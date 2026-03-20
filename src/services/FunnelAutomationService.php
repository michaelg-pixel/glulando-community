<?php
/**
 * glulando.de — Funnel Automation Service v1.1
 * v1.1: FIX execPush payload (array statt string), calcDelay fuer push_delay_hours
 * v1.0: Kern-Engine: Events empfangen, Steps ausfuehren, Credits abziehen.
 * 
 * Flow: Event → Entry-Step finden → Step verarbeiten → Naechsten Step folgen
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelAutomationService
{
    private Database $db;
    private CreditService $credits;

    /** Step-Typ → Feature-Key Mapping fuer Credit-Abzug */
    private const CREDIT_MAP = [
        'phone_call'     => 'phone_call_3min',
        'sms'            => 'phone_call_min',
        'push'           => null, // kostenlos
        'email_sequence' => null, // kostenlos (Mailjet-Kosten ueber Ebene 1)
        'tag'            => null,
        'note'           => null,
        'wait'           => null,
        'condition'      => null,
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
    }

    // ═══════════════════════════════════════════════
    // EVENT EINGANG
    // ═══════════════════════════════════════════════

    /**
     * Haupteingang: Event triggert Funnel-Automation.
     * @param string $event  optin|purchase|webinar_end|call_done|manual
     * @param array  $data   [funnel_id?, webapp_id, user_id?, email, phone?, name?, utm_*]
     */
    public function triggerEvent(string $event, array $data): array
    {
        $wid = (int)($data['webapp_id'] ?? 0);
        if (!$wid) return ['error' => 'webapp_id fehlt'];

        // Alle aktiven Funnels fuer diese WebApp finden
        $funnels = $this->db->query(
            "SELECT f.id FROM funnels f WHERE f.webapp_id = ? AND f.status = 'active'", [$wid]
        ) ?: [];

        // Wenn spezifischer Funnel angegeben
        if (!empty($data['funnel_id'])) {
            $funnels = [
                $this->db->queryOne("SELECT id FROM funnels WHERE id = ? AND webapp_id = ?",
                    [(int)$data['funnel_id'], $wid])
            ];
            $funnels = array_filter($funnels);
        }

        $results = [];
        foreach ($funnels as $funnel) {
            $r = $this->processForFunnel((int)$funnel->id, $event, $data);
            if ($r) $results[] = $r;
        }

        return ['triggered' => count($results), 'results' => $results];
    }

    private function processForFunnel(int $funnelId, string $event, array $data): ?array
    {
        $wid = (int)$data['webapp_id'];

        // Steps finden die auf diesen Event-Trigger matchen
        $steps = $this->db->query(
            "SELECT fs.* FROM funnel_steps fs
             WHERE fs.funnel_id = ? AND fs.status = 'active'
             AND JSON_UNQUOTE(JSON_EXTRACT(fs.config, '$.trigger')) = ?",
            [$funnelId, $this->eventToTrigger($event)]
        ) ?: [];

        // Auch Entry-Steps ohne expliziten Trigger (erste Steps = optin/salespage)
        if ($event === 'optin' && empty($steps)) {
            $steps = $this->db->query(
                "SELECT fs.* FROM funnel_steps fs
                 LEFT JOIN funnel_connections fc ON fc.to_step_id = fs.id AND fc.funnel_id = fs.funnel_id
                 WHERE fs.funnel_id = ? AND fs.status = 'active'
                 AND fc.id IS NULL AND fs.step_type IN ('optin','salespage')
                 ORDER BY fs.step_order LIMIT 1",
                [$funnelId]
            ) ?: [];
        }

        if (empty($steps)) return null;

        // Lead erstellen oder finden
        $leadId = $this->findOrCreateLead($funnelId, $wid, $data);

        // Nachfolgende Automation-Steps der Entry-Steps verarbeiten
        foreach ($steps as $step) {
            $nextSteps = $this->getNextSteps($funnelId, (int)$step->id);
            foreach ($nextSteps as $next) {
                $this->scheduleStep($leadId, $funnelId, (int)$next->id, $wid, $next);
            }
        }

        return ['funnel_id' => $funnelId, 'lead_id' => $leadId, 'steps_queued' => count($steps)];
    }

    private function eventToTrigger(string $event): string
    {
        return match($event) {
            'optin' => 'after_optin',
            'purchase' => 'after_purchase',
            'webinar_end' => 'after_webinar',
            'call_done' => 'after_call',
            'no_purchase' => 'no_purchase',
            default => $event,
        };
    }

    // ═══════════════════════════════════════════════
    // LEAD MANAGEMENT
    // ═══════════════════════════════════════════════

    private function findOrCreateLead(int $funnelId, int $wid, array $data): int
    {
        $email = $data['email'] ?? null;
        $userId = (int)($data['user_id'] ?? 0);

        // Existierenden Lead suchen
        if ($email) {
            $existing = $this->db->queryOne(
                "SELECT id FROM funnel_leads WHERE funnel_id = ? AND email = ? AND status = 'active'",
                [$funnelId, $email]
            );
            if ($existing) return (int)$existing->id;
        }
        if ($userId) {
            $existing = $this->db->queryOne(
                "SELECT id FROM funnel_leads WHERE funnel_id = ? AND user_id = ? AND status = 'active'",
                [$funnelId, $userId]
            );
            if ($existing) return (int)$existing->id;
        }

        return $this->db->insert(
            "INSERT INTO funnel_leads (funnel_id, webapp_id, user_id, email, phone, name, source, utm_source, utm_medium, utm_campaign)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$funnelId, $wid, $userId ?: null, $email, $data['phone'] ?? null,
             $data['name'] ?? null, $data['source'] ?? 'funnel',
             $data['utm_source'] ?? null, $data['utm_medium'] ?? null, $data['utm_campaign'] ?? null]
        );
    }

    // ═══════════════════════════════════════════════
    // STEP SCHEDULING + PROCESSING
    // ═══════════════════════════════════════════════

    private function scheduleStep(int $leadId, int $funnelId, int $stepId, int $wid, object $step): void
    {
        $cfg = json_decode($step->config ?? '{}', true) ?: [];
        $delay = $this->calcDelay($step, $cfg);
        $scheduledAt = $delay > 0 ? date('Y-m-d H:i:s', time() + $delay) : null;
        $status = $delay > 0 ? 'scheduled' : 'pending';

        $this->db->execute(
            "INSERT INTO funnel_lead_progress (lead_id, funnel_id, step_id, webapp_id, status, scheduled_at)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = IF(status IN ('failed','skipped'), VALUES(status), status),
             scheduled_at = IF(status IN ('failed','skipped'), VALUES(scheduled_at), scheduled_at)",
            [$leadId, $funnelId, $stepId, $wid, $status, $scheduledAt]
        );

        // Sofort verarbeiten wenn kein Delay
        if ($delay === 0) {
            $this->processStep($leadId, $stepId, $wid);
        }
    }

    /**
     * v1.1: Beruecksichtigt push_delay_hours (DB-Feld) und delayhours (config)
     */
    private function calcDelay(object $step, array $cfg): int
    {
        // Push-Steps: Delay in Stunden (DB-Feld oder Config)
        if ($step->step_type === 'push') {
            $hours = (int)($step->push_delay_hours ?? $cfg['delayhours'] ?? $cfg['delay_hours'] ?? 0);
            return $hours * 3600;
        }

        // Wait-Steps: Eigene delay_value/delay_unit
        $val = (int)($cfg['delay_value'] ?? $cfg['delayval'] ?? $cfg['waitval'] ?? 0);
        $unit = $cfg['delay_unit'] ?? $cfg['delayunit'] ?? $cfg['waitunit'] ?? 'minutes';
        return match($unit) {
            'hours' => $val * 3600,
            'days'  => $val * 86400,
            default => $val * 60,
        };
    }

    /**
     * Einzelnen Step verarbeiten — wird von Cron und triggerEvent aufgerufen.
     */
    public function processStep(int $leadId, int $stepId, int $wid): bool
    {
        $step = $this->db->queryOne("SELECT * FROM funnel_steps WHERE id = ?", [$stepId]);
        if (!$step) return false;

        $lead = $this->db->queryOne("SELECT * FROM funnel_leads WHERE id = ?", [$leadId]);
        if (!$lead) return false;

        $cfg = json_decode($step->config ?? '{}', true) ?: [];
        $type = $step->step_type;

        // Status: processing
        $this->db->execute(
            "UPDATE funnel_lead_progress SET status = 'processing', attempt = attempt + 1 WHERE lead_id = ? AND step_id = ?",
            [$leadId, $stepId]
        );

        try {
            $result = match($type) {
                'phone_call'     => $this->execPhoneCall($lead, $step, $cfg, $wid),
                'email_sequence' => $this->execEmail($lead, $step, $cfg, $wid),
                'push'           => $this->execPush($lead, $step, $cfg, $wid),
                'sms'            => $this->execSms($lead, $step, $cfg, $wid),
                'tag'            => $this->execTag($lead, $cfg, $wid),
                'condition'      => $this->execCondition($lead, $cfg, $wid),
                'wait'           => ['success' => true, 'action' => 'waited'],
                'note'           => ['success' => true, 'action' => 'skipped'],
                default          => ['success' => true, 'action' => 'page_step'],
            };

            $this->db->execute(
                "UPDATE funnel_lead_progress SET status = 'completed', processed_at = NOW(),
                 credits_used = ?, result_data = ? WHERE lead_id = ? AND step_id = ?",
                [(int)($result['credits_used'] ?? 0), json_encode($result), $leadId, $stepId]
            );

            // Naechste Steps folgen (bei condition: variant-basiert)
            $variant = $result['variant'] ?? null;
            $this->advanceToNext($leadId, (int)$step->funnel_id, $stepId, $wid, $variant);

            return true;

        } catch (\Throwable $e) {
            $this->db->execute(
                "UPDATE funnel_lead_progress SET status = 'failed', error_message = ? WHERE lead_id = ? AND step_id = ?",
                [mb_substr($e->getMessage(), 0, 500), $leadId, $stepId]
            );
            return false;
        }
    }

    private function advanceToNext(int $leadId, int $funnelId, int $currentStepId, int $wid, ?string $variant = null): void
    {
        $where = $variant
            ? "AND (fc.variant = ? OR fc.variant IS NULL)"
            : "AND (fc.variant IS NULL)";
        $params = $variant
            ? [$funnelId, $currentStepId, $variant]
            : [$funnelId, $currentStepId];

        $nextSteps = $this->db->query(
            "SELECT fs.* FROM funnel_connections fc
             JOIN funnel_steps fs ON fs.id = fc.to_step_id
             WHERE fc.funnel_id = ? AND fc.from_step_id = ? {$where}
             AND fs.status = 'active'",
            $params
        ) ?: [];

        foreach ($nextSteps as $next) {
            $this->scheduleStep($leadId, $funnelId, (int)$next->id, $wid, $next);
        }
    }

    private function getNextSteps(int $funnelId, int $stepId): array
    {
        return $this->db->query(
            "SELECT fs.* FROM funnel_connections fc
             JOIN funnel_steps fs ON fs.id = fc.to_step_id
             WHERE fc.funnel_id = ? AND fc.from_step_id = ? AND fs.status = 'active'",
            [$funnelId, $stepId]
        ) ?: [];
    }

    // ═══════════════════════════════════════════════
    // STEP EXECUTORS
    // ═══════════════════════════════════════════════

    private function execPhoneCall(object $lead, object $step, array $cfg, int $wid): array
    {
        $phone = $lead->phone ?: ($cfg['fixed_number'] ?? '');
        if (!$phone) return ['success' => false, 'error' => 'Keine Telefonnummer'];

        $featureKey = $this->resolvePhoneFeature($cfg);
        $cost = $this->credits->getCost($featureKey, $wid);
        $ownerId = $this->getWebappOwner($wid);
        $balance = $this->credits->getBalance($ownerId, $wid);

        if ($balance < $cost) {
            return ['success' => false, 'error' => "Credits: {$balance}/{$cost}", 'credits_needed' => $cost];
        }

        // Credit abziehen
        $this->credits->deduct($ownerId, $wid, $featureKey, "Funnel-Call: {$lead->name} ({$phone})");

        // Call ueber TelephonyController-Logik initiieren
        $this->db->insert(
            "INSERT INTO telephony_calls (webapp_id, user_id, to_number, lead_name, purpose, status, credits_used, provider, direction, call_type, created_at)
             VALUES (?, ?, ?, ?, 'funnel_automation', 'queued', ?, ?, 'outbound', ?, NOW())",
            [$wid, $lead->user_id ?: $ownerId, $phone, $lead->name ?? '',
             $cost, $cfg['provider'] ?? 'retell', $cfg['trigger'] ?? 'after_optin']
        );

        return ['success' => true, 'action' => 'phone_call', 'credits_used' => $cost, 'phone' => $phone];
    }

    private function resolvePhoneFeature(array $cfg): string
    {
        $trigger = $cfg['trigger'] ?? 'after_optin';
        return match($trigger) {
            'after_purchase' => 'phone_followup',
            'no_purchase'    => 'phone_followup',
            'scheduled'      => 'phone_appointment',
            default          => 'phone_call_3min',
        };
    }

    private function execEmail(object $lead, object $step, array $cfg, int $wid): array
    {
        $emails = $this->db->query(
            "SELECT * FROM funnel_email_sequences WHERE step_id = ? AND status = 'active' ORDER BY delay_hours ASC",
            [(int)$step->id]
        ) ?: [];

        $queued = 0;
        foreach ($emails as $em) {
            $sendAt = date('Y-m-d H:i:s', time() + ((int)$em->delay_hours * 3600));
            $to = $lead->email;
            if (!$to) continue;

            $this->db->insert(
                "INSERT INTO funnel_email_queue (webapp_id, lead_id, email_sequence_id, to_email, to_name, subject, body_html, send_at, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')",
                [$wid, (int)$lead->id, (int)$em->id, $to, $lead->name ?? '', $em->subject, $em->body_html, $sendAt]
            );
            $queued++;
        }

        return ['success' => true, 'action' => 'email_queued', 'count' => $queued];
    }

    /**
     * v1.1 FIX: PushService::sendToUser erwartet array-Payload, nicht einzelne Strings.
     * Liest Titel/Body aus: 1) config-Keys 2) DB-Spalten 3) Fallback
     * Ersetzt Platzhalter {name}, {email} im Body.
     */
    private function execPush(object $lead, object $step, array $cfg, int $wid): array
    {
        if (!$lead->user_id) {
            return ['success' => false, 'error' => 'Kein User fuer Push'];
        }

        // Titel: config (Panel-Keys) → DB-Spalte → Fallback
        $title = $cfg['pushtitle'] ?? $cfg['push_title'] ?? $step->push_title ?? 'Neue Nachricht';
        $body  = $cfg['pushbody']  ?? $cfg['push_body']  ?? $step->push_body  ?? '';
        $url   = $cfg['pushurl']   ?? $cfg['push_url']   ?? null;

        // Platzhalter ersetzen
        $replacements = [
            '{name}'  => $lead->name  ?? '',
            '{email}' => $lead->email ?? '',
            '{phone}' => $lead->phone ?? '',
        ];
        $title = str_replace(array_keys($replacements), array_values($replacements), $title);
        $body  = str_replace(array_keys($replacements), array_values($replacements), $body);

        try {
            $push = new PushService();
            // v1.1 FIX: Korrekter Array-Payload statt einzelne String-Argumente
            $result = $push->sendToUser((int)$lead->user_id, $wid, [
                'title' => $title,
                'body'  => $body,
                'url'   => $url ?: '/',
                'icon'  => '/assets/img/icon-192.png',
            ]);

            $sent = $result['sent'] ?? 0;

            // Stats in push_funnel_triggers aktualisieren (falls vorhanden)
            $this->db->execute(
                "UPDATE push_funnel_triggers SET stats_sent = stats_sent + ? WHERE step_id = ? AND funnel_id = ?",
                [$sent, (int)$step->id, (int)$step->funnel_id]
            );

            return [
                'success' => true,
                'action'  => 'push_sent',
                'sent'    => $sent,
                'failed'  => $result['failed'] ?? 0,
                'title'   => $title,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Push fehlgeschlagen: ' . $e->getMessage()];
        }
    }

    private function execSms(object $lead, object $step, array $cfg, int $wid): array
    {
        $phone = $lead->phone;
        if (!$phone) return ['success' => false, 'error' => 'Keine Telefonnummer'];

        $msg = $cfg['message'] ?? $cfg['smsmsg'] ?? '';
        $msg = str_replace(['{name}','{email}','{phone}'], [$lead->name ?? '', $lead->email ?? '', $phone], $msg);

        // SMS-Credits (nutzt phone_call_min als Basis)
        $ownerId = $this->getWebappOwner($wid);
        $cost = $this->credits->getCost('phone_call_min', $wid);
        $balance = $this->credits->getBalance($ownerId, $wid);
        if ($balance < $cost) return ['success' => false, 'error' => 'Credits reichen nicht'];

        $this->credits->deduct($ownerId, $wid, 'phone_call_min', "Funnel-SMS: {$phone}");

        return ['success' => true, 'action' => 'sms_queued', 'credits_used' => $cost];
    }

    private function execTag(object $lead, array $cfg, int $wid): array
    {
        $tagName = $cfg['tag_name'] ?? $cfg['tagname'] ?? '';
        $action = $cfg['tag_action'] ?? $cfg['tagaction'] ?? 'add';
        if (!$tagName) return ['success' => false, 'error' => 'Kein Tag-Name'];

        $tags = json_decode($lead->tags ?? '[]', true) ?: [];
        if ($action === 'add' && !in_array($tagName, $tags)) {
            $tags[] = $tagName;
        } elseif ($action === 'remove') {
            $tags = array_values(array_filter($tags, fn($t) => $t !== $tagName));
        }

        $this->db->execute("UPDATE funnel_leads SET tags = ? WHERE id = ?", [json_encode($tags), (int)$lead->id]);

        return ['success' => true, 'action' => 'tag_' . $action, 'tag' => $tagName];
    }

    private function execCondition(object $lead, array $cfg, int $wid): array
    {
        $param = $cfg['condition_param'] ?? $cfg['condparam'] ?? 'tag';
        $value = $cfg['condition_value'] ?? $cfg['condval'] ?? '';
        $match = false;

        if ($param === 'tag') {
            $tags = json_decode($lead->tags ?? '[]', true) ?: [];
            $match = in_array($value, $tags);
        } elseif ($param === 'utm_source') {
            $match = ($lead->utm_source ?? '') === $value;
        } elseif ($param === 'purchased') {
            $match = (bool)$this->db->queryOne(
                "SELECT id FROM credit_transactions WHERE user_id = ? AND webapp_id = ? AND type = 'purchase' LIMIT 1",
                [(int)$lead->user_id, $wid]
            );
        }

        return ['success' => true, 'action' => 'condition', 'match' => $match, 'variant' => $match ? 'a' : 'b'];
    }

    // ═══════════════════════════════════════════════
    // CRON: Scheduled Steps verarbeiten
    // ═══════════════════════════════════════════════

    public function processPending(int $limit = 50): array
    {
        $pending = $this->db->query(
            "SELECT * FROM funnel_lead_progress
             WHERE status IN ('pending','scheduled')
             AND (scheduled_at IS NULL OR scheduled_at <= NOW())
             AND attempt < 3
             ORDER BY created_at ASC LIMIT ?",
            [$limit]
        ) ?: [];

        $processed = 0; $failed = 0;
        foreach ($pending as $p) {
            $ok = $this->processStep((int)$p->lead_id, (int)$p->step_id, (int)$p->webapp_id);
            $ok ? $processed++ : $failed++;
        }

        return ['processed' => $processed, 'failed' => $failed, 'total' => count($pending)];
    }

    // ═══════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════

    private function getWebappOwner(int $wid): int
    {
        $r = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN tenants t ON t.id = u.tenant_id JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$wid]
        );
        return (int)($r->id ?? 0);
    }
}
