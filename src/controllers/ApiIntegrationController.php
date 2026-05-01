<?php
/**
 * glulando.de — API Integration Controller
 * UPD 01.05.2026 (b): Default share_with_tenant=1 jetzt fuer admin UND superadmin
 *                     (Kaeufer-Admin legt mehrere Communities an → APIs gelten in allen)
 * UPD 01.05.2026: SuperAdmin legt Keys mit share_with_tenant=1 als Default an
 * UPD 27.04.2026 (Phase 3.1): + bunnyProvision() — manueller Trigger fuer bestehende Communities
 * UPD 27.04.2026 (Phase 3): + auto_provisioned in index() / read-only delete + update
 * UPD 27.04.2026: Bunny-Test mit Dual-Endpoint, bessere Fehlermeldungen
 * UPD 26.04.2026: + share_with_tenant Feld (Multi-Community-Sharing)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\EncryptionService;
use Glulando\Services\BunnyProvisionService;

class ApiIntegrationController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $integrations = $this->db->query(
            "SELECT wi.*, ap.slug, ap.name as provider_name, ap.category, ap.logo_emoji, ap.website_url, ap.docs_url
             FROM webapp_api_integrations wi LEFT JOIN api_providers ap ON ap.id = wi.provider_id
             WHERE wi.webapp_id = ? ORDER BY ap.sort_order, wi.added_at", [$webappId]);
        $result = array_map(function ($i) {
            $cj = null; if (!empty($i->config_json)) { $cj = is_string($i->config_json) ? json_decode($i->config_json, true) : (array)$i->config_json; }
            return ['id'=>(int)$i->id,'provider_id'=>$i->provider_id?(int)$i->provider_id:null,'slug'=>$i->slug??$i->custom_name,'name'=>$i->provider_name??$i->custom_name,'category'=>$i->category??$i->custom_category??'other','logo'=>$i->logo_emoji??'🔌','has_key'=>!empty($i->api_key_enc),'active'=>(bool)$i->active,'share_with_tenant'=>(bool)($i->share_with_tenant??0),'auto_provisioned'=>(bool)($i->auto_provisioned??0),'test_status'=>$i->test_status,'tested_at'=>$i->tested_at,'website_url'=>$i->website_url,'docs_url'=>$i->docs_url,'endpoint'=>$i->api_endpoint,'config_json'=>$cj,'added_at'=>$i->added_at];
        }, $integrations);
        Response::success(['integrations' => $result]);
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

        // Default share_with_tenant=1 fuer admin + superadmin (= Owner-Fallback / Platform-Fallback aktiv).
        // Damit greifen die Keys automatisch in allen weiteren Communities die der Kaeufer anlegt.
        // Explizit uebergebener Wert gewinnt immer (auch 0).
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
        Response::success(['message' => 'Integration aktualisiert.']);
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

    /**
     * v3.1: Bunny.net manuell provisionieren — fuer bestehende Communities die noch keinen
     * Auto-Eintrag haben. Loescht zuerst alten manuellen Eintrag falls vorhanden, dann
     * laesst BunnyProvisionService eine neue Library erstellen.
     *
     * POST /api/v1/admin/integrations/bunny/provision
     * Body: { "force": true }  // optional - wenn true, alter Eintrag wird ueberschrieben
     */
    public function bunnyProvision(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Keine WebApp im Kontext.', 422); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $force = !empty($data['force']);

        // Existierenden Bunny-Eintrag pruefen
        $existing = $this->db->queryOne(
            "SELECT wai.id, wai.auto_provisioned FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = 'bunny' LIMIT 1",
            [$webappId]
        );

        if ($existing) {
            if (!empty($existing->auto_provisioned)) {
                Response::error('Bunny ist bereits Platform-bereitgestellt fuer diese Community.', 409);
                return;
            }
            if (!$force) {
                Response::error(
                    'Bunny-Eintrag existiert bereits (manuell konfiguriert). Mit { "force": true } ueberschreiben.',
                    409
                );
                return;
            }
            // Force: alten Eintrag loeschen
            $this->db->execute("DELETE FROM webapp_api_integrations WHERE id = ?", [(int)$existing->id]);
        }

        try {
            $svc = new BunnyProvisionService();
            $result = $svc->provisionForWebApp($webappId);
            if ($result['success']) {
                Response::success(['message' => $result['message'] ?? 'Bunny Library bereitgestellt.', 'library_id' => $result['library_id'] ?? null]);
            } else {
                Response::error($result['message'] ?? 'Provisioning fehlgeschlagen.', 500);
            }
        } catch (\Throwable $e) {
            error_log('[BunnyProvision] ' . $e->getMessage());
            Response::error('Provisioning-Fehler: ' . $e->getMessage(), 500);
        }
    }

    private function updateTestStatus(int $id, string $status): void
    {
        $this->db->execute("UPDATE webapp_api_integrations SET test_status = ?, tested_at = NOW() WHERE id = ?", [$status, $id]);
    }

    private function runProviderTest(string $slug, string $apiKey, object $integration): array
    {
        $ch = null;
        try {
            switch ($slug) {
                case 'gemini':
                    $url = "https://generativelanguage.googleapis.com/v1beta/models?key={$apiKey}";
                    $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10]);
                    curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                    return $code === 200 ? ['success'=>true,'message'=>'Gemini verbunden!'] : ['success'=>false,'message'=>"HTTP {$code}"];
                case 'openai': return $this->testBearer('https://api.openai.com/v1/models', $apiKey, 'OpenAI');
                case 'openai_tts': return $this->testBearer('https://api.openai.com/v1/models', $apiKey, 'OpenAI TTS');
                case 'deepseek': return $this->testBearer('https://api.deepseek.com/v1/models', $apiKey, '🔮 DeepSeek');
                case 'mistral': return $this->testBearer('https://api.mistral.ai/v1/models', $apiKey, '🔵 Mistral AI');
                case 'groq': return $this->testBearer('https://api.groq.com/openai/v1/models', $apiKey, '⚡ Groq');
                case 'anthropic':
                    $ch = curl_init('https://api.anthropic.com/v1/messages');
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_POST=>true,
                        CURLOPT_HTTPHEADER=>['Content-Type: application/json',"x-api-key: {$apiKey}",'anthropic-version: 2023-06-01'],
                        CURLOPT_POSTFIELDS=>json_encode(['model'=>'claude-haiku-4-5-20251001','max_tokens'=>5,'messages'=>[['role'=>'user','content'=>'hi']]])]);
                    $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                    return $code >= 200 && $code < 300 ? ['success'=>true,'message'=>'Claude verbunden!'] : ['success'=>false,'message'=>"HTTP {$code} — " . $this->extractError($response)];
                case 'elevenlabs': return $this->testBearer('https://api.elevenlabs.io/v1/user', $apiKey, 'ElevenLabs', 'xi-api-key');
                case 'google_tts':
                    $url = "https://texttospeech.googleapis.com/v1/voices?key={$apiKey}";
                    $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10]);
                    $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                    if ($code === 200) { $data = json_decode($response, true); return ['success'=>true,'message'=>'Google TTS verbunden! (' . count($data['voices']??[]) . ' Stimmen)']; }
                    return ['success'=>false,'message'=>"HTTP {$code} — " . $this->extractError($response)];
                case 'cartesia':
                    $ch = curl_init('https://api.cartesia.ai/voices');
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>['X-API-Key: ' . $apiKey, 'Cartesia-Version: 2024-06-10']]);
                    $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                    return $code >= 200 && $code < 300 ? ['success'=>true,'message'=>'Cartesia verbunden!'] : ['success'=>false,'message'=>"HTTP {$code}"];
                case 'fal':
                    $ch = curl_init('https://fal.run/models');
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>["Authorization: Key {$apiKey}"]]);
                    $code = 0; curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                    if ($code === 401 || $code === 403) return ['success'=>false,'message'=>"Fal.ai: Key ungueltig (HTTP {$code})."];
                    return $code >= 200 && $code < 500 ? ['success'=>true,'message'=>'Fal.ai verbunden!'] : ['success'=>false,'message'=>"Fal.ai: HTTP {$code}"];
                case 'replicate': return $this->testBearer('https://api.replicate.com/v1/models', $apiKey, 'Replicate');
                case 'pexels':
                    $ch = curl_init('https://api.pexels.com/videos/search?query=nature&per_page=1');
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => ['Authorization: ' . $apiKey]]);
                    $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                    if ($code === 200) {
                        $data = json_decode($response, true);
                        return ['success'=>true,'message'=>"Pexels verbunden! ".($data['total_results']??0)." Videos verfuegbar.",'details'=>['total_videos'=>$data['total_results']??0]];
                    }
                    if ($code === 401 || $code === 403) return ['success'=>false,'message'=>'Pexels: API-Key ungueltig.'];
                    return ['success'=>false,'message'=>"Pexels: HTTP {$code}"];
                case 'bunny':
                    return $this->testBunny($apiKey, $integration);
                default:
                    $url = $integration->api_endpoint ?: ($integration->base_url ?? '');
                    if (!$url) return ['success'=>false,'message'=>'Kein Endpunkt konfiguriert.'];
                    $ch = curl_init($url);
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>["{$integration->auth_header}: {$integration->auth_prefix} {$apiKey}"]]);
                    $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
                    return $code >= 200 && $code < 400 ? ['success'=>true,'message'=>"HTTP {$code} — OK."] : ['success'=>false,'message'=>"HTTP {$code} — " . substr($response, 0, 200)];
            }
        } catch (\Throwable $e) { if ($ch) curl_close($ch); return ['success'=>false,'message'=>'Fehler: ' . $e->getMessage()]; }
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

    private function testBearer(string $url, string $key, string $label, string $header = 'Authorization'): array
    {
        $ch = curl_init($url); $hv = $header === 'Authorization' ? "Bearer {$key}" : $key;
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>["{$header}: {$hv}"]]);
        curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return $code >= 200 && $code < 300 ? ['success'=>true,'message'=>"{$label} verbunden!"] : ['success'=>false,'message'=>"HTTP {$code}"];
    }

    private function extractError(string $response): string { $d = json_decode($response, true); return $d['error']['message'] ?? $d['detail'] ?? substr($response, 0, 150); }
}
