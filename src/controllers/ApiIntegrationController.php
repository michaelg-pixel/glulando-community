<?php
/**
 * glulando.de — API Integration Controller
 * FIX 07.03.2026: Router v2.3 compat (array $params)
 * UPD 11.03.2026: OpenAI TTS, Google TTS, Cartesia provider tests
 * FIX 30.03.2026: Fal.ai — korrekter Test-Endpoint + Auth-Header (Key statt Bearer)
 * UPD 07.04.2026: config_json in create() + index(), Bunny.net API test
 * FIX 07.04.2026: lastInsertId() → insert() returns ID directly
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\EncryptionService;

class ApiIntegrationController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/integrations */
    public function index(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $integrations = $this->db->query(
            "SELECT wi.*, ap.slug, ap.name as provider_name, ap.category,
                    ap.logo_emoji, ap.website_url, ap.docs_url
             FROM webapp_api_integrations wi
             LEFT JOIN api_providers ap ON ap.id = wi.provider_id
             WHERE wi.webapp_id = ?
             ORDER BY ap.sort_order, wi.added_at",
            [$webappId]
        );

        $result = array_map(function ($i) {
            $configJson = null;
            if (!empty($i->config_json)) {
                $configJson = is_string($i->config_json) ? json_decode($i->config_json, true) : (array)$i->config_json;
            }
            return [
                'id'            => (int)$i->id,
                'provider_id'   => $i->provider_id ? (int)$i->provider_id : null,
                'slug'          => $i->slug ?? $i->custom_name,
                'name'          => $i->provider_name ?? $i->custom_name,
                'category'      => $i->category ?? $i->custom_category ?? 'other',
                'logo'          => $i->logo_emoji ?? '🔌',
                'has_key'       => !empty($i->api_key_enc),
                'active'        => (bool)$i->active,
                'test_status'   => $i->test_status,
                'tested_at'     => $i->tested_at,
                'website_url'   => $i->website_url,
                'docs_url'      => $i->docs_url,
                'endpoint'      => $i->api_endpoint,
                'config_json'   => $configJson,
                'added_at'      => $i->added_at,
            ];
        }, $integrations);

        Response::success(['integrations' => $result]);
    }

    /** GET /admin/integrations/catalog */
    public function catalog(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $providers = $this->db->query(
            "SELECT ap.*, wi.id as integration_id, wi.active as is_active
             FROM api_providers ap
             LEFT JOIN webapp_api_integrations wi ON wi.provider_id = ap.id AND wi.webapp_id = ?
             WHERE ap.active = 1 ORDER BY ap.sort_order",
            [$webappId]
        );

        $catalog = array_map(function ($p) {
            $funcs = $this->db->query(
                "SELECT function_key, name, description, cost_eur, cost_unit, credits_suggested
                 FROM api_provider_functions WHERE provider_id = ? AND active = 1", [$p->id]);
            $agents = $this->db->query(
                "SELECT agent_type FROM provider_agent_mapping WHERE provider_id = ?", [$p->id]);
            return [
                'id' => (int)$p->id, 'slug' => $p->slug, 'name' => $p->name,
                'category' => $p->category, 'description' => $p->description,
                'logo' => $p->logo_emoji, 'website' => $p->website_url, 'docs' => $p->docs_url,
                'auth_type' => $p->auth_type, 'is_platform' => (bool)$p->is_platform,
                'is_activated' => $p->integration_id !== null,
                'is_active' => (bool)($p->is_active ?? false),
                'functions' => $funcs,
                'agents' => array_map(fn($a) => $a->agent_type, $agents),
            ];
        }, $providers);

        Response::success([
            'catalog' => $catalog,
            'categories' => ['text', 'image', 'video', 'voice', 'audio', 'transcription', 'telephony', 'other'],
        ]);
    }

    /** POST /admin/integrations */
    public function create(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $providerId = $data['provider_id'] ?? null;
        $apiKey = trim($data['api_key'] ?? '');
        $customName = trim($data['custom_name'] ?? '');
        $customCategory = $data['custom_category'] ?? 'other';
        $endpoint = trim($data['api_endpoint'] ?? '');
        $configJson = $data['config_json'] ?? null;

        if (!$providerId && !$customName) {
            Response::error('Provider oder Custom-Name erforderlich.', 422); return;
        }

        if ($providerId) {
            $exists = $this->db->queryOne(
                "SELECT id FROM webapp_api_integrations WHERE webapp_id = ? AND provider_id = ?",
                [$webappId, $providerId]);
            if ($exists) { Response::error('Dieser Provider ist bereits aktiviert.', 409); return; }
        }

        $encKey = null;
        if ($apiKey) {
            $enc = EncryptionService::getInstance();
            $encKey = $enc->encrypt($apiKey);
        }

        $authType = 'bearer'; $authHeader = 'Authorization'; $authPrefix = 'Bearer';
        if ($providerId) {
            $prov = $this->db->queryOne("SELECT * FROM api_providers WHERE id = ?", [$providerId]);
            if ($prov) {
                $authType = $prov->auth_type; $authHeader = $prov->auth_header; $authPrefix = $prov->auth_prefix;
                if (!$endpoint) $endpoint = $prov->base_url;
            }
        }

        $configJsonStr = $configJson ? json_encode($configJson) : null;

        $id = $this->db->insert(
            "INSERT INTO webapp_api_integrations
             (webapp_id, provider_id, custom_name, custom_category, api_key_enc,
              api_endpoint, auth_type, auth_header, auth_prefix, config_json, active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)",
            [$webappId, $providerId, $customName ?: null, $customCategory,
             $encKey, $endpoint, $authType, $authHeader, $authPrefix, $configJsonStr]
        );

        Response::success(['id' => $id, 'message' => 'Integration aktiviert.'], 201);
    }

    /** PATCH /admin/integrations/{id} */
    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $integration = $this->db->queryOne(
            "SELECT * FROM webapp_api_integrations WHERE id = ? AND webapp_id = ?",
            [$id, $webappId]);
        if (!$integration) { Response::error('Integration nicht gefunden.', 404); return; }

        $sets = []; $vals = [];

        if (isset($data['api_key']) && !str_contains($data['api_key'], '●')) {
            $enc = EncryptionService::getInstance();
            $sets[] = 'api_key_enc = ?'; $vals[] = $enc->encrypt(trim($data['api_key']));
            $sets[] = 'test_status = ?'; $vals[] = 'untested';
        }
        if (isset($data['api_endpoint'])) { $sets[] = 'api_endpoint = ?'; $vals[] = trim($data['api_endpoint']); }
        if (isset($data['active'])) { $sets[] = 'active = ?'; $vals[] = (int)$data['active']; }
        if (isset($data['config_json'])) { $sets[] = 'config_json = ?'; $vals[] = json_encode($data['config_json']); }

        if (empty($sets)) { Response::error('Keine Änderungen.', 422); return; }

        $vals[] = $id; $vals[] = $webappId;
        $this->db->execute(
            "UPDATE webapp_api_integrations SET " . implode(', ', $sets) . " WHERE id = ? AND webapp_id = ?", $vals);
        Response::success(['message' => 'Integration aktualisiert.']);
    }

    /** DELETE /admin/integrations/{id} */
    public function delete(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $this->db->execute(
            "DELETE FROM webapp_api_integrations WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        Response::success(['message' => 'Integration entfernt.']);
    }

    /** POST /admin/integrations/{id}/test */
    public function test(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];

        $integration = $this->db->queryOne(
            "SELECT wi.*, ap.slug, ap.base_url
             FROM webapp_api_integrations wi
             LEFT JOIN api_providers ap ON ap.id = wi.provider_id
             WHERE wi.id = ? AND wi.webapp_id = ?", [$id, $webappId]);

        if (!$integration || !$integration->api_key_enc) {
            Response::error('Integration oder Key nicht gefunden.', 404); return;
        }

        $enc = EncryptionService::getInstance();
        $apiKey = $enc->decryptSafe($integration->api_key_enc);
        if (!$apiKey) {
            $this->updateTestStatus($id, 'failed');
            Response::error('Key konnte nicht entschlüsselt werden.', 500); return;
        }

        $slug = $integration->slug ?? '';
        $testResult = $this->runProviderTest($slug, $apiKey, $integration);
        $status = $testResult['success'] ? 'success' : 'failed';
        $this->updateTestStatus($id, $status);

        if ($testResult['success']) {
            Response::success(['status' => 'success', 'message' => $testResult['message'] ?? 'Verbindung erfolgreich!', 'details' => $testResult['details'] ?? null]);
        } else {
            Response::error($testResult['message'] ?? 'Verbindung fehlgeschlagen.', 422);
        }
    }

    /** GET /admin/integrations/{id}/functions */
    public function functions(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];

        $integration = $this->db->queryOne(
            "SELECT provider_id FROM webapp_api_integrations WHERE id = ? AND webapp_id = ?",
            [$id, $webappId]);

        if (!$integration || !$integration->provider_id) {
            Response::success(['functions' => [], 'message' => 'Kein Katalog-Provider.']); return;
        }

        $functions = $this->db->query(
            "SELECT * FROM api_provider_functions WHERE provider_id = ? AND active = 1",
            [$integration->provider_id]);
        Response::success(['functions' => $functions]);
    }

    private function updateTestStatus(int $id, string $status): void
    {
        $this->db->execute(
            "UPDATE webapp_api_integrations SET test_status = ?, tested_at = NOW() WHERE id = ?",
            [$status, $id]);
    }

    private function runProviderTest(string $slug, string $apiKey, object $integration): array
    {
        $ch = null;
        try {
            switch ($slug) {
                case 'gemini':
                    $url = "https://generativelanguage.googleapis.com/v1beta/models?key={$apiKey}";
                    $ch = curl_init($url);
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
                    curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                    return $code === 200
                        ? ['success' => true, 'message' => 'Gemini verbunden!']
                        : ['success' => false, 'message' => "HTTP {$code} — Key ungültig."];

                case 'openai':
                    return $this->testBearer('https://api.openai.com/v1/models', $apiKey, 'OpenAI');

                case 'openai_tts':
                    return $this->testBearer('https://api.openai.com/v1/models', $apiKey, 'OpenAI TTS');

                case 'anthropic':
                    $ch = curl_init('https://api.anthropic.com/v1/messages');
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_POST => true,
                        CURLOPT_HTTPHEADER => ['Content-Type: application/json', "x-api-key: {$apiKey}", 'anthropic-version: 2023-06-01'],
                        CURLOPT_POSTFIELDS => json_encode(['model' => 'claude-haiku-4-5-20251001', 'max_tokens' => 5, 'messages' => [['role' => 'user', 'content' => 'hi']]])]);
                    $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                    return $code >= 200 && $code < 300
                        ? ['success' => true, 'message' => 'Claude verbunden!']
                        : ['success' => false, 'message' => "HTTP {$code} — " . $this->extractError($response)];

                case 'elevenlabs':
                    return $this->testBearer('https://api.elevenlabs.io/v1/user', $apiKey, 'ElevenLabs', 'xi-api-key');

                case 'google_tts':
                    $url = "https://texttospeech.googleapis.com/v1/voices?key={$apiKey}";
                    $ch = curl_init($url);
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
                    $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                    if ($code === 200) {
                        $data = json_decode($response, true);
                        $voiceCount = count($data['voices'] ?? []);
                        return ['success' => true, 'message' => "Google TTS verbunden! ({$voiceCount} Stimmen verfügbar)"];
                    }
                    return ['success' => false, 'message' => "HTTP {$code} — " . $this->extractError($response)];

                case 'cartesia':
                    $ch = curl_init('https://api.cartesia.ai/voices');
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
                        CURLOPT_HTTPHEADER => ['X-API-Key: ' . $apiKey, 'Cartesia-Version: 2024-06-10']]);
                    $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                    return $code >= 200 && $code < 300
                        ? ['success' => true, 'message' => 'Cartesia Sonic verbunden!']
                        : ['success' => false, 'message' => "HTTP {$code} — " . $this->extractError($response)];

                case 'fal':
                    $ch = curl_init('https://fal.run/models');
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
                        CURLOPT_HTTPHEADER => ["Authorization: Key {$apiKey}"],
                    ]);
                    $response = curl_exec($ch);
                    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ($code === 401 || $code === 403) {
                        return ['success' => false, 'message' => "Fal.ai: Key ungültig (HTTP {$code})."];
                    }
                    if ($code >= 200 && $code < 500) {
                        return ['success' => true, 'message' => 'Fal.ai verbunden! Bildgenerierung verfügbar.'];
                    }
                    return ['success' => false, 'message' => "Fal.ai: HTTP {$code}"];

                case 'replicate':
                    return $this->testBearer('https://api.replicate.com/v1/models', $apiKey, 'Replicate');

                case 'bunny':
                    $config = [];
                    if (!empty($integration->config_json)) {
                        $config = is_string($integration->config_json)
                            ? json_decode($integration->config_json, true) : (array)$integration->config_json;
                    }
                    $libraryId = $config['library_id'] ?? '';
                    if (!$libraryId) {
                        return ['success' => false, 'message' => 'Library-ID fehlt. Bitte in den Einstellungen eintragen.'];
                    }
                    $ch = curl_init("https://video.bunnycdn.com/library/{$libraryId}");
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
                        CURLOPT_HTTPHEADER => ["AccessKey: {$apiKey}"],
                    ]);
                    $response = curl_exec($ch);
                    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ($code === 200) {
                        $data = json_decode($response, true);
                        $name = $data['Name'] ?? 'Unbekannt';
                        $count = $data['VideoCount'] ?? 0;
                        return ['success' => true, 'message' => "Bunny.net verbunden! Library: {$name} ({$count} Videos)",
                                'details' => ['library_name' => $name, 'video_count' => $count]];
                    }
                    return ['success' => false, 'message' => "Bunny.net: HTTP {$code} — Key oder Library-ID ungültig."];

                default:
                    $url = $integration->api_endpoint ?: ($integration->base_url ?? '');
                    if (!$url) return ['success' => false, 'message' => 'Kein Endpunkt konfiguriert.'];
                    $ch = curl_init($url);
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
                        CURLOPT_HTTPHEADER => ["{$integration->auth_header}: {$integration->auth_prefix} {$apiKey}"]]);
                    $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                    return $code >= 200 && $code < 400
                        ? ['success' => true, 'message' => "HTTP {$code} — Verbindung OK."]
                        : ['success' => false, 'message' => "HTTP {$code} — " . substr($response, 0, 200)];
            }
        } catch (\Throwable $e) {
            if ($ch) curl_close($ch);
            return ['success' => false, 'message' => 'Fehler: ' . $e->getMessage()];
        }
    }

    private function testBearer(string $url, string $key, string $label, string $header = 'Authorization'): array
    {
        $ch = curl_init($url);
        $headerVal = $header === 'Authorization' ? "Bearer {$key}" : $key;
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ["{$header}: {$headerVal}"]]);
        curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return $code >= 200 && $code < 300
            ? ['success' => true, 'message' => "{$label} verbunden!"]
            : ['success' => false, 'message' => "HTTP {$code}"];
    }

    private function extractError(string $response): string
    {
        $data = json_decode($response, true);
        return $data['error']['message'] ?? $data['detail'] ?? substr($response, 0, 150);
    }
}
