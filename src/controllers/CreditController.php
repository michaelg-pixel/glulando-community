<?php
/**
 * glulando.de — Credit Controller v2.2
 * v2.2: Packages — Tenant-spezifische Pakete priorisieren
 *
 * Endpunkte:
 * - GET  /credits/balance         → Aktuelles Guthaben
 * - GET  /credits/history         → Transaktions-History (paginiert)
 * - GET  /credits/packages        → Verfügbare Credit-Pakete
 * - POST /credits/purchase        → Stripe Checkout starten
 * - GET  /credits/verify/{session} → Zahlung manuell prüfen (Fallback)
 * - POST /credits/estimate        → Credit-Kalkulation fuer geplante Aktionen
 * - GET  /credits/costs           → Alle Feature-Kosten (fuer UI)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;
use Glulando\Services\StripeService;

class CreditController
{
    private Database $db;
    private CreditService $credits;
    private StripeService $stripe;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
        $this->stripe = new StripeService($GLOBALS['webapp_id'] ?? null);
    }

    /**
     * POST /api/v1/credits/estimate
     */
    public function estimate(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $balance = $this->credits->getBalance($user->sub, $webapp->id);

        $presets = [
            'optin_basic' => [
                ['feature_key' => 'web_optin', 'quantity' => 1, 'label' => 'Opt-in Seite (Texte)'],
            ],
            'optin_full' => [
                ['feature_key' => 'web_optin', 'quantity' => 1, 'label' => 'Opt-in Seite (Texte)'],
                ['feature_key' => 'image_generate', 'quantity' => 1, 'label' => 'Hero-Bild'],
            ],
            'salespage_basic' => [
                ['feature_key' => 'web_salespage', 'quantity' => 1, 'label' => 'Salespage (Texte)'],
            ],
            'salespage_full' => [
                ['feature_key' => 'landing_wizard', 'quantity' => 1, 'label' => 'Salespage komplett (Texte + Struktur)'],
                ['feature_key' => 'image_generate', 'quantity' => 1, 'label' => 'Hero-Bild'],
                ['feature_key' => 'landing_wizard_3d_mockup', 'quantity' => 1, 'label' => '3D Produkt-Mockup'],
            ],
            'salespage_premium' => [
                ['feature_key' => 'landing_wizard', 'quantity' => 1, 'label' => 'Salespage komplett'],
                ['feature_key' => 'image_generate', 'quantity' => 2, 'label' => 'Hero-Bild + Autor-Bild'],
                ['feature_key' => 'landing_wizard_3d_mockup', 'quantity' => 1, 'label' => '3D Produkt-Mockup'],
                ['feature_key' => 'landing_wizard_thankyou', 'quantity' => 1, 'label' => 'Danke-Seite'],
            ],
            'vsl_5min' => [
                ['feature_key' => 'vsl_complete_5', 'quantity' => 1, 'label' => 'VSL komplett (5 Min)'],
            ],
            'vsl_15min' => [
                ['feature_key' => 'vsl_complete_15', 'quantity' => 1, 'label' => 'VSL komplett (15 Min)'],
            ],
            'webinar_30min' => [
                ['feature_key' => 'webinar_complete_30', 'quantity' => 1, 'label' => 'Webinar komplett (30 Min)'],
            ],
            'course_5ch' => [
                ['feature_key' => 'course_complete_5ch', 'quantity' => 1, 'label' => 'Kurs komplett (5 Kapitel)'],
            ],
        ];

        $items = [];
        if (!empty($input['preset']) && isset($presets[$input['preset']])) {
            $items = $presets[$input['preset']];
        } elseif (!empty($input['items']) && is_array($input['items'])) {
            $items = $input['items'];
        } else {
            Response::error('Bitte "items" oder "preset" angeben.', 422);
            return;
        }

        $breakdown = [];
        $totalCredits = 0;

        foreach ($items as $item) {
            $fk = $item['feature_key'] ?? '';
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $label = $item['label'] ?? null;

            if (empty($fk)) continue;

            $details = $this->credits->getCostDetails($fk, $webapp->id);
            $lineCredits = $details['credits'] * $qty;

            if (!$label) {
                $costRow = $this->db->queryOne(
                    "SELECT description FROM credit_costs WHERE feature_key = ?", [$fk]
                );
                $label = $costRow->description ?? $fk;
            }

            $breakdown[] = [
                'feature_key' => $fk,
                'label'       => $label,
                'credits_each' => $details['credits'],
                'quantity'    => $qty,
                'credits_total' => $lineCredits,
            ];

            $totalCredits += $lineCredits;
        }

        $canAfford = $balance >= $totalCredits;
        $missing = $canAfford ? 0 : $totalCredits - $balance;

        Response::success([
            'breakdown'    => $breakdown,
            'total_credits' => $totalCredits,
            'balance'      => $balance,
            'can_afford'   => $canAfford,
            'missing'      => $missing,
            'presets'      => array_keys($presets),
        ]);
    }

    /**
     * GET /api/v1/credits/costs?category=web
     */
    public function costs(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $category = $_GET['category'] ?? null;

        $costs = $this->credits->getAllCosts($webapp->id, $category ?: null);
        $balance = $this->credits->getBalance($user->sub, $webapp->id);

        Response::success([
            'costs'   => $costs,
            'balance' => $balance,
        ]);
    }

    /**
     * GET /api/v1/credits/balance
     */
    public function balance(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $balance = $this->credits->getBalance($user->sub, $webapp->id);

        $lastTx = $this->db->queryOne(
            "SELECT type, amount, description, created_at FROM credit_transactions
             WHERE user_id = ? AND webapp_id = ? ORDER BY created_at DESC LIMIT 1",
            [$user->sub, $webapp->id]
        );

        Response::success([
            'balance'          => $balance,
            'last_transaction' => $lastTx ? [
                'type'        => $lastTx->type,
                'amount'      => (int) $lastTx->amount,
                'description' => $lastTx->description,
                'date'        => $lastTx->created_at,
            ] : null,
        ]);
    }

    /**
     * GET /api/v1/credits/history?page=1&limit=20&type=usage
     */
    public function history(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min((int) ($_GET['limit'] ?? 20), 100);
        $offset = ($page - 1) * $limit;
        $typeFilter = $_GET['type'] ?? null;

        $countSql = "SELECT COUNT(*) as cnt FROM credit_transactions WHERE user_id = ? AND webapp_id = ?";
        $countParams = [$user->sub, $webapp->id];
        if ($typeFilter) { $countSql .= " AND type = ?"; $countParams[] = $typeFilter; }
        $total = $this->db->queryOne($countSql, $countParams);

        $sql = "SELECT id, type, amount, feature_key, description, balance_after, created_at
                FROM credit_transactions WHERE user_id = ? AND webapp_id = ?";
        $queryParams = [$user->sub, $webapp->id];
        if ($typeFilter) { $sql .= " AND type = ?"; $queryParams[] = $typeFilter; }
        $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $queryParams[] = $limit;
        $queryParams[] = $offset;

        $rows = $this->db->query($sql, $queryParams);

        $transactions = array_map(fn($r) => [
            'id'            => $r->id,
            'type'          => $r->type,
            'amount'        => (int) $r->amount,
            'feature_key'   => $r->feature_key,
            'description'   => $r->description,
            'balance_after' => (int) $r->balance_after,
            'created_at'    => $r->created_at,
        ], $rows);

        Response::success([
            'transactions' => $transactions,
            'pagination'   => [
                'page'  => $page, 'limit' => $limit,
                'total' => (int) $total->cnt,
                'total_pages' => ceil((int) $total->cnt / $limit),
            ],
        ]);
    }

    /**
     * GET /api/v1/credits/packages
     * Tenant-eigene Pakete priorisieren, sonst Plattform-Defaults
     */
    public function packages(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $webappId = (int) $webapp->id;

        // Pruefen ob Tenant eigene Pakete hat
        $tenantCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM credit_packages WHERE webapp_id = ? AND active = 1",
            [$webappId]
        );

        if ((int) $tenantCount->cnt > 0) {
            // Tenant hat eigene Pakete → nur die zeigen
            $packages = $this->db->query(
                "SELECT id, name, credits, price_eur, badge_text, sort_order
                 FROM credit_packages WHERE webapp_id = ? AND active = 1 ORDER BY sort_order ASC",
                [$webappId]
            );
        } else {
            // Fallback: Plattform-Defaults (webapp_id IS NULL)
            $packages = $this->db->query(
                "SELECT id, name, credits, price_eur, badge_text, sort_order
                 FROM credit_packages WHERE webapp_id IS NULL AND active = 1 ORDER BY sort_order ASC"
            );
        }

        $items = array_map(fn($p) => [
            'id'         => $p->id,
            'name'       => $p->name,
            'credits'    => (int) $p->credits,
            'price_eur'  => (float) $p->price_eur,
            'price_per_credit' => round((float) $p->price_eur / (int) $p->credits, 4),
            'badge'      => $p->badge_text,
        ], $packages);

        Response::success([
            'packages'       => $items,
            'stripe_enabled' => $this->stripe->isConfigured(),
            'stripe_source'  => $this->stripe->getKeySource(),
        ]);
    }

    /**
     * POST /api/v1/credits/purchase  {package_id: 2}
     */
    public function purchase(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        if (!$this->stripe->isConfigured()) {
            Response::error('Stripe ist nicht konfiguriert. Bitte Keys im SuperAdmin-Bereich hinterlegen.', 503);
        }

        $packageId = (int) ($input['package_id'] ?? 0);
        if (!$packageId) { Response::error('package_id ist erforderlich.', 422); }

        $package = $this->db->queryOne(
            "SELECT id, name, credits, price_eur, stripe_price_id FROM credit_packages WHERE id = ? AND active = 1",
            [$packageId]
        );
        if (!$package) { Response::error('Credit-Paket nicht gefunden.', 404); }

        $baseUrl = getenv('APP_URL') ?: 'https://glulando.de';
        $successUrl = $input['success_url'] ?? "{$baseUrl}/credits/success?session_id={CHECKOUT_SESSION_ID}";
        $cancelUrl = $input['cancel_url'] ?? "{$baseUrl}/credits";

        try {
            $session = $this->stripe->createCheckoutSession(
                [
                    'id'              => $package->id,
                    'name'            => $package->name,
                    'credits'         => (int) $package->credits,
                    'price_eur'       => (float) $package->price_eur,
                    'stripe_price_id' => $package->stripe_price_id,
                ],
                $user->sub, $webapp->id, $successUrl, $cancelUrl
            );
        } catch (\RuntimeException $e) {
            Response::error('Stripe Fehler: ' . $e->getMessage(), 502);
            return;
        }

        Response::success([
            'checkout_url' => $session['checkout_url'],
            'session_id'   => $session['session_id'],
            'package'      => [
                'name'    => $package->name,
                'credits' => (int) $package->credits,
                'price'   => (float) $package->price_eur,
            ],
        ], 'Checkout-Session erstellt.');
    }

    /**
     * GET /api/v1/credits/verify/{session}
     */
    public function verify(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $sessionId = $params['session'] ?? '';

        if (empty($sessionId)) { Response::error('Session-ID erforderlich.', 422); }
        if (!$this->stripe->isConfigured()) { Response::error('Stripe nicht konfiguriert.', 503); }

        $session = $this->stripe->getSession($sessionId);
        if (!$session) { Response::error('Session nicht gefunden.', 404); }

        $metadata = $session['metadata'] ?? [];
        if ((int) ($metadata['user_id'] ?? 0) !== (int) $user->sub) {
            Response::error('Session gehoert nicht zu dir.', 403);
        }

        $isPaid = ($session['payment_status'] ?? '') === 'paid';

        if ($isPaid) {
            $alreadyBooked = $this->db->queryOne(
                "SELECT id FROM credit_transactions WHERE description LIKE ? AND user_id = ?",
                ["%{$sessionId}%", $user->sub]
            );
            if (!$alreadyBooked) {
                $creditsToAdd = (int) ($metadata['credits'] ?? 0);
                if ($creditsToAdd > 0) {
                    $this->credits->add($user->sub, $webapp->id, $creditsToAdd, 'purchase',
                        "Stripe Checkout: {$creditsToAdd} Credits (Session: {$sessionId})");
                }
            }
        }

        Response::success([
            'paid'    => $isPaid,
            'credits' => $this->credits->getBalance($user->sub, $webapp->id),
            'session' => [
                'id'             => $session['id'],
                'payment_status' => $session['payment_status'] ?? 'unknown',
                'amount_total'   => ($session['amount_total'] ?? 0) / 100,
            ],
        ]);
    }

    /**
     * POST /api/webhooks/stripe
     */
    public function stripeWebhook(array $params): void
    {
        $payload = file_get_contents('php://input');
        $sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

        if (empty($sigHeader)) {
            http_response_code(400);
            echo json_encode(['error' => 'Missing Stripe-Signature']);
            exit;
        }

        $platformStripe = new StripeService(null);
        $event = $platformStripe->verifyWebhook($payload, $sigHeader);

        if (!$event) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid signature']);
            exit;
        }

        if (($event['type'] ?? '') === 'checkout.session.completed') {
            $session = $event['data']['object'] ?? [];
            $metadata = $session['metadata'] ?? [];

            if (($session['payment_status'] ?? '') === 'paid') {
                $userId = (int) ($metadata['user_id'] ?? 0);
                $webappId = (int) ($metadata['webapp_id'] ?? 0);
                $creditsToAdd = (int) ($metadata['credits'] ?? 0);
                $sessionId = $session['id'] ?? '';

                if ($userId > 0 && $webappId > 0 && $creditsToAdd > 0) {
                    $alreadyBooked = $this->db->queryOne(
                        "SELECT id FROM credit_transactions WHERE description LIKE ? AND user_id = ?",
                        ["%{$sessionId}%", $userId]
                    );
                    if (!$alreadyBooked) {
                        $this->credits->add($userId, $webappId, $creditsToAdd, 'purchase',
                            "Stripe Checkout: {$creditsToAdd} Credits (Session: {$sessionId})");
                        error_log("Stripe Webhook: {$creditsToAdd} Credits fuer User {$userId}");
                    }
                }
            }
        }

        http_response_code(200);
        echo json_encode(['received' => true]);
        exit;
    }

    // --- Helpers ---

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
