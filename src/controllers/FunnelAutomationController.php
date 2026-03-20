<?php
/**
 * glulando.de — Funnel Automation Controller v1.0
 * API-Endpoints + Cron für die Funnel Automation Engine.
 * 
 * Endpoints:
 *   POST /admin/funnels/:id/trigger   — Manuell Event auslösen
 *   POST /admin/funnels/:id/leads     — Lead manuell eintragen
 *   GET  /admin/funnels/:id/leads     — Leads + Fortschritt anzeigen
 *   POST /cron/funnel-automation      — Cron: Scheduled Steps verarbeiten
 *   POST /cron/funnel-emails          — Cron: Email-Queue versenden
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FunnelAutomationService;
use Glulando\Services\MailService;

class FunnelAutomationController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /admin/funnels/:id/trigger — Event manuell auslösen */
    public function trigger(array $params = []): void
    {
        $user = $this->requireAdmin();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $event = $input['event'] ?? 'optin';

        $engine = new FunnelAutomationService();
        $result = $engine->triggerEvent($event, array_merge($input, [
            'funnel_id' => (int)($params['id'] ?? 0),
            'webapp_id' => $wid,
        ]));

        Response::success($result, 'Event getriggert.');
    }

    /** POST /admin/funnels/:id/leads — Lead manuell hinzufügen */
    public function addLead(array $params = []): void
    {
        $this->requireAdmin();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $funnelId = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $email = trim($input['email'] ?? '');
        if (!$email) { Response::error('E-Mail erforderlich.', 422); return; }

        $engine = new FunnelAutomationService();
        $result = $engine->triggerEvent('optin', [
            'funnel_id' => $funnelId,
            'webapp_id' => $wid,
            'email'     => $email,
            'name'      => $input['name'] ?? null,
            'phone'     => $input['phone'] ?? null,
            'source'    => 'manual',
        ]);

        Response::success($result, 'Lead hinzugefügt.');
    }

    /** GET /admin/funnels/:id/leads — Leads mit Fortschritt */
    public function listLeads(array $params = []): void
    {
        $this->requireAdmin();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $funnelId = (int)($params['id'] ?? 0);
        $page = max(1, (int)($_GET['page'] ?? 1));

        $leads = $this->db->query(
            "SELECT fl.*, 
                    (SELECT COUNT(*) FROM funnel_lead_progress p WHERE p.lead_id = fl.id AND p.status = 'completed') as steps_done,
                    (SELECT SUM(credits_used) FROM funnel_lead_progress p WHERE p.lead_id = fl.id) as total_credits
             FROM funnel_leads fl
             WHERE fl.funnel_id = ? AND fl.webapp_id = ?
             ORDER BY fl.entered_at DESC LIMIT 20 OFFSET ?",
            [$funnelId, $wid, ($page - 1) * 20]
        ) ?: [];

        $total = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM funnel_leads WHERE funnel_id = ? AND webapp_id = ?",
            [$funnelId, $wid]
        );

        Response::success([
            'leads' => $leads,
            'total' => (int)($total->cnt ?? 0),
            'page'  => $page,
        ]);
    }

    /** GET /admin/funnels/:id/leads/:leadId/progress — Einzelner Lead-Fortschritt */
    public function leadProgress(array $params = []): void
    {
        $this->requireAdmin();
        $leadId = (int)($params['leadId'] ?? 0);

        $progress = $this->db->query(
            "SELECT p.*, fs.title as step_title, fs.step_type
             FROM funnel_lead_progress p
             JOIN funnel_steps fs ON fs.id = p.step_id
             WHERE p.lead_id = ?
             ORDER BY p.created_at ASC",
            [$leadId]
        ) ?: [];

        Response::success(['progress' => $progress]);
    }

    /** POST /cron/funnel-automation — Scheduled Steps verarbeiten */
    public function cronProcess(): void
    {
        $this->requireCron();
        $engine = new FunnelAutomationService();
        $result = $engine->processPending(50);
        Response::success($result);
    }

    /** POST /cron/funnel-emails — Email-Queue versenden */
    public function cronEmails(): void
    {
        $this->requireCron();
        $pending = $this->db->query(
            "SELECT * FROM funnel_email_queue WHERE status = 'pending' AND send_at <= NOW() ORDER BY send_at ASC LIMIT 30"
        ) ?: [];

        $sent = 0;
        foreach ($pending as $email) {
            try {
                $mail = new MailService();
                $mail->send($email->to_email, $email->to_name ?? '', $email->subject, $email->body_html);
                $this->db->execute(
                    "UPDATE funnel_email_queue SET status = 'sent', sent_at = NOW() WHERE id = ?",
                    [(int)$email->id]
                );
                // Stats aktualisieren
                if ($email->email_sequence_id) {
                    $this->db->execute(
                        "UPDATE funnel_email_sequences SET stats_sent = stats_sent + 1 WHERE id = ?",
                        [(int)$email->email_sequence_id]
                    );
                }
                $sent++;
            } catch (\Throwable $e) {
                $this->db->execute(
                    "UPDATE funnel_email_queue SET status = 'failed', error_message = ? WHERE id = ?",
                    [mb_substr($e->getMessage(), 0, 500), (int)$email->id]
                );
            }
        }

        Response::success(['sent' => $sent, 'total' => count($pending)]);
    }

    /** POST /webhook/funnel-optin — Öffentlicher Webhook für Opt-in Formulare */
    public function webhookOptin(): void
    {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $wid = (int)($input['webapp_id'] ?? $_GET['wid'] ?? 0);
        $funnelId = (int)($input['funnel_id'] ?? $_GET['fid'] ?? 0);

        if (!$wid || !$funnelId) { Response::error('webapp_id + funnel_id required', 400); return; }

        $engine = new FunnelAutomationService();
        $result = $engine->triggerEvent('optin', [
            'funnel_id' => $funnelId,
            'webapp_id' => $wid,
            'email'     => $input['email'] ?? null,
            'name'      => $input['name'] ?? $input['first_name'] ?? null,
            'phone'     => $input['phone'] ?? null,
            'source'    => $input['source'] ?? 'webhook',
            'utm_source'   => $input['utm_source'] ?? null,
            'utm_medium'   => $input['utm_medium'] ?? null,
            'utm_campaign' => $input['utm_campaign'] ?? null,
        ]);

        Response::success($result);
    }

    private function requireAdmin(): object
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); exit; }
        return $user;
    }

    private function requireCron(): void
    {
        $key = $_SERVER['HTTP_X_CRON_KEY'] ?? $_GET['key'] ?? '';
        $expected = getenv('CRON_SECRET') ?: 'glulando-cron-2026';
        if ($key !== $expected) { Response::error('Unauthorized', 401); exit; }
    }
}
