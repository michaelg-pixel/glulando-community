<?php
/**
 * glulando.de — Bunny Provision Service v1.0
 *
 * Phase 2: Auto-Library-Provisioning bei WebApp-Erstellung.
 *
 * Workflow:
 *  - Customer registriert sich -> WebApp wird angelegt
 *  - Hook in WebAppController ruft BunnyProvisionService::provisionForWebApp()
 *  - Service erstellt via Bunny Account API eine neue Stream Library
 *  - Library API Key + ID + CDN Hostname werden in webapp_api_integrations gespeichert
 *  - auto_provisioned = 1 markiert dies als Platform-bereitgestellt (read-only fuer Customer)
 *
 * Bei WebApp-Loeschung -> deprovisionForWebApp() loescht die Library bei Bunny.
 *
 * Voraussetzung: BUNNY_ACCOUNT_API_KEY in .env
 * API-Doku: https://docs.bunny.net/reference/post_videolibrary
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Helpers\IntegrationKeyHelper;

class BunnyProvisionService
{
    private const PROVIDER_SLUG = 'bunny';
    private const REPLICATION_REGIONS = 'DE,UK';     // EU-fokussiert (DSGVO)
    private const TIMEOUT_SECONDS = 30;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Erstellt automatisch eine Bunny Stream Library fuer eine neue WebApp.
     * Idempotent: wenn bereits eine Bunny-Integration existiert, passiert nichts.
     *
     * @return array ['success'=>bool, 'message'=>string, 'library_id'=>?int, 'integration_id'=>?int]
     */
    public function provisionForWebApp(int $webappId): array
    {
        $accountKey = (string)(getenv('BUNNY_ACCOUNT_API_KEY') ?: '');
        if (!$accountKey) {
            return [
                'success' => false,
                'message' => 'BUNNY_ACCOUNT_API_KEY nicht in .env gesetzt — Auto-Provisioning uebersprungen.',
            ];
        }

        // Idempotenz: bereits provisioniert?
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

        $webapp = $this->db->queryOne(
            "SELECT id, name, subdomain FROM webapps WHERE id = ?", [$webappId]
        );
        if (!$webapp) {
            return ['success' => false, 'message' => "WebApp {$webappId} nicht gefunden."];
        }

        $libraryName = $this->buildLibraryName($webapp);

        // 1. Library erstellen
        $createResult = $this->bunnyCreateLibrary($accountKey, $libraryName);
        if (!$createResult['success']) {
            return $createResult;
        }
        $libraryId   = (int)$createResult['library_id'];
        $libraryKey  = (string)$createResult['api_key'];
        $cdnHostname = (string)$createResult['cdn_hostname'];

        // 2. In webapp_api_integrations speichern
        $providerId = $this->db->scalar(
            "SELECT id FROM api_providers WHERE slug = ?", [self::PROVIDER_SLUG]
        );
        if (!$providerId) {
            return ['success' => false, 'message' => 'api_providers Eintrag fuer "bunny" fehlt.'];
        }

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

    /**
     * Loescht die Bunny Library wenn die WebApp geloescht wird.
     * Wird typisch aus einem Cron oder direkt aus WebAppController::delete() aufgerufen.
     */
    public function deprovisionForWebApp(int $webappId): array
    {
        $accountKey = (string)(getenv('BUNNY_ACCOUNT_API_KEY') ?: '');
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

        // Nur auto-provisionierte Libraries loeschen (Customer-Eigene nicht antasten)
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
                // Trotzdem DB-Eintrag entfernen — sonst bleibt Karteileiche
            }
        }

        $this->db->execute(
            "DELETE FROM webapp_api_integrations WHERE id = ?",
            [(int)$integration->id]
        );
        IntegrationKeyHelper::clearCache();

        return [
            'success' => true,
            'message' => "Bunny Library {$libraryId} entfernt.",
        ];
    }

    private function buildLibraryName(object $webapp): string
    {
        $base = $webapp->subdomain ?: $webapp->name;
        $clean = preg_replace('/[^a-zA-Z0-9-_]/', '', $base);
        return 'glulando-' . substr($clean, 0, 40) . '-' . $webapp->id;
    }

    /**
     * Bunny: POST /videolibrary  -> erstellt Library
     * Returns: ['success'=>bool,'message'=>str,'library_id'=>?int,'api_key'=>?str,'cdn_hostname'=>?str]
     */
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
        curl_close($ch);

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

        // Pull-Zone-Hostname extrahieren — Bunny gibt PullZone als nested object zurueck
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
        curl_close($ch);

        if ($code >= 200 && $code < 300) {
            return ['success' => true, 'message' => 'Library geloescht.'];
        }
        return ['success' => false, 'message' => "Bunny DELETE HTTP {$code}: " . substr((string)$response, 0, 200)];
    }
}
