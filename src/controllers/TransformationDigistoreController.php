<?php
/**
 * glulando.de - Transformation Digistore24 Webhook v1.0 (27.07.2026)
 *
 * Eigener IPN-Endpunkt AUSSCHLIESSLICH fuer die Transformations-Programme
 * (Bundle + Laufzeit + Stufe + VIP-Space).
 *
 * WARUM EIGENER ENDPUNKT?
 * Der allgemeine Member-Webhook (MemberDigistoreController v5.2) prueft in
 * dieser Reihenfolge: Einzelkurs -> digistore_product_mappings -> Bundle.
 * Sobald ein Mapping-Eintrag zur Produkt-ID existiert, wird die Bundle-
 * Pruefung uebersprungen -> die Kaeuferin bekaeme Account und Stufe, aber
 * KEINEN Kurs. Genau diese Kombination brauchen wir aber (Bundle + Mapping).
 * Statt den 950-Zeilen-Controller umzubauen (dort haengt der komplette
 * laufende Verkauf dran), bekommen nur die Transformations-Produkte eine
 * eigene IPN-URL. Alle bestehenden Produkte bleiben voellig unberuehrt.
 *
 * Die eigentliche Arbeit macht CoursePaymentService (v1.5):
 *   Bundle aufloesen -> User anlegen/finden -> Enrollments -> Login-Token
 *   -> Zugangs-Mail, danach TransformationAccessService (Stufe, Laufzeit,
 *   Kursbefristung, VIP-Space).
 *
 * DS24-Einstellung pro Produkt:
 *   IPN-URL: https://glulando.de/api/webhooks/digistore24/transformation
 *
 * Antwortet IMMER mit HTTP 200, damit der DS24-Verbindungstest gruen ist.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CoursePaymentService;
use Glulando\Services\EncryptionService;

class TransformationDigistoreController
{
    /** Master-Webapp - Quelle der IPN-Passphrase. */
    private const WEBAPP_ID = 1;

    public function webhook(array $params = []): void
    {
        $data  = $_POST ?: [];
        $event = (string)($data['event'] ?? '');

        // Verbindungstest / leeres IPN -> sofort 200
        if ($event === '') {
            error_log('[TransformDS24] Verbindungstest oder leeres IPN empfangen.');
            Response::success(['message' => 'OK']);
            return;
        }

        if (!$this->verifyIpn($data)) {
            error_log('[TransformDS24] Ungueltige IPN-Signatur - verworfen.');
            Response::error('Ungueltige Signatur.', 403);
            return;
        }

        $orderId   = (string)($data['order_id'] ?? '');
        $productId = (string)($data['product_id'] ?? '');
        $email     = (string)($data['email'] ?? '');

        error_log("[TransformDS24] Event: {$event}, Product: {$productId}, Order: {$orderId}, Email: {$email}");

        // Dedup: DS24 sendet IPNs bei Fehlern erneut.
        // audit_log.old_value ist eine JSON-Spalte -> Key JSON-kodieren und
        // ueber den entquoteten Skalar vergleichen (sonst MySQL 3140).
        $dedupKey = "{$event}:{$orderId}:{$productId}";
        $db = Database::getInstance();
        if ($orderId !== '') {
            $dup = $db->queryOne(
                "SELECT id FROM audit_log
                 WHERE action = 'transformation_ds24_ipn' AND old_value->>'$' = ? LIMIT 1",
                [$dedupKey]
            );
            if ($dup) {
                error_log("[TransformDS24] Bereits verarbeitet: {$dedupKey}");
                Response::success(['message' => 'Already processed']);
                return;
            }
        }

        try {
            $svc = new CoursePaymentService();

            switch ($event) {
                case 'payment':
                case 'subscription_payment':
                    $ok = $svc->activateFromDs24($data);
                    error_log('[TransformDS24] payment order=' . ($orderId ?: '-')
                        . ' aktiviert=' . ($ok ? '1' : '0'));
                    if (!$ok) {
                        error_log("[TransformDS24] WARN: Produkt {$productId} passt zu keinem "
                            . 'Kurs und keinem aktiven Bundle. Bundle angelegt und aktiv?');
                    }
                    break;

                case 'refund':
                case 'chargeback':
                    $svc->cancelFromDs24Refund($data);
                    error_log('[TransformDS24] refund order=' . ($orderId ?: '-'));
                    break;

                default:
                    error_log("[TransformDS24] Unbehandelter Event: {$event}");
            }
        } catch (\Throwable $e) {
            // Niemals 500 an DS24 - sonst wiederholt es die IPN endlos.
            error_log('[TransformDS24] Fehler: ' . $e->getMessage());
        }

        if ($orderId !== '') {
            try {
                $db->insert(
                    "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address)
                     VALUES (0, 'transformation_ds24_ipn', 'order', ?, ?, ?, ?)",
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
                error_log('[TransformDS24] Audit-Log Fehler: ' . $e->getMessage());
            }
        }

        Response::success(['message' => 'OK']);
    }

    /**
     * SHA-Signaturpruefung - identisches Verfahren wie im Member-Webhook.
     * Ohne konfigurierte Passphrase wird durchgelassen (mit Warnung), damit
     * der DS24-Verbindungstest nicht blockiert.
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
            error_log('[TransformDS24] IPN-Lookup Fehler: ' . $e->getMessage());
        }

        if ($ipnPassword === '') {
            $ipnPassword = getenv('DIGISTORE_IPN_PASSWORD') ?: '';
        }

        if ($ipnPassword === '') {
            error_log('[TransformDS24] WARN: Keine IPN-Passphrase konfiguriert - Signatur nicht geprueft.');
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
