<?php
/**
 * glulando.de — Course Checkout Service v1.1
 * v1.1: 7 Preisstufen + smarte Auto-Zuordnung nach Video-Anzahl
 *
 * 7 Stufen: 27€ → 47€ → 97€ → 197€ → 297€ → 397€ → 497€
 * Checkout per Metadata: 7 Stripe-Produkte fuer 100+ Kurse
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

    public function getTiers(): array
    {
        return $this->db->query(
            "SELECT * FROM course_price_tiers WHERE webapp_id = ? AND active = 1 ORDER BY price_eur ASC",
            [$this->webappId]
        ) ?: [];
    }

    public function createTier(string $name, float $price, string $description = ''): ?int
    {
        $stripeKey = $this->getStripeKey();
        $stripeProductId = null;
        $stripePriceId = null;

        if ($stripeKey) {
            $product = $this->stripeRequest('products', ['name' => $name, 'description' => $description ?: "Kurs-Preisstufe: {$name}"], $stripeKey);
            $stripeProductId = $product['id'] ?? null;
            if ($stripeProductId) {
                $priceObj = $this->stripeRequest('prices', ['product' => $stripeProductId, 'unit_amount' => (int)($price * 100), 'currency' => 'eur'], $stripeKey);
                $stripePriceId = $priceObj['id'] ?? null;
            }
        }

        return $this->db->insert(
            "INSERT INTO course_price_tiers (webapp_id, name, price_eur, stripe_product_id, stripe_price_id, description, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$this->webappId, $name, $price, $stripeProductId, $stripePriceId, $description]
        );
    }

    public function assignTier(int $courseId, int $tierId): bool
    {
        $tier = $this->db->queryOne("SELECT id, price_eur FROM course_price_tiers WHERE id = ? AND webapp_id = ?", [$tierId, $this->webappId]);
        if (!$tier) return false;
        $this->db->execute("UPDATE courses SET price_tier_id = ?, price = ? WHERE id = ? AND webapp_id = ?", [$tierId, $tier->price_eur, $courseId, $this->webappId]);
        return true;
    }

    /**
     * v1.1: Smarte Auto-Zuordnung fuer 7 Stufen nach Video-Anzahl
     *   1-3 Videos  → Stufe 1 (27€ Kompakt)
     *   4-5 Videos  → Stufe 2 (47€ Standard)
     *   6-8 Videos  → Stufe 3 (97€ Premium)
     *   9-12 Videos → Stufe 4 (197€ Masterclass)
     *   13-18 Videos → Stufe 5 (297€ Expert)
     *   19-25 Videos → Stufe 6 (397€ Business)
     *   26+ Videos  → Stufe 7 (497€ Elite)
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

        $thresholds = [3, 5, 8, 12, 18, 25, 999];
        $assigned = 0;

        foreach ($courses ?: [] as $c) {
            $videos = (int)$c->video_count;
            $tierIdx = 0;
            foreach ($thresholds as $i => $max) {
                if ($videos <= $max) { $tierIdx = $i; break; }
            }
            $tierIdx = min($tierIdx, count($tiers) - 1);
            $this->assignTier((int)$c->id, (int)$tiers[$tierIdx]->id);
            $assigned++;
        }

        return $assigned;
    }

    /**
     * Stripe Checkout Session erstellen — Agent oder Frontend
     */
    public function generateCheckoutUrl(int $courseId, int $userId, ?string $email = null): ?string
    {
        $course = $this->db->queryOne(
            "SELECT c.*, cpt.stripe_price_id, cpt.price_eur as tier_price, cpt.name as tier_name
             FROM courses c LEFT JOIN course_price_tiers cpt ON cpt.id = c.price_tier_id
             WHERE c.id = ? AND c.webapp_id = ?",
            [$courseId, $this->webappId]
        );
        if (!$course || $course->access_level === 'free') return null;

        $enrolled = $this->db->queryOne("SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?", [$userId, $courseId]);
        if ($enrolled) return null;

        $stripePriceId = $course->stripe_price_id;
        $price = (float)($course->tier_price ?: $course->price ?: 0);
        if (empty($stripePriceId) && $price <= 0) return null;

        $stripeKey = $this->getStripeKey();
        if (!$stripeKey) return null;

        if (!$email) { $user = $this->db->queryOne("SELECT email FROM users WHERE id = ?", [$userId]); $email = $user->email ?? null; }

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

    /**
     * Webhook: Kurs nach Kauf freischalten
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
        $existing = $db->queryOne("SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?", [$userId, $courseId]);
        if ($existing) return true;

        $orderId = $session['id'] ?? $session['payment_intent'] ?? '';
        $db->insert("INSERT INTO course_enrollments (user_id, course_id, webapp_id, source, status, order_id, enrolled_at) VALUES (?, ?, ?, 'stripe', 'active', ?, NOW())", [$userId, $courseId, $webappId, $orderId]);

        try { SalesEscalationService::trackSignal($webappId, $userId, $courseId, 'enrolled', ['source' => 'stripe', 'order_id' => $orderId, 'amount' => ($session['amount_total'] ?? 0) / 100]); } catch (\Throwable $e) {}

        return true;
    }

    private function stripeRequest(string $endpoint, array $data, string $key): array
    {
        $ch = curl_init("https://api.stripe.com/v1/{$endpoint}");
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($data), CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ["Authorization: Bearer {$key}"], CURLOPT_TIMEOUT => 30]);
        $body = curl_exec($ch); curl_close($ch);
        return json_decode($body, true) ?: [];
    }

    private function getStripeKey(): string
    {
        $config = $this->db->queryOne("SELECT stripe_secret_key FROM webapp_api_configs WHERE webapp_id = ?", [$this->webappId]);
        if ($config && !empty($config->stripe_secret_key)) { $dec = EncryptionService::getInstance()->decryptSafe($config->stripe_secret_key); if ($dec) return $dec; }
        $ps = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'stripe_secret_key'");
        if ($ps && !empty($ps->value)) return $ps->value;
        return getenv('STRIPE_SECRET_KEY') ?: '';
    }
}
