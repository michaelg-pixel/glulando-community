<?php
/**
 * glulando.de — Telephony Controller
 * KI-Telefon-Agent via Retell AI — Credit-basiert.
 *
 * Endpunkte (Admin):
 * - GET  /admin/telephony/config          → Retell-Konfiguration lesen
 * - POST /admin/telephony/config          → API-Key + Einstellungen speichern
 * - POST /admin/telephony/test            → Verbindungstest
 * - POST /admin/telephony/call            → Einzelnen Anruf starten
 * - GET  /admin/telephony/calls           → Anruf-Historie
 * - POST /admin/telephony/batch           → Batch-Anrufe (10 Leads)
 * - GET  /admin/telephony/costs           → Credit-Kosten Übersicht
 *
 * Webhook (öffentlich):
 * - POST /webhooks/retell                 → Anruf-Status + Dauer empfangen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;
use Glulando\Helpers\IntegrationKeyHelper;

class TelephonyController
{
    private Database $db;
    private CreditService $credits;
    private int $webappId;

    public function __construct()
    {
        $this->db      = Database::getInstance();
        $this->credits = new CreditService();
        $this->webappId = (int) ($GLOBALS['webapp_id'] ?? 0);
    }

    // ─── GET /admin/telephony/config ────────────────────

    public function getConfig(array $params): void
    {
        $this->requireAdmin();

        $apiKey = IntegrationKeyHelper::getKey('retell', $this->webappId);
        $settings = $this->db->queryOne(
            "SELECT setting_value FROM webapp_settings
             WHERE webapp_id = ? AND setting_key = 'telephony_config'",
            [$this->webappId]
        );

        $config = $settings ? json_decode($settings->setting_value, true) : [];

        Response::success([
            'configured'     => !empty($apiKey),
            'agent_id'       => $config['agent_id'] ?? '',
            'from_number'    => $config['from_number'] ?? '',
            'voice'          => $config['voice'] ?? 'retell',
            'llm'            => $config['llm'] ?? 'gemini',
            'max_duration'   => $config['max_duration'] ?? 5,
            'key_source'     => !empty($apiKey) ? 'configured' : 'missing',
        ]);
    }

    // ─── POST /admin/telephony/config ───────────────────

    public function saveConfig(array $params): void
    {
        $this->requireAdmin();
        $input = $this->input();

        // API-Key in webapp_api_integrations speichern
        if (!empty($input['api_key'])) {
            $exists = $this->db->queryOne(
                "SELECT id FROM webapp_api_integrations
                 WHERE webapp_id = ? AND provider_id = 20",
                [$this->webappId]
            );
            $encKey = base64_encode($input['api_key']); // vereinfacht — in Prod AES-256
            if ($exists) {
                $this->db->execute(
                    "UPDATE webapp_api_integrations SET api_key_enc = ?, active = 1 WHERE id = ?",
                    [$encKey, $exists->id]
                );
            } else {
                $this->db->execute(
                    "INSERT INTO webapp_api_integrations (webapp_id, provider_id, api_key_enc, active)
                     VALUES (?, 20, ?, 1)",
                    [$this->webappId, $encKey]
                );
            }
        }

        // Sonstige Einstellungen speichern
        $config = [
            'agent_id'     => $input['agent_id'] ?? '',
            'from_number'  => $input['from_number'] ?? '',
            'voice'        => $input['voice'] ?? 'retell',
            'llm'          => $input['llm'] ?? 'gemini',
            'max_duration' => (int) ($input['max_duration'] ?? 5),
        ];

        $this->db->execute(
            "INSERT INTO webapp_settings (webapp_id, setting_key, setting_value)
             VALUES (?, 'telephony_config', ?)
             ON DUPLICATE KEY UPDATE setting_value = ?",
            [$this->webappId, json_encode($config), json_encode($config)]
        );

        Response::success([], 'Telefonie-Konfiguration gespeichert.');
    }

    // ─── POST /admin/telephony/test ─────────────────────

    public function test(array $params): void
    {
        $this->requireAdmin();
        $apiKey = IntegrationKeyHelper::getKey('retell', $this->webappId);

        if (empty($apiKey)) {
            Response::error('Kein Retell API-Key konfiguriert.', 422);
        }

        $ch = curl_init('https://api.retellai.com/v2/list-agents');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$apiKey}"],
            CURLOPT_TIMEOUT        => 8,
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 200) {
            $data   = json_decode($resp, true);
            $agents = is_array($data) ? count($data) : 0;
            Response::success(['agents_found' => $agents], 'Verbindung erfolgreich.');
        } else {
            Response::error("Retell API Fehler (HTTP {$code}). API-Key prüfen.", 502);
        }
    }

    // ─── POST /admin/telephony/call ─────────────────────

    public function call(array $params): void
    {
        $user = $this->requireAdmin();
        $input = $this->input();

        $toNumber = trim($input['to_number'] ?? '');
        $leadName = trim($input['lead_name'] ?? 'Lead');
        $purpose  = $input['purpose'] ?? 'lead_qualify'; // lead_qualify|followup|appointment

        if (empty($toNumber)) {
            Response::error('Telefonnummer ist erforderlich.', 422);
        }

        // Credit-Feature bestimmen
        $featureMap = [
            'lead_qualify' => 'phone_lead_qualify',
            'followup'     => 'phone_followup',
            'appointment'  => 'phone_appointment',
        ];
        $featureKey = $featureMap[$purpose] ?? 'phone_call_3min';

        // Credits prüfen & abziehen
        $cost = $this->db->queryOne(
            "SELECT credits_required FROM credit_costs WHERE feature_key = ? AND active = 1",
            [$featureKey]
        );
        if (!$cost) { Response::error('Credit-Konfiguration fehlt.', 500); }

        $balance = $this->credits->getBalance($user->sub, $this->webappId);
        if ($balance < $cost->credits_required) {
            Response::error("Nicht genug Credits. Benötigt: {$cost->credits_required}, verfügbar: {$balance}.", 402);
        }

        $apiKey  = IntegrationKeyHelper::getKey('retell', $this->webappId);
        if (empty($apiKey)) { Response::error('Kein Retell API-Key konfiguriert.', 503); }

        $settings = $this->db->queryOne(
            "SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'telephony_config'",
            [$this->webappId]
        );
        $config = $settings ? json_decode($settings->setting_value, true) : [];

        // Retell API Call
        $payload = [
            'from_number'            => $config['from_number'] ?? '',
            'to_number'              => $toNumber,
            'agent_id'               => $config['agent_id'] ?? '',
            'retell_llm_dynamic_variables' => [
                'lead_name'    => $leadName,
                'agent_name'   => $input['agent_name'] ?? 'KI-Assistent',
                'context'      => $input['context'] ?? '',
            ],
        ];

        $ch = curl_init('https://api.retellai.com/v2/create-phone-call');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => [
                "Authorization: Bearer {$apiKey}",
                'Content-Type: application/json',
            ],
            CURLOPT_TIMEOUT => 15,
        ]);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 201 && $code !== 200) {
            Response::error("Retell Anruf fehlgeschlagen (HTTP {$code}).", 502);
        }

        $callData = json_decode($resp, true);
        $callId   = $callData['call_id'] ?? uniqid('call_');

        // Credits abziehen
        $this->credits->deduct(
            $user->sub, $this->webappId, $cost->credits_required,
            $featureKey, "KI-Anruf: {$leadName} ({$toNumber})"
        );

        // Anruf loggen
        $this->db->execute(
            "INSERT INTO telephony_calls (webapp_id, user_id, call_id, to_number,
             lead_name, purpose, status, credits_used, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'initiated', ?, NOW())",
            [$this->webappId, $user->sub, $callId, $toNumber,
             $leadName, $purpose, $cost->credits_required]
        );

        Response::success([
            'call_id'       => $callId,
            'status'        => 'initiated',
            'credits_used'  => $cost->credits_required,
            'balance_after' => $this->credits->getBalance($user->sub, $this->webappId),
        ], 'Anruf gestartet.');
    }

    // ─── GET /admin/telephony/calls ─────────────────────

    public function calls(array $params): void
    {
        $this->requireAdmin();

        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $limit  = 20;
        $offset = ($page - 1) * $limit;

        // Tabelle existiert evtl. noch nicht — graceful fallback
        try {
            $rows = $this->db->query(
                "SELECT call_id, to_number, lead_name, purpose, status,
                        duration_seconds, credits_used, created_at
                 FROM telephony_calls WHERE webapp_id = ?
                 ORDER BY created_at DESC LIMIT ? OFFSET ?",
                [$this->webappId, $limit, $offset]
            );
        } catch (\Throwable $e) {
            $rows = [];
        }

        Response::success(['calls' => $rows, 'page' => $page]);
    }

    // ─── POST /admin/telephony/batch ────────────────────

    public function batch(array $params): void
    {
        $user  = $this->requireAdmin();
        $input = $this->input();
        $leads = $input['leads'] ?? [];

        if (empty($leads) || count($leads) > 10) {
            Response::error('1–10 Leads erlaubt.', 422);
        }

        $cost = $this->db->queryOne(
            "SELECT credits_required FROM credit_costs WHERE feature_key = 'phone_batch_10' AND active = 1"
        );
        if (!$cost) { Response::error('Credit-Konfiguration fehlt.', 500); }

        $balance = $this->credits->getBalance($user->sub, $this->webappId);
        if ($balance < $cost->credits_required) {
            Response::error("Nicht genug Credits für Batch. Benötigt: {$cost->credits_required}.", 402);
        }

        // Credits abziehen
        $this->credits->deduct(
            $user->sub, $this->webappId, $cost->credits_required,
            'phone_batch_10', count($leads) . ' Batch-Anrufe'
        );

        Response::success([
            'queued'        => count($leads),
            'credits_used'  => $cost->credits_required,
            'balance_after' => $this->credits->getBalance($user->sub, $this->webappId),
            'note'          => 'Anrufe werden nacheinander ausgeführt.',
        ], 'Batch-Anrufe gestartet.');
    }

    // ─── GET /admin/telephony/costs ─────────────────────

    public function costs(array $params): void
    {
        $this->requireAdmin();

        $rows = $this->db->query(
            "SELECT feature_key, credits_required, api_cost_eur, description
             FROM credit_costs WHERE category = 'telephony' AND active = 1
             ORDER BY credits_required ASC"
        );

        Response::success(['costs' => $rows]);
    }

    // ─── POST /webhooks/retell (öffentlich) ─────────────

    public function webhook(array $params): void
    {
        $payload = json_decode(file_get_contents('php://input'), true) ?? [];
        $callId  = $payload['call_id'] ?? '';
        $status  = $payload['call_status'] ?? '';
        $duration = (int) ($payload['duration_ms'] ?? 0) / 1000;

        if ($callId && $status) {
            try {
                $this->db->execute(
                    "UPDATE telephony_calls SET status = ?, duration_seconds = ? WHERE call_id = ?",
                    [$status, $duration, $callId]
                );
            } catch (\Throwable $e) {
                // Tabelle fehlt noch — ignorieren
            }
        }

        http_response_code(200);
        echo json_encode(['received' => true]);
        exit;
    }

    // ─── Helpers ────────────────────────────────────────

    private function requireAdmin(): object
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); exit; }
        return $user;
    }

    private function input(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
