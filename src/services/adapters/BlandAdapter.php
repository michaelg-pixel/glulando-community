<?php
/**
 * glulando.de — Bland AI Adapter
 * https://docs.bland.ai/api-reference
 */

namespace Glulando\Services\Adapters;

use Glulando\Services\TelephonyProviderInterface;

class BlandAdapter implements TelephonyProviderInterface
{
    private string $apiKey;
    private string $baseUrl = 'https://api.bland.ai/v1';

    public function __construct(string $apiKey)
    {
        $this->apiKey = $apiKey;
    }

    public function getName(): string { return 'Bland AI'; }

    public function getConfigFields(): array
    {
        return [
            ['key' => 'pathway_id',  'label' => 'Pathway ID',       'type' => 'text',   'required' => false, 'hint' => 'Optional — fuer Conversational Pathways'],
            ['key' => 'from_number', 'label' => 'Absender-Nr.',     'type' => 'tel',    'required' => false, 'hint' => '+49... oder Bland-Nummer'],
            ['key' => 'voice',       'label' => 'Stimme',           'type' => 'text',   'required' => false, 'hint' => 'z.B. "mason", "rachel"'],
            ['key' => 'language',    'label' => 'Sprache',          'type' => 'select', 'required' => false, 'options' => ['de','en','fr','es','it']],
            ['key' => 'max_duration','label' => 'Max. Dauer (Min)', 'type' => 'number', 'required' => false, 'hint' => 'Standard: 5'],
        ];
    }

    public function testConnection(): array
    {
        $resp = $this->request('GET', '/calls?limit=1');
        if ($resp['code'] === 200) {
            return ['success' => true, 'info' => 'Verbindung OK', 'agents' => []];
        }
        return ['success' => false, 'info' => "HTTP {$resp['code']}", 'agents' => []];
    }

    public function listAgents(): array
    {
        // Bland nutzt Pathways statt Agents
        $resp = $this->request('GET', '/convo_pathway');
        if ($resp['code'] !== 200) return [];
        $data = json_decode($resp['body'], true) ?: [];
        $pathways = $data['data'] ?? $data;
        if (!is_array($pathways)) return [];
        return array_map(fn($p) => ['id' => $p['id'] ?? '', 'name' => $p['name'] ?? 'Pathway'], $pathways);
    }

    public function createCall(array $params): array
    {
        $payload = [
            'phone_number' => $params['to_number'],
            'task'         => $params['context'] ?? "Sprich mit {$params['lead_name']} und qualifiziere den Lead.",
            'language'     => $params['language'] ?? 'de',
            'max_duration' => (int)($params['max_duration'] ?? 5),
        ];
        if (!empty($params['from_number']))  $payload['from'] = $params['from_number'];
        if (!empty($params['voice']))        $payload['voice'] = $params['voice'];
        if (!empty($params['pathway_id']))   $payload['pathway_id'] = $params['pathway_id'];
        if (!empty($params['lead_name'])) {
            $payload['request_data'] = ['lead_name' => $params['lead_name']];
        }

        $resp = $this->request('POST', '/calls', $payload);
        $data = json_decode($resp['body'], true) ?: [];

        if ($resp['code'] === 200 || $resp['code'] === 201) {
            return ['call_id' => $data['call_id'] ?? uniqid('bland_'), 'status' => $data['status'] ?? 'initiated'];
        }
        throw new \RuntimeException("Bland Fehler (HTTP {$resp['code']}): " . ($data['message'] ?? 'Unbekannt'));
    }

    public function getCall(string $callId): array
    {
        $resp = $this->request('GET', "/calls/{$callId}");
        $data = json_decode($resp['body'], true) ?: [];
        return [
            'status'           => $data['status'] ?? $data['call_status'] ?? 'unknown',
            'duration_seconds' => (float)($data['call_length'] ?? 0) * 60,
            'transcript'       => is_array($data['transcripts'] ?? null)
                ? implode("\n", array_map(fn($t) => ($t['user'] ?? '') . ': ' . ($t['text'] ?? ''), $data['transcripts']))
                : ($data['concatenated_transcript'] ?? ''),
            'recording_url'    => $data['recording_url'] ?? '',
        ];
    }

    public function parseWebhook(array $payload): array
    {
        return [
            'call_id'          => $payload['call_id'] ?? '',
            'status'           => $payload['status'] ?? $payload['call_status'] ?? '',
            'duration_seconds' => (float)($payload['call_length'] ?? 0) * 60,
            'transcript'       => $payload['concatenated_transcript'] ?? '',
        ];
    }

    private function request(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init($this->baseUrl . $path);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ["Authorization: {$this->apiKey}", 'Content-Type: application/json'],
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
