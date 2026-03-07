<?php
namespace Glulando\Services\Adapters;

use Glulando\Services\TelephonyProviderInterface;

class VapiAdapter implements TelephonyProviderInterface
{
    private string $apiKey;
    private string $baseUrl = 'https://api.vapi.ai';

    public function __construct(string $apiKey) { $this->apiKey = $apiKey; }
    public function getName(): string { return 'Vapi AI'; }

    public function getConfigFields(): array
    {
        return [
            ['key' => 'agent_id',     'label' => 'Assistant ID',    'type' => 'text',   'required' => true,  'hint' => 'Aus dem Vapi Dashboard'],
            ['key' => 'phone_id',     'label' => 'Phone Number ID', 'type' => 'text',   'required' => true,  'hint' => 'Gekaufte Vapi-Nummer'],
            ['key' => 'max_duration', 'label' => 'Max. Dauer (Min)','type' => 'number', 'required' => false, 'hint' => 'Standard: 5'],
        ];
    }

    public function testConnection(): array
    {
        $resp = $this->request('GET', '/assistant');
        if ($resp['code'] === 200) {
            $data = json_decode($resp['body'], true) ?: [];
            return ['success' => true, 'info' => count($data) . ' Assistant(s) gefunden', 'agents' => $data];
        }
        return ['success' => false, 'info' => "HTTP {$resp['code']}", 'agents' => []];
    }

    public function listAgents(): array
    {
        $resp = $this->request('GET', '/assistant');
        if ($resp['code'] !== 200) return [];
        $data = json_decode($resp['body'], true) ?: [];
        return array_map(fn($a) => ['id' => $a['id'] ?? '', 'name' => $a['name'] ?? 'Assistant'], $data);
    }

    public function createCall(array $params): array
    {
        $payload = [
            'assistantId'   => $params['agent_id'] ?? $params['assistant_id'] ?? '',
            'phoneNumberId' => $params['phone_id'] ?? '',
            'customer'      => ['number' => $params['to_number'], 'name' => $params['lead_name'] ?? 'Lead'],
        ];
        if (!empty($params['context'])) {
            $payload['assistantOverrides'] = ['variableValues' => ['lead_name' => $params['lead_name'] ?? '', 'context' => $params['context']]];
        }
        $resp = $this->request('POST', '/call/phone', $payload);
        $data = json_decode($resp['body'], true) ?: [];
        if ($resp['code'] === 200 || $resp['code'] === 201) {
            return ['call_id' => $data['id'] ?? uniqid('vapi_'), 'status' => 'initiated'];
        }
        throw new \RuntimeException("Vapi Fehler (HTTP {$resp['code']}): " . ($data['message'] ?? 'Unbekannt'));
    }

    public function getCall(string $callId): array
    {
        $resp = $this->request('GET', "/call/{$callId}");
        $data = json_decode($resp['body'], true) ?: [];
        $start = strtotime($data['startedAt'] ?? '') ?: 0;
        $end   = strtotime($data['endedAt'] ?? '') ?: 0;
        return ['status' => $data['status'] ?? 'unknown', 'duration_seconds' => max(0, $end - $start), 'transcript' => $data['transcript'] ?? '', 'recording_url' => $data['recordingUrl'] ?? ''];
    }

    public function parseWebhook(array $payload): array
    {
        $call = $payload['message']['call'] ?? $payload;
        $start = strtotime($call['startedAt'] ?? '') ?: 0;
        $end   = strtotime($call['endedAt'] ?? '') ?: 0;
        return ['call_id' => $call['id'] ?? '', 'status' => $call['status'] ?? '', 'duration_seconds' => max(0, $end - $start), 'transcript' => $call['transcript'] ?? ''];
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init($this->baseUrl . $path);
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ["Authorization: Bearer {$this->apiKey}", 'Content-Type: application/json'], CURLOPT_TIMEOUT => 15];
        if ($method === 'POST') { $opts[CURLOPT_POST] = true; $opts[CURLOPT_POSTFIELDS] = json_encode($body); }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return ['code' => $code, 'body' => $resp ?: ''];
    }
}
