<?php
/**
 * glulando.de — API Integration Controller v3.9
 * UPD 02.08.2026 (v3.9): + Platform-Shared Bunny-Karte wird ausgeblendet, wenn
 *                 feature_flags.platform_bunny_fallback_blocked=1 gesetzt ist.
 *                 Verhindert irrefuehrende "Plattform"-Anzeige, obwohl der
 *                 Fallback in IntegrationKeyHelper v1.7/v3.4 hart blockiert ist.
 *                 Tenant muss dann eigenen Bunny-Key + library_id hinterlegen.
 * UPD 26.06.2026 (v3.8): + Bunny-Cards liefern video_quota (VideoQuotaService):
 *                 Anzahl Videos + geschaetzte Stream-Bandbreite/Monat inkl.
 *                 Limits/Prozent/Warn-Flags. Frontend rendert Fortschrittsbalken
 *                 (admin-integrations-video-quota.js).
 * UPD 15.05.2026 (v3.7): index() zeigt Platform-Shared SuperAdmin-Keys WIEDER an,
 *                 aber mit Marker is_platform_shared=true (read-only in UI).
 * UPD 15.05.2026 (v3.6): + update() propagiert Master-Key bei SuperAdmin-Saves
 *                 automatisch an alle auto_provisioned=1 Kopien.
 * UPD 11.05.2026: index() zeigte KEINE Platform-Shared SuperAdmin-Keys mehr.
 *                 -> mit v3.7 zurueckgenommen, aber als read-only mit Badge.
 * UPD 05.05.2026: + index() listet Owner-shared Integrationen anderer Communities.
 * UPD 03.05.2026: + runProviderTest verbessert.
 * UPD 01.05.2026: Default share_with_tenant=1 fuer admin + superadmin.
 * UPD 27.04.2026: + auto_provisioned + bunnyProvision().
 * UPD 26.04.2026: + share_with_tenant Feld.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\EncryptionService;
use Glulando\Services\BunnyProvisionService;
use Glulando\Services\ApiKeyInheritanceService;
use Glulando\Services\VideoQuotaService;
use Glulando\Helpers\IntegrationKeyHelper as PlatformKeyGuard;

class ApiIntegrationController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * v3.7: Liste enthaelt drei Quellen:
     *   1) Eigene WebApp-Integrationen (editierbar)
     *   2) Owner-Shared aus anderen Communities desselben Admin (read-only, is_shared_from_other)
     *   3) Platform-Shared SuperAdmin-Keys (read-only, is_platform_shared)
     *      v3.9: Bunny wird hier uebersprungen, wenn der Bunny-Block-Flag gesetzt ist.
     */
    public function index(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $authUid = isset($GLOBALS['auth_user']->sub) ? (int)$GLOBALS['auth_user']->sub
                 : (isset($GLOBALS['auth_user']->id) ? (int)$GLOBALS['auth_user']->id : 0);

        // v3.8: Video-Quota einmal vorab ermitteln (nur fuer Bunny-Cards relevant).
        $videoQuota = null;
        try { $videoQuota = VideoQuotaService::getStatus($webappId); }
        catch (\Throwable $e) { error_log('[ApiIntegration] quota err: ' . $e->getMessage()); }

        // v3.9: Bunny-Platform-Block ermitteln (fail-silent).
        $bunnyBlocked = false;
        try { $bunnyBlocked = PlatformKeyGuard::isPlatformBlocked($webappId, 'bunny'); }
        catch (\Throwable $e) { error_log('[ApiIntegration] bunny block check err: ' . $e->getMessage()); }

        // 1) Eigene Integrations dieser Community
        $own = $this->db->query(
            "SELECT wi.*, ap.slug, ap.name as provider_name, ap.category, ap.logo_emoji, ap.website_url, ap.docs_url
             FROM webapp_api_integrations wi LEFT JOIN api_providers ap ON ap.id = wi.provider_id
             WHERE wi.webapp_id = ? ORDER BY ap.sort_order, wi.added_at", [$webappId]);

        $result = array_map(fn($i) => $this->mapIntegration($i, false, null, false, $videoQuota), $own);
        $seenProviderIds = array_filter(array_map(fn($r) => $r['provider_id'], $result));

        // 2) Owner-shared aus anderen Communities desselben owner_user_id
        if ($authUid > 0) {
            $shared = $this->db->query(
                "SELECT wi.*, ap.slug, ap.name as provider_name, ap.category, ap.logo_emoji,
                        ap.website_url, ap.docs_url, w_src.name as src_name, w_src.id as src_webapp_id,
                        w_src.subdomain as src_subdomain
                 FROM webapp_api_integrations wi
                 JOIN api_providers ap ON ap.id = wi.provider_id
                 JOIN webapps w_src ON w_src.id = wi.webapp_id
                 JOIN tenants t_src ON t_src.id = w_src.tenant_id
                 JOIN users u_src ON u_src.id = t_src.owner_user_id
                 WHERE wi.share_with_tenant = 1 AND wi.active = 1 AND w_src.status = 'active'
                   AND wi.webapp_id != ?
                   AND t_src.owner_user_id = ?
                   AND u_src.role != 'superadmin'
                 ORDER BY ap.sort_order, wi.added_at",
                [$webappId, $authUid]
            );
            foreach ($shared as $i) {
                if ($i->provider_id && in_array((int)$i->provider_id, $seenProviderIds, true)) continue;
                $result[] = $this->mapIntegration($i, true, [
                    'webapp_id' => (int)$i->src_webapp_id,
                    'name'      => $i->src_name,
                    'subdomain' => $i->src_subdomain,
                    'source'    => 'owner',
                ], false, $videoQuota);
                if ($i->provider_id) $seenProviderIds[] = (int)$i->provider_id;
            }
        }

        // 3) v3.7: Platform-Shared (SuperAdmin) — read-only Anzeige mit Badge.
        //    Nur fuer Sub-Communities (webapp_id != 1). Wird nicht angezeigt wenn
        //    Platform-AI-Fallback fuer diesen Tenant hard-blocked ist.
        $blocked = $this->db->queryOne(
            "SELECT 1 FROM feature_flags WHERE webapp_id = ? AND feature = 'platform_ai_fallback_blocked' AND enabled = 1 LIMIT 1",
            [$webappId]
        );
        if (!$blocked && $webappId > 0) {
            $platform = $this->db->query(
                "SELECT wi.*, ap.slug, ap.name as provider_name, ap.category, ap.logo_emoji,
                        ap.website_url, ap.docs_url, w_src.name as src_name, w_src.id as src_webapp_id,
                        w_src.subdomain as src_subdomain
                 FROM webapp_api_integrations wi
                 JOIN api_providers ap ON ap.id = wi.provider_id
                 JOIN webapps w_src ON w_src.id = wi.webapp_id
                 JOIN tenants t_src ON t_src.id = w_src.tenant_id
                 JOIN users u_src ON u_src.id = t_src.owner_user_id
                 WHERE wi.share_with_tenant = 1 AND wi.active = 1 AND w_src.status = 'active'
                   AND wi.webapp_id != ?
                   AND u_src.role = 'superadmin'
                 ORDER BY ap.sort_order, wi.added_at",
                [$webappId]
            );
            foreach ($platform as $i) {
                // v3.9: Bunny-Plattform-Karte unterdruecken wenn Fallback geblockt.
                if ($bunnyBlocked && ($i->slug ?? '') === 'bunny') continue;
                if ($i->provider_id && in_array((int)$i->provider_id, $seenProviderIds, true)) continue;
                $result[] = $this->mapIntegration($i, false, [
                    'webapp_id' => (int)$i->src_webapp_id,
                    'name'      => $i->src_name,
                    'subdomain' => $i->src_subdomain,
                    'source'    => 'platform',
                ], true, $videoQuota);
                if ($i->provider_id) $seenProviderIds[] = (int)$i->provider_id;
            }
        }

        Response::success(['integrations' => $result, 'bunny_platform_blocked' => $bunnyBlocked]);
    }

    private function mapIntegration(object $i, bool $isShared, ?array $sharedFrom, bool $isPlatformShared = false, ?array $videoQuota = null): array
    {
        $cj = null;
        if (!empty($i->config_json)) {
            $cj = is_string($i->config_json) ? json_decode($i->config_json, true) : (array)$i->config_json;
        }

        // v3.8: Nur bei Bunny den Quota-Status anhaengen (sonst null).
        $slug = $i->slug ?? null;
        $isBunny = ($slug === 'bunny') || (isset($i->provider_name) && stripos((string)$i->provider_name, 'bunny') !== false);
        $quota = ($isBunny && $videoQuota) ? $videoQuota : null;

        return [
            'id'                 => (int)$i->id,
            'provider_id'        => $i->provider_id ? (int)$i->provider_id : null,
            'slug'               => $i->slug ?? $i->custom_name,
            'name'               => $i->provider_name ?? $i->custom_name,
            'category'           => $i->category ?? $i->custom_category ?? 'other',
            'logo'               => $i->logo_emoji ?? '🔌',
            'has_key'            => !empty($i->api_key_enc),
            'active'             => (bool)$i->active,
            'share_with_tenant'  => (bool)($i->share_with_tenant ?? 0),
            'auto_provisioned'   => (bool)($i->auto_provisioned ?? 0),
            'test_status'        => $i->test_status,
            'tested_at'          => $i->tested_at,
            'website_url'        => $i->website_url,
            'docs_url'           => $i->docs_url,
            'endpoint'           => $i->api_endpoint,
            'config_json'        => $cj,
            'added_at'           => $i->added_at,
            'is_shared_from_other' => $isShared,
            'is_platform_shared' => $isPlatformShared,
            'shared_from'        => $sharedFrom,
            'video_quota'        => $quota,
        ];
    }

    public function catalog(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $providers = $this->db->query(
            "SELECT ap.*, wi.id as integration_id, wi.active as is_active FROM api_providers ap
             LEFT JOIN webapp_api_integrations wi ON wi.provider_id = ap.id AND wi.webapp_id = ?
             WHERE ap.active = 1 ORDER BY ap.sort_order", [$webappId]);
        $catalog = array_map(function ($p) {
            $funcs = $this->db->query("SELECT function_key, name, description, cost_eur, cost_unit, credits_suggested FROM api_provider_functions WHERE provider_id = ? AND active = 1", [$p->id]);
            $agents = $this->db->query("SELECT agent_type FROM provider_agent_mapping WHERE provider_id = ?", [$p->id]);
            return ['id'=>(int)$p->id,'slug'=>$p->slug,'name'=>$p->name,'category'=>$p->category,'description'=>$p->description,'logo'=>$p->logo_emoji,'website'=>$p->website_url,'docs'=>$p->docs_url,'auth_type'=>$p->auth_type,'is_platform'=>(bool)$p->is_platform,'is_activated'=>$p->integration_id!==null,'is_active'=>(bool)($p->is_active??false),'functions'=>$funcs,'agents'=>array_map(fn($a)=>$a->agent_type,$agents)];
        }, $providers);
        Response::success(['catalog'=>$catalog, 'categories'=>['text','image','video','voice','audio','transcription','telephony','other']]);
    }

    public function create(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $providerId = $data['provider_id'] ?? null; $apiKey = trim($data['api_key'] ?? '');
        $customName = trim($data['custom_name'] ?? ''); $customCategory = $data['custom_category'] ?? 'other';
        $endpoint = trim($data['api_endpoint'] ?? ''); $configJson = $data['config_json'] ?? null;

        $authUser = $GLOBALS['auth_user'] ?? null;
        $role = is_object($authUser) ? ($authUser->role ?? '') : (is_array($authUser) ? ($authUser['role'] ?? '') : '');
        $defaultShare = in_array($role, ['admin', 'superadmin'], true) ? 1 : 0;
        $shareWithTenant = array_key_exists('share_with_tenant', $data) ? (!empty($data['share_with_tenant']) ? 1 : 0) : $defaultShare;

        if (!$providerId && !$customName) { Response::error('Provider oder Custom-Name erforderlich.', 422); return; }
        if ($providerId) { $exists = $this->db->queryOne("SELECT id FROM webapp_api_integrations WHERE webapp_id = ? AND provider_id = ?", [$webappId, $providerId]); if ($exists) { Response::error('Provider bereits aktiviert.', 409); return; } }
        $encKey = null; if ($apiKey) { $enc = EncryptionService::getInstance(); $encKey = $enc->encrypt($apiKey); }
        $authType = 'bearer'; $authHeader = 'Authorization'; $authPrefix = 'Bearer';
        if ($providerId) { $prov = $this->db->queryOne("SELECT * FROM api_providers WHERE id = ?", [$providerId]); if ($prov) { $authType = $prov->auth_type; $authHeader = $prov->auth_header; $authPrefix = $prov->auth_prefix; if (!$endpoint) $endpoint = $prov->base_url; } }
        $id = $this->db->insert("INSERT INTO webapp_api_integrations (webapp_id, provider_id, custom_name, custom_category, api_key_enc, api_endpoint, auth_type, auth_header, auth_prefix, config_json, active, share_with_tenant) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)",
            [$webappId, $providerId, $customName ?: null, $customCategory, $encKey, $endpoint, $authType, $authHeader, $authPrefix, $configJson ? json_encode($configJson) : null, $shareWithTenant]);
        Response::success(['id' => $id, 'message' => 'Integration aktiviert.', 'share_with_tenant' => (bool)$shareWithTenant], 201);
    }

    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0); $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $integration = $this->db->queryOne("SELECT * FROM webapp_api_integrations WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (!$integration) { Response::error('Integration nicht gefunden.', 404); return; }
        $isAutoProvisioned = !empty($integration->auto_provisioned);
        if ($isAutoProvisioned) {
            $allowed = ['active', 'share_with_tenant'];
            $blocked = array_diff(array_keys($data ?? []), $allowed);
            if (!empty($blocked)) { Response::error('Diese Integration wird von der Plattform verwaltet. Folgende Felder sind nicht editierbar: ' . implode(', ', $blocked), 403); return; }
        }
        $sets = []; $vals = [];
        if (isset($data['api_key']) && !str_contains($data['api_key'], '●')) { $enc = EncryptionService::getInstance(); $sets[] = 'api_key_enc = ?'; $vals[] = $enc->encrypt(trim($data['api_key'])); $sets[] = 'test_status = ?'; $vals[] = 'untested'; }
        if (isset($data['api_endpoint'])) { $sets[] = 'api_endpoint = ?'; $vals[] = trim($data['api_endpoint']); }
        if (isset($data['active'])) { $sets[] = 'active = ?'; $vals[] = (int)$data['active']; }
        if (isset($data['share_with_tenant'])) { $sets[] = 'share_with_tenant = ?'; $vals[] = !empty($data['share_with_tenant']) ? 1 : 0; }
        if (isset($data['config_json'])) { $sets[] = 'config_json = ?'; $vals[] = json_encode($data['config_json']); }
        if (empty($sets)) { Response::error('Keine Aenderungen.', 422); return; }
        $vals[] = $id; $vals[] = $webappId;
        $this->db->execute("UPDATE webapp_api_integrations SET " . implode(', ', $sets) . " WHERE id = ? AND webapp_id = ?", $vals);

        $syncedCount = 0;
        try {
            $keyChanged = isset($data['api_key']) && !str_contains((string)$data['api_key'], '●');
            $endpointChanged = isset($data['api_endpoint']);
            $configChanged = isset($data['config_json']);
            if ($keyChanged || $endpointChanged || $configChanged) {
                $r = ApiKeyInheritanceService::propagateMasterKey($id);
                $syncedCount = (int)($r['synced'] ?? 0);
            }
        } catch (\Throwable $e) {
            error_log("[ApiIntegration::update] propagateMasterKey failed id={$id}: " . $e->getMessage());
        }

        Response::success([
            'message' => 'Integration aktualisiert.' . ($syncedCount > 0 ? " ({$syncedCount} Sub-Communities synchronisiert)" : ''),
            'synced_subcommunities' => $syncedCount,
        ]);
    }

    public function delete(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0); $webappId = $GLOBALS['webapp_id'];
        $integration = $this->db->queryOne("SELECT auto_provisioned FROM webapp_api_integrations WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if ($integration && !empty($integration->auto_provisioned)) { Response::error('Platform-bereitgestellte Integration kann nicht entfernt werden.', 403); return; }
        $this->db->execute("DELETE FROM webapp_api_integrations WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        Response::success(['message' => 'Integration entfernt.']);
    }

    public function test(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0); $webappId = $GLOBALS['webapp_id'];
        $integration = $this->db->queryOne("SELECT wi.*, ap.slug, ap.base_url FROM webapp_api_integrations wi LEFT JOIN api_providers ap ON ap.id = wi.provider_id WHERE wi.id = ? AND wi.webapp_id = ?", [$id, $webappId]);
        if (!$integration || !$integration->api_key_enc) { Response::error('Integration oder Key nicht gefunden.', 404); return; }
        $enc = EncryptionService::getInstance(); $apiKey = $enc->decryptSafe($integration->api_key_enc);
        if (!$apiKey) { $this->updateTestStatus($id, 'failed'); Response::error('Key konnte nicht entschluesselt werden.', 500); return; }
        $testResult = $this->runProviderTest($integration->slug ?? '', $apiKey, $integration);
        $this->updateTestStatus($id, $testResult['success'] ? 'success' : 'failed');
        if ($testResult['success']) { Response::success(['status'=>'success','message'=>$testResult['message']??'Verbindung OK!','details'=>$testResult['details']??null]); }
        else { Response::error($testResult['message'] ?? 'Verbindung fehlgeschlagen.', 422); }
    }

    public function functions(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0); $webappId = $GLOBALS['webapp_id'];
        $integration = $this->db->queryOne("SELECT provider_id FROM webapp_api_integrations WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (!$integration || !$integration->provider_id) { Response::success(['functions'=>[],'message'=>'Kein Katalog-Provider.']); return; }
        $functions = $this->db->query("SELECT * FROM api_provider_functions WHERE provider_id = ? AND active = 1", [$integration->provider_id]);
        Response::success(['functions' => $functions]);
    }

    public function bunnyProvision(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp im Kontext.', 422); return; }
        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $force = !empty($data['force']);
        $existing = $this->db->queryOne(
            "SELECT wai.id, wai.auto_provisioned FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = 'bunny' LIMIT 1", [$webappId]);
        if ($existing) {
            if (!empty($existing->auto_provisioned)) { Response::error('Bunny ist bereits Platform-bereitgestellt fuer diese Community.', 409); return; }
            if (!$force) { Response::error('Bunny-Eintrag existiert bereits (manuell konfiguriert). Mit { "force": true } ueberschreiben.', 409); return; }
            $this->db->execute("DELETE FROM webapp_api_integrations WHERE id = ?", [(int)$existing->id]);
        }
        try {
            $svc = new BunnyProvisionService();
            $result = $svc->provisionForWebApp($webappId);
            if ($result['success']) { Response::success(['message' => $result['message'] ?? 'Bunny Library bereitgestellt.', 'library_id' => $result['library_id'] ?? null]); }
            else { Response::error($result['message'] ?? 'Provisioning fehlgeschlagen.', 500); }
        } catch (\Throwable $e) { error_log('[BunnyProvision] ' . $e->getMessage()); Response::error('Provisioning-Fehler: ' . $e->getMessage(), 500); }
    }

    private function updateTestStatus(int $id, string $status): void
    {
        $this->db->execute("UPDATE webapp_api_integrations SET test_status = ?, tested_at = NOW() WHERE id = ?", [$status, $id]);
    }

    private function runProviderTest(string $slug, string $apiKey, object $integration): array
    {
        try {
            switch ($slug) {
                case 'gemini':
                    return $this->doCurl("https://generativelanguage.googleapis.com/v1beta/models?key=" . urlencode($apiKey), [], null, 'Gemini');
                case 'openai':
                    return $this->doCurl('https://api.openai.com/v1/models', ['Authorization: Bearer ' . $apiKey], null, 'OpenAI');
                case 'anthropic':
                    $body = json_encode(['model' => 'claude-haiku-4-5-20251001', 'max_tokens' => 5, 'messages' => [['role' => 'user', 'content' => 'hi']]]);
                    return $this->doCurl('https://api.anthropic.com/v1/messages',
                        ['Content-Type: application/json', 'x-api-key: ' . $apiKey, 'anthropic-version: 2023-06-01'],
                        $body, 'Anthropic Claude');
                case 'fal':
                    return $this->doCurl('https://fal.run/health', ['Authorization: Key ' . $apiKey], null, 'Fal.ai', [200, 401, 403, 404]);
                case 'bunny':
                    return $this->testBunny($apiKey, $integration);
                default:
                    $url = $integration->api_endpoint ?: ($integration->base_url ?? '');
                    if (!$url) return ['success' => false, 'message' => 'Kein Endpunkt konfiguriert.'];
                    $hdr = $integration->auth_header ?: 'Authorization';
                    $prefix = $integration->auth_prefix ?: 'Bearer';
                    $hv = $prefix ? "{$prefix} {$apiKey}" : $apiKey;
                    return $this->doCurl($url, ["{$hdr}: {$hv}"], null, ucfirst($slug ?: 'Provider'));
            }
        } catch (\Throwable $e) { return ['success' => false, 'message' => 'Test-Fehler: ' . $e->getMessage()]; }
    }

    private function doCurl(string $url, array $headers, ?string $body, string $label, array $okCodes = [200, 201]): array
    {
        $ch = curl_init($url);
        $headers[] = 'User-Agent: Glulando/1.0 (+https://glulando.de)';
        $headers[] = 'Accept: application/json';
        $opts = [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>$headers, CURLOPT_CONNECTTIMEOUT=>10, CURLOPT_TIMEOUT=>20, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_MAXREDIRS=>3, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2];
        if ($body !== null) { $opts[CURLOPT_POST] = true; $opts[CURLOPT_POSTFIELDS] = $body; }
        curl_setopt_array($ch, $opts);
        $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $errno = curl_errno($ch); $error = curl_error($ch); curl_close($ch);
        if ($response === false || $errno !== 0) return ['success' => false, 'message' => "{$label}: Netzwerkfehler — {$error} (errno {$errno})"];
        if (in_array($code, $okCodes, true) || ($code >= 200 && $code < 300 && $okCodes === [200, 201])) return ['success' => true, 'message' => "{$label} verbunden!"];
        $msg = $this->extractError($response ?: '');
        return ['success' => false, 'message' => "{$label}: HTTP {$code}" . ($msg ? " — {$msg}" : '')];
    }

    private function testBunny(string $apiKey, object $integration): array
    {
        $config = [];
        if (!empty($integration->config_json)) { $config = is_string($integration->config_json) ? json_decode($integration->config_json, true) : (array)$integration->config_json; }
        $libraryId = $config['library_id'] ?? '';
        if (!$libraryId) return ['success'=>false,'message'=>'Library-ID fehlt.'];
        $ch = curl_init("https://video.bunnycdn.com/library/{$libraryId}/videos?page=1&itemsPerPage=1");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>["AccessKey: {$apiKey}",'Accept: application/json']]);
        $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code === 200) {
            $data = json_decode($response, true);
            return ['success'=>true,'message'=>"Bunny.net verbunden! Library {$libraryId} (" . ($data['totalItems']??0) . " Videos).",'details'=>['library_id'=>$libraryId,'video_count'=>$data['totalItems']??0]];
        }
        if (in_array($code, [401, 403, 404], true)) {
            $ch = curl_init("https://api.bunny.net/videolibrary/{$libraryId}");
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>["AccessKey: {$apiKey}",'Accept: application/json']]);
            $response2 = curl_exec($ch); $code2 = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
            if ($code2 === 200) {
                $data = json_decode($response2, true);
                return ['success'=>true,'message'=>"Bunny.net verbunden! Library: " . ($data['Name']??$libraryId) . " (" . ($data['VideoCount']??0) . " Videos)."];
            }
            return ['success'=>false,'message'=>"Bunny.net: Key ungueltig oder falsche Library-ID. Aktuelle Library-ID: {$libraryId}."];
        }
        return ['success'=>false,'message'=>"Bunny.net: HTTP {$code}"];
    }

    private function extractError(string $response): string
    {
        if (empty($response)) return '';
        $d = json_decode($response, true);
        if (is_array($d)) return $d['error']['message'] ?? $d['error']['type'] ?? $d['message'] ?? $d['detail'] ?? substr($response, 0, 200);
        return substr($response, 0, 200);
    }
}
