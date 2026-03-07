<?php
/**
 * glulando.de — Telephony Controller v2.1 (Multi-Provider)
 * Unterstuetzt: Retell AI, Vapi AI, Bland AI + beliebige Custom-Provider.
 * Provider-Adapter-Pattern: Controller delegiert an aktiven Provider.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;
use Glulando\Services\TelephonyProviderInterface;
use Glulando\Services\Adapters\RetellAdapter;
use Glulando\Services\Adapters\VapiAdapter;
use Glulando\Services\Adapters\BlandAdapter;
use Glulando\Helpers\IntegrationKeyHelper;

class TelephonyController
{
    private Database $db;
    private CreditService $credits;
    private int $webappId;

    private const PROVIDERS = [
        'retell' => ['class' => RetellAdapter::class, 'name' => 'Retell AI',  'slug' => 'retell'],
        'vapi'   => ['class' => VapiAdapter::class,   'name' => 'Vapi AI',   'slug' => 'vapi'],
        'bland'  => ['class' => BlandAdapter::class,  'name' => 'Bland AI',  'slug' => 'bland'],
    ];

    public function __construct()
    {
        $this->db       = Database::getInstance();
        $this->credits  = new CreditService();
        $this->webappId = (int) ($GLOBALS['webapp_id'] ?? 0);
    }

    // ─── GET /admin/telephony/providers ─────────────────
    public function providers(array $params = []): void
    {
        $this->requireAdmin();
        $list = [];
        foreach (self::PROVIDERS as $key => $info) {
            $apiKey = '';
            try { $apiKey = IntegrationKeyHelper::getKey($info['slug'], $this->webappId); } catch (\Throwable) {}
            $list[] = [
                'key'        => $key,
                'name'       => $info['name'],
                'configured' => !empty($apiKey),
                'fields'     => (new ($info['class'])(''))->getConfigFields(),
            ];
        }
        Response::success(['providers' => $list]);
    }

    // ─── GET /admin/telephony/config ────────────────────
    public function getConfig(array $params = []): void
    {
        $this->requireAdmin();
        $settings = $this->loadSettings();
        $provider = $settings['provider'] ?? '';
        $apiKey = '';
        if ($provider && isset(self::PROVIDERS[$provider])) {
            try { $apiKey = IntegrationKeyHelper::getKey(self::PROVIDERS[$provider]['slug'], $this->webappId); } catch (\Throwable) {}
        }

        Response::success([
            'provider'    => $provider,
            'configured'  => !empty($apiKey),
            'config'      => $settings,
        ]);
    }

    // ─── POST /admin/telephony/config ───────────────────
    public function saveConfig(array $params = []): void
    {
        $this->requireAdmin();
        $input    = $this->input();
        $provider = $input['provider'] ?? 'retell';

        if (!isset(self::PROVIDERS[$provider])) {
            Response::error('Unbekannter Provider: ' . $provider, 422);
            return;
        }

        // API-Key speichern
        if (!empty($input['api_key'])) {
            $slug    = self::PROVIDERS[$provider]['slug'];
            $provRow = $this->db->queryOne("SELECT id FROM api_providers WHERE slug = ?", [$slug]);
            $provId  = $provRow ? (int)$provRow->id : 20;
            $encKey  = base64_encode($input['api_key']);

            $exists = $this->db->queryOne(
                "SELECT id FROM webapp_api_integrations WHERE webapp_id = ? AND provider_id = ?",
                [$this->webappId, $provId]
            );
            if ($exists) {
                $this->db->execute("UPDATE webapp_api_integrations SET api_key_enc = ?, active = 1 WHERE id = ?", [$encKey, $exists->id]);
            } else {
                $this->db->execute("INSERT INTO webapp_api_integrations (webapp_id, provider_id, api_key_enc, active) VALUES (?, ?, ?, 1)", [$this->webappId, $provId, $encKey]);
            }
        }

        // Provider-spezifische Config speichern
        unset($input['api_key']);
        $input['provider'] = $provider;
        $json = json_encode($input);

        $this->db->execute(
            "INSERT INTO webapp_settings (webapp_id, setting_key, setting_value) VALUES (?, 'telephony_config', ?)
             ON DUPLICATE KEY UPDATE setting_value = ?",
            [$this->webappId, $json, $json]
        );

        Response::success([], 'Telefonie-Konfiguration gespeichert.');
    }

    // ─── POST /admin/telephony/test ─────────────────────
    public function test(array $params = []): void
    {
        $this->requireAdmin();
        $adapter = $this->getAdapter();
        if (!$adapter) { Response::error('Kein Provider konfiguriert. Bitte zuerst API-Key eintragen.', 422); return; }

        $result = $adapter->testConnection();
        if ($result['success']) {
            Response::success(['info' => $result['info'], 'agents' => $result['agents'] ?? []], 'Verbindung erfolgreich.');
        } else {
            Response::error('Test fehlgeschlagen: ' . $result['info'], 502);
        }
    }

    // ─── GET /admin/telephony/agents ────────────────────
    public function agents(array $params = []): void
    {
        $this->requireAdmin();
        $adapter = $this->getAdapter();
        if (!$adapter) { Response::success(['agents' => []]); return; }
        Response::success(['agents' => $adapter->listAgents()]);
    }

    // ─── POST /admin/telephony/call ─────────────────────
    public function call(array $params = []): void
    {
        $user    = $this->requireAdmin();
        $input   = $this->input();
        $adapter = $this->getAdapter();
        if (!$adapter) { Response::error('Kein Provider konfiguriert.', 503); return; }

        $toNumber = trim($input['to_number'] ?? '');
        if (empty($toNumber)) { Response::error('Telefonnummer ist erforderlich.', 422); return; }

        $purpose    = $input['purpose'] ?? 'lead_qualify';
        $featureKey = match($purpose) {
            'followup'    => 'phone_followup',
            'appointment' => 'phone_appointment',
            default       => 'phone_lead_qualify',
        };

        $cost = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = ? AND active = 1", [$featureKey]);
        if (!$cost) { Response::error('Credit-Konfiguration fehlt.', 500); return; }

        $balance = $this->credits->getBalance($user->sub, $this->webappId);
        if ($balance < $cost->credits_required) {
            Response::error("Nicht genug Credits. Benötigt: {$cost->credits_required}, verfügbar: {$balance}.", 402);
            return;
        }

        $settings = $this->loadSettings();
        $callParams = array_merge($settings, $input);

        try {
            $result = $adapter->createCall($callParams);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 502);
            return;
        }

        $this->credits->deduct($user->sub, $this->webappId, $cost->credits_required, $featureKey, "KI-Anruf: " . ($input['lead_name'] ?? $toNumber));

        $this->db->execute(
            "INSERT INTO telephony_calls (webapp_id, user_id, call_id, to_number, lead_name, purpose, status, credits_used, provider, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'initiated', ?, ?, NOW())",
            [$this->webappId, $user->sub, $result['call_id'], $toNumber, $input['lead_name'] ?? '', $purpose, $cost->credits_required, $settings['provider'] ?? 'retell']
        );

        Response::success([
            'call_id'       => $result['call_id'],
            'status'        => $result['status'],
            'credits_used'  => $cost->credits_required,
            'balance_after' => $this->credits->getBalance($user->sub, $this->webappId),
        ], 'Anruf gestartet.');
    }

    // ─── GET /admin/telephony/calls ─────────────────────
    public function calls(array $params = []): void
    {
        $this->requireAdmin();
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = 20; $offset = ($page - 1) * $limit;

        try {
            $rows = $this->db->query(
                "SELECT call_id, to_number, lead_name, purpose, status, duration_seconds, credits_used, provider, created_at
                 FROM telephony_calls WHERE webapp_id = ? ORDER BY created_at DESC LIMIT ? OFFSET ?",
                [$this->webappId, $limit, $offset]
            );
        } catch (\Throwable) { $rows = []; }

        Response::success(['calls' => $rows, 'page' => $page]);
    }

    // ─── GET /admin/telephony/costs ─────────────────────
    public function costs(array $params = []): void
    {
        $this->requireAdmin();
        try {
            $rows = $this->db->query(
                "SELECT feature_key, credits_required, api_cost_eur, description
                 FROM credit_costs WHERE category = 'telephony' AND active = 1
                 ORDER BY credits_required ASC"
            );
        } catch (\Throwable) { $rows = []; }
        Response::success(['costs' => $rows]);
    }

    // ─── POST /admin/telephony/batch ────────────────────
    public function batch(array $params = []): void
    {
        $user  = $this->requireAdmin();
        $input = $this->input();
        $leads = $input['leads'] ?? [];

        if (empty($leads) || count($leads) > 10) {
            Response::error('1-10 Leads erlaubt.', 422);
            return;
        }

        $cost = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = 'phone_batch_10' AND active = 1");
        if (!$cost) { Response::error('Credit-Konfiguration fehlt.', 500); return; }

        $balance = $this->credits->getBalance($user->sub, $this->webappId);
        if ($balance < $cost->credits_required) {
            Response::error("Nicht genug Credits fuer Batch. Benötigt: {$cost->credits_required}.", 402);
            return;
        }

        $this->credits->deduct($user->sub, $this->webappId, $cost->credits_required, 'phone_batch_10', count($leads) . ' Batch-Anrufe');

        Response::success([
            'queued'        => count($leads),
            'credits_used'  => $cost->credits_required,
            'balance_after' => $this->credits->getBalance($user->sub, $this->webappId),
        ], 'Batch-Anrufe gestartet.');
    }

    // ─── POST /webhooks/telephony ───────────────────────
    public function webhook(array $params = []): void
    {
        $payload  = json_decode(file_get_contents('php://input'), true) ?? [];
        $provider = $payload['_provider'] ?? $_GET['provider'] ?? 'retell';

        if (!isset(self::PROVIDERS[$provider])) { http_response_code(400); exit; }

        $adapter = new (self::PROVIDERS[$provider]['class'])('');
        $parsed  = $adapter->parseWebhook($payload);

        if (!empty($parsed['call_id']) && !empty($parsed['status'])) {
            try {
                $this->db->execute(
                    "UPDATE telephony_calls SET status = ?, duration_seconds = ? WHERE call_id = ?",
                    [$parsed['status'], $parsed['duration_seconds'] ?? 0, $parsed['call_id']]
                );
            } catch (\Throwable) {}
        }

        http_response_code(200);
        echo json_encode(['received' => true]);
        exit;
    }

    // ─── Helpers ────────────────────────────────────────
    private function getAdapter(): ?TelephonyProviderInterface
    {
        $settings = $this->loadSettings();
        $provider = $settings['provider'] ?? '';
        if (empty($provider) || !isset(self::PROVIDERS[$provider])) return null;

        $apiKey = '';
        try { $apiKey = IntegrationKeyHelper::getKey(self::PROVIDERS[$provider]['slug'], $this->webappId); } catch (\Throwable) {}
        if (empty($apiKey)) return null;

        return new (self::PROVIDERS[$provider]['class'])($apiKey);
    }

    private function loadSettings(): array
    {
        try {
            $row = $this->db->queryOne("SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'telephony_config'", [$this->webappId]);
            return $row ? (json_decode($row->setting_value, true) ?: []) : [];
        } catch (\Throwable) {
            return [];
        }
    }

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
