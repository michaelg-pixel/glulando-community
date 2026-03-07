<?php
/**
 * glulando.de — Retell AI Adapter
 * https://docs.retellai.com/api-references
 */

namespace Glulando\Services\Adapters;

use Glulando\Services\TelephonyProviderInterface;

class RetellAdapter implements TelephonyProviderInterface
{
    private string $apiKey;
    private string $baseUrl = 'https://api.retellai.com/v2';

    public function __construct(string $apiKey)
    {
        $this->apiKey = $apiKey;
    }

    public function getName(): string { return 'Retell AI'; }

    public function getConfigFields(): array
    {
        return [
            ['key' => 'agent_id',    'label' => 'Agent ID',       'type' => 'text',   'required' => true,  'hint' => 'Aus dem Retell Dashboard'],
            ['key' => 'from_number', 'label' => 'Absender-Nr.',   'type' => 'tel',    'required' => true,  'hint' => '+49... Format'],
            ['key' => 'voice',       'label' => 'Stimme',         'type' => 'select', 'required' => false, 'options' => ['retell','elevenlabs']],
            ['key' => 'max_duration','label' => 'Max. Dauer (Min)','type' => 'number', 'required' => false, 'hint' => 'Standard: 5'],
        ];
    }

    public function testConnection(): array
    {
        $resp = $this->request('GET', '/list-agents');
        if ($resp['code'] === 200) {
            $agents = json_decode($resp['body'], true) ?: [];
            return ['success' => true, 'info' => count($agents) . ' Agent(s) gefunden', 'agents' => $agents];
        }
        return ['success' => false, 'info' => "HTTP {$resp['code']}", 'agents' => []];
    }

    public function listAgents(): array
    {
        $resp = $this->request('GET', '/list-agents');
        if ($resp['code'] !== 200) return [];
        $data = json_decode($resp['body'], true) ?: [];
        return array_map(fn($a) => ['id' => $a['agent_id'] ?? '', 'name' => $a['agent_name'] ?? 'Agent'], $data);
    }

    public function createCall(array $params): array
    {
        $payload = [
            'from_number' => $params['from_number'] ?? '',
            'to_number'   => $params['to_number'],
            'agent_id'    => $params['agent_id'] ?? '',
            'retell_llm_dynamic_variables' => [
                'lead_name'  => $params['lead_name'] ?? 'Lead',
                'agent_name' => $params['agent_name'] ?? 'KI-Assistent',
                'context'    => $params['context'] ?? '',
            ],
        ];
        if (!empty($params['metadata'])) {
            $payload['metadata'] = $params['metadata'];
        }

        $resp = $this->request('POST', '/create-phone-call', $payload);
        $data = json_decode($resp['body'], true) ?: [];

        if ($resp['code'] === 200 || $resp['code'] === 201) {
            return ['call_id' => $data['call_id'] ?? uniqid('ret_'), 'status' => 'initiated'];
        }
        throw new \RuntimeException("Retell Fehler (HTTP {$resp['code']}): " . ($data['message'] ?? 'Unbekannt'));
    }

    public function getCall(string $callId): array
    {
        $resp = $this->request('GET', "/get-call/{$callId}");
        $data = json_decode($resp['body'], true) ?: [];
        return [
            'status'           => $data['call_status'] ?? 'unknown',
            'duration_seconds' => (int)(($data['end_timestamp'] ?? 0) - ($data['start_timestamp'] ?? 0)) / 1000,
            'transcript'       => $data['transcript'] ?? '',
            'recording_url'    => $data['recording_url'] ?? '',
        ];
    }

    public function parseWebhook(array $payload): array
    {
        return [
            'call_id'          => $payload['call_id'] ?? '',
            'status'           => $payload['call_status'] ?? '',
            'duration_seconds' => (int)(($payload['duration_ms'] ?? 0) / 1000),
            'transcript'       => $payload['transcript'] ?? '',
        ];
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init($this->baseUrl . $path);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$this->apiKey}", 'Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 15,
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode($body);
        }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => $code, 'body' => $resp ?: ''];
    }
}
