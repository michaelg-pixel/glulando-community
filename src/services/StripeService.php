<?php
/**
 * glulando.de — Stripe Service v1.1
 * UPDATE 04.03.2026: createProduct, createPrice, rawPost für Produktverwaltung
 *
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

    public function __construct(?int $webappId = null)
    {
        $this->loadKeys($webappId);
    }

    private function loadKeys(?int $webappId): void
    {
        if ($webappId) {
            $db = Database::getInstance();
            $config = $db->queryOne(
                "SELECT stripe_secret_key, stripe_publishable_key, stripe_webhook_secret
                 FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]
            );
            if ($config && !empty($config->stripe_secret_key)) {
                $enc = EncryptionService::getInstance();
                $this->secretKey = $enc->decryptSafe($config->stripe_secret_key) ?: '';
                $this->publishableKey = $enc->decryptSafe($config->stripe_publishable_key) ?: '';
                $this->webhookSecret = $enc->decryptSafe($config->stripe_webhook_secret) ?: '';
                if (!empty($this->secretKey)) { $this->keySource = 'admin'; return; }
            }
        }

        $db = Database::getInstance();
        $rows = $db->query("SELECT `key`,`value` FROM platform_settings WHERE `key` IN ('stripe_secret_key','stripe_publishable_key','stripe_webhook_secret')");
        $ps = [];
        foreach ($rows as $r) { $ps[$r->key] = $r->value; }
        if (!empty($ps['stripe_secret_key'])) {
            $this->secretKey = $ps['stripe_secret_key'];
            $this->publishableKey = $ps['stripe_publishable_key'] ?? '';
            $this->webhookSecret = $ps['stripe_webhook_secret'] ?? '';
            $this->keySource = 'platform';
            return;
        }

        $this->secretKey = getenv('STRIPE_SECRET_KEY') ?: '';
        $this->webhookSecret = getenv('STRIPE_WEBHOOK_SECRET') ?: '';
        $this->publishableKey = getenv('STRIPE_PUBLISHABLE_KEY') ?: '';
        if (!empty($this->secretKey)) { $this->keySource = 'env'; }
    }

    public function isConfigured(): bool { return !empty($this->secretKey); }
    public function getKeySource(): string { return $this->keySource; }
    public function getPublishableKey(): string { return $this->publishableKey; }

    /** Stripe Produkt erstellen */
    public function createProduct(string $name, string $description = ''): array
    {
        $data = ['name' => $name];
        if ($description) $data['description'] = $description;
        return $this->post('/products', $data);
    }

    /** Stripe Preis erstellen */
    public function createPrice(array $data): array
    {
        return $this->post('/prices', $data);
    }

    /** Generischer POST für beliebige Stripe-Endpoints */
    public function rawPost(string $endpoint, array $data): array
    {
        return $this->post($endpoint, $data);
    }

    /** Checkout Session erstellen */
    public function createCheckoutSession(array $package, int $userId, int $webappId, string $successUrl, string $cancelUrl): array
    {
        $data = [
            'mode' => 'payment', 'success_url' => $successUrl, 'cancel_url' => $cancelUrl,
            'currency' => 'eur', 'customer_creation' => 'always',
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => 'eur',
            'line_items[0][price_data][unit_amount]' => (int)($package['price_eur'] * 100),
            'line_items[0][price_data][product_data][name]' => "{$package['credits']} Credits — {$package['name']}",
            'line_items[0][price_data][product_data][description]' => "{$package['credits']} Credits für dein glulando-Konto",
            'metadata[user_id]' => $userId, 'metadata[webapp_id]' => $webappId,
            'metadata[package_id]' => $package['id'], 'metadata[credits]' => $package['credits'],
        ];

        if (!empty($package['stripe_price_id'])) {
            $data = [
                'mode' => 'payment', 'success_url' => $successUrl, 'cancel_url' => $cancelUrl,
                'customer_creation' => 'always',
                'line_items[0][price]' => $package['stripe_price_id'], 'line_items[0][quantity]' => 1,
                'metadata[user_id]' => $userId, 'metadata[webapp_id]' => $webappId,
                'metadata[package_id]' => $package['id'], 'metadata[credits]' => $package['credits'],
            ];
        }

        $response = $this->post('/checkout/sessions', $data);
        if (!isset($response['id'])) {
            throw new \RuntimeException("Stripe Checkout Fehler: " . ($response['error']['message'] ?? 'Unbekannt'));
        }
        return ['session_id' => $response['id'], 'checkout_url' => $response['url']];
    }

    /** Webhook Signature verifizieren */
    public function verifyWebhook(string $payload, string $sigHeader): ?array
    {
        if (empty($this->webhookSecret)) return null;
        $parts = [];
        foreach (explode(',', $sigHeader) as $part) {
            [$key, $value] = explode('=', $part, 2);
            $parts[trim($key)] = trim($value);
        }
        if (!isset($parts['t']) || !isset($parts['v1'])) return null;
        if (abs(time() - (int)$parts['t']) > 300) return null;
        $expected = hash_hmac('sha256', "{$parts['t']}.{$payload}", $this->webhookSecret);
        return hash_equals($expected, $parts['v1']) ? json_decode($payload, true) : null;
    }

    /** Checkout Session abrufen */
    public function getSession(string $sessionId): ?array
    {
        $r = $this->get("/checkout/sessions/{$sessionId}");
        return isset($r['id']) ? $r : null;
    }

    // ─── HTTP ───
    private function post(string $ep, array $data): array { return $this->request('POST', $ep, $data); }
    private function get(string $ep): array { return $this->request('GET', $ep); }

    private function request(string $method, string $ep, array $data = []): array
    {
        $ch = curl_init($this->baseUrl . $ep);
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ["Authorization: Bearer {$this->secretKey}"], CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10];
        if ($method === 'POST') { $opts[CURLOPT_POST] = true; $opts[CURLOPT_POSTFIELDS] = http_build_query($data); }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch);
        curl_close($ch);
        if ($err) throw new \RuntimeException("Stripe Fehler: {$err}");
        $d = json_decode($body, true) ?? [];
        if ($code >= 400) error_log("StripeService HTTP {$code}: " . ($d['error']['message'] ?? ''));
        return $d;
    }
}
