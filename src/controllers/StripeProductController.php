<?php
/**
 * glulando — Stripe Products Controller v1.0
 * Admin erstellt Produkte in glulando → werden bei Stripe angelegt.
 * Nach Kauf: Aktion wird automatisch ausgeführt.
 *
 * Actions: access_level, credits, coaching, course, webinar
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\StripeService;

class StripeProductController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/stripe/products */
    public function index(): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('WebApp fehlt', 400); return; }

        $products = $this->db->query(
            "SELECT * FROM stripe_products WHERE webapp_id = ? ORDER BY sort_order, id DESC", [$wid]
        );

        Response::success(['products' => $products]);
    }

    /** POST /admin/stripe/products */
    public function create(): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('WebApp fehlt', 400); return; }

        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $name = trim($d['name'] ?? '');
        $price = (float)($d['price_eur'] ?? 0);
        $billingType = in_array($d['billing_type'] ?? '', ['one_time','recurring']) ? $d['billing_type'] : 'one_time';
        $billingInterval = in_array($d['billing_interval'] ?? '', ['month','year','week']) ? $d['billing_interval'] : 'month';
        $actionType = in_array($d['action_type'] ?? '', ['access_level','credits','coaching','course','webinar']) ? $d['action_type'] : 'access_level';
        $actionValue = trim($d['action_value'] ?? '');
        $description = trim($d['description'] ?? '');

        if (!$name || $price <= 0) {
            Response::error('Name und Preis (> 0) erforderlich.', 422);
            return;
        }

        // Bei Stripe anlegen (wenn konfiguriert)
        $stripeProductId = null;
        $stripePriceId = null;
        $stripe = new StripeService((int)$wid);

        if ($stripe->isConfigured()) {
            try {
                $sp = $stripe->createProduct($name, $description);
                $stripeProductId = $sp['id'] ?? null;

                if ($stripeProductId) {
                    $priceData = [
                        'product' => $stripeProductId,
                        'unit_amount' => (int)($price * 100),
                        'currency' => 'eur',
                    ];
                    if ($billingType === 'recurring') {
                        $priceData['recurring[interval]'] = $billingInterval;
                    }
                    $sprice = $stripe->createPrice($priceData);
                    $stripePriceId = $sprice['id'] ?? null;
                }
            } catch (\Throwable $e) {
                error_log("StripeProduct create error: " . $e->getMessage());
                // Trotzdem lokal speichern, Stripe-Sync später
            }
        }

        $id = $this->db->insert(
            "INSERT INTO stripe_products (webapp_id, name, description, price_eur, billing_type, billing_interval, stripe_product_id, stripe_price_id, action_type, action_value)
             VALUES (?,?,?,?,?,?,?,?,?,?)",
            [$wid, $name, $description, $price, $billingType, $billingInterval, $stripeProductId, $stripePriceId, $actionType, $actionValue]
        );

        Response::success([
            'id' => $id,
            'stripe_synced' => !empty($stripePriceId),
            'stripe_product_id' => $stripeProductId,
        ], 'Produkt erstellt.');
    }

    /** PATCH /admin/stripe/products/{id} */
    public function update(string $id = ''): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        $product = $this->db->queryOne(
            "SELECT * FROM stripe_products WHERE id = ? AND webapp_id = ?", [(int)$id, $wid]
        );
        if (!$product) { Response::error('Nicht gefunden', 404); return; }

        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $sets = []; $vals = [];

        foreach (['name','description','action_type','action_value'] as $f) {
            if (isset($d[$f])) { $sets[] = "$f = ?"; $vals[] = $d[$f]; }
        }
        if (isset($d['price_eur'])) { $sets[] = "price_eur = ?"; $vals[] = (float)$d['price_eur']; }
        if (isset($d['billing_type'])) { $sets[] = "billing_type = ?"; $vals[] = $d['billing_type']; }
        if (isset($d['billing_interval'])) { $sets[] = "billing_interval = ?"; $vals[] = $d['billing_interval']; }
        if (isset($d['active'])) { $sets[] = "active = ?"; $vals[] = (int)$d['active']; }
        if (isset($d['sort_order'])) { $sets[] = "sort_order = ?"; $vals[] = (int)$d['sort_order']; }

        if (empty($sets)) { Response::error('Keine Änderungen', 422); return; }
        $vals[] = (int)$id; $vals[] = $wid;
        $this->db->execute("UPDATE stripe_products SET " . implode(',', $sets) . " WHERE id = ? AND webapp_id = ?", $vals);

        Response::success(null, 'Produkt aktualisiert.');
    }

    /** DELETE /admin/stripe/products/{id} */
    public function delete(string $id = ''): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        $this->db->execute("DELETE FROM stripe_products WHERE id = ? AND webapp_id = ?", [(int)$id, $wid]);
        Response::success(null, 'Produkt gelöscht.');
    }

    /** POST /admin/stripe/products/{id}/checkout-link */
    public function checkoutLink(string $id = ''): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        $product = $this->db->queryOne(
            "SELECT * FROM stripe_products WHERE id = ? AND webapp_id = ? AND active = 1", [(int)$id, $wid]
        );
        if (!$product) { Response::error('Produkt nicht gefunden', 404); return; }
        if (empty($product->stripe_price_id)) { Response::error('Stripe noch nicht konfiguriert', 422); return; }

        $stripe = new StripeService((int)$wid);
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $base = "{$protocol}://{$host}";
        $mode = $product->billing_type === 'recurring' ? 'subscription' : 'payment';

        $params = [
            'mode' => $mode,
            'line_items[0][price]' => $product->stripe_price_id,
            'line_items[0][quantity]' => 1,
            'success_url' => "{$base}/checkout/success?product_id={$product->id}",
            'cancel_url' => "{$base}/checkout/cancelled",
            'metadata[product_id]' => $product->id,
            'metadata[webapp_id]' => $wid,
            'metadata[action_type]' => $product->action_type,
            'metadata[action_value]' => $product->action_value,
        ];

        // Wenn eingeloggt, customer_email setzen
        $authUser = $GLOBALS['auth_user'] ?? null;
        if ($authUser) {
            $user = $this->db->queryOne("SELECT email FROM users WHERE id = ?", [$authUser->sub]);
            if ($user) $params['customer_email'] = $user->email;
        }

        $session = $stripe->rawPost('/checkout/sessions', $params);
        if (empty($session['url'])) {
            Response::error('Checkout konnte nicht erstellt werden.', 500);
            return;
        }

        Response::success(['checkout_url' => $session['url'], 'session_id' => $session['id']]);
    }

    /**
     * Wird vom Webhook aufgerufen nach erfolgreicher Zahlung.
     * Führt die konfigurierte Aktion aus.
     */
    public static function handlePurchase(array $metadata, string $customerEmail = ''): void
    {
        $productId = (int)($metadata['product_id'] ?? 0);
        $webappId = (int)($metadata['webapp_id'] ?? 0);
        if (!$productId || !$webappId) return;

        $db = Database::getInstance();
        $product = $db->queryOne("SELECT * FROM stripe_products WHERE id = ?", [$productId]);
        if (!$product) return;

        // User finden oder erstellen
        $webapp = $db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) return;

        $user = null;
        if ($customerEmail) {
            $user = $db->queryOne(
                "SELECT * FROM users WHERE email = ? AND tenant_id = ?",
                [$customerEmail, $webapp->tenant_id]
            );
        }

        if (!$user && $customerEmail) {
            // Auto-Account
            $tempPw = bin2hex(random_bytes(4));
            $userId = $db->insert(
                "INSERT INTO users (tenant_id, email, password, name, role, access_level, status, signup_source_type, created_at)
                 VALUES (?,?,?,?,'member','free','active','purchase',NOW())",
                [$webapp->tenant_id, $customerEmail, password_hash($tempPw, PASSWORD_BCRYPT), explode('@', $customerEmail)[0]]
            );
            $user = $db->queryOne("SELECT * FROM users WHERE id = ?", [$userId]);
        }

        if (!$user) return;

        // Aktion ausführen
        switch ($product->action_type) {
            case 'access_level':
                $level = $product->action_value ?: 'premium';
                $db->execute("UPDATE users SET access_level = ? WHERE id = ?", [$level, $user->id]);
                error_log("[StripeProduct] User {$user->id} → access_level={$level}");
                break;

            case 'credits':
                $amount = (int)$product->action_value ?: 100;
                $db->execute(
                    "INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased)
                     VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE balance = balance + ?, total_purchased = total_purchased + ?",
                    [$user->id, $webappId, $amount, $amount, $amount, $amount]
                );
                $bal = $db->queryOne("SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?", [$user->id, $webappId]);
                $db->insert(
                    "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, balance_after, created_at)
                     VALUES (?,?,?,'purchase',?,?,NOW())",
                    [$user->id, $webappId, $amount, "Kauf: {$product->name}", $bal->balance ?? $amount]
                );
                error_log("[StripeProduct] User {$user->id} → +{$amount} Credits");
                break;

            case 'coaching':
                $coachId = (int)$product->action_value ?: 0;
                if (!$coachId) {
                    $admin = $db->queryOne("SELECT id FROM users WHERE tenant_id = ? AND role = 'admin' LIMIT 1", [$webapp->tenant_id]);
                    $coachId = $admin->id ?? 0;
                }
                if ($coachId) {
                    $sid = $db->insert(
                        "INSERT INTO coaching_sessions (webapp_id, coach_id, member_id, title, status, created_at)
                         VALUES (?,?,?,?,'scheduled',NOW())",
                        [$webappId, $coachId, $user->id, $product->name]
                    );
                    $db->insert(
                        "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, created_at)
                         VALUES (?,?,?,'system',NOW())",
                        [$sid, $coachId, "✅ Bezahlt — {$product->name}"]
                    );
                    error_log("[StripeProduct] Coaching Session #{$sid} für User {$user->id}");
                }
                break;

            case 'course':
                $courseId = (int)$product->action_value;
                if ($courseId) {
                    $db->execute(
                        "INSERT IGNORE INTO course_enrollments (user_id, course_id, webapp_id, status, enrolled_at)
                         VALUES (?,?,?,'active',NOW())",
                        [$user->id, $courseId, $webappId]
                    );
                    error_log("[StripeProduct] User {$user->id} → Kurs #{$courseId}");
                }
                break;

            case 'webinar':
                $webinarId = (int)$product->action_value;
                if ($webinarId) {
                    $db->execute(
                        "INSERT IGNORE INTO webinar_registrations (user_id, webinar_id, webapp_id, status, registered_at)
                         VALUES (?,?,?,'confirmed',NOW())",
                        [$user->id, $webinarId, $webappId]
                    );
                    error_log("[StripeProduct] User {$user->id} → Webinar #{$webinarId}");
                }
                break;
        }

        // Audit
        $db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address)
             VALUES (?, 'stripe_product_purchase', 'stripe_products', ?, ?, ?)",
            [$user->id, $productId, json_encode([
                'product' => $product->name, 'action' => $product->action_type,
                'value' => $product->action_value, 'email' => $customerEmail
            ]), $_SERVER['REMOTE_ADDR'] ?? '']
        );
    }
}
