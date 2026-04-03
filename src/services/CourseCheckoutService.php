<?php
/**
 * glulando.de — Course Checkout Service v1.0
 * Schlankes Kurs-Checkout: 3-4 Preisstufen statt 100 Stripe-Produkte.
 *
 * Prinzip:
 *   Admin legt 3-4 Preisstufen an (z.B. 27€, 47€, 97€)
 *   Jeder Kurs wird einer Stufe zugeordnet
 *   Checkout nutzt die Stufen-Price-ID + course_id als Metadata
 *   Webhook liest Metadata → schaltet genau den richtigen Kurs frei
 *
 * Fuer den KI-Agent: generateCheckoutUrl() gibt einen Link zurueck
 * den der Agent dem Member im Chat schicken kann.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseCheckoutService
{
    private Database $db;
    private int $webappId;

    public function __construct(int $webappId)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
    }

    // ═══════════════════════════════════════════
    // Preisstufen verwalten (Admin)
    // ═══════════════════════════════════════════

    public function getTiers(): array
    {
        return $this->db->query(
            "SELECT * FROM course_price_tiers WHERE webapp_id = ? AND active = 1 ORDER BY price_eur ASC",
            [$this->webappId]
        ) ?: [];
    }

    /**
     * Erstellt Preisstufe + Stripe-Produkt automatisch
     */
    public function createTier(string $name, float $price, string $description = ''): ?int
    {
        $stripeKey = $this->getStripeKey();
        $stripeProductId = null;
        $stripePriceId = null;

        if ($stripeKey) {
            // Stripe Product anlegen
            $product = $this->stripeRequest('products', [
                'name' => $name,
                'description' => $description ?: "Kurs-Preisstufe: {$name}",
            ], $stripeKey);
            $stripeProductId = $product['id'] ?? null;

            // Stripe Price anlegen
            if ($stripeProductId) {
                $priceObj = $this->stripeRequest('prices', [
                    'product' => $stripeProductId,
                    'unit_amount' => (int)($price * 100),
                    'currency' => 'eur',
                ], $stripeKey);
                $stripePriceId = $priceObj['id'] ?? null;
            }
        }

        return $this->db->insert(
            "INSERT INTO course_price_tiers (webapp_id, name, price_eur, stripe_product_id, stripe_price_id, description, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$this->webappId, $name, $price, $stripeProductId, $stripePriceId, $description]
        );
    }

    /**
     * Kurs einer Preisstufe zuordnen
     */
    public function assignTier(int $courseId, int $tierId): bool
    {
        $tier = $this->db->queryOne("SELECT id, price_eur FROM course_price_tiers WHERE id = ? AND webapp_id = ?", [$tierId, $this->webappId]);
        if (!$tier) return false;

        $this->db->execute(
            "UPDATE courses SET price_tier_id = ?, price = ? WHERE id = ? AND webapp_id = ?",
            [$tierId, $tier->price_eur, $courseId, $this->webappId]
        );
        return true;
    }

    /**
     * Alle Kurse automatisch einer Stufe zuordnen basierend auf Laenge
     */
    public function autoAssignTiers(): int
    {
        $tiers = $this->getTiers();
        if (empty($tiers)) return 0;

        $courses = $this->db->query(
            "SELECT c.id, (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as video_count
             FROM courses c WHERE c.webapp_id = ? AND c.price_tier_id IS NULL AND c.status = 'published'",
            [$this->webappId]
        );

        $assigned = 0;
        foreach ($courses ?: [] as $c) {
            $videos = (int)$c->video_count;
            // Einfache Zuordnung: kurz→guenstig, lang→teuer
            $tierIdx = min(count($tiers) - 1, (int)floor($videos / 5));
            $tier = $tiers[$tierIdx];
            $this->assignTier((int)$c->id, (int)$tier->id);
            $assigned++;
        }

        return $assigned;
    }

    // ═══════════════════════════════════════════
    // Checkout (fuer Agent + Frontend)
    // ═══════════════════════════════════════════

    /**
     * Erstellt Stripe Checkout Session fuer einen Kurs
     * Gibt die Checkout-URL zurueck die der Agent teilen kann
     */
    public function generateCheckoutUrl(int $courseId, int $userId, ?string $email = null): ?string
    {
        $course = $this->db->queryOne(
            "SELECT c.*, cpt.stripe_price_id, cpt.price_eur as tier_price, cpt.name as tier_name
             FROM courses c
             LEFT JOIN course_price_tiers cpt ON cpt.id = c.price_tier_id
             WHERE c.id = ? AND c.webapp_id = ?",
            [$courseId, $this->webappId]
        );

        if (!$course) return null;
        if ($course->access_level === 'free') return null; // Kostenlos → kein Checkout noetig

        // Schon enrolled?
        $enrolled = $this->db->queryOne(
            "SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?",
            [$userId, $courseId]
        );
        if ($enrolled) return null;

        $stripePriceId = $course->stripe_price_id;
        $price = (float)($course->tier_price ?: $course->price ?: 0);
        if (empty($stripePriceId) && $price <= 0) return null;

        $stripeKey = $this->getStripeKey();
        if (!$stripeKey) return null;

        // User-Email laden falls nicht uebergeben
        if (!$email) {
            $user = $this->db->queryOne("SELECT email FROM users WHERE id = ?", [$userId]);
            $email = $user->email ?? null;
        }

        $webapp = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$this->webappId]);
        $tenant = $this->db->queryOne("SELECT subdomain FROM tenants WHERE id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$this->webappId]);
        $sub = $tenant->subdomain ?? $webapp->subdomain ?? 'app';
        $baseUrl = "https://{$sub}.glulando.de";

        $sessionData = [
            'mode' => 'payment',
            'success_url' => "{$baseUrl}/dashboard?course_purchased={$courseId}&checkout=success",
            'cancel_url'  => "{$baseUrl}/dashboard?checkout=cancelled",
            'customer_creation' => 'always',
            'metadata[course_id]' => $courseId,
            'metadata[user_id]'   => $userId,
            'metadata[webapp_id]' => $this->webappId,
            'metadata[type]'      => 'course_purchase',
        ];

        if ($email) $sessionData['customer_email'] = $email;

        if (!empty($stripePriceId)) {
            $sessionData['line_items[0][price]'] = $stripePriceId;
            $sessionData['line_items[0][quantity]'] = 1;
        } else {
            $sessionData['line_items[0][quantity]'] = 1;
            $sessionData['line_items[0][price_data][currency]'] = 'eur';
            $sessionData['line_items[0][price_data][unit_amount]'] = (int)($price * 100);
            $sessionData['line_items[0][price_data][product_data][name]'] = $course->title;
        }

        $session = $this->stripeRequest('checkout/sessions', $sessionData, $stripeKey);
        return $session['url'] ?? null;
    }

    // ═══════════════════════════════════════════
    // Webhook: Kurs nach Kauf freischalten
    // ═══════════════════════════════════════════

    /**
     * Wird vom Stripe-Webhook aufgerufen bei checkout.session.completed
     * Liest course_id + user_id aus Metadata → enrolled Member
     */
    public static function handleWebhook(array $session): bool
    {
        $metadata = $session['metadata'] ?? [];
        if (($metadata['type'] ?? '') !== 'course_purchase') return false;

        $courseId = (int)($metadata['course_id'] ?? 0);
        $userId   = (int)($metadata['user_id'] ?? 0);
        $webappId = (int)($metadata['webapp_id'] ?? 0);

        if (!$courseId || !$userId || !$webappId) return false;

        $db = Database::getInstance();

        // Bereits enrolled?
        $existing = $db->queryOne(
            "SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?",
            [$userId, $courseId]
        );
        if ($existing) return true;

        // Enrollment erstellen
        $orderId = $session['id'] ?? $session['payment_intent'] ?? '';
        $db->insert(
            "INSERT INTO course_enrollments (user_id, course_id, webapp_id, source, status, order_id, enrolled_at) VALUES (?, ?, ?, 'stripe', 'active', ?, NOW())",
            [$userId, $courseId, $webappId, $orderId]
        );

        // Signal tracken
        try {
            SalesEscalationService::trackSignal($webappId, $userId, $courseId, 'enrolled', [
                'source' => 'stripe', 'order_id' => $orderId,
                'amount' => ($session['amount_total'] ?? 0) / 100,
            ]);
        } catch (\Throwable $e) {}

        error_log("[CourseCheckout] Enrolled: User {$userId} → Course {$courseId} (Webapp {$webappId})");
        return true;
    }

    // ═══════════════════════════════════════════
    // Helpers
    // ═══════════════════════════════════════════

    private function stripeRequest(string $endpoint, array $data, string $key): array
    {
        $ch = curl_init("https://api.stripe.com/v1/{$endpoint}");
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bearer {$key}"],
            CURLOPT_TIMEOUT => 30,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
        return json_decode($body, true) ?: [];
    }

    private function getStripeKey(): string
    {
        $config = $this->db->queryOne("SELECT stripe_secret_key FROM webapp_api_configs WHERE webapp_id = ?", [$this->webappId]);
        if ($config && !empty($config->stripe_secret_key)) {
            $dec = EncryptionService::getInstance()->decryptSafe($config->stripe_secret_key);
            if ($dec) return $dec;
        }
        $ps = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'stripe_secret_key'");
        if ($ps && !empty($ps->value)) return $ps->value;
        return getenv('STRIPE_SECRET_KEY') ?: '';
    }
}
