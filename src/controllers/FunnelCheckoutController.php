<?php
/**
 * FunnelCheckoutController v1.0
 * Erstellt Stripe Checkout Sessions oder Digistore24-Redirects
 * basierend auf der Konfiguration eines Funnel-Checkout-Steps.
 *
 * POST /api/v1/funnel/{funnelId}/step/{stepId}/checkout
 * Body: { name, email, phone? }
 *
 * Flow:
 * 1. Liest step.config (provider, price, product_name, product_id, digistore_product_id)
 * 2. Erstellt Stripe Checkout Session ODER gibt DS24-URL zurueck
 * 3. Speichert Lead in funnel_leads + funnel_lead_progress
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\StripeService;

class FunnelCheckoutController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /api/v1/funnel/{funnelId}/step/{stepId}/checkout
     */
    public function createCheckout(array $params = []): void
    {
        $funnelId = (int)($params['funnelId'] ?? 0);
        $stepId   = (int)($params['stepId'] ?? 0);
        $input    = json_decode(file_get_contents('php://input'), true) ?: [];

        $email = strtolower(trim($input['email'] ?? ''));
        $name  = trim($input['name'] ?? '');
        if (empty($email)) { Response::error('E-Mail ist erforderlich.', 422); return; }

        // Step + Funnel laden
        $step = $this->db->queryOne(
            "SELECT fs.*, f.webapp_id, f.title as funnel_title
             FROM funnel_steps fs
             JOIN funnels f ON f.id = fs.funnel_id
             WHERE fs.id = ? AND fs.funnel_id = ? AND fs.step_type IN ('checkout','upsell','downsell')",
            [$stepId, $funnelId]
        );
        if (!$step) { Response::error('Checkout-Step nicht gefunden.', 404); return; }

        $webappId = (int)$step->webapp_id;
        $config = is_string($step->config) ? json_decode($step->config, true) : ($step->config ?? []);

        $provider    = $config['provider'] ?? 'stripe';
        $price       = (float)($config['price'] ?? 0);
        $productName = $config['product_name'] ?? $step->title ?? 'Produkt';
        $productId   = $config['product_id'] ?? '';
        $ds24Id      = $config['digistore_product_id'] ?? '';

        if ($price <= 0 && empty($productId) && empty($ds24Id)) {
            Response::error('Kein Preis oder Produkt konfiguriert.', 422);
            return;
        }

        // Lead speichern / aktualisieren
        $leadId = $this->upsertLead($webappId, $funnelId, $stepId, $email, $name, $input['phone'] ?? null);

        // === STRIPE ===
        if ($provider === 'stripe' || (empty($ds24Id) && $price > 0)) {
            $this->handleStripeCheckout($webappId, $funnelId, $stepId, $leadId, $config, $productName, $price, $email, $name);
            return;
        }

        // === DIGISTORE24 ===
        if (!empty($ds24Id) || $provider === 'digistore24') {
            $this->handleDigistoreCheckout($ds24Id ?: $productId, $email, $name, $funnelId, $stepId);
            return;
        }

        Response::error('Kein Checkout-Provider konfiguriert.', 422);
    }

    private function handleStripeCheckout(int $webappId, int $funnelId, int $stepId, int $leadId, array $config, string $productName, float $price, string $email, string $name): void
    {
        $stripe = new StripeService($webappId);
        if (!$stripe->isConfigured()) {
            Response::error('Stripe ist nicht konfiguriert.', 422);
            return;
        }

        $webapp = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        $tenant = $this->db->queryOne("SELECT subdomain FROM tenants WHERE id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$webappId]);
        $sub = $tenant->subdomain ?? $webapp->subdomain ?? 'app';
        $baseUrl = "https://{$sub}.glulando.de";

        // Dankeseite aus Funnel-Connections suchen
        $thankYou = $this->db->queryOne(
            "SELECT fs2.id, lp.slug FROM funnel_connections fc
             JOIN funnel_steps fs2 ON fs2.id = fc.to_step_id
             LEFT JOIN landing_pages lp ON lp.id = fs2.linked_page_id
             WHERE fc.from_step_id = ? AND fs2.step_type = 'thankyou' LIMIT 1",
            [$stepId]
        );
        $successUrl = $thankYou && $thankYou->slug
            ? "{$baseUrl}/p/{$thankYou->slug}?checkout=success&lead={$leadId}"
            : "{$baseUrl}/?checkout=success";
        $cancelUrl = "{$baseUrl}/?checkout=cancelled";

        // Stripe Price ID oder dynamischer Preis
        $stripePriceId = $config['stripe_price_id'] ?? '';

        try {
            $sessionData = [
                'mode' => 'payment',
                'success_url' => $successUrl,
                'cancel_url'  => $cancelUrl,
                'customer_creation' => 'always',
                'customer_email' => $email,
                'metadata[funnel_id]' => $funnelId,
                'metadata[step_id]'   => $stepId,
                'metadata[lead_id]'   => $leadId,
                'metadata[webapp_id]' => $webappId,
            ];

            if (!empty($stripePriceId)) {
                $sessionData['line_items[0][price]'] = $stripePriceId;
                $sessionData['line_items[0][quantity]'] = 1;
            } else {
                $sessionData['line_items[0][quantity]'] = 1;
                $sessionData['line_items[0][price_data][currency]'] = 'eur';
                $sessionData['line_items[0][price_data][unit_amount]'] = (int)($price * 100);
                $sessionData['line_items[0][price_data][product_data][name]'] = $productName;
            }

            $ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($sessionData),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->getStripeKey($webappId)],
                CURLOPT_TIMEOUT => 30,
            ]);
            $body = curl_exec($ch);
            curl_close($ch);
            $session = json_decode($body, true) ?? [];

            if (empty($session['url'])) {
                $err = $session['error']['message'] ?? 'Unbekannt';
                error_log("[FunnelCheckout] Stripe-Fehler: {$err}");
                Response::error("Checkout-Fehler: {$err}", 500);
                return;
            }

            // Lead-Progress aktualisieren
            $this->db->execute(
                "UPDATE funnel_lead_progress SET status = 'checkout_started', metadata = ? WHERE lead_id = ? AND step_id = ?",
                [json_encode(['stripe_session' => $session['id']]), $leadId, $stepId]
            );

            Response::success([
                'provider'     => 'stripe',
                'checkout_url' => $session['url'],
                'session_id'   => $session['id'],
                'lead_id'      => $leadId,
            ]);

        } catch (\Throwable $e) {
            error_log("[FunnelCheckout] Exception: " . $e->getMessage());
            Response::error('Checkout fehlgeschlagen.', 500);
        }
    }

    private function handleDigistoreCheckout(string $productId, string $email, string $name, int $funnelId, int $stepId): void
    {
        if (empty($productId)) { Response::error('Keine Digistore24 Produkt-ID.', 422); return; }

        $url = "https://www.digistore24.com/product/{$productId}";
        $queryParts = [];
        if ($email) $queryParts[] = 'email=' . urlencode($email);
        if ($name)  $queryParts[] = 'name=' . urlencode($name);
        $queryParts[] = 'custom_funnel_id=' . $funnelId;
        $queryParts[] = 'custom_step_id=' . $stepId;

        if ($queryParts) $url .= '?' . implode('&', $queryParts);

        Response::success([
            'provider'     => 'digistore24',
            'checkout_url' => $url,
            'product_id'   => $productId,
        ]);
    }

    private function upsertLead(int $webappId, int $funnelId, int $stepId, string $email, string $name, ?string $phone): int
    {
        $existing = $this->db->queryOne(
            "SELECT id FROM funnel_leads WHERE funnel_id = ? AND email = ?",
            [$funnelId, $email]
        );

        if ($existing) {
            $leadId = (int)$existing->id;
            $this->db->execute("UPDATE funnel_leads SET name = COALESCE(NULLIF(?, ''), name), phone = COALESCE(NULLIF(?, ''), phone), updated_at = NOW() WHERE id = ?",
                [$name, $phone ?? '', $leadId]);
        } else {
            $leadId = $this->db->insert(
                "INSERT INTO funnel_leads (webapp_id, funnel_id, email, name, phone, source, status, created_at) VALUES (?, ?, ?, ?, ?, 'checkout', 'active', NOW())",
                [$webappId, $funnelId, $email, $name, $phone]
            );
        }

        // Step-Progress
        $this->db->execute(
            "INSERT INTO funnel_lead_progress (lead_id, step_id, status, entered_at) VALUES (?, ?, 'entered', NOW()) ON DUPLICATE KEY UPDATE status = 'entered'",
            [$leadId, $stepId]
        );

        // View-Count
        $this->db->execute("UPDATE funnel_steps SET canvas_x = canvas_x WHERE id = ?", [$stepId]); // no-op fuer timestamp

        return $leadId;
    }

    private function getStripeKey(int $webappId): string
    {
        $stripe = new StripeService($webappId);
        // StripeService hat den Key intern — wir nutzen ihn indirekt
        // Direkter Zugriff fuer curl:
        $db = Database::getInstance();
        $config = $db->queryOne("SELECT stripe_secret_key FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
        if ($config && !empty($config->stripe_secret_key)) {
            $dec = \Glulando\Services\EncryptionService::getInstance()->decryptSafe($config->stripe_secret_key);
            if ($dec) return $dec;
        }
        $ps = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'stripe_secret_key'");
        if ($ps && !empty($ps->value)) return $ps->value;
        return getenv('STRIPE_SECRET_KEY') ?: '';
    }
}
