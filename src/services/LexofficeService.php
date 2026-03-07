<?php
/**
 * glulando.de — LexofficeService v1.0
 * Erstellt Belege in lexoffice bei Stripe-Auszahlungen.
 * API-Docs: https://developers.lexoffice.io/docs/
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LexofficeService
{
    private string $apiKey;
    private string $baseUrl = 'https://api.lexoffice.io/v1';

    public function __construct()
    {
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'lexoffice_api_key'");
        $this->apiKey = $row->value ?? (getenv('LEXOFFICE_API_KEY') ?: '');
    }

    public function isConfigured(): bool
    {
        return !empty($this->apiKey);
    }

    /**
     * Eigenbeleg für Stripe-Auszahlung erstellen
     */
    public function createPayoutVoucher(array $payout): ?array
    {
        $amountNet = round($payout['net_cents'] / 100, 2);
        $amountGross = round($payout['amount_cents'] / 100, 2);
        $fees = round($payout['fee_cents'] / 100, 2);
        $arrivalDate = $payout['arrival_date'] ?? date('Y-m-d');

        // Eigenbeleg (voucher) mit Kategorie "Erlöse"
        $voucherData = [
            'type' => 'salesinvoice',
            'voucherDate' => $arrivalDate . 'T00:00:00.000+01:00',
            'address' => [
                'name' => 'Stripe Technology Europe Ltd.',
                'street' => 'The One Building, 1 Grand Canal Street Lower',
                'city' => 'Dublin 2',
                'zip' => 'D02 H210',
                'countryCode' => 'IE',
            ],
            'lineItems' => [
                [
                    'type' => 'custom',
                    'name' => 'Stripe Payout — Credit-Verkäufe',
                    'description' => "Auszahlung {$payout['stripe_payout_id']} | Brutto: €" . number_format($amountGross, 2, ',', '.') . " | Gebühren: €" . number_format($fees, 2, ',', '.'),
                    'quantity' => 1,
                    'unitName' => 'Stück',
                    'unitPrice' => [
                        'currency' => 'EUR',
                        'netAmount' => $amountNet,
                        'taxRatePercentage' => 19,
                    ],
                ],
            ],
            'totalPrice' => [
                'currency' => 'EUR',
            ],
            'taxConditions' => [
                'taxType' => 'net',
            ],
            'remark' => "Automatisch erstellt — Stripe Payout {$payout['stripe_payout_id']}",
        ];

        $result = $this->post('/vouchers', $voucherData);

        if (isset($result['id'])) {
            return ['voucher_id' => $result['id'], 'status' => 'created'];
        }

        error_log("LexofficeService: Beleg-Fehler — " . json_encode($result));
        return null;
    }

    /**
     * Beleg-PDF abrufen (Render-URL)
     */
    public function getVoucherPdf(string $voucherId): ?string
    {
        $result = $this->get("/vouchers/{$voucherId}/document");
        return $result['documentFileId'] ?? null;
    }

    /**
     * Beleg-Status prüfen
     */
    public function getVoucher(string $voucherId): ?array
    {
        $result = $this->get("/vouchers/{$voucherId}");
        return isset($result['id']) ? $result : null;
    }

    // ─── HTTP ───

    private function post(string $endpoint, array $data): array
    {
        return $this->request('POST', $endpoint, $data);
    }

    private function get(string $endpoint): array
    {
        return $this->request('GET', $endpoint);
    }

    private function request(string $method, string $endpoint, array $data = []): array
    {
        $ch = curl_init($this->baseUrl . $endpoint);
        $headers = [
            "Authorization: Bearer {$this->apiKey}",
            'Accept: application/json',
            'Content-Type: application/json',
        ];

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ];

        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode($data);
        }

        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) {
            error_log("LexofficeService cURL: {$err}");
            return ['error' => $err];
        }

        $decoded = json_decode($body, true) ?? [];

        if ($code >= 400) {
            error_log("LexofficeService HTTP {$code}: {$body}");
            $decoded['_http_code'] = $code;
        }

        return $decoded;
    }
}
