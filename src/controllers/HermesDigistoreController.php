<?php
/**
 * glulando.de — HermesDigistoreController v1.0 (25.08.2026)
 *
 * Eigener IPN-Endpunkt AUSSCHLIESSLICH fuer das Hermes-Abo (49,90 EUR/Monat).
 *
 * WARUM EIGENER ENDPUNKT: Der Member-Webhook und der Feature-Webhook arbeiten
 * mit `feature_purchases`, also webapp- und tenantbezogen. Hermes ist aber ein
 * Abo je NUTZER, das auf dessen eigenen Autoresponder-Mandanten wirkt. Eine
 * eigene IPN-URL loest das, ohne einen der bestehenden Verkaufswege
 * anzufassen — dort haengt der laufende Umsatz dran.
 *
 * DS24-Einstellung beim Hermes-Produkt:
 *   IPN-URL: https://glulando.de/api/webhooks/digistore24/hermes
 *
 * Antwortet IMMER mit HTTP 200 (ausser bei falscher Signatur), damit der
 * DS24-Verbindungstest gruen ist und DS24 keine Endlos-Wiederholung startet.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AutoresponderAccountService;
use Glulando\Services\EncryptionService;

class HermesDigistoreController
{
    /** Master-Webapp — Quelle der IPN-Passphrase. */
    private const WEBAPP_ID = 1;

    public function webhook(array $params = []): void
    {
        $data  = $_POST ?: [];
        $event = (string)($data['event'] ?? '');

        // Verbindungstest / leeres IPN -> sofort 200
        if ($event === '') {
            error_log('[HermesDS24] Verbindungstest oder leeres IPN empfangen.');
            Response::success(['message' => 'OK']);
            return;
        }

        if (!$this->verifyIpn($data)) {
            error_log('[HermesDS24] Ungueltige IPN-Signatur - verworfen.');
            Response::error('Ungueltige Signatur.', 403);
            return;
        }

        $orderId   = (string)($data['order_id'] ?? '');
        $productId = (string)($data['product_id'] ?? '');
        $email     = (string)($data['email'] ?? '');
        $nextPay   = (string)($data['next_payment_at'] ?? '');

        error_log("[HermesDS24] Event: {$event}, Order: {$orderId}, Email: {$email}");

        // Dedup — DS24 wiederholt IPNs bei Fehlern.
        $dedupKey = "{$event}:{$orderId}:{$productId}";
        $db = Database::getInstance();
        if ($orderId !== '') {
            try {
                $dup = $db->queryOne(
                    "SELECT id FROM audit_log
                     WHERE action = 'hermes_ds24_ipn' AND old_value->>'$' = ? LIMIT 1",
                    [$dedupKey]
                );
                if ($dup) {
                    error_log("[HermesDS24] Bereits verarbeitet: {$dedupKey}");
                    Response::success(['message' => 'Already processed']);
                    return;
                }
            } catch (\Throwable $e) {
                error_log('[HermesDS24] Dedup-Pruefung fehlgeschlagen: ' . $e->getMessage());
            }
        }

        try {
            $userId = $this->userIdFor($email);

            if ($userId <= 0) {
                // Kein Konto zur Kaeufer-Adresse. Bewusst KEIN Fehler an DS24:
                // die Zahlung ist erfolgt, das Problem liegt bei der Zuordnung.
                // Der Fall wird protokolliert und von Hand nachgezogen.
                error_log("[HermesDS24] WARN: Kein Nutzer zu {$email} - Zuordnung offen.");
            } else {
                switch ($event) {
                    case 'payment':
                    case 'subscription_payment':
                        AutoresponderAccountService::hermesActivate(
                            $userId,
                            $nextPay !== '' ? $nextPay : null,
                            $orderId !== '' ? $orderId : null
                        );
                        error_log("[HermesDS24] Hermes aktiv fuer user={$userId} bis " . ($nextPay ?: '+1 Monat'));
                        break;

                    case 'refund':
                    case 'chargeback':
                    case 'last_paid_day':
                        AutoresponderAccountService::hermesStop($userId);
                        error_log("[HermesDS24] Hermes beendet fuer user={$userId} ({$event})");
                        break;

                    case 'rebill_cancelled':
                    case 'subscription_cancelled':
                        // Kuendigung heisst NICHT sofortiges Ende. Die bereits
                        // bezahlte Laufzeit bleibt bestehen; abgeschaltet wird
                        // erst bei 'last_paid_day'.
                        error_log("[HermesDS24] Kuendigung vermerkt, Laufzeit laeuft weiter (user={$userId})");
                        break;

                    default:
                        error_log("[HermesDS24] Unbehandelter Event: {$event}");
                }
            }
        } catch (\Throwable $e) {
            // Niemals 500 an DS24 - sonst wiederholt es die IPN endlos.
            error_log('[HermesDS24] Fehler: ' . $e->getMessage());
        }

        if ($orderId !== '') {
            try {
                $db->insert(
                    "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address)
                     VALUES (0, 'hermes_ds24_ipn', 'order', ?, ?, ?, ?)",
                    [
                        self::WEBAPP_ID,
                        json_encode($dedupKey),
                        json_encode([
                            'event'      => $event,
                            'product_id' => $productId,
                            'email'      => $email,
                            'order_id'   => $orderId,
                        ]),
                        $_SERVER['REMOTE_ADDR'] ?? '',
                    ]
                );
            } catch (\Throwable $e) {
                error_log('[HermesDS24] Audit-Log Fehler: ' . $e->getMessage());
            }
        }

        Response::success(['message' => 'OK']);
    }

    /** Kaeufer-Adresse zu einer user_id aufloesen. */
    private function userIdFor(string $email): int
    {
        $email = mb_strtolower(trim($email));
        if ($email === '') return 0;
        try {
            $u = Database::getInstance()->queryOne(
                "SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1",
                [$email]
            );
            return $u ? (int)$u->id : 0;
        } catch (\Throwable $e) {
            error_log('[HermesDS24] userIdFor: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * SHA-Signaturpruefung — identisches Verfahren wie im Member- und
     * Transformations-Webhook. Ohne konfigurierte Passphrase wird
     * durchgelassen (mit Warnung), damit der DS24-Verbindungstest nicht
     * blockiert.
     */
    private function verifyIpn(array $data): bool
    {
        $ipnPassword = '';

        try {
            $row = Database::getInstance()->queryOne(
                "SELECT digistore_ipn_password FROM webapp_api_configs WHERE webapp_id = ?",
                [self::WEBAPP_ID]
            );
            if ($row && !empty($row->digistore_ipn_password)) {
                $decrypted = EncryptionService::getInstance()->decryptSafe($row->digistore_ipn_password);
                if (!empty($decrypted)) $ipnPassword = $decrypted;
            }
        } catch (\Throwable $e) {
            error_log('[HermesDS24] IPN-Lookup Fehler: ' . $e->getMessage());
        }

        if ($ipnPassword === '') {
            $ipnPassword = getenv('DIGISTORE_IPN_PASSWORD') ?: '';
        }

        if ($ipnPassword === '') {
            error_log('[HermesDS24] WARN: Keine IPN-Passphrase konfiguriert - Signatur nicht geprueft.');
            return true;
        }

        $shaSign = (string)($data['sha_sign'] ?? '');
        unset($data['sha_sign']);
        ksort($data);

        $signString = '';
        foreach ($data as $key => $value) {
            if ($value !== '') $signString .= strtoupper($key) . '=' . $value . $ipnPassword;
        }

        return hash_equals(strtoupper(sha1($signString)), strtoupper($shaSign));
    }
}
