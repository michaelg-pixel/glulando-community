<?php
/**
 * glulando.de — Scheduled Call Processor v1.0
 * Cron: Verarbeitet geplante Anrufe aus telephony_scheduled_calls.
 *
 * Wird vom minutely Cron aufgerufen.
 * Pro Durchlauf: max 5 Calls (Rate-Limiting).
 *
 * Flow:
 * 1. Pending Calls mit scheduled_at <= NOW() laden
 * 2. Pro Call: Consent pruefen → Provider-Adapter → createCall()
 * 3. Status updaten (completed/failed/no_consent)
 * 4. Bei Fehler: retry_count++ bis max_retries erreicht
 */

namespace Glulando\Cron;

use Glulando\Core\Database;
use Glulando\Services\TelephonyDiscoveryService;

class ScheduledCallProcessor
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        $stats = ['processed' => 0, 'called' => 0, 'failed' => 0, 'no_consent' => 0, 'no_phone' => 0];

        $calls = $this->db->query(
            "SELECT sc.*, u.first_name, u.name AS user_name
             FROM telephony_scheduled_calls sc
             JOIN users u ON sc.user_id = u.id
             WHERE sc.status = 'pending' AND sc.scheduled_at <= NOW()
             ORDER BY sc.scheduled_at ASC LIMIT 5"
        );
        if (empty($calls)) return $stats;

        foreach ($calls as $call) {
            $stats['processed']++;
            $wid = (int)$call->webapp_id;

            // 1. Telefonie konfiguriert?
            if (!TelephonyDiscoveryService::isConfigured($wid)) {
                $this->failCall($call, 'Telefonie nicht konfiguriert');
                $stats['failed']++;
                continue;
            }

            // 2. Telefonnummer vorhanden?
            $phone = trim($call->phone_number ?? '');
            if (empty($phone)) {
                $this->db->execute("UPDATE telephony_scheduled_calls SET status = 'failed', retry_count = max_retries WHERE id = ?", [$call->id]);
                $stats['no_phone']++;
                continue;
            }

            // 3. Consent pruefen (Sales/Followup/Reminder)
            $consentType = $this->mapConsentType($call->call_type);
            if ($consentType) {
                $consent = $this->db->queryOne(
                    "SELECT granted FROM telephony_consents WHERE webapp_id = ? AND user_id = ? AND consent_type = ? AND granted = 1 AND revoked_at IS NULL",
                    [$wid, $call->user_id, $consentType]
                );
                if (!$consent) {
                    $this->db->execute("UPDATE telephony_scheduled_calls SET status = 'no_consent' WHERE id = ?", [$call->id]);
                    $stats['no_consent']++;
                    // Fallback: Chat-Notification
                    $this->sendFallbackNotification($call);
                    continue;
                }
            }

            // 4. Provider-Adapter holen
            $adapter = $this->getAdapter($wid);
            if (!$adapter) {
                $this->failCall($call, 'Kein Provider-Adapter');
                $stats['failed']++;
                continue;
            }

            // 5. WebApp-Settings laden (Agent-ID, From-Number)
            $settings = $this->loadWebappSettings($wid);
            $agentId = $settings['telephony_agent_id'] ?? '';
            $fromNumber = $settings['telephony_from_number'] ?? '';
            $agentName = $settings['telephony_agent_name'] ?? 'KI-Assistent';

            if (empty($agentId)) {
                $this->failCall($call, 'Kein Agent konfiguriert');
                $stats['failed']++;
                continue;
            }

            // 6. Anruf starten
            $this->db->execute("UPDATE telephony_scheduled_calls SET status = 'calling' WHERE id = ?", [$call->id]);

            try {
                $leadName = $call->first_name ?: explode(' ', $call->user_name ?? '')[0] ?: 'Teilnehmer';
                $recording = $this->hasConsent($wid, (int)$call->user_id, 'call_recording');

                // Disclaimer voranstellen
                $disclaimer = "WICHTIG: Sage zu Beginn: 'Hallo, hier ist {$agentName}. Dies ist ein automatisierter Anruf. Dieser Anruf wird " . ($recording ? 'aufgezeichnet' : 'nicht aufgezeichnet') . ".'";
                $fullScript = $disclaimer . "\n\n" . ($call->script_prompt ?? '');

                $result = $adapter->createCall([
                    'to_number'   => $phone,
                    'from_number' => $fromNumber,
                    'agent_id'    => $agentId,
                    'lead_name'   => $leadName,
                    'agent_name'  => $agentName,
                    'context'     => $fullScript,
                    'max_duration'=> (int)($call->max_duration ?: 5),
                    'metadata'    => [
                        'webapp_id'    => $wid,
                        'user_id'      => $call->user_id,
                        'call_type'    => $call->call_type,
                        'scheduled_id' => $call->id,
                    ],
                ]);

                // 7. Call in telephony_calls loggen
                $provider = $this->platformGet('telephony_provider', 'retell');
                $callDbId = $this->db->insert(
                    "INSERT INTO telephony_calls (webapp_id, user_id, call_id, to_number, phone_from, lead_name, purpose, status, provider, direction, call_type, consent_verified, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'initiated', ?, 'outbound', ?, 1, NOW())",
                    [$wid, $call->user_id, $result['call_id'], $phone, $fromNumber, $leadName, $call->call_type, $provider, $call->call_type]
                );

                // 8. Scheduled Call als completed markieren
                $this->db->execute(
                    "UPDATE telephony_scheduled_calls SET status = 'completed', call_id = ? WHERE id = ?",
                    [$callDbId, $call->id]
                );

                $stats['called']++;
                error_log("[ScheduledCall] OK: User {$call->user_id}, Type {$call->call_type}, CallID {$result['call_id']}");

                // Rate-Limit: 2s Pause zwischen Anrufen
                usleep(2000000);

            } catch (\Throwable $e) {
                error_log("[ScheduledCall] FAIL: User {$call->user_id}: " . $e->getMessage());
                $this->failCall($call, $e->getMessage());
                $stats['failed']++;
            }
        }

        return $stats;
    }

    private function failCall(object $call, string $error): void
    {
        $retries = (int)$call->retry_count + 1;
        $maxRetries = (int)($call->max_retries ?: 2);

        if ($retries >= $maxRetries) {
            $this->db->execute("UPDATE telephony_scheduled_calls SET status = 'failed', retry_count = ? WHERE id = ?", [$retries, $call->id]);
            $this->sendFallbackNotification($call);
        } else {
            // Retry in 30 Min
            $this->db->execute(
                "UPDATE telephony_scheduled_calls SET status = 'pending', retry_count = ?, scheduled_at = DATE_ADD(NOW(), INTERVAL 30 MINUTE) WHERE id = ?",
                [$retries, $call->id]
            );
        }
    }

    private function sendFallbackNotification(object $call): void
    {
        $context = json_decode($call->context_data ?? '{}', true);
        $courseTitle = $context['course_title'] ?? '';
        $firstName = $call->first_name ?? '';

        if ($courseTitle) {
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'gc_sales_followup', ?, ?, '/dashboard', 0, NOW())",
                [$call->user_id, $call->webapp_id,
                 "\xF0\x9F\x8E\xAF Kurz nachgehakt",
                 ($firstName ? "{$firstName}, h" : "H") . "attest du noch Fragen zu \"{$courseTitle}\"?"]
            );
        }
    }

    private function mapConsentType(string $callType): ?string
    {
        return match ($callType) {
            'sales', 'webinar_followup', 'vsl_exit' => 'outbound_sales',
            'followup', 'onboarding', 'winback', 'feedback' => 'outbound_followup',
            'reminder', 'group_warmup' => 'outbound_reminder',
            'accountability' => 'outbound_accountability',
            default => null,
        };
    }

    private function hasConsent(int $wid, int $uid, string $type): bool
    {
        $r = $this->db->queryOne("SELECT granted FROM telephony_consents WHERE webapp_id = ? AND user_id = ? AND consent_type = ? AND granted = 1 AND revoked_at IS NULL", [$wid, $uid, $type]);
        return (bool)($r->granted ?? false);
    }

    private function getAdapter(int $wid): ?object
    {
        $provider = $this->platformGet('telephony_provider', '');
        $providers = ['retell' => \Glulando\Services\Adapters\RetellAdapter::class, 'vapi' => \Glulando\Services\Adapters\VapiAdapter::class, 'bland' => \Glulando\Services\Adapters\BlandAdapter::class];
        if (!isset($providers[$provider])) return null;
        $encKey = $this->platformGet('telephony_api_key_enc', '');
        if (empty($encKey)) return null;
        return new ($providers[$provider])(base64_decode($encKey));
    }

    private function loadWebappSettings(int $wid): array
    {
        $rows = $this->db->query("SELECT setting_key, setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key LIKE 'telephony_%'", [$wid]) ?: [];
        $out = []; foreach ($rows as $r) $out[$r->setting_key] = $r->setting_value; return $out;
    }

    private function platformGet(string $key, string $default = ''): string
    {
        $row = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ?", [$key]);
        return $row ? ($row->value ?? $default) : $default;
    }
}
