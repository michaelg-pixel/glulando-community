<?php
/**
 * glulando.de — SpaceDigistoreController v1.0
 * DS24-IPN-Empfaenger fuer kostenpflichtige Community-Spaces.
 *
 * Verbindet den DS24-Webhook mit dem bereits vorhandenen SpacePaymentService.
 * Aufloesung des Kaufs erfolgt ueber das custom-Feld
 *   (space-{id}-user-{uid}-webapp-{wid}, gesetzt vom SpaceCheckoutController)
 * bzw. als Fallback ueber product_id + email — daher KEIN webapp_id-Kontext
 * noetig (IPN trifft die Hauptdomain glulando.de).
 *
 * Routen (siehe routes-space-webhook.php):
 *   POST /api/webhooks/digistore
 *   POST /webhooks/digistore  (alias)
 *
 * Antwortet IMMER mit HTTP 200, damit der DS24-Verbindungstest gruen ist.
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\SpacePaymentService;

class SpaceDigistoreController
{
    public function webhook(array $params = []): void
    {
        $data  = $_POST ?: [];
        $event = (string)($data['event'] ?? '');

        // DS24-Verbindungstest / leeres IPN -> sofort 200
        if ($event === '') {
            error_log('[SpaceDS24] Verbindungstest oder leeres IPN empfangen.');
            Response::success(['message' => 'OK']);
            return;
        }

        $svc = new SpacePaymentService();

        try {
            switch ($event) {
                case 'payment':
                case 'subscription_payment':
                    $ok = $svc->activateFromDs24($data);
                    error_log('[SpaceDS24] payment event order=' . ($data['order_id'] ?? '-')
                        . ' product=' . ($data['product_id'] ?? '-')
                        . ' activated=' . ($ok ? '1' : '0'));
                    break;

                case 'refund':
                case 'chargeback':
                    $svc->cancelFromDs24Refund($data);
                    break;

                case 'rebilling_cancelled':
                case 'subscription_cancelled':
                    $svc->cancelFromDs24Subscription($data);
                    break;

                default:
                    error_log('[SpaceDS24] Unbehandelter Event: ' . $event);
            }
        } catch (\Throwable $e) {
            error_log('[SpaceDS24] Fehler: ' . $e->getMessage());
        }

        Response::success(['message' => 'OK']);
    }
}
