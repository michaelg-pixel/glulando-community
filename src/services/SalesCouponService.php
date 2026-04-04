<?php
/**
 * glulando.de — Sales Coupon Service v1.1
 * v1.1: Bugfix — INTERVAL param, existing coupon return keys, fake tool reference
 * v1.0: KI generiert personalisierte Rabatt-Gutscheine bei Preis-Einwaenden.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesCouponService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function generateCoupon(int $wid, int $userId, int $courseId): ?array
    {
        $rules = $this->db->queryOne(
            "SELECT * FROM sales_discount_rules WHERE webapp_id = ? AND enabled = 1", [$wid]
        );
        if (!$rules) return null;

        if ($rules->allowed_course_ids) {
            $allowed = json_decode($rules->allowed_course_ids, true) ?: [];
            if (!empty($allowed) && !in_array($courseId, $allowed)) return null;
        }

        $todayCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM sales_coupons WHERE webapp_id = ? AND created_at > CURDATE() AND issued_by = 'ki_auto'", [$wid]
        );
        if ((int)($todayCount->cnt ?? 0) >= (int)$rules->max_coupons_per_day) return null;

        // v1.1: Bestehenden Gutschein mit ALLEN Keys zurueckgeben
        $existing = $this->db->queryOne(
            "SELECT id, code, discount_percent, original_price, discounted_price, checkout_url, expires_at
             FROM sales_coupons
             WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND status = 'active' AND expires_at > NOW()",
            [$wid, $userId, $courseId]
        );
        if ($existing) {
            $hoursLeft = max(1, (int)ceil((strtotime($existing->expires_at) - time()) / 3600));
            return [
                'code' => $existing->code,
                'discount_percent' => (int)$existing->discount_percent,
                'original_price' => (float)$existing->original_price,
                'discounted_price' => (float)$existing->discounted_price,
                'checkout_url' => $existing->checkout_url,
                'expires_at' => $existing->expires_at,
                'expires_hours' => $hoursLeft,
                'existing' => true,
            ];
        }

        $totalForMember = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM sales_coupons WHERE webapp_id = ? AND user_id = ? AND course_id = ?",
            [$wid, $userId, $courseId]
        );
        if ((int)($totalForMember->cnt ?? 0) >= (int)$rules->max_coupons_per_member) return null;

        $priceObjections = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_interest_signals
             WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND signal_type = 'objection'
               AND JSON_UNQUOTE(JSON_EXTRACT(signal_data, '$.type')) = 'price'",
            [$wid, $userId, $courseId]
        );
        $step = min(max((int)($priceObjections->cnt ?? 0), 1), 3);

        $discountPercent = match ($step) {
            1 => (int)$rules->escalation_step_1,
            2 => (int)$rules->escalation_step_2,
            default => (int)$rules->escalation_step_3,
        };
        $discountPercent = min($discountPercent, (int)$rules->max_discount_percent);

        $course = $this->db->queryOne(
            "SELECT price, stripe_price_id, digistore_product_id FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $wid]
        );
        if (!$course || (float)($course->price ?? 0) <= 0) return null;

        $originalPrice = (float)$course->price;
        $discountedPrice = round($originalPrice * (1 - $discountPercent / 100), 2);

        if ((float)$rules->min_price_eur > 0 && $discountedPrice < (float)$rules->min_price_eur) {
            $discountedPrice = (float)$rules->min_price_eur;
            $discountPercent = (int)round((1 - $discountedPrice / $originalPrice) * 100);
        }

        $code = $this->generateCode();
        $validityHours = max(1, (int)($rules->coupon_validity_hours ?: 48));

        $stripeCouponId = null;
        $checkoutUrl = null;
        if (!empty($course->stripe_price_id)) {
            $stripeCouponId = $this->createStripeCoupon($wid, $code, $discountPercent, $validityHours);
            $sub = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$wid]);
            $checkoutUrl = "https://" . ($sub->subdomain ?? 'app') . ".glulando.de/courses/{$courseId}/checkout?coupon={$code}";
        } elseif (!empty($course->digistore_product_id)) {
            $checkoutUrl = "https://www.digistore24.com/product/{$course->digistore_product_id}?voucher={$code}";
        }

        // v1.1: INTERVAL sicher interpolieren (int, kein Prepared-Statement-Param)
        $this->db->execute(
            "INSERT INTO sales_coupons (webapp_id, user_id, course_id, code, discount_percent, original_price, discounted_price, stripe_coupon_id, checkout_url, escalation_step, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL {$validityHours} HOUR), NOW())",
            [$wid, $userId, $courseId, $code, $discountPercent, $originalPrice, $discountedPrice, $stripeCouponId, $checkoutUrl, $step]
        );

        ProductRecommendationService::logEvent($wid, 'coupon_generated', $userId, $courseId, 0, 0, [
            'code' => $code, 'discount' => $discountPercent, 'step' => $step,
        ]);

        return [
            'code' => $code,
            'discount_percent' => $discountPercent,
            'original_price' => $originalPrice,
            'discounted_price' => $discountedPrice,
            'checkout_url' => $checkoutUrl,
            'expires_hours' => $validityHours,
            'escalation_step' => $step,
            'existing' => false,
        ];
    }

    public static function redeem(string $code, int $wid): bool
    {
        $db = Database::getInstance();
        $coupon = $db->queryOne(
            "SELECT id FROM sales_coupons WHERE code = ? AND webapp_id = ? AND status = 'active' AND expires_at > NOW()", [$code, $wid]
        );
        if (!$coupon) return false;
        $db->execute("UPDATE sales_coupons SET status = 'redeemed', redeemed_at = NOW() WHERE id = ?", [$coupon->id]);
        return true;
    }

    public static function cleanupExpired(): int
    {
        return Database::getInstance()->execute(
            "UPDATE sales_coupons SET status = 'expired' WHERE status = 'active' AND expires_at <= NOW()"
        );
    }

    // v1.1: Fake-Tool-Referenz entfernt, klare Anweisung stattdessen
    public function buildCouponContext(int $wid, int $userId, int $courseId): string
    {
        $rules = $this->db->queryOne("SELECT * FROM sales_discount_rules WHERE webapp_id = ? AND enabled = 1", [$wid]);
        if (!$rules) return '';

        $existing = $this->db->queryOne(
            "SELECT code, discount_percent, discounted_price, checkout_url, expires_at
             FROM sales_coupons WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND status = 'active' AND expires_at > NOW()",
            [$wid, $userId, $courseId]
        );

        if ($existing) {
            $hours = max(1, (int)ceil((strtotime($existing->expires_at) - time()) / 3600));
            return "\nAKTIVER GUTSCHEIN: {$existing->discount_percent}% mit \"{$existing->code}\" "
                . "(noch {$hours}h). Preis: {$existing->discounted_price} EUR. Link: {$existing->checkout_url}\n"
                . "Erwaehne den Gutschein mit Urgency!\n";
        }

        if ($this->canGenerateCoupon($wid, $userId, $courseId, $rules)) {
            return "\nRABATT MOEGLICH: Beim naechsten Preis-Einwand wird automatisch ein Gutschein erstellt (bis {$rules->max_discount_percent}%). "
                . "Signalisiere dem Member: 'Ich schau mal was ich machen kann...'\n";
        }

        return '';
    }

    private function canGenerateCoupon(int $wid, int $userId, int $courseId, object $rules): bool
    {
        $today = $this->db->queryOne("SELECT COUNT(*) as cnt FROM sales_coupons WHERE webapp_id = ? AND created_at > CURDATE() AND issued_by = 'ki_auto'", [$wid]);
        if ((int)($today->cnt ?? 0) >= (int)$rules->max_coupons_per_day) return false;
        $member = $this->db->queryOne("SELECT COUNT(*) as cnt FROM sales_coupons WHERE webapp_id = ? AND user_id = ? AND course_id = ?", [$wid, $userId, $courseId]);
        return (int)($member->cnt ?? 0) < (int)$rules->max_coupons_per_member;
    }

    private function createStripeCoupon(int $wid, string $code, int $percent, int $hours): ?string
    {
        try {
            $stripeKey = IntegrationKeyHelper::getKey('stripe', $wid);
            if (!$stripeKey) $stripeKey = getenv('STRIPE_SECRET_KEY') ?: '';
            if (empty($stripeKey)) return null;

            $ch = curl_init('https://api.stripe.com/v1/coupons');
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
                CURLOPT_HTTPHEADER => ["Authorization: Bearer {$stripeKey}"],
                CURLOPT_POSTFIELDS => http_build_query([
                    'id' => $code, 'percent_off' => $percent, 'duration' => 'once',
                    'max_redemptions' => 1, 'redeem_by' => time() + ($hours * 3600),
                ]),
            ]);
            $body = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode >= 200 && $httpCode < 300) return json_decode($body, true)['id'] ?? $code;
            error_log("Stripe Coupon: HTTP {$httpCode}");
        } catch (\Throwable $e) { error_log("Stripe Coupon: " . $e->getMessage()); }
        return null;
    }

    private function generateCode(): string
    {
        return 'GL' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    }
}
