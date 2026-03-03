<?php
/**
 * glulando.de — Stripe Service
 * Keys werden aus DB geladen (nicht .env):
 *   1. webapp_api_configs (Admin-eigene Keys)
 *   2. platform_settings  (SuperAdmin Plattform-Keys)
 *   3. .env               (Legacy Fallback)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class StripeService
{
    private string $secretKey;
    private string $webhookSecret;
    private string $publishableKey;
    private string $baseUrl = 'https://api.stripe.com/v1';
    private string $keySource = 'none';

    /**
     * @param int|null $webappId  Wenn gesetzt, Admin-Keys prüfen
     */
    public function __construct(?int $webappId = null)
    {
        $this->loadKeys($webappId);
    }

    /**
     * Key-Hierarchie: Admin DB → SuperAdmin DB → .env
     */
    private function loadKeys(?int $webappId): void
    {
        // 1. Admin-eigene Keys (pro WebApp)
        if ($webappId) {
            $db = Database::getInstance();
            $config = $db->queryOne(
                "SELECT stripe_secret_key, stripe_publishable_key, stripe_webhook_secret
                 FROM webapp_api_configs WHERE webapp_id = ?",
                [$webappId]
            );
            if ($config && !empty($config->stripe_secret_key)) {
                $enc = EncryptionService::getInstance();
                $this->secretKey = $enc->decryptSafe($config->stripe_secret_key) ?: '';
                $this->publishableKey = $enc->decryptSafe($config->stripe_publishable_key) ?: '';
                $this->webhookSecret = $enc->decryptSafe($config->stripe_webhook_secret) ?: '';
                if (!empty($this->secretKey)) {
                    $this->keySource = 'admin';
                    return;
                }
            }
        }

        // 2. Plattform-Keys (SuperAdmin)
        $db = Database::getInstance();
        $rows = $db->query(
            "SELECT `key`, `value` FROM platform_settings WHERE `key` IN (
                'stripe_secret_key','stripe_publishable_key','stripe_webhook_secret'
            )"
        );
        $ps = [];
        foreach ($rows as $r) {
            $ps[$r->key] = $r->value;
        }
        if (!empty($ps['stripe_secret_key'])) {
            $this->secretKey = $ps['stripe_secret_key'];
            $this->publishableKey = $ps['stripe_publishable_key'] ?? '';
            $this->webhookSecret = $ps['stripe_webhook_secret'] ?? '';
            $this->keySource = 'platform';
            return;
        }

        // 3. Legacy .env Fallback
        $this->secretKey = getenv('STRIPE_SECRET_KEY') ?: '';
        $this->webhookSecret = getenv('STRIPE_WEBHOOK_SECRET') ?: '';
        $this->publishableKey = getenv('STRIPE_PUBLISHABLE_KEY') ?: '';
        if (!empty($this->secretKey)) {
            $this->keySource = 'env';
        }
    }

    public function isConfigured(): bool
    {
        return !empty($this->secretKey);
    }

    public function getKeySource(): string
    {
        return $this->keySource;
    }

    public function getPublishableKey(): string
    {
        return $this->publishableKey;
    }

    /**
     * Stripe Checkout Session erstellen.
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
            'line_items[0][price_data][unit_amount]' => (int) ($package['price_eur'] * 100),
            'line_items[0][price_data][product_data][name]' => "{$package['credits']} Credits — {$package['name']}",
            'line_items[0][price_data][product_data][description]' => "{$package['credits']} Credits für dein glulando-Konto",
            'metadata[user_id]'   => $userId,
            'metadata[webapp_id]' => $webappId,
            'metadata[package_id]' => $package['id'],
            'metadata[credits]'   => $package['credits'],
        ];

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
     */
    public function verifyWebhook(string $payload, string $sigHeader): ?array
    {
        if (empty($this->webhookSecret)) {
            error_log('StripeService: Webhook Secret nicht konfiguriert');
            return null;
        }

        $parts = [];
        foreach (explode(',', $sigHeader) as $part) {
            [$key, $value] = explode('=', $part, 2);
            $parts[trim($key)] = trim($value);
        }

        if (!isset($parts['t']) || !isset($parts['v1'])) {
            return null;
        }

        $timestamp = $parts['t'];
        $signature = $parts['v1'];

        if (abs(time() - (int) $timestamp) > 300) {
            return null;
        }

        $signedPayload = "{$timestamp}.{$payload}";
        $expected = hash_hmac('sha256', $signedPayload, $this->webhookSecret);

        if (!hash_equals($expected, $signature)) {
            return null;
        }

        return json_decode($payload, true);
    }

    /**
     * Checkout Session Details abrufen.
     */
    public function getSession(string $sessionId): ?array
    {
        $response = $this->get("/checkout/sessions/{$sessionId}");
        return isset($response['id']) ? $response : null;
    }

    // ─── HTTP Helpers ───────────────────────────────────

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

        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$this->secretKey}"],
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
