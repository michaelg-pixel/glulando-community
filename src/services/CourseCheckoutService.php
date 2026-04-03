<?php
/**
 * glulando.de — Course Checkout Service v1.2
 * v1.2: 9 Preisstufen inkl. Platin + Diamond
 *
 * 27€ → 47€ → 97€ → 197€ → 297€ → 397€ → 497€ → 799€ → 999€
 * 9 Stripe-Produkte fuer unbegrenzt viele Kurse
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
        $spId = null; $prId = null;
        if ($stripeKey) {
            $p = $this->stripeRequest('products', ['name' => $name, 'description' => $description ?: $name], $stripeKey);
            $spId = $p['id'] ?? null;
            if ($spId) { $pr = $this->stripeRequest('prices', ['product' => $spId, 'unit_amount' => (int)($price * 100), 'currency' => 'eur'], $stripeKey); $prId = $pr['id'] ?? null; }
        }
        return $this->db->insert("INSERT INTO course_price_tiers (webapp_id, name, price_eur, stripe_product_id, stripe_price_id, description, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())", [$this->webappId, $name, $price, $spId, $prId, $description]);
    }

    public function assignTier(int $courseId, int $tierId): bool
    {
        $tier = $this->db->queryOne("SELECT id, price_eur FROM course_price_tiers WHERE id = ? AND webapp_id = ?", [$tierId, $this->webappId]);
        if (!$tier) return false;
        $this->db->execute("UPDATE courses SET price_tier_id = ?, price = ? WHERE id = ? AND webapp_id = ?", [$tierId, $tier->price_eur, $courseId, $this->webappId]);
        return true;
    }

    /**
     * v1.2: Auto-Zuordnung fuer 9 Stufen
     *   1-3   → 27€ Kompakt       5-6   → 97€ Premium
     *   4     → 47€ Standard       7-10  → 197€ Masterclass
     *   11-15 → 297€ Expert       16-22 → 397€ Business
     *   23-30 → 497€ Elite        31-40 → 799€ Platin
     *   41+   → 999€ Diamond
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

        // Schwellenwerte: Videos bis → Stufe
        $thresholds = [3, 4, 6, 10, 15, 22, 30, 40, 9999];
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

    public function generateCheckoutUrl(int $courseId, int $userId, ?string $email = null): ?string
    {
        $course = $this->db->queryOne("SELECT c.*, cpt.stripe_price_id, cpt.price_eur as tier_price, cpt.name as tier_name FROM courses c LEFT JOIN course_price_tiers cpt ON cpt.id = c.price_tier_id WHERE c.id = ? AND c.webapp_id = ?", [$courseId, $this->webappId]);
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

        $sd = ['mode'=>'payment', 'success_url'=>"{$baseUrl}/dashboard?course_purchased={$courseId}&checkout=success", 'cancel_url'=>"{$baseUrl}/dashboard?checkout=cancelled", 'customer_creation'=>'always', 'metadata[course_id]'=>$courseId, 'metadata[user_id]'=>$userId, 'metadata[webapp_id]'=>$this->webappId, 'metadata[type]'=>'course_purchase'];
        if ($email) $sd['customer_email'] = $email;
        if (!empty($stripePriceId)) { $sd['line_items[0][price]'] = $stripePriceId; $sd['line_items[0][quantity]'] = 1; }
        else { $sd['line_items[0][quantity]'] = 1; $sd['line_items[0][price_data][currency]'] = 'eur'; $sd['line_items[0][price_data][unit_amount]'] = (int)($price * 100); $sd['line_items[0][price_data][product_data][name]'] = $course->title; }

        $session = $this->stripeRequest('checkout/sessions', $sd, $stripeKey);
        return $session['url'] ?? null;
    }

    public static function handleWebhook(array $session): bool
    {
        $m = $session['metadata'] ?? [];
        if (($m['type'] ?? '') !== 'course_purchase') return false;
        $cid = (int)($m['course_id'] ?? 0); $uid = (int)($m['user_id'] ?? 0); $wid = (int)($m['webapp_id'] ?? 0);
        if (!$cid || !$uid || !$wid) return false;
        $db = Database::getInstance();
        if ($db->queryOne("SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?", [$uid, $cid])) return true;
        $oid = $session['id'] ?? $session['payment_intent'] ?? '';
        $db->insert("INSERT INTO course_enrollments (user_id, course_id, webapp_id, source, status, order_id, enrolled_at) VALUES (?, ?, ?, 'stripe', 'active', ?, NOW())", [$uid, $cid, $wid, $oid]);
        try { SalesEscalationService::trackSignal($wid, $uid, $cid, 'enrolled', ['source'=>'stripe', 'amount'=>($session['amount_total'] ?? 0) / 100]); } catch (\Throwable $e) {}
        return true;
    }

    private function stripeRequest(string $ep, array $d, string $k): array
    {
        $ch = curl_init("https://api.stripe.com/v1/{$ep}"); curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($d), CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>["Authorization: Bearer {$k}"], CURLOPT_TIMEOUT=>30]); $b = curl_exec($ch); curl_close($ch); return json_decode($b, true) ?: [];
    }

    private function getStripeKey(): string
    {
        $c = $this->db->queryOne("SELECT stripe_secret_key FROM webapp_api_configs WHERE webapp_id = ?", [$this->webappId]);
        if ($c && !empty($c->stripe_secret_key)) { $d = EncryptionService::getInstance()->decryptSafe($c->stripe_secret_key); if ($d) return $d; }
        $ps = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'stripe_secret_key'");
        if ($ps && !empty($ps->value)) return $ps->value;
        return getenv('STRIPE_SECRET_KEY') ?: '';
    }
}
