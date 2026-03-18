<?php
/**
 * glulando.de — Credit Controller v2.4
 * v2.4: + AffiliateRewardService bei Credit-Kauf (verify + stripeWebhook)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;
use Glulando\Services\StripeService;
use Glulando\Services\AffiliateRewardService;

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

    public function estimate(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $balance = $this->credits->getBalance($user->sub, $webapp->id);

        $presets = [
            'optin_basic' => [['feature_key' => 'web_optin', 'quantity' => 1, 'label' => 'Opt-in Seite (Texte)']],
            'optin_full' => [['feature_key' => 'web_optin', 'quantity' => 1, 'label' => 'Opt-in Seite (Texte)'],['feature_key' => 'image_generate', 'quantity' => 1, 'label' => 'Hero-Bild']],
            'salespage_basic' => [['feature_key' => 'web_salespage', 'quantity' => 1, 'label' => 'Salespage (Texte)']],
            'salespage_full' => [['feature_key' => 'landing_wizard', 'quantity' => 1, 'label' => 'Salespage komplett'],['feature_key' => 'image_generate', 'quantity' => 1, 'label' => 'Hero-Bild'],['feature_key' => 'landing_wizard_3d_mockup', 'quantity' => 1, 'label' => '3D Mockup']],
            'salespage_premium' => [['feature_key' => 'landing_wizard', 'quantity' => 1, 'label' => 'Salespage komplett'],['feature_key' => 'image_generate', 'quantity' => 2, 'label' => 'Hero + Autor'],['feature_key' => 'landing_wizard_3d_mockup', 'quantity' => 1, 'label' => '3D Mockup'],['feature_key' => 'landing_wizard_thankyou', 'quantity' => 1, 'label' => 'Danke-Seite']],
            'vsl_5min' => [['feature_key' => 'vsl_complete_5', 'quantity' => 1, 'label' => 'VSL komplett (5 Min)']],
            'vsl_15min' => [['feature_key' => 'vsl_complete_15', 'quantity' => 1, 'label' => 'VSL komplett (15 Min)']],
            'webinar_30min' => [['feature_key' => 'webinar_complete_30', 'quantity' => 1, 'label' => 'Webinar komplett (30 Min)']],
            'course_5ch' => [['feature_key' => 'course_complete_5ch', 'quantity' => 1, 'label' => 'Kurs komplett (5 Kapitel)']],
        ];

        $items = [];
        if (!empty($input['preset']) && isset($presets[$input['preset']])) {
            $items = $presets[$input['preset']];
        } elseif (!empty($input['items']) && is_array($input['items'])) {
            $items = $input['items'];
        } else {
            Response::error('Bitte "items" oder "preset" angeben.', 422); return;
        }

        $breakdown = []; $totalCredits = 0;
        foreach ($items as $item) {
            $fk = $item['feature_key'] ?? ''; $qty = max(1, (int) ($item['quantity'] ?? 1)); $label = $item['label'] ?? null;
            if (empty($fk)) continue;
            $details = $this->credits->getCostDetails($fk, $webapp->id);
            $lineCredits = $details['credits'] * $qty;
            if (!$label) { $costRow = $this->db->queryOne("SELECT description FROM credit_costs WHERE feature_key = ?", [$fk]); $label = $costRow->description ?? $fk; }
            $breakdown[] = ['feature_key' => $fk, 'label' => $label, 'credits_each' => $details['credits'], 'quantity' => $qty, 'credits_total' => $lineCredits];
            $totalCredits += $lineCredits;
        }

        Response::success(['breakdown' => $breakdown, 'total_credits' => $totalCredits, 'balance' => $balance, 'can_afford' => $balance >= $totalCredits, 'missing' => max(0, $totalCredits - $balance), 'presets' => array_keys($presets)]);
    }

    public function costs(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $category = $_GET['category'] ?? null;
        Response::success(['costs' => $this->credits->getAllCosts($webapp->id, $category ?: null), 'balance' => $this->credits->getBalance($user->sub, $webapp->id)]);
    }

    public function balance(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $balance = $this->credits->getBalance($user->sub, $webapp->id);
        $lastTx = $this->db->queryOne("SELECT type, amount, description, created_at FROM credit_transactions WHERE user_id = ? AND webapp_id = ? ORDER BY created_at DESC LIMIT 1", [$user->sub, $webapp->id]);
        Response::success(['balance' => $balance, 'last_transaction' => $lastTx ? ['type' => $lastTx->type, 'amount' => (int) $lastTx->amount, 'description' => $lastTx->description, 'date' => $lastTx->created_at] : null]);
    }

    public function history(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $page = max(1, (int) ($_GET['page'] ?? 1)); $limit = min((int) ($_GET['limit'] ?? 20), 100); $offset = ($page - 1) * $limit;
        $typeFilter = $_GET['type'] ?? null;
        $countSql = "SELECT COUNT(*) as cnt FROM credit_transactions WHERE user_id = ? AND webapp_id = ?"; $countParams = [$user->sub, $webapp->id];
        if ($typeFilter) { $countSql .= " AND type = ?"; $countParams[] = $typeFilter; }
        $total = $this->db->queryOne($countSql, $countParams);
        $sql = "SELECT id, type, amount, feature_key, description, balance_after, created_at FROM credit_transactions WHERE user_id = ? AND webapp_id = ?"; $qp = [$user->sub, $webapp->id];
        if ($typeFilter) { $sql .= " AND type = ?"; $qp[] = $typeFilter; }
        $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?"; $qp[] = $limit; $qp[] = $offset;
        $rows = $this->db->query($sql, $qp);
        Response::success([
            'transactions' => array_map(fn($r) => ['id' => $r->id, 'type' => $r->type, 'amount' => (int) $r->amount, 'feature_key' => $r->feature_key, 'description' => $r->description, 'balance_after' => (int) $r->balance_after, 'created_at' => $r->created_at], $rows),
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) $total->cnt, 'total_pages' => ceil((int) $total->cnt / $limit)],
        ]);
    }

    public function packages(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $webappId = (int) $webapp->id;
        $tenantCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM credit_packages WHERE webapp_id = ? AND active = 1", [$webappId]);
        $selectCols = "id, name, credits, price_eur, badge_text, digistore_product_id, sort_order";
        if ((int) $tenantCount->cnt > 0) {
            $packages = $this->db->query("SELECT {$selectCols} FROM credit_packages WHERE webapp_id = ? AND active = 1 ORDER BY sort_order ASC", [$webappId]);
        } else {
            $packages = $this->db->query("SELECT {$selectCols} FROM credit_packages WHERE webapp_id IS NULL AND active = 1 ORDER BY sort_order ASC");
        }
        $items = array_map(fn($p) => ['id' => $p->id, 'name' => $p->name, 'credits' => (int) $p->credits, 'price_eur' => (float) $p->price_eur, 'price_per_credit' => round((float) $p->price_eur / max(1, (int) $p->credits), 4), 'badge' => $p->badge_text, 'digistore_product_id' => $p->digistore_product_id ?: null], $packages);
        Response::success(['packages' => $items, 'stripe_enabled' => $this->stripe->isConfigured(), 'stripe_source' => $this->stripe->getKeySource()]);
    }

    public function purchase(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $input = $this->getJsonInput();
        if (!$this->stripe->isConfigured()) { Response::error('Stripe ist nicht konfiguriert.', 503); }
        $packageId = (int) ($input['package_id'] ?? 0);
        if (!$packageId) { Response::error('package_id ist erforderlich.', 422); }
        $package = $this->db->queryOne("SELECT id, name, credits, price_eur, stripe_price_id FROM credit_packages WHERE id = ? AND active = 1", [$packageId]);
        if (!$package) { Response::error('Credit-Paket nicht gefunden.', 404); }
        $baseUrl = getenv('APP_URL') ?: 'https://glulando.de';
        $successUrl = $input['success_url'] ?? "{$baseUrl}/credits/success?session_id={CHECKOUT_SESSION_ID}";
        $cancelUrl = $input['cancel_url'] ?? "{$baseUrl}/credits";
        try {
            $session = $this->stripe->createCheckoutSession(
                ['id' => $package->id, 'name' => $package->name, 'credits' => (int) $package->credits, 'price_eur' => (float) $package->price_eur, 'stripe_price_id' => $package->stripe_price_id],
                $user->sub, $webapp->id, $successUrl, $cancelUrl
            );
        } catch (\RuntimeException $e) { Response::error('Stripe Fehler: ' . $e->getMessage(), 502); return; }
        Response::success(['checkout_url' => $session['checkout_url'], 'session_id' => $session['session_id'], 'package' => ['name' => $package->name, 'credits' => (int) $package->credits, 'price' => (float) $package->price_eur]], 'Checkout-Session erstellt.');
    }

    public function verify(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $sessionId = $params['session'] ?? '';
        if (empty($sessionId)) { Response::error('Session-ID erforderlich.', 422); }
        if (!$this->stripe->isConfigured()) { Response::error('Stripe nicht konfiguriert.', 503); }

        $session = $this->stripe->getSession($sessionId);
        if (!$session) { Response::error('Session nicht gefunden.', 404); }

        $metadata = $session['metadata'] ?? [];
        if ((int) ($metadata['user_id'] ?? 0) !== (int) $user->sub) { Response::error('Session gehoert nicht zu dir.', 403); }

        $isPaid = ($session['payment_status'] ?? '') === 'paid';
        if ($isPaid) {
            $alreadyBooked = $this->db->queryOne("SELECT id FROM credit_transactions WHERE description LIKE ? AND user_id = ?", ["%{$sessionId}%", $user->sub]);
            if (!$alreadyBooked) {
                $creditsToAdd = (int) ($metadata['credits'] ?? 0);
                if ($creditsToAdd > 0) {
                    $this->credits->add($user->sub, $webapp->id, $creditsToAdd, 'purchase', "Stripe Checkout: {$creditsToAdd} Credits (Session: {$sessionId})");
                    // Affiliate Reward: Credits an Werber bei erstem Kauf
                    $this->triggerAffiliateReward($user->sub, (float) (($session['amount_total'] ?? 0) / 100));
                }
            }
        }
        Response::success([
            'paid' => $isPaid, 'credits' => $this->credits->getBalance($user->sub, $webapp->id),
            'session' => ['id' => $session['id'], 'payment_status' => $session['payment_status'] ?? 'unknown', 'amount_total' => ($session['amount_total'] ?? 0) / 100],
        ]);
    }

    public function stripeWebhook(array $params): void
    {
        $payload = file_get_contents('php://input');
        $sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
        if (empty($sigHeader)) { http_response_code(400); echo json_encode(['error' => 'Missing Stripe-Signature']); exit; }

        $platformStripe = new StripeService(null);
        $event = $platformStripe->verifyWebhook($payload, $sigHeader);
        if (!$event) { http_response_code(400); echo json_encode(['error' => 'Invalid signature']); exit; }

        if (($event['type'] ?? '') === 'checkout.session.completed') {
            $session = $event['data']['object'] ?? [];
            $metadata = $session['metadata'] ?? [];
            if (($session['payment_status'] ?? '') === 'paid') {
                $userId = (int) ($metadata['user_id'] ?? 0);
                $webappId = (int) ($metadata['webapp_id'] ?? 0);
                $creditsToAdd = (int) ($metadata['credits'] ?? 0);
                $sessionId = $session['id'] ?? '';
                if ($userId > 0 && $webappId > 0 && $creditsToAdd > 0) {
                    $alreadyBooked = $this->db->queryOne("SELECT id FROM credit_transactions WHERE description LIKE ? AND user_id = ?", ["%{$sessionId}%", $userId]);
                    if (!$alreadyBooked) {
                        $this->credits->add($userId, $webappId, $creditsToAdd, 'purchase', "Stripe Checkout: {$creditsToAdd} Credits (Session: {$sessionId})");
                        error_log("Stripe Webhook: {$creditsToAdd} Credits fuer User {$userId}");
                        // Affiliate Reward: Credits an Werber bei erstem Kauf
                        $this->triggerAffiliateReward($userId, (float) (($session['amount_total'] ?? 0) / 100));
                    }
                }
            }
        }
        http_response_code(200); echo json_encode(['received' => true]); exit;
    }

    /**
     * Trigger affiliate reward after a confirmed credit purchase.
     * Calls AffiliateRewardService which handles all 6 fraud checks.
     */
    private function triggerAffiliateReward(int $buyerUserId, float $purchaseAmount): void
    {
        try {
            $rewardService = new AffiliateRewardService();
            $result = $rewardService->processAfterPurchase($buyerUserId, $purchaseAmount, $_SERVER['REMOTE_ADDR'] ?? '');
            if ($result['rewarded']) {
                error_log("[Affiliate] Reward granted: {$result['credits']} Credits for referrer of User {$buyerUserId}");
            } elseif ($result['reason'] !== 'not_referred' && $result['reason'] !== 'reward_system_disabled') {
                error_log("[Affiliate] Reward blocked for User {$buyerUserId}: {$result['reason']}");
            }
        } catch (\Exception $e) {
            error_log("[Affiliate] Reward error for User {$buyerUserId}: " . $e->getMessage());
        }
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$webapp) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $webapp;
    }

    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
