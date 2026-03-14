<?php
/**
 * glulando.de — Telephony Controller v4.0 (2-Stufen-Architektur)
 * SuperAdmin: Provider, API-Keys, Agents, Credit-Preise
 * Admin: Prompt/Persona anpassen, Agent waehlen, Anrufe starten
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;
use Glulando\Services\Adapters\RetellAdapter;
use Glulando\Services\Adapters\VapiAdapter;
use Glulando\Services\Adapters\BlandAdapter;

class TelephonyController
{
    private Database $db;
    private CreditService $credits;
    private int $webappId;

    private const PROVIDERS = [
        'retell' => ['class' => RetellAdapter::class, 'name' => 'Retell AI'],
        'vapi'   => ['class' => VapiAdapter::class,   'name' => 'Vapi AI'],
        'bland'  => ['class' => BlandAdapter::class,  'name' => 'Bland AI'],
    ];

    private const CONSENT_MAP = [
        'reminder'          => 'outbound_reminder',
        'followup'          => 'outbound_followup',
        'sales'             => 'outbound_sales',
        'accountability'    => 'outbound_accountability',
        'winback'           => 'outbound_followup',
        'feedback'          => 'outbound_followup',
        'webinar_followup'  => 'outbound_sales',
        'vsl_exit'          => 'outbound_sales',
        'group_warmup'      => 'outbound_reminder',
        'onboarding'        => 'outbound_followup',
    ];

    public function __construct()
    {
        $this->db       = Database::getInstance();
        $this->credits  = new CreditService();
        $this->webappId = (int) ($GLOBALS['webapp_id'] ?? 0);
    }

    // ═══════════════════════════════════════════════
    // SUPERADMIN: PROVIDER + API-KEY + AGENTS
    // ═══════════════════════════════════════════════

    /** GET /superadmin/telephony/config */
    public function saGetConfig(): void
    {
        $this->requireSuperAdmin();
        $provider = $this->platformGet('telephony_provider', 'retell');
        $hasKey   = !empty($this->platformGet('telephony_api_key_enc'));
        $agents   = json_decode($this->platformGet('telephony_agents', '[]'), true) ?: [];
        $enabled  = $this->platformGet('telephony_enabled', 'false') === 'true';

        Response::success([
            'provider'   => $provider,
            'has_key'    => $hasKey,
            'agents'     => $agents,
            'enabled'    => $enabled,
            'providers'  => array_map(fn($k, $v) => [
                'key' => $k, 'name' => $v['name'],
                'fields' => (new ($v['class'])(''))->getConfigFields(),
            ], array_keys(self::PROVIDERS), array_values(self::PROVIDERS)),
        ]);
    }

    /** POST /superadmin/telephony/config */
    public function saSaveConfig(): void
    {
        $this->requireSuperAdmin();
        $input    = $this->input();
        $provider = $input['provider'] ?? '';

        if ($provider && !isset(self::PROVIDERS[$provider])) {
            Response::error('Unbekannter Provider.', 422); return;
        }

        if ($provider) $this->platformSet('telephony_provider', $provider);
        if (!empty($input['api_key'])) {
            $this->platformSet('telephony_api_key_enc', base64_encode($input['api_key']));
        }
        if (isset($input['enabled'])) {
            $this->platformSet('telephony_enabled', $input['enabled'] ? 'true' : 'false');
        }

        Response::success([], 'Telefonie-Konfiguration gespeichert.');
    }

    /** POST /superadmin/telephony/test */
    public function saTest(): void
    {
        $this->requireSuperAdmin();
        $adapter = $this->getPlatformAdapter();
        if (!$adapter) { Response::error('Kein Provider/Key konfiguriert.', 422); return; }
        $result = $adapter->testConnection();
        $result['success']
            ? Response::success(['info' => $result['info']], 'Verbindung OK.')
            : Response::error('Test fehlgeschlagen: ' . $result['info'], 502);
    }

    /** GET /superadmin/telephony/agents */
    public function saListAgents(): void
    {
        $this->requireSuperAdmin();
        $adapter = $this->getPlatformAdapter();
        if (!$adapter) { Response::error('Kein Provider konfiguriert.', 422); return; }
        $agents = $adapter->listAgents();
        Response::success(['agents' => $agents]);
    }

    /** POST /superadmin/telephony/agents/save — Pool speichern */
    public function saSaveAgents(): void
    {
        $this->requireSuperAdmin();
        $input  = $this->input();
        $agents = $input['agents'] ?? [];
        $this->platformSet('telephony_agents', json_encode($agents));
        Response::success([], count($agents) . ' Agents gespeichert.');
    }

    // ═══════════════════════════════════════════════
    // ADMIN: WEBAPP-LEVEL CONFIG (Prompt, Persona, Agent-Auswahl)
    // ═══════════════════════════════════════════════

    /** GET /admin/telephony/config */
    public function getConfig(): void
    {
        $this->requireAdmin();

        // Plattform-Status pruefen
        $enabled  = $this->platformGet('telephony_enabled', 'false') === 'true';
        $provider = $this->platformGet('telephony_provider', '');
        $hasKey   = !empty($this->platformGet('telephony_api_key_enc'));
        $agents   = json_decode($this->platformGet('telephony_agents', '[]'), true) ?: [];

        if (!$enabled || !$hasKey) {
            Response::success([
                'available' => false,
                'message'   => 'KI-Telefonie wurde noch nicht vom Plattform-Betreiber aktiviert.',
            ]); return;
        }

        $webapp = $this->loadWebappSettings();

        Response::success([
            'available'       => true,
            'provider'        => $provider,
            'agents'          => $agents,
            'selected_agent'  => $webapp['telephony_agent_id'] ?? '',
            'prompt'          => $webapp['telephony_prompt'] ?? '',
            'persona'         => $webapp['telephony_persona'] ?? '',
            'from_number'     => $webapp['telephony_from_number'] ?? '',
            'agent_name'      => $webapp['telephony_agent_name'] ?? 'KI-Coach',
        ]);
    }

    /** POST /admin/telephony/config */
    public function saveConfig(): void
    {
        $this->requireAdmin();
        $input = $this->input();

        $allowed = ['telephony_agent_id','telephony_prompt','telephony_persona',
                     'telephony_from_number','telephony_agent_name'];

        foreach ($allowed as $key) {
            if (isset($input[$key])) {
                $this->db->execute(
                    "INSERT INTO webapp_settings (webapp_id, setting_key, setting_value)
                     VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = ?",
                    [$this->webappId, $key, $input[$key], $input[$key]]
                );
            }
        }

        Response::success([], 'Telefonie-Einstellungen gespeichert.');
    }

    /** GET /admin/telephony/providers — zeigt nur ob verfuegbar */
    public function providers(): void
    {
        $this->requireAdmin();
        $enabled  = $this->platformGet('telephony_enabled', 'false') === 'true';
        $provider = $this->platformGet('telephony_provider', '');
        Response::success([
            'available' => $enabled && !empty($provider),
            'provider'  => $provider,
            'provider_name' => self::PROVIDERS[$provider]['name'] ?? $provider,
        ]);
    }

    // ═══════════════════════════════════════════════
    // ADMIN: CALL MIT CONSENT-CHECK
    // ═══════════════════════════════════════════════

    public function call(array $params = []): void
    {
        $user    = $this->requireAdmin();
        $adapter = $this->getAdapter();
        if (!$adapter) { Response::error('Telefonie nicht verfuegbar.', 503); return; }

        $input    = $this->input();
        $toNumber = trim($input['to_number'] ?? '');
        if (empty($toNumber)) { Response::error('Telefonnummer erforderlich.', 422); return; }

        $purpose    = $input['purpose'] ?? 'lead_qualify';
        $targetUser = (int)($input['user_id'] ?? 0);

        if ($targetUser > 0 && isset(self::CONSENT_MAP[$purpose])) {
            if (!$this->hasConsent($targetUser, self::CONSENT_MAP[$purpose])) {
                Response::error('Member hat keine Einwilligung fuer ' . $purpose . '.', 403); return;
            }
        }

        $featureKey = $this->purposeToFeatureKey($purpose);
        $cost = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = ? AND active = 1", [$featureKey]);
        if (!$cost) { Response::error('Credit-Konfiguration fehlt: ' . $featureKey, 500); return; }

        $balance = $this->credits->getBalance($user->sub, $this->webappId);
        if ($balance < $cost->credits_required) {
            Response::error("Nicht genug Credits. Benoetigt: {$cost->credits_required}, verfuegbar: {$balance}.", 402); return;
        }

        $webapp    = $this->loadWebappSettings();
        $agentName = $webapp['telephony_agent_name'] ?? 'dein KI-Assistent';
        $recording = $targetUser > 0 && $this->hasConsent($targetUser, 'call_recording');
        $disclaimer = "WICHTIG: Sage zu Beginn: 'Hallo, hier ist {$agentName}, ein KI-Assistent. Dieser Anruf wird " . ($recording ? 'aufgezeichnet' : 'nicht aufgezeichnet') . ".'";

        $callParams = array_merge($input, [
            'agent_id'    => $webapp['telephony_agent_id'] ?? '',
            'from_number' => $webapp['telephony_from_number'] ?? '',
            'context'     => $disclaimer . "\n" . ($webapp['telephony_prompt'] ?? '') . "\n" . ($input['context'] ?? ''),
        ]);

        try {
            $result = $adapter->createCall($callParams);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 502); return;
        }

        $provider = $this->platformGet('telephony_provider', 'retell');
        $this->credits->deduct($user->sub, $this->webappId, $cost->credits_required, $featureKey, "KI-Anruf: " . ($input['lead_name'] ?? $toNumber));

        $this->db->execute(
            "INSERT INTO telephony_calls (webapp_id, user_id, call_id, to_number, phone_from, lead_name, purpose, status, credits_used, provider, direction, call_type, consent_verified, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'initiated', ?, ?, 'outbound', ?, ?, NOW())",
            [$this->webappId, $targetUser ?: $user->sub, $result['call_id'], $toNumber,
             $webapp['telephony_from_number'] ?? '', $input['lead_name'] ?? '', $purpose,
             $cost->credits_required, $provider, $purpose, $targetUser > 0 ? 1 : 0]
        );

        Response::success([
            'call_id'       => $result['call_id'],
            'status'        => $result['status'],
            'credits_used'  => $cost->credits_required,
            'balance_after' => $this->credits->getBalance($user->sub, $this->webappId),
        ], 'Anruf gestartet.');
    }

    // ═══════════════════════════════════════════════
    // ADMIN: SCHEDULED CALLS + BATCH + STATS + HISTORY
    // ═══════════════════════════════════════════════

    public function schedule(): void
    {
        $this->requireAdmin();
        $input = $this->input();
        $userId = (int)($input['user_id'] ?? 0);
        $callType = $input['call_type'] ?? 'reminder';
        $phone = trim($input['phone_number'] ?? '');

        if (!$userId || !$phone || empty($input['scheduled_at'])) {
            Response::error('user_id, phone_number, scheduled_at erforderlich.', 422); return;
        }

        $consentType = self::CONSENT_MAP[$callType] ?? null;
        if ($consentType && !$this->hasConsent($userId, $consentType)) {
            Response::error("Member hat keine Einwilligung fuer {$callType}.", 403); return;
        }

        $this->db->execute(
            "INSERT INTO telephony_scheduled_calls (webapp_id, user_id, call_type, scheduled_at, phone_number, script_prompt, max_duration, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')",
            [$this->webappId, $userId, $callType, $input['scheduled_at'], $phone, $input['script_prompt'] ?? '', (int)($input['max_duration'] ?? 5)]
        );
        Response::success(['id' => $this->db->lastInsertId()], 'Anruf geplant.');
    }

    public function calls(): void
    {
        $this->requireAdmin();
        $page = max(1, (int)($_GET['page'] ?? 1));
        $rows = $this->db->query(
            "SELECT call_id, to_number, lead_name, purpose, status, duration_seconds, credits_used, provider, direction, call_type, sentiment, consent_verified, created_at FROM telephony_calls WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 20 OFFSET ?",
            [$this->webappId, ($page-1)*20]
        ) ?: [];
        Response::success(['calls' => $rows, 'page' => $page]);
    }

    public function stats(): void
    {
        $this->requireAdmin();
        $t = $this->db->queryOne("SELECT COUNT(*) as cnt, SUM(duration_seconds) as dur, SUM(credits_used) as cr FROM telephony_calls WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$this->webappId]);
        $consents = $this->db->query("SELECT consent_type, SUM(granted) as granted, SUM(IF(granted=0,1,0)) as revoked FROM telephony_consents WHERE webapp_id = ? GROUP BY consent_type", [$this->webappId]) ?: [];
        Response::success(['total_calls'=>(int)($t->cnt??0),'total_duration'=>(int)($t->dur??0),'total_credits'=>(int)($t->cr??0),'consents'=>$consents]);
    }

    public function batch(): void
    {
        $user = $this->requireAdmin();
        $leads = ($this->input())['leads'] ?? [];
        if (empty($leads) || count($leads) > 10) { Response::error('1-10 Leads.', 422); return; }
        $cost = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = 'phone_batch_10' AND active = 1");
        if (!$cost) { Response::error('Credit-Konfiguration fehlt.', 500); return; }
        $balance = $this->credits->getBalance($user->sub, $this->webappId);
        if ($balance < $cost->credits_required) { Response::error("Nicht genug Credits.", 402); return; }
        $this->credits->deduct($user->sub, $this->webappId, $cost->credits_required, 'phone_batch_10', count($leads).' Batch');
        Response::success(['queued'=>count($leads),'credits_used'=>$cost->credits_required,'balance_after'=>$this->credits->getBalance($user->sub,$this->webappId)]);
    }

    // ═══════════════════════════════════════════════
    // MEMBER ENDPOINTS (unchanged)
    // ═══════════════════════════════════════════════

    public function memberGetConsents(): void
    {
        $user = $this->requireAuth();
        $rows = $this->db->query("SELECT consent_type, granted, granted_at, revoked_at FROM telephony_consents WHERE webapp_id = ? AND user_id = ?", [$this->webappId, $user->sub]) ?: [];
        Response::success(['consents' => $rows]);
    }

    public function memberUpdateConsent(): void
    {
        $user = $this->requireAuth();
        $input = $this->input();
        $type = $input['consent_type'] ?? '';
        $grant = (bool)($input['granted'] ?? false);
        $valid = ['inbound_calls','outbound_reminder','outbound_followup','outbound_sales','outbound_accountability','call_recording','call_transcript'];
        if (!in_array($type, $valid)) { Response::error('Ungueltiger Consent-Typ.', 422); return; }

        $now = date('Y-m-d H:i:s');
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

        $this->db->execute(
            "INSERT INTO telephony_consents (webapp_id, user_id, consent_type, granted, granted_at, ip_address, user_agent, consent_version) VALUES (?, ?, ?, ?, ?, ?, ?, '1.0') ON DUPLICATE KEY UPDATE granted = ?, granted_at = IF(? = 1, ?, granted_at), revoked_at = IF(? = 0, ?, NULL), ip_address = ?, user_agent = ?",
            [$this->webappId, $user->sub, $type, $grant, $grant ? $now : null, $ip, $ua, $grant, $grant, $now, $grant, $now, $ip, $ua]
        );
        Response::success([], $grant ? 'Einwilligung erteilt.' : 'Einwilligung widerrufen.');
    }

    public function memberStartCall(): void
    {
        $user = $this->requireAuth();
        $adapter = $this->getAdapter();
        if (!$adapter) { Response::error('Telefonie nicht verfuegbar.', 503); return; }
        if (!$this->hasConsent($user->sub, 'inbound_calls')) { Response::error('Bitte Telefonie unter Profil > Datenschutz aktivieren.', 403); return; }

        $cost = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = 'phone_call_inbound' AND active = 1");
        if (!$cost) { Response::error('Credit-Konfiguration fehlt.', 500); return; }
        $balance = $this->credits->getBalance($user->sub, $this->webappId);
        if ($balance < $cost->credits_required) { Response::error("Nicht genug Credits.", 402); return; }

        $webapp = $this->loadWebappSettings();
        $agentName = $webapp['telephony_agent_name'] ?? 'dein KI-Coach';
        $recording = $this->hasConsent($user->sub, 'call_recording');

        try {
            $result = $adapter->createCall([
                'to_number' => 'webrtc',
                'agent_id'  => $webapp['telephony_agent_id'] ?? '',
                'context'   => "Begruessung: 'Hallo! Du sprichst mit {$agentName}, einem KI-Assistenten. Dieser Anruf wird " . ($recording?'aufgezeichnet':'nicht aufgezeichnet') . ".'",
                'metadata'  => ['webapp_id' => $this->webappId, 'user_id' => $user->sub],
            ]);
        } catch (\Throwable $e) { Response::error($e->getMessage(), 502); return; }

        $this->db->execute(
            "INSERT INTO telephony_calls (webapp_id, user_id, call_id, to_number, purpose, status, credits_used, provider, direction, call_type, consent_verified, created_at) VALUES (?, ?, ?, 'webrtc', 'inbound', 'initiated', ?, ?, 'inbound', 'support', 1, NOW())",
            [$this->webappId, $user->sub, $result['call_id'], $cost->credits_required, $this->platformGet('telephony_provider','retell')]
        );

        Response::success(['call_id'=>$result['call_id'],'access_token'=>$result['access_token']??null,'credits_used'=>$cost->credits_required]);
    }

    public function memberDeleteData(): void
    {
        $user = $this->requireAuth();
        $scope = ($this->input())['scope'] ?? 'transcripts';
        if ($scope === 'transcripts' || $scope === 'all_data')
            $this->db->execute("UPDATE telephony_calls SET transcript = NULL, summary = NULL WHERE webapp_id = ? AND user_id = ?", [$this->webappId, $user->sub]);
        if ($scope === 'recordings' || $scope === 'all_data')
            $this->db->execute("UPDATE telephony_calls SET recording_url = NULL WHERE webapp_id = ? AND user_id = ?", [$this->webappId, $user->sub]);
        Response::success([], 'Daten geloescht.');
    }

    public function webhook(): void
    {
        $payload = json_decode(file_get_contents('php://input'), true) ?? [];
        $provider = $payload['_provider'] ?? $_GET['provider'] ?? 'retell';
        if (!isset(self::PROVIDERS[$provider])) { http_response_code(400); exit; }
        $adapter = new (self::PROVIDERS[$provider]['class'])('');
        $parsed = $adapter->parseWebhook($payload);
        if (!empty($parsed['call_id']) && !empty($parsed['status'])) {
            $ups = ['status = ?','duration_seconds = ?'];
            $prm = [$parsed['status'], $parsed['duration_seconds'] ?? 0];
            if (!empty($parsed['transcript'])) { $ups[] = 'transcript = ?'; $prm[] = $parsed['transcript']; }
            $prm[] = $parsed['call_id'];
            $this->db->execute("UPDATE telephony_calls SET ".implode(',',$ups)." WHERE call_id = ?", $prm);
        }
        http_response_code(200); echo '{"received":true}'; exit;
    }

    // ═══════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════

    /** Adapter mit API-Key von PLATFORM_SETTINGS (nicht webapp!) */
    private function getAdapter(): ?object
    {
        return $this->getPlatformAdapter();
    }

    private function getPlatformAdapter(): ?object
    {
        $provider = $this->platformGet('telephony_provider', '');
        if (empty($provider) || !isset(self::PROVIDERS[$provider])) return null;
        $encKey = $this->platformGet('telephony_api_key_enc', '');
        if (empty($encKey)) return null;
        $apiKey = base64_decode($encKey);
        return new (self::PROVIDERS[$provider]['class'])($apiKey);
    }

    private function platformGet(string $key, string $default = ''): string
    {
        $row = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ?", [$key]);
        return $row ? ($row->value ?? $default) : $default;
    }

    private function platformSet(string $key, string $value): void
    {
        $this->db->execute(
            "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?, updated_at = NOW()",
            [$key, $value, $value]
        );
    }

    private function loadWebappSettings(): array
    {
        $rows = $this->db->query(
            "SELECT setting_key, setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key LIKE 'telephony_%'",
            [$this->webappId]
        ) ?: [];
        $out = [];
        foreach ($rows as $r) $out[$r->setting_key] = $r->setting_value;
        return $out;
    }

    private function hasConsent(int $userId, string $type): bool
    {
        $r = $this->db->queryOne("SELECT granted FROM telephony_consents WHERE webapp_id = ? AND user_id = ? AND consent_type = ? AND granted = 1 AND revoked_at IS NULL", [$this->webappId, $userId, $type]);
        return (bool)($r->granted ?? false);
    }

    private function purposeToFeatureKey(string $p): string
    {
        return match($p) {
            'followup'=>'phone_followup','appointment'=>'phone_appointment','reminder'=>'phone_reminder',
            'accountability'=>'phone_accountability','winback'=>'phone_winback','feedback'=>'phone_feedback',
            'webinar_followup'=>'phone_webinar_followup','vsl_exit'=>'phone_vsl_exit',
            'group_warmup'=>'phone_group_warmup','sales'=>'phone_sales_hotline',
            default=>'phone_lead_qualify',
        };
    }

    private function requireSuperAdmin(): object
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user || ($user->role ?? '') !== 'superadmin') { Response::error('SuperAdmin erforderlich.', 403); exit; }
        return $user;
    }

    private function requireAdmin(): object
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); exit; }
        return $user;
    }

    private function requireAuth(): object { return $this->requireAdmin(); }

    private function input(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
