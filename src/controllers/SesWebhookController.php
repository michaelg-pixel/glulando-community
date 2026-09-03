<?php
/**
 * glulando.de — Amazon SES Event Webhook v1.1
 * v1.1: TopicArn wird primaer aus platform_settings gelesen
 *       (Key: ses_sns_topic_arn), ENV SES_SNS_TOPIC_ARN als Fallback.
 *
 * Endpunkt: POST /api/webhooks/ses
 * Nimmt SES-Ereignisse ueber Amazon SNS entgegen (Bounce, Complaint,
 * Delivery, Open, Click, ...) und pflegt daraus die Sperrliste.
 *
 * Sicherheit:
 *  - SNS-Signatur wird immer geprueft (SnsMessageVerifier).
 *  - TopicArn muss mit dem konfigurierten Topic uebereinstimmen. Ohne diese
 *    Pruefung koennte jemand ein eigenes SNS-Topic anlegen und korrekt
 *    signierte Fake-Events senden.
 *  - Idempotenz ueber sns_processed_messages, da SNS at-least-once liefert.
 *
 * Setup in AWS:
 *  SNS-Konsole -> Topic ses-events-glulando -> Abonnement erstellen
 *  -> Protokoll HTTPS -> Endpunkt https://glulando.de/api/webhooks/ses
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\SnsMessageVerifier;
use Glulando\Services\EmailSuppressionService;

class SesWebhookController
{
    private const MAX_BODY = 524288; // 512 KB

    public function handle(array $params = []): void
    {
        header('Content-Type: text/plain; charset=utf-8');

        $raw = file_get_contents('php://input');
        if ($raw === false || $raw === '' || strlen($raw) > self::MAX_BODY) {
            $this->respond(400, 'Bad Request');
            return;
        }

        $msg = json_decode($raw, true);
        if (!is_array($msg)) {
            $this->respond(400, 'Invalid JSON');
            return;
        }

        // ── Signatur ──────────────────────────────────────────────
        try {
            (new SnsMessageVerifier())->verify($msg);
        } catch (\Throwable $e) {
            $this->log('verify_failed', $e->getMessage());
            $this->respond(403, 'Forbidden');
            return;
        }

        // ── Topic-Whitelist ───────────────────────────────────────
        $topicArn = (string)($msg['TopicArn'] ?? '');
        if (!$this->topicAllowed($topicArn)) {
            $this->log('topic_rejected', $topicArn);
            $this->respond(403, 'Forbidden');
            return;
        }

        $type = (string)($msg['Type'] ?? '');

        // ── Abo-Bestaetigung ──────────────────────────────────────
        if ($type === 'SubscriptionConfirmation') {
            $ok = (new SnsMessageVerifier())->confirmSubscription((string)($msg['SubscribeURL'] ?? ''));
            $this->log('subscription_confirm', $ok ? 'ok' : 'failed');
            $this->respond($ok ? 200 : 500, $ok ? 'Confirmed' : 'Confirm failed');
            return;
        }

        if ($type === 'UnsubscribeConfirmation') {
            $this->log('unsubscribe_confirm', $topicArn);
            $this->respond(200, 'OK');
            return;
        }

        // ── Nutzlast ──────────────────────────────────────────────
        $snsMessageId = (string)($msg['MessageId'] ?? '');
        $event = json_decode((string)($msg['Message'] ?? ''), true);

        if (!is_array($event) || $snsMessageId === '') {
            $this->log('payload_invalid', 'Message nicht dekodierbar');
            $this->respond(200, 'Ignored'); // kein Retry, der Payload wird nie besser
            return;
        }

        $db = Database::getInstance();

        // Idempotenz: schon verarbeitet?
        $inserted = $db->execute(
            "INSERT IGNORE INTO sns_processed_messages (message_id, received_at) VALUES (?, NOW())",
            [mb_substr($snsMessageId, 0, 100)]
        );
        if ($inserted === 0) {
            $this->respond(200, 'Duplicate');
            return;
        }

        try {
            $this->handleEvent($event);
        } catch (\Throwable $e) {
            // Sperre loesen, damit SNS erneut zustellen kann
            $db->execute("DELETE FROM sns_processed_messages WHERE message_id = ?", [$snsMessageId]);
            $this->log('event_error', $e->getMessage());
            $this->respond(500, 'Error');
            return;
        }

        $this->respond(200, 'OK');
    }

    // ══════════════════════════════════════════════════════════════

    private function handleEvent(array $event): void
    {
        // Event Publishing nutzt "eventType", Identity-Notifications "notificationType"
        $eventType = (string)($event['eventType'] ?? $event['notificationType'] ?? '');
        if ($eventType === '') {
            return;
        }

        $mail      = is_array($event['mail'] ?? null) ? $event['mail'] : [];
        $messageId = (string)($mail['messageId'] ?? '');
        $supp      = new EmailSuppressionService();

        foreach ($this->recipients($event, $eventType, $mail) as $email) {
            switch ($eventType) {
                case 'Bounce':
                    $bounce  = is_array($event['bounce'] ?? null) ? $event['bounce'] : [];
                    $subType = (string)($bounce['bounceSubType'] ?? '');
                    if (($bounce['bounceType'] ?? '') === 'Permanent') {
                        $supp->suppress($email, 'bounce', 'ses', 'Permanent/' . $subType);
                    } else {
                        $supp->countSoftBounce($email, 'Transient/' . $subType);
                    }
                    break;

                case 'Complaint':
                    $complaint = is_array($event['complaint'] ?? null) ? $event['complaint'] : [];
                    $supp->suppress(
                        $email,
                        'complaint',
                        'ses',
                        (string)($complaint['complaintFeedbackType'] ?? 'unknown')
                    );
                    break;

                case 'Delivery':
                    $supp->resetSoftBounce($email);
                    break;

                case 'Subscription':
                    // One-Click-Abmeldung ueber List-Unsubscribe.
                    // Scope 'marketing': transaktionale Mails bleiben erlaubt.
                    $supp->suppress($email, 'unsubscribe', 'ses', 'List-Unsubscribe', 'marketing');
                    break;

                // Send, Reject, RenderingFailure, DeliveryDelay, Open, Click:
                // nur protokollieren. DeliveryDelay ist bei T-Online und GMX
                // Alltag und darf nicht zur Sperre fuehren.
            }

            $supp->logEvent($eventType, $email, $messageId, $event);
        }
    }

    /**
     * Empfaengeradressen je Eventtyp. Bounce und Complaint liefern eigene
     * Listen, alles andere faellt auf mail.destination zurueck.
     *
     * @return string[]
     */
    private function recipients(array $event, string $eventType, array $mail): array
    {
        $out = [];

        if ($eventType === 'Bounce' && is_array($event['bounce']['bouncedRecipients'] ?? null)) {
            foreach ($event['bounce']['bouncedRecipients'] as $r) {
                if (!empty($r['emailAddress'])) {
                    $out[] = (string)$r['emailAddress'];
                }
            }
        } elseif ($eventType === 'Complaint' && is_array($event['complaint']['complainedRecipients'] ?? null)) {
            foreach ($event['complaint']['complainedRecipients'] as $r) {
                if (!empty($r['emailAddress'])) {
                    $out[] = (string)$r['emailAddress'];
                }
            }
        }

        if ($out === [] && is_array($mail['destination'] ?? null)) {
            foreach ($mail['destination'] as $d) {
                $out[] = (string)$d;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * TopicArn muss exakt dem konfigurierten Topic entsprechen.
     * Quelle: platform_settings.ses_sns_topic_arn, sonst ENV SES_SNS_TOPIC_ARN.
     */
    private function topicAllowed(string $arn): bool
    {
        if ($arn === '' || !preg_match('/^arn:aws(-cn|-us-gov)?:sns:[a-z0-9\-]+:\d{12}:[\w\-]+$/', $arn)) {
            return false;
        }

        $configured = '';
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT `value` FROM platform_settings WHERE `key` = 'ses_sns_topic_arn' LIMIT 1"
            );
            if ($row && !empty($row->value)) {
                $configured = trim((string)$row->value);
            }
        } catch (\Throwable $e) {
            $this->log('topic_lookup_failed', $e->getMessage());
        }

        if ($configured === '') {
            $configured = trim((string)getenv('SES_SNS_TOPIC_ARN'));
        }

        if ($configured === '') {
            $this->log('topic_unconfigured', 'ses_sns_topic_arn fehlt in platform_settings und .env');
            return false;
        }

        return hash_equals($configured, $arn);
    }

    private function respond(int $code, string $body): void
    {
        http_response_code($code);
        echo $body;
    }

    private function log(string $type, string $note): void
    {
        $line = sprintf("%s [ses-webhook] %s | %s\n", date('Y-m-d H:i:s'), $type, $note);
        @file_put_contents(__DIR__ . '/../../storage/logs/ses-webhook.log', $line, FILE_APPEND | LOCK_EX);
    }
}
