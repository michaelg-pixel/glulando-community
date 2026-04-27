<?php
/**
 * glulando.de — Bunny Provision Service v1.3
 * v1.3 (FIX 27.04.2026): Account-Key wird zuerst aus platform_settings.bunny_account_api_key
 *                        gelesen (DB), dann als Fallback aus .env. So koennen Admins die Keys
 *                        ohne Server-Zugriff via DB pflegen.
 * v1.2: curl_close() entfernt — deprecated in PHP 8.5
 * v1.1: db->scalar() existiert nicht -> queryOne() + property-zugriff
 * v1.0: Initial — Auto-Library-Provisioning bei WebApp-Erstellung.
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Helpers\IntegrationKeyHelper;

class BunnyProvisionService
{
    private const PROVIDER_SLUG = 'bunny';
    private const REPLICATION_REGIONS = 'DE';
    private const TIMEOUT_SECONDS = 30;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * v1.3: Account-Key resolven mit DB-First, .env-Fallback
     */
    private function resolveAccountKey(): string
    {
        $row = $this->db->queryOne(
            "SELECT `value` FROM platform_settings WHERE `key` = ?",
            ['bunny_account_api_key']
        );
        if ($row && !empty($row->value)) {
            return trim((string)$row->value);
        }
        return trim((string)(getenv('BUNNY_ACCOUNT_API_KEY') ?: ''));
    }

    public function provisionForWebApp(int $webappId): array
    {
        $accountKey = $this->resolveAccountKey();
        if (!$accountKey) {
            return ['success' => false, 'message' => 'BUNNY_ACCOUNT_API_KEY weder in DB (platform_settings) noch in .env gesetzt.'];
        }

        $existing = $this->db->queryOne(
            "SELECT wai.id, wai.config_json FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = ? LIMIT 1",
            [$webappId, self::PROVIDER_SLUG]
        );
        if ($existing) {
            return [
                'success' => true,
                'message' => 'Bunny-Integration existiert bereits — Skip.',
                'integration_id' => (int)$existing->id,
            ];
        }

        $webapp = $this->db->queryOne("SELECT id, name, subdomain FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) {
            return ['success' => false, 'message' => "WebApp {$webappId} nicht gefunden."];
        }

        $libraryName = $this->buildLibraryName($webapp);

        $createResult = $this->bunnyCreateLibrary($accountKey, $libraryName);
        if (!$createResult['success']) {
            return $createResult;
        }
        $libraryId   = (int)$createResult['library_id'];
        $libraryKey  = (string)$createResult['api_key'];
        $cdnHostname = (string)$createResult['cdn_hostname'];

        $provider = $this->db->queryOne(
            "SELECT id FROM api_providers WHERE slug = ?", [self::PROVIDER_SLUG]
        );
        if (!$provider) {
            return ['success' => false, 'message' => 'api_providers Eintrag fuer "bunny" fehlt.'];
        }
        $providerId = (int)$provider->id;

        $enc = \Glulando\Services\EncryptionService::getInstance();
        $encKey = $enc->encrypt($libraryKey);

        $configJson = json_encode([
            'library_id'    => (string)$libraryId,
            'cdn_hostname'  => $cdnHostname,
            'library_name'  => $libraryName,
            'auto_created'  => true,
            'created_at'    => date('c'),
        ]);

        $integrationId = $this->db->insert(
            "INSERT INTO webapp_api_integrations
                (webapp_id, provider_id, api_key_enc, api_endpoint, auth_type, auth_header, auth_prefix,
                 config_json, active, share_with_tenant, auto_provisioned, test_status, tested_at)
             VALUES (?, ?, ?, ?, 'apikey', 'AccessKey', '', ?, 1, 0, 1, 'success', NOW())",
            [
                $webappId,
                $providerId,
                $encKey,
                'https://video.bunnycdn.com',
                $configJson,
            ]
        );

        IntegrationKeyHelper::clearCache();

        error_log("[BunnyProvision] WebApp {$webappId}: Library {$libraryId} erstellt ({$libraryName})");

        return [
            'success'        => true,
            'message'        => "Bunny Library '{$libraryName}' (ID {$libraryId}) erstellt.",
            'library_id'     => $libraryId,
            'integration_id' => (int)$integrationId,
        ];
    }

    public function deprovisionForWebApp(int $webappId): array
    {
        $accountKey = $this->resolveAccountKey();
        if (!$accountKey) {
            return ['success' => false, 'message' => 'BUNNY_ACCOUNT_API_KEY fehlt.'];
        }

        $integration = $this->db->queryOne(
            "SELECT wai.id, wai.config_json, wai.auto_provisioned
             FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = ? LIMIT 1",
            [$webappId, self::PROVIDER_SLUG]
        );
        if (!$integration) {
            return ['success' => true, 'message' => 'Keine Bunny-Integration zum Loeschen.'];
        }
        if (!$integration->auto_provisioned) {
            return ['success' => true, 'message' => 'Customer-eigene Library — nicht angetastet.'];
        }

        $config = is_string($integration->config_json)
            ? json_decode($integration->config_json, true)
            : (array)$integration->config_json;
        $libraryId = (int)($config['library_id'] ?? 0);

        if ($libraryId > 0) {
            $del = $this->bunnyDeleteLibrary($accountKey, $libraryId);
            if (!$del['success']) {
                error_log("[BunnyProvision] Delete fehlgeschlagen WebApp {$webappId}: " . $del['message']);
            }
        }

        $this->db->execute("DELETE FROM webapp_api_integrations WHERE id = ?", [(int)$integration->id]);
        IntegrationKeyHelper::clearCache();

        return ['success' => true, 'message' => "Bunny Library {$libraryId} entfernt."];
    }

    private function buildLibraryName(object $webapp): string
    {
        $base = $webapp->subdomain ?: $webapp->name;
        $clean = preg_replace('/[^a-zA-Z0-9-_]/', '', $base);
        return 'glulando-' . substr($clean, 0, 40) . '-' . $webapp->id;
    }

    private function bunnyCreateLibrary(string $accountKey, string $name): array
    {
        $payload = [
            'Name'               => $name,
            'ReplicationRegions' => self::REPLICATION_REGIONS,
        ];

        $ch = curl_init('https://api.bunny.net/videolibrary');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
            CURLOPT_HTTPHEADER     => [
                'AccessKey: ' . $accountKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
        ]);
        $response = curl_exec($ch);
        $code     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err      = curl_error($ch);

        if ($err) {
            return ['success' => false, 'message' => "Bunny cURL: {$err}"];
        }
        if ($code < 200 || $code >= 300) {
            return ['success' => false, 'message' => "Bunny HTTP {$code}: " . substr((string)$response, 0, 200)];
        }

        $data = json_decode($response, true) ?: [];
        $libraryId = (int)($data['Id'] ?? 0);
        $apiKey    = (string)($data['ApiKey'] ?? '');
        $cdnHost   = '';

        if (!empty($data['PullZone']['Hostnames']) && is_array($data['PullZone']['Hostnames'])) {
            $first = $data['PullZone']['Hostnames'][0] ?? null;
            $cdnHost = (string)($first['Value'] ?? '');
        }

        if (!$libraryId || !$apiKey) {
            return [
                'success' => false,
                'message' => 'Bunny Library erstellt aber Id/ApiKey leer: ' . substr((string)$response, 0, 200),
            ];
        }

        return [
            'success'      => true,
            'message'      => 'Library erstellt.',
            'library_id'   => $libraryId,
            'api_key'      => $apiKey,
            'cdn_hostname' => $cdnHost,
        ];
    }

    private function bunnyDeleteLibrary(string $accountKey, int $libraryId): array
    {
        $ch = curl_init("https://api.bunny.net/videolibrary/{$libraryId}");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => 'DELETE',
            CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
            CURLOPT_HTTPHEADER     => ['AccessKey: ' . $accountKey, 'Accept: application/json'],
        ]);
        $response = curl_exec($ch);
        $code     = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($code >= 200 && $code < 300) {
            return ['success' => true, 'message' => 'Library geloescht.'];
        }
        return ['success' => false, 'message' => "Bunny DELETE HTTP {$code}: " . substr((string)$response, 0, 200)];
    }
}
