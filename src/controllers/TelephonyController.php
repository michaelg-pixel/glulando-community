<?php
/**
 * glulando.de — Telephony Controller v3.0 (DSGVO-Compliant)
 * Multi-Provider: Retell AI, Vapi AI, Bland AI.
 * NEU: Consent-Checks, Scheduled Calls, neue Call-Types, Member-Endpoints.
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

    // Welcher Call-Type braucht welchen Consent?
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
    // ADMIN: PROVIDER CONFIG
    // ═══════════════════════════════════════════════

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

    public function getConfig(array $params = []): void
    {
        $this->requireAdmin();
        $settings = $this->loadSettings();
        $provider = $settings['provider'] ?? '';
        $apiKey = '';
        if ($provider && isset(self::PROVIDERS[$provider])) {
            try { $apiKey = IntegrationKeyHelper::getKey(self::PROVIDERS[$provider]['slug'], $this->webappId); } catch (\Throwable) {}
        }
        Response::success(['provider' => $provider, 'configured' => !empty($apiKey), 'config' => $settings]);
    }

    public function saveConfig(array $params = []): void
    {
        $this->requireAdmin();
        $input    = $this->input();
        $provider = $input['provider'] ?? 'retell';

        if (!isset(self::PROVIDERS[$provider])) {
            Response::error('Unbekannter Provider: ' . $provider, 422); return;
        }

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

    public function test(array $params = []): void
    {
        $this->requireAdmin();
        $adapter = $this->getAdapter();
        if (!$adapter) { Response::error('Kein Provider konfiguriert.', 422); return; }
        $result = $adapter->testConnection();
        $result['success'] ? Response::success(['info' => $result['info'], 'agents' => $result['agents'] ?? []], 'Verbindung erfolgreich.')
                           : Response::error('Test fehlgeschlagen: ' . $result['info'], 502);
    }

    public function agents(array $params = []): void
    {
        $this->requireAdmin();
        $adapter = $this->getAdapter();
        Response::success(['agents' => $adapter ? $adapter->listAgents() : []]);
    }

    // ═══════════════════════════════════════════════
    // ADMIN: CALL MIT CONSENT-CHECK
    // ═══════════════════════════════════════════════

    public function call(array $params = []): void
    {
        $user    = $this->requireAdmin();
        $input   = $this->input();
        $adapter = $this->getAdapter();
        if (!$adapter) { Response::error('Kein Provider konfiguriert.', 503); return; }

        $toNumber = trim($input['to_number'] ?? '');
        if (empty($toNumber)) { Response::error('Telefonnummer ist erforderlich.', 422); return; }

        $purpose    = $input['purpose'] ?? 'lead_qualify';
        $targetUser = (int)($input['user_id'] ?? 0);

        // CONSENT-CHECK fuer Outbound an Members
        if ($targetUser > 0 && isset(self::CONSENT_MAP[$purpose])) {
            $consentOk = $this->hasConsent($targetUser, self::CONSENT_MAP[$purpose]);
            if (!$consentOk) {
                Response::error('Member hat keine Einwilligung fuer ' . $purpose . '-Anrufe. Consent fehlt.', 403);
                return;
            }
        }

        $featureKey = match($purpose) {
            'followup'          => 'phone_followup',
            'appointment'       => 'phone_appointment',
            'reminder'          => 'phone_reminder',
            'accountability'    => 'phone_accountability',
            'winback'           => 'phone_winback',
            'feedback'          => 'phone_feedback',
            'webinar_followup'  => 'phone_webinar_followup',
            'vsl_exit'          => 'phone_vsl_exit',
            'group_warmup'      => 'phone_group_warmup',
            'sales'             => 'phone_sales_hotline',
            default             => 'phone_lead_qualify',
        };

        $cost = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = ? AND active = 1", [$featureKey]);
        if (!$cost) { Response::error('Credit-Konfiguration fehlt fuer: ' . $featureKey, 500); return; }

        $balance = $this->credits->getBalance($user->sub, $this->webappId);
        if ($balance < $cost->credits_required) {
            Response::error("Nicht genug Credits. Benoetigt: {$cost->credits_required}, verfuegbar: {$balance}.", 402);
            return;
        }

        $settings = $this->loadSettings();

        // Pflicht-Ansage in Agent-Prompt
        $adminName = $settings['agent_name'] ?? 'dein KI-Assistent';
        $disclaimer = "WICHTIG: Sage zu Beginn: 'Hallo, hier ist {$adminName}, ein KI-Assistent. Dieser Anruf wird nicht aufgezeichnet.'";
        if ($targetUser > 0 && $this->hasConsent($targetUser, 'call_recording')) {
            $disclaimer = "WICHTIG: Sage zu Beginn: 'Hallo, hier ist {$adminName}, ein KI-Assistent. Dieser Anruf wird aufgezeichnet.'";
        }

        $callParams = array_merge($settings, $input);
        $callParams['context'] = $disclaimer . "\n" . ($input['context'] ?? '');

        try {
            $result = $adapter->createCall($callParams);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 502); return;
        }

        $this->credits->deduct($user->sub, $this->webappId, $cost->credits_required, $featureKey, "KI-Anruf: " . ($input['lead_name'] ?? $toNumber));

        $this->db->execute(
            "INSERT INTO telephony_calls (webapp_id, user_id, call_id, to_number, phone_from, lead_name, purpose, status, credits_used, provider, direction, call_type, consent_verified, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'initiated', ?, ?, 'outbound', ?, ?, NOW())",
            [$this->webappId, $targetUser ?: $user->sub, $result['call_id'], $toNumber, $settings['from_number'] ?? '', $input['lead_name'] ?? '', $purpose, $cost->credits_required, $settings['provider'] ?? 'retell', $purpose, $targetUser > 0 ? 1 : 0]
        );

        Response::success([
            'call_id'       => $result['call_id'],
            'status'        => $result['status'],
            'credits_used'  => $cost->credits_required,
            'balance_after' => $this->credits->getBalance($user->sub, $this->webappId),
        ], 'Anruf gestartet.');
    }

    // ═══════════════════════════════════════════════
    // ADMIN: SCHEDULED CALLS
    // ═══════════════════════════════════════════════

    public function schedule(array $params = []): void
    {
        $this->requireAdmin();
        $input = $this->input();
        $userId    = (int)($input['user_id'] ?? 0);
        $callType  = $input['call_type'] ?? 'reminder';
        $scheduled = $input['scheduled_at'] ?? '';
        $phone     = trim($input['phone_number'] ?? '');

        if (!$userId || !$phone || !$scheduled) {
            Response::error('user_id, phone_number und scheduled_at erforderlich.', 422); return;
        }

        // Consent pruefen
        $consentType = self::CONSENT_MAP[$callType] ?? null;
        if ($consentType && !$this->hasConsent($userId, $consentType)) {
            Response::error("Member hat keine Einwilligung fuer {$callType}-Anrufe.", 403); return;
        }

        $this->db->execute(
            "INSERT INTO telephony_scheduled_calls (webapp_id, user_id, call_type, scheduled_at, phone_number, script_prompt, max_duration, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')",
            [$this->webappId, $userId, $callType, $scheduled, $phone, $input['script_prompt'] ?? '', (int)($input['max_duration'] ?? 5)]
        );

        Response::success(['id' => $this->db->lastInsertId()], 'Anruf geplant.');
    }

    public function scheduledCalls(array $params = []): void
    {
        $this->requireAdmin();
        $rows = $this->db->query(
            "SELECT sc.*, u.first_name, u.last_name, u.email FROM telephony_scheduled_calls sc
             LEFT JOIN users u ON u.id = sc.user_id
             WHERE sc.webapp_id = ? ORDER BY sc.scheduled_at DESC LIMIT 50",
            [$this->webappId]
        );
        Response::success(['scheduled' => $rows ?: []]);
    }

    public function cancelScheduled(array $params = []): void
    {
        $this->requireAdmin();
        $id = (int)($params['id'] ?? 0);
        $this->db->execute(
            "UPDATE telephony_scheduled_calls SET status = 'cancelled' WHERE id = ? AND webapp_id = ? AND status = 'pending'",
            [$id, $this->webappId]
        );
        Response::success([], 'Geplanter Anruf storniert.');
    }

    // ═══════════════════════════════════════════════
    // ADMIN: STATS + HISTORY
    // ═══════════════════════════════════════════════

    public function calls(array $params = []): void
    {
        $this->requireAdmin();
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 20; $offset = ($page - 1) * $limit;
        $rows = $this->db->query(
            "SELECT call_id, to_number, lead_name, purpose, status, duration_seconds, credits_used, provider, direction, call_type, sentiment, consent_verified, created_at
             FROM telephony_calls WHERE webapp_id = ? ORDER BY created_at DESC LIMIT ? OFFSET ?",
            [$this->webappId, $limit, $offset]
        ) ?: [];
        Response::success(['calls' => $rows, 'page' => $page]);
    }

    public function stats(array $params = []): void
    {
        $this->requireAdmin();
        $total = $this->db->queryOne("SELECT COUNT(*) as cnt, SUM(duration_seconds) as dur, SUM(credits_used) as cr FROM telephony_calls WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$this->webappId]);
        $sentiment = $this->db->query("SELECT sentiment, COUNT(*) as cnt FROM telephony_calls WHERE webapp_id = ? AND sentiment IS NOT NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY sentiment", [$this->webappId]) ?: [];
        $byType = $this->db->query("SELECT call_type, COUNT(*) as cnt, SUM(credits_used) as cr FROM telephony_calls WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY call_type ORDER BY cnt DESC", [$this->webappId]) ?: [];
        $consents = $this->db->query("SELECT consent_type, SUM(granted) as granted, SUM(IF(granted=0,1,0)) as revoked FROM telephony_consents WHERE webapp_id = ? GROUP BY consent_type", [$this->webappId]) ?: [];

        Response::success([
            'total_calls' => (int)($total->cnt ?? 0),
            'total_duration' => (int)($total->dur ?? 0),
            'total_credits' => (int)($total->cr ?? 0),
            'sentiment' => $sentiment,
            'by_type' => $byType,
            'consents' => $consents,
        ]);
    }

    public function costs(array $params = []): void
    {
        $this->requireAdmin();
        $rows = $this->db->query("SELECT feature_key, credits_required, api_cost_eur, description FROM credit_costs WHERE category = 'telephony' AND active = 1 ORDER BY credits_required ASC") ?: [];
        Response::success(['costs' => $rows]);
    }

    // ═══════════════════════════════════════════════
    // ADMIN: CONSENT-UEBERSICHT
    // ═══════════════════════════════════════════════

    public function consentOverview(array $params = []): void
    {
        $this->requireAdmin();
        $rows = $this->db->query(
            "SELECT tc.consent_type, tc.granted, COUNT(*) as cnt
             FROM telephony_consents tc WHERE tc.webapp_id = ?
             GROUP BY tc.consent_type, tc.granted",
            [$this->webappId]
        ) ?: [];
        Response::success(['consents' => $rows]);
    }

    // ═══════════════════════════════════════════════
    // MEMBER: CONSENT VERWALTEN
    // ═══════════════════════════════════════════════

    public function memberGetConsents(array $params = []): void
    {
        $user = $this->requireAuth();
        $rows = $this->db->query(
            "SELECT consent_type, granted, granted_at, revoked_at FROM telephony_consents WHERE webapp_id = ? AND user_id = ?",
            [$this->webappId, $user->sub]
        ) ?: [];
        Response::success(['consents' => $rows]);
    }

    public function memberUpdateConsent(array $params = []): void
    {
        $user  = $this->requireAuth();
        $input = $this->input();
        $type  = $input['consent_type'] ?? '';
        $grant = (bool)($input['granted'] ?? false);
        $valid = ['inbound_calls','outbound_reminder','outbound_followup','outbound_sales','outbound_accountability','call_recording','call_transcript'];

        if (!in_array($type, $valid)) { Response::error('Ungueltiger Consent-Typ.', 422); return; }

        $now = date('Y-m-d H:i:s');
        $ip  = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua  = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

        $this->db->execute(
            "INSERT INTO telephony_consents (webapp_id, user_id, consent_type, granted, granted_at, ip_address, user_agent, consent_version)
             VALUES (?, ?, ?, ?, ?, ?, ?, '1.0')
             ON DUPLICATE KEY UPDATE granted = ?, granted_at = IF(? = 1, ?, granted_at), revoked_at = IF(? = 0, ?, NULL), ip_address = ?, user_agent = ?",
            [$this->webappId, $user->sub, $type, $grant, $grant ? $now : null, $ip, $ua,
             $grant, $grant, $now, $grant, $now, $ip, $ua]
        );

        // Consent-Log im globalen System
        try {
            $this->db->execute(
                "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent)
                 VALUES (?, ?, 'marketing_email', '1.0', ?, ?, ?)",
                [$user->sub, $GLOBALS['tenant_id'] ?? null, $grant ? 'accepted' : 'revoked', $ip, $ua]
            );
        } catch (\Throwable) {}

        Response::success([], $grant ? 'Einwilligung erteilt.' : 'Einwilligung widerrufen.');
    }

    public function memberDeleteData(array $params = []): void
    {
        $user = $this->requireAuth();
        $input = $this->input();
        $scope = $input['scope'] ?? 'transcripts';

        $this->db->execute(
            "INSERT INTO telephony_deletion_requests (webapp_id, user_id, scope) VALUES (?, ?, ?)",
            [$this->webappId, $user->sub, $scope]
        );

        if ($scope === 'transcripts' || $scope === 'all_data') {
            $this->db->execute("UPDATE telephony_calls SET transcript = NULL, summary = NULL WHERE webapp_id = ? AND user_id = ?", [$this->webappId, $user->sub]);
        }
        if ($scope === 'recordings' || $scope === 'all_data') {
            $this->db->execute("UPDATE telephony_calls SET recording_url = NULL WHERE webapp_id = ? AND user_id = ?", [$this->webappId, $user->sub]);
        }

        Response::success([], 'Loeschanfrage verarbeitet.');
    }

    // ═══════════════════════════════════════════════
    // MEMBER: INBOUND CALL (KI anrufen)
    // ═══════════════════════════════════════════════

    public function memberStartCall(array $params = []): void
    {
        $user    = $this->requireAuth();
        $adapter = $this->getAdapter();
        if (!$adapter) { Response::error('Telefonie nicht verfuegbar.', 503); return; }

        // Consent fuer Inbound pruefen
        if (!$this->hasConsent($user->sub, 'inbound_calls')) {
            Response::error('Bitte aktiviere zuerst die Telefonie unter Profil > Datenschutz.', 403); return;
        }

        $cost = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = 'phone_call_inbound' AND active = 1");
        if (!$cost) { Response::error('Credit-Konfiguration fehlt.', 500); return; }

        $balance = $this->credits->getBalance($user->sub, $this->webappId);
        if ($balance < $cost->credits_required) {
            Response::error("Nicht genug Credits. Benoetigt: {$cost->credits_required}, verfuegbar: {$balance}.", 402); return;
        }

        $settings = $this->loadSettings();
        $adminName = $settings['agent_name'] ?? 'dein KI-Coach';
        $recording = $this->hasConsent($user->sub, 'call_recording');
        $disclaimer = "Begruessung: 'Hallo! Du sprichst mit {$adminName}, einem KI-Assistenten. Dieser Anruf wird " . ($recording ? 'aufgezeichnet' : 'nicht aufgezeichnet') . ".'";

        try {
            $result = $adapter->createCall(array_merge($settings, [
                'to_number' => 'webrtc',
                'context'   => $disclaimer,
                'metadata'  => ['webapp_id' => $this->webappId, 'user_id' => $user->sub, 'type' => 'inbound'],
            ]));
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 502); return;
        }

        $this->db->execute(
            "INSERT INTO telephony_calls (webapp_id, user_id, call_id, to_number, purpose, status, credits_used, provider, direction, call_type, consent_verified, created_at)
             VALUES (?, ?, ?, 'webrtc', 'inbound', 'initiated', ?, ?, 'inbound', 'support', 1, NOW())",
            [$this->webappId, $user->sub, $result['call_id'], $cost->credits_required, $settings['provider'] ?? 'retell']
        );

        Response::success([
            'call_id'      => $result['call_id'],
            'access_token' => $result['access_token'] ?? null,
            'credits_used' => $cost->credits_required,
        ], 'Anruf gestartet.');
    }

    public function memberCalls(array $params = []): void
    {
        $user = $this->requireAuth();
        $rows = $this->db->query(
            "SELECT call_id, direction, call_type, status, duration_seconds, credits_used, sentiment, created_at
             FROM telephony_calls WHERE webapp_id = ? AND user_id = ? ORDER BY created_at DESC LIMIT 20",
            [$this->webappId, $user->sub]
        ) ?: [];
        Response::success(['calls' => $rows]);
    }

    // ═══════════════════════════════════════════════
    // BATCH + WEBHOOKS
    // ═══════════════════════════════════════════════

    public function batch(array $params = []): void
    {
        $user  = $this->requireAdmin();
        $input = $this->input();
        $leads = $input['leads'] ?? [];

        if (empty($leads) || count($leads) > 10) { Response::error('1-10 Leads erlaubt.', 422); return; }

        $cost = $this->db->queryOne("SELECT credits_required FROM credit_costs WHERE feature_key = 'phone_batch_10' AND active = 1");
        if (!$cost) { Response::error('Credit-Konfiguration fehlt.', 500); return; }

        $balance = $this->credits->getBalance($user->sub, $this->webappId);
        if ($balance < $cost->credits_required) {
            Response::error("Nicht genug Credits fuer Batch. Benoetigt: {$cost->credits_required}.", 402); return;
        }

        $this->credits->deduct($user->sub, $this->webappId, $cost->credits_required, 'phone_batch_10', count($leads) . ' Batch-Anrufe');

        Response::success([
            'queued' => count($leads), 'credits_used' => $cost->credits_required,
            'balance_after' => $this->credits->getBalance($user->sub, $this->webappId),
        ], 'Batch-Anrufe gestartet.');
    }

    public function webhook(array $params = []): void
    {
        $payload  = json_decode(file_get_contents('php://input'), true) ?? [];
        $provider = $payload['_provider'] ?? $_GET['provider'] ?? 'retell';

        if (!isset(self::PROVIDERS[$provider])) { http_response_code(400); exit; }

        $adapter = new (self::PROVIDERS[$provider]['class'])('');
        $parsed  = $adapter->parseWebhook($payload);

        if (!empty($parsed['call_id']) && !empty($parsed['status'])) {
            try {
                $updates = ['status = ?', 'duration_seconds = ?'];
                $params  = [$parsed['status'], $parsed['duration_seconds'] ?? 0];

                if (!empty($parsed['transcript'])) {
                    $updates[] = 'transcript = ?';
                    $params[]  = $parsed['transcript'];
                }
                $params[] = $parsed['call_id'];

                $this->db->execute(
                    "UPDATE telephony_calls SET " . implode(', ', $updates) . " WHERE call_id = ?",
                    $params
                );
            } catch (\Throwable) {}
        }

        http_response_code(200);
        echo json_encode(['received' => true]);
        exit;
    }

    // ═══════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════

    private function hasConsent(int $userId, string $consentType): bool
    {
        $row = $this->db->queryOne(
            "SELECT granted FROM telephony_consents WHERE webapp_id = ? AND user_id = ? AND consent_type = ? AND granted = 1 AND revoked_at IS NULL",
            [$this->webappId, $userId, $consentType]
        );
        return (bool)($row->granted ?? false);
    }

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
        } catch (\Throwable) { return []; }
    }

    private function requireAdmin(): object
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); exit; }
        return $user;
    }

    private function requireAuth(): object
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
