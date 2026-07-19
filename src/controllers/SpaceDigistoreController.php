<?php
/**
 * glulando.de — SpaceDigistoreController v1.2
 * v1.2: + Kuehlschrank-Check-Kaeufe — custom "fridge-..." wird an
 *       FridgeScanSalesController dispatcht (activateFromIpn / refundFromIpn).
 *       product_id-Fallback ebenfalls ergaenzt. Spaces/Tools unveraendert.
 * v1.1: + Tool-Kaeufe — custom "tool-{id}-..." wird an ToolSalesController
 *       dispatcht (activateFromIpn / refundFromIpn). Spaces unveraendert.
 * v1.0: DS24-IPN-Empfaenger fuer kostenpflichtige Community-Spaces.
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

        // custom-Praefix bestimmt den Kauf-Typ
        $custom   = (string)($data['custom'] ?? '');
        $isTool   = str_starts_with($custom, 'tool-');
        $isFridge = str_starts_with($custom, 'fridge-');

        $svc = new SpacePaymentService();

        try {
            switch ($event) {
                case 'payment':
                case 'subscription_payment':
                    if ($isFridge) {
                        $ok = FridgeScanSalesController::activateFromIpn($data);
                        error_log('[FridgeDS24] payment order=' . ($data['order_id'] ?? '-')
                            . ' activated=' . ($ok ? '1' : '0'));
                        break;
                    }
                    if ($isTool) {
                        $ok = ToolSalesController::activateFromIpn($data);
                        error_log('[ToolDS24] payment order=' . ($data['order_id'] ?? '-')
                            . ' activated=' . ($ok ? '1' : '0'));
                        break;
                    }
                    $ok = $svc->activateFromDs24($data);
                    // Fallback: kein Space gefunden, aber product_id passt zu Tool oder Fridge
                    if (!$ok && !empty($data['product_id'])) {
                        $ok = ToolSalesController::activateFromIpn($data);
                        if ($ok) { error_log('[ToolDS24] payment via product_id-Fallback order=' . ($data['order_id'] ?? '-')); break; }
                        $ok = FridgeScanSalesController::activateFromIpn($data);
                        if ($ok) { error_log('[FridgeDS24] payment via product_id-Fallback order=' . ($data['order_id'] ?? '-')); break; }
                    }
                    error_log('[SpaceDS24] payment event order=' . ($data['order_id'] ?? '-')
                        . ' product=' . ($data['product_id'] ?? '-')
                        . ' activated=' . ($ok ? '1' : '0'));
                    break;

                case 'refund':
                case 'chargeback':
                    if ($isFridge) { FridgeScanSalesController::refundFromIpn($data); break; }
                    if ($isTool)   { ToolSalesController::refundFromIpn($data); break; }
                    $svc->cancelFromDs24Refund($data);
                    ToolSalesController::refundFromIpn($data);       // Order-ID-basiert, no-op falls kein Tool
                    FridgeScanSalesController::refundFromIpn($data); // Order-ID-basiert, no-op falls kein Fridge
                    break;

                case 'rebilling_cancelled':
                case 'subscription_cancelled':
                    if (!$isTool && !$isFridge) { $svc->cancelFromDs24Subscription($data); }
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
