<?php
/**
 * glulando.de — MemberDigistoreFridgeBridge v1.0 (23.07.2026)
 *
 * PROBLEM (Live-Test 23.07.2026):
 * Der Kuehlschrank-Check-Dispatch haengt nur am SpaceDigistoreController
 * (/api/webhooks/digistore24/space). Michael nutzt fuer ALLE internen
 * Community-Angebote aber ausschliesslich
 *   https://community.glulando.de/api/v1/webhooks/digistore24/member
 * -> der Fridge-Kauf (Produkt 688674) landete im MemberDigistoreController,
 *    der "fridge-" nicht kennt, lief bis "Unbekanntes Produkt" durch und
 *    schrieb nichts nach fridge_scan_purchases. DS24-Mail kam an, Zugang nicht.
 *
 * LOESUNG (minimal-invasiv):
 * Duenner Wrapper VOR MemberDigistoreController. Erkennt Fridge-Kaeufe
 * (product_id == platform_settings.fridge_scan_ds24_product ODER custom
 * beginnt mit "fridge-") und leitet sie an FridgeScanSalesController.
 * ALLES andere wird 1:1 an den unveraenderten MemberDigistoreController
 * durchgereicht — Kurse, Bundles, Credits, Community-Access, Refunds,
 * Dedup, Mailjet-Sync, Signatur-Pruefung bleiben voellig unangetastet.
 *
 * Damit ist der grosse MemberDigistoreController (~900 Zeilen) nicht
 * angefasst worden — kein Risiko fuer die bestehende Kauf-Auslieferung.
 *
 * Route: POST /api/v1/webhooks/digistore24/member  (routes-public.php)
 *        POST /webhooks/digistore24                (Alias)
 */
namespace Glulando\Controllers;

use Glulando\Core\Response;

class MemberDigistoreFridgeBridge
{
    public function memberWebhook(array $params = []): void
    {
        $data      = $_POST ?: [];
        $event     = (string)($data['event'] ?? '');
        $custom    = (string)($data['custom'] ?? '');
        $productId = (string)($data['product_id'] ?? '');

        $isFridge = str_starts_with($custom, 'fridge-')
            || FridgeScanSalesController::isFridgeProduct($productId);

        if ($isFridge) {
            try {
                switch ($event) {
                    case 'payment':
                    case 'subscription_payment':
                        $ok = FridgeScanSalesController::activateFromIpn($data);
                        error_log('[FridgeBridge] payment order=' . ($data['order_id'] ?? '-')
                            . ' product=' . ($productId ?: '-')
                            . ' activated=' . ($ok ? '1' : '0'));
                        break;

                    case 'refund':
                    case 'chargeback':
                        FridgeScanSalesController::refundFromIpn($data);
                        error_log('[FridgeBridge] refund order=' . ($data['order_id'] ?? '-'));
                        break;

                    default:
                        error_log('[FridgeBridge] Unbehandelter Event: ' . ($event ?: '-'));
                }
            } catch (\Throwable $e) {
                error_log('[FridgeBridge] Fehler: ' . $e->getMessage());
            }

            // Immer 200, damit DS24 den IPN nicht endlos wiederholt.
            Response::success(['message' => 'OK']);
            return;
        }

        // Kein Fridge-Kauf -> unveraendert an den bestehenden Controller.
        (new MemberDigistoreController())->memberWebhook($params);
    }
}
