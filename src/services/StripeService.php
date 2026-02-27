<?php
/**
 * glulando.de — Stripe Service
 * Block 5: Stripe Checkout Integration (ohne SDK, pure API).
 *
 * Stripe SDK brauchen wir nicht — die API ist simpel genug.
 * Nur 2 Funktionen: Checkout Session erstellen + Webhook verifizieren.
 */

namespace Glulando\Services;

class StripeService
{
    private string $secretKey;
    private string $webhookSecret;
    private string $baseUrl = 'https://api.stripe.com/v1';

    public function __construct()
    {
        $this->secretKey = getenv('STRIPE_SECRET_KEY') ?: '';
        $this->webhookSecret = getenv('STRIPE_WEBHOOK_SECRET') ?: '';
    }

    /**
     * Ist Stripe konfiguriert?
     */
    public function isConfigured(): bool
    {
        return !empty($this->secretKey);
    }

    /**
     * Stripe Checkout Session erstellen.
     *
     * @param array $package  Credit-Paket aus DB
     * @param int   $userId   User-ID für Metadata
     * @param int   $webappId WebApp-ID für Metadata
     * @param string $successUrl Redirect nach Zahlung
     * @param string $cancelUrl  Redirect bei Abbruch
     * @return array{session_id: string, checkout_url: string}
     */
    public function createCheckoutSession(array $package, int $userId, int $webappId, string $successUrl, string $cancelUrl): array
    {
        $data = [
            'mode'                => 'payment',
            'success_url'         => $successUrl,
            'cancel_url'          => $cancelUrl,
            'currency'            => 'eur',
            'customer_creation'   => 'always',
            'line_items[0][quantity]'            => 1,
            'line_items[0][price_data][currency]' => 'eur',
            'line_items[0][price_data][unit_amount]' => (int) ($package['price_eur'] * 100), // Cent
            'line_items[0][price_data][product_data][name]' => "{$package['credits']} Credits — {$package['name']}",
            'line_items[0][price_data][product_data][description]' => "{$package['credits']} Credits für dein glulando-Konto",
            'metadata[user_id]'   => $userId,
            'metadata[webapp_id]' => $webappId,
            'metadata[package_id]' => $package['id'],
            'metadata[credits]'   => $package['credits'],
        ];

        // Falls Stripe Price ID hinterlegt, diese nutzen statt price_data
        if (!empty($package['stripe_price_id'])) {
            $data = [
                'mode'                     => 'payment',
                'success_url'              => $successUrl,
                'cancel_url'               => $cancelUrl,
                'customer_creation'        => 'always',
                'line_items[0][price]'     => $package['stripe_price_id'],
                'line_items[0][quantity]'   => 1,
                'metadata[user_id]'        => $userId,
                'metadata[webapp_id]'      => $webappId,
                'metadata[package_id]'     => $package['id'],
                'metadata[credits]'        => $package['credits'],
            ];
        }

        $response = $this->post('/checkout/sessions', $data);

        if (!isset($response['id'])) {
            $error = $response['error']['message'] ?? 'Unbekannter Stripe-Fehler';
            throw new \RuntimeException("Stripe Checkout Fehler: {$error}");
        }

        return [
            'session_id'   => $response['id'],
            'checkout_url' => $response['url'],
        ];
    }

    /**
     * Stripe Webhook Signature verifizieren.
     *
     * @param string $payload    Raw Request Body
     * @param string $sigHeader  Stripe-Signature Header
     * @return array|null        Parsed Event oder null bei ungültiger Signatur
     */
    public function verifyWebhook(string $payload, string $sigHeader): ?array
    {
        if (empty($this->webhookSecret)) {
            error_log('StripeService: STRIPE_WEBHOOK_SECRET nicht konfiguriert');
            return null;
        }

        // Signature parsen: t=timestamp,v1=signature
        $parts = [];
        foreach (explode(',', $sigHeader) as $part) {
            [$key, $value] = explode('=', $part, 2);
            $parts[trim($key)] = trim($value);
        }

        if (!isset($parts['t']) || !isset($parts['v1'])) {
            error_log('StripeService: Ungültiger Signature Header');
            return null;
        }

        $timestamp = $parts['t'];
        $signature = $parts['v1'];

        // Tolerance: max 5 Minuten
        if (abs(time() - (int) $timestamp) > 300) {
            error_log('StripeService: Webhook Timestamp zu alt');
            return null;
        }

        // Expected Signature berechnen
        $signedPayload = "{$timestamp}.{$payload}";
        $expectedSignature = hash_hmac('sha256', $signedPayload, $this->webhookSecret);

        if (!hash_equals($expectedSignature, $signature)) {
            error_log('StripeService: Webhook Signature ungültig');
            return null;
        }

        return json_decode($payload, true);
    }

    /**
     * Checkout Session Details abrufen (für Verifizierung).
     */
    public function getSession(string $sessionId): ?array
    {
        $response = $this->get("/checkout/sessions/{$sessionId}");
        return $response['id'] ? $response : null;
    }

    /**
     * Stripe API POST Request.
     */
    private function post(string $endpoint, array $data): array
    {
        return $this->request('POST', $endpoint, $data);
    }

    /**
     * Stripe API GET Request.
     */
    private function get(string $endpoint): array
    {
        return $this->request('GET', $endpoint);
    }

    /**
     * HTTP Request an Stripe API.
     */
    private function request(string $method, string $endpoint, array $data = []): array
    {
        $ch = curl_init($this->baseUrl . $endpoint);

        $headers = [
            "Authorization: Bearer {$this->secretKey}",
        ];

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ];

        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($data);
        }

        curl_setopt_array($ch, $opts);

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \RuntimeException("Stripe Verbindungsfehler: {$error}");
        }

        $decoded = json_decode($body, true) ?? [];

        if ($httpCode >= 400) {
            $msg = $decoded['error']['message'] ?? "HTTP {$httpCode}";
            error_log("StripeService HTTP {$httpCode}: {$msg}");
        }

        return $decoded;
    }
}
