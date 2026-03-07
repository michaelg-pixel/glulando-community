<?php
/**
 * glulando.de — LexofficeService v2.0
 * Zwei Belege pro Stripe-Payout:
 *   1. Gutschrift (Provisionseinnahmen)
 *   2. Eingangsbeleg (Stripe-Gebühren als sonstige Ausgabe)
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
     * Beide Belege für einen Stripe-Payout erstellen:
     * 1. Gutschrift über Provisionen (Einnahme)
     * 2. Eingangsbeleg über Stripe-Gebühren (Ausgabe)
     *
     * @return array|null ['credit_note_id' => ..., 'expense_id' => ..., 'status' => ...]
     */
    public function createPayoutVouchers(array $payout): ?array
    {
        $arrivalDate = $payout['arrival_date'] ?? date('Y-m-d');
        $dateFormatted = $arrivalDate . 'T00:00:00.000+01:00';
        $payoutId = $payout['stripe_payout_id'];
        $netEur = round($payout['net_cents'] / 100, 2);
        $feeEur = round($payout['fee_cents'] / 100, 2);
        $grossEur = round($payout['amount_cents'] / 100, 2);

        $result = ['status' => 'partial'];

        // ── 1. Gutschrift: Provisionseinnahmen ──
        if ($grossEur > 0) {
            $creditNote = $this->createCreditNote($dateFormatted, $payoutId, $grossEur);
            if ($creditNote) {
                $result['credit_note_id'] = $creditNote;
            } else {
                $result['credit_note_error'] = true;
            }
        }

        // ── 2. Eingangsbeleg: Stripe-Gebühren (sonstige Ausgabe) ──
        if ($feeEur > 0) {
            $expense = $this->createFeeExpense($dateFormatted, $payoutId, $feeEur);
            if ($expense) {
                $result['expense_id'] = $expense;
            } else {
                $result['expense_error'] = true;
            }
        }

        // Status bestimmen
        $hasCredit = isset($result['credit_note_id']);
        $hasExpense = isset($result['expense_id']);
        $needsCredit = $grossEur > 0;
        $needsExpense = $feeEur > 0;

        if (($hasCredit || !$needsCredit) && ($hasExpense || !$needsExpense)) {
            $result['status'] = 'created';
        }

        if (!$hasCredit && !$hasExpense) {
            error_log("LexofficeService: Beide Belege fehlgeschlagen für {$payoutId}");
            return null;
        }

        return $result;
    }

    /**
     * Gutschrift über Provisionseinnahmen
     */
    private function createCreditNote(string $date, string $payoutId, float $amount): ?string
    {
        $data = [
            'voucherDate' => $date,
            'address' => $this->stripeAddress(),
            'lineItems' => [[
                'type' => 'custom',
                'name' => 'Provisionseinnahmen — Credit-Verkäufe',
                'description' => "Stripe Payout {$payoutId}",
                'quantity' => 1,
                'unitName' => 'Pauschal',
                'unitPrice' => [
                    'currency' => 'EUR',
                    'netAmount' => $amount,
                    'taxRatePercentage' => 0,
                ],
            ]],
            'totalPrice' => ['currency' => 'EUR'],
            'taxConditions' => ['taxType' => 'net'],
            'remark' => "Stripe Payout {$payoutId} — Provisionseinnahmen",
        ];

        $response = $this->post('/credit-notes', $data);

        if (isset($response['id'])) {
            return $response['id'];
        }

        error_log("LexofficeService: Gutschrift fehlgeschlagen — " . json_encode($response));
        return null;
    }

    /**
     * Eingangsbeleg über Stripe-Gebühren (sonstige Ausgabe)
     */
    private function createFeeExpense(string $date, string $payoutId, float $feeAmount): ?string
    {
        $data = [
            'voucherDate' => $date,
            'address' => $this->stripeAddress(),
            'lineItems' => [[
                'type' => 'custom',
                'name' => 'Stripe Transaktionsgebühren',
                'description' => "Gebühren für Payout {$payoutId}",
                'quantity' => 1,
                'unitName' => 'Pauschal',
                'unitPrice' => [
                    'currency' => 'EUR',
                    'netAmount' => $feeAmount,
                    'taxRatePercentage' => 0,
                ],
            ]],
            'totalPrice' => ['currency' => 'EUR'],
            'taxConditions' => [
                'taxType' => 'vatfree',
                'taxSubType' => 'reverseCharge',
            ],
            'remark' => "Stripe Gebühren {$payoutId} — sonstige Ausgabe",
        ];

        $response = $this->post('/vouchers', $data);

        if (isset($response['id'])) {
            return $response['id'];
        }

        error_log("LexofficeService: Gebühren-Beleg fehlgeschlagen — " . json_encode($response));
        return null;
    }

    /**
     * Stripe-Adresse (Irland, EU Reverse Charge)
     */
    private function stripeAddress(): array
    {
        return [
            'name' => 'Stripe Technology Europe Ltd.',
            'street' => 'The One Building, 1 Grand Canal Street Lower',
            'city' => 'Dublin 2',
            'zip' => 'D02 H210',
            'countryCode' => 'IE',
        ];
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
