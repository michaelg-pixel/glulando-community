<?php
/**
 * glulando.de — Credit Controller
 * Block 5: Credit-Pakete, Kauf via Stripe, Balance, History, Webhook.
 *
 * Endpunkte:
 * - GET  /credits/balance         → Aktuelles Guthaben
 * - GET  /credits/history         → Transaktions-History (paginiert)
 * - GET  /credits/packages        → Verfügbare Credit-Pakete
 * - POST /credits/purchase        → Stripe Checkout starten
 * - GET  /credits/verify/{session} → Zahlung manuell prüfen (Fallback)
 *
 * Webhook (öffentlich, kein JWT):
 * - POST /webhooks/stripe         → Stripe Webhook empfangen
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
        $this->stripe = new StripeService();
    }

    /**
     * GET /api/v1/credits/balance
     */
    public function balance(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $balance = $this->credits->getBalance($user->sub, $webapp->id);

        // Letzte Transaktion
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

        // Gesamtzahl
        $countSql = "SELECT COUNT(*) as cnt FROM credit_transactions WHERE user_id = ? AND webapp_id = ?";
        $countParams = [$user->sub, $webapp->id];

        if ($typeFilter) {
            $countSql .= " AND type = ?";
            $countParams[] = $typeFilter;
        }

        $total = $this->db->queryOne($countSql, $countParams);

        // Transaktionen laden
        $sql = "SELECT id, type, amount, feature_key, description, balance_after, created_at
                FROM credit_transactions
                WHERE user_id = ? AND webapp_id = ?";
        $queryParams = [$user->sub, $webapp->id];

        if ($typeFilter) {
            $sql .= " AND type = ?";
            $queryParams[] = $typeFilter;
        }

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
                'page'        => $page,
                'limit'       => $limit,
                'total'       => (int) $total->cnt,
                'total_pages' => ceil((int) $total->cnt / $limit),
            ],
        ]);
    }

    /**
     * GET /api/v1/credits/packages
     */
    public function packages(array $params): void
    {
        $packages = $this->db->query(
            "SELECT id, name, credits, price_eur, badge_text, sort_order
             FROM credit_packages WHERE active = 1 ORDER BY sort_order ASC"
        );

        $items = array_map(fn($p) => [
            'id'         => $p->id,
            'name'       => $p->name,
            'credits'    => (int) $p->credits,
            'price_eur'  => (float) $p->price_eur,
            'price_per_credit' => round((float) $p->price_eur / (int) $p->credits, 4),
            'badge'      => $p->badge_text,
        ], $packages);

        Response::success([
            'packages'        => $items,
            'stripe_enabled'  => $this->stripe->isConfigured(),
        ]);
    }

    /**
     * POST /api/v1/credits/purchase
     * Body: { "package_id": 2 }
     *
     * Erstellt eine Stripe Checkout Session und gibt die URL zurück.
     */
    public function purchase(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        if (!$this->stripe->isConfigured()) {
            Response::error('Stripe ist noch nicht konfiguriert. Bitte STRIPE_SECRET_KEY in .env setzen.', 503);
        }

        $packageId = (int) ($input['package_id'] ?? 0);
        if (!$packageId) {
            Response::error('package_id ist erforderlich.', 422);
        }

        $package = $this->db->queryOne(
            "SELECT id, name, credits, price_eur, stripe_price_id FROM credit_packages WHERE id = ? AND active = 1",
            [$packageId]
        );

        if (!$package) {
            Response::error('Credit-Paket nicht gefunden oder inaktiv.', 404);
        }

        // URLs für Redirect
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
                $user->sub,
                $webapp->id,
                $successUrl,
                $cancelUrl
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
        ], 'Checkout-Session erstellt. Leite zum Bezahlen weiter.');
    }

    /**
     * GET /api/v1/credits/verify/{session}
     * Fallback: Manuell prüfen ob eine Zahlung durchgegangen ist.
     */
    public function verify(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $sessionId = $params['session'] ?? '';
        if (empty($sessionId)) {
            Response::error('Session-ID ist erforderlich.', 422);
        }

        if (!$this->stripe->isConfigured()) {
            Response::error('Stripe nicht konfiguriert.', 503);
        }

        $session = $this->stripe->getSession($sessionId);

        if (!$session) {
            Response::error('Stripe Session nicht gefunden.', 404);
        }

        // Prüfen ob diese Session zum aktuellen User gehört
        $metadata = $session['metadata'] ?? [];
        if ((int) ($metadata['user_id'] ?? 0) !== (int) $user->sub) {
            Response::error('Diese Session gehört nicht zu dir.', 403);
        }

        $isPaid = ($session['payment_status'] ?? '') === 'paid';

        if ($isPaid) {
            // Credits gutschreiben (idempotent — prüfen ob schon gebucht)
            $alreadyBooked = $this->db->queryOne(
                "SELECT id FROM credit_transactions WHERE description LIKE ? AND user_id = ?",
                ["%{$sessionId}%", $user->sub]
            );

            if (!$alreadyBooked) {
                $creditsToAdd = (int) ($metadata['credits'] ?? 0);
                if ($creditsToAdd > 0) {
                    $this->credits->add(
                        $user->sub, $webapp->id, $creditsToAdd, 'purchase',
                        "Stripe Checkout: {$creditsToAdd} Credits (Session: {$sessionId})"
                    );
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
     * Stripe Webhook — KEIN JWT, verifiziert über Webhook-Signature.
     */
    public function stripeWebhook(array $params): void
    {
        $payload = file_get_contents('php://input');
        $sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

        if (empty($sigHeader)) {
            http_response_code(400);
            echo json_encode(['error' => 'Missing Stripe-Signature header']);
            exit;
        }

        $event = $this->stripe->verifyWebhook($payload, $sigHeader);

        if (!$event) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid webhook signature']);
            exit;
        }

        $type = $event['type'] ?? '';

        // Nur checkout.session.completed verarbeiten
        if ($type === 'checkout.session.completed') {
            $session = $event['data']['object'] ?? [];
            $metadata = $session['metadata'] ?? [];
            $paymentStatus = $session['payment_status'] ?? '';

            if ($paymentStatus === 'paid') {
                $userId = (int) ($metadata['user_id'] ?? 0);
                $webappId = (int) ($metadata['webapp_id'] ?? 0);
                $creditsToAdd = (int) ($metadata['credits'] ?? 0);
                $sessionId = $session['id'] ?? '';

                if ($userId > 0 && $webappId > 0 && $creditsToAdd > 0) {
                    // Idempotenz-Check
                    $alreadyBooked = $this->db->queryOne(
                        "SELECT id FROM credit_transactions WHERE description LIKE ? AND user_id = ?",
                        ["%{$sessionId}%", $userId]
                    );

                    if (!$alreadyBooked) {
                        $this->credits->add(
                            $userId, $webappId, $creditsToAdd, 'purchase',
                            "Stripe Checkout: {$creditsToAdd} Credits (Session: {$sessionId})"
                        );
                        error_log("Stripe Webhook: {$creditsToAdd} Credits gutgeschrieben für User {$userId}");
                    } else {
                        error_log("Stripe Webhook: Session {$sessionId} bereits gebucht, übersprungen.");
                    }
                }
            }
        }

        // Stripe erwartet 200 OK
        http_response_code(200);
        echo json_encode(['received' => true]);
        exit;
    }

    // ─── Helpers ────────────────────────────────────────────

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
