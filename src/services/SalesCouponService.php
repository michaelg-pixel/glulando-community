<?php
/**
 * glulando.de — Sales Coupon Service v1.0
 * KI generiert personalisierte Rabatt-Gutscheine bei Preis-Einwaenden.
 *
 * Eskalations-Stufen (Admin konfigurierbar):
 *   Stufe 1: 10% Rabatt (nach erstem Preis-Einwand)
 *   Stufe 2: 15% Rabatt (nach zweitem Preis-Einwand)
 *   Stufe 3: 20% Rabatt (maximaler Rabatt, danach loslassen)
 *
 * Regeln:
 *   - Max X Gutscheine pro Tag pro WebApp
 *   - Max 1 Gutschein pro Member pro Kurs
 *   - Gutschein laeuft nach X Stunden ab (Urgency!)
 *   - Admin kann Min-Preis definieren (kein Rabatt unter X EUR)
 *   - Stripe-Coupon wird automatisch erstellt wenn Stripe aktiv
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

    /**
     * Generiert einen Rabatt-Gutschein fuer einen Member.
     * Returnt Coupon-Daten oder null wenn nicht erlaubt.
     */
    public function generateCoupon(int $wid, int $userId, int $courseId): ?array
    {
        // Regeln laden
        $rules = $this->db->queryOne(
            "SELECT * FROM sales_discount_rules WHERE webapp_id = ? AND enabled = 1",
            [$wid]
        );
        if (!$rules) return null;

        // Kurs-Einschraenkung pruefen
        if ($rules->allowed_course_ids) {
            $allowed = json_decode($rules->allowed_course_ids, true) ?: [];
            if (!empty($allowed) && !in_array($courseId, $allowed)) return null;
        }

        // Tageslimit pruefen
        $todayCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM sales_coupons
             WHERE webapp_id = ? AND created_at > CURDATE() AND issued_by = 'ki_auto'",
            [$wid]
        );
        if ((int)($todayCount->cnt ?? 0) >= (int)$rules->max_coupons_per_day) return null;

        // Member-Limit pruefen (max 1 aktiver Gutschein pro Kurs)
        $existing = $this->db->queryOne(
            "SELECT id, code, discount_percent, discounted_price, checkout_url, expires_at
             FROM sales_coupons
             WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND status = 'active' AND expires_at > NOW()",
            [$wid, $userId, $courseId]
        );
        if ($existing) {
            // Bestehenden Gutschein zurueckgeben (nicht nochmal erstellen)
            return [
                'code' => $existing->code,
                'discount_percent' => (int)$existing->discount_percent,
                'discounted_price' => (float)$existing->discounted_price,
                'checkout_url' => $existing->checkout_url,
                'expires_at' => $existing->expires_at,
                'existing' => true,
            ];
        }

        // Bereits eingeloeste Gutscheine zaehlen (fuer Member-Max)
        $totalForMember = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM sales_coupons WHERE webapp_id = ? AND user_id = ? AND course_id = ?",
            [$wid, $userId, $courseId]
        );
        if ((int)($totalForMember->cnt ?? 0) >= (int)$rules->max_coupons_per_member) return null;

        // Eskalations-Stufe bestimmen (basierend auf bisherigen Preis-Einwaenden)
        $priceObjections = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_interest_signals
             WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND signal_type = 'objection'
               AND JSON_UNQUOTE(JSON_EXTRACT(signal_data, '$.type')) = 'price'",
            [$wid, $userId, $courseId]
        );
        $objCount = (int)($priceObjections->cnt ?? 0);

        $step = min($objCount, 3);
        if ($step < 1) $step = 1;

        $discountPercent = match ($step) {
            1 => (int)$rules->escalation_step_1,
            2 => (int)$rules->escalation_step_2,
            default => (int)$rules->escalation_step_3,
        };
        $discountPercent = min($discountPercent, (int)$rules->max_discount_percent);

        // Kurs-Preis laden
        $course = $this->db->queryOne(
            "SELECT price, stripe_price_id, digistore_product_id FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $wid]
        );
        if (!$course || (float)($course->price ?? 0) <= 0) return null;

        $originalPrice = (float)$course->price;
        $discountedPrice = round($originalPrice * (1 - $discountPercent / 100), 2);

        // Min-Preis pruefen
        if ($discountedPrice < (float)$rules->min_price_eur && (float)$rules->min_price_eur > 0) {
            $discountedPrice = (float)$rules->min_price_eur;
            $discountPercent = (int)round((1 - $discountedPrice / $originalPrice) * 100);
        }

        // Gutschein-Code generieren
        $code = $this->generateCode();
        $validityHours = (int)$rules->coupon_validity_hours ?: 48;

        // Stripe-Coupon erstellen (wenn Stripe aktiv)
        $stripeCouponId = null;
        $checkoutUrl = null;
        if (!empty($course->stripe_price_id)) {
            $stripeCouponId = $this->createStripeCoupon($wid, $code, $discountPercent, $validityHours);
            $admin = $this->db->queryOne(
                "SELECT w.subdomain FROM webapps w WHERE w.id = ?", [$wid]
            );
            $sub = $admin->subdomain ?? 'app';
            $checkoutUrl = "https://{$sub}.glulando.de/courses/{$courseId}/checkout?coupon={$code}";
        } elseif (!empty($course->digistore_product_id)) {
            // Digistore: Gutschein-Code muss manuell im Digistore angelegt werden
            $checkoutUrl = "https://www.digistore24.com/product/{$course->digistore_product_id}?voucher={$code}";
        }

        // Speichern
        $this->db->insert(
            "INSERT INTO sales_coupons (webapp_id, user_id, course_id, code, discount_percent, original_price, discounted_price, stripe_coupon_id, checkout_url, escalation_step, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? HOUR), NOW())",
            [$wid, $userId, $courseId, $code, $discountPercent, $originalPrice, $discountedPrice, $stripeCouponId, $checkoutUrl, $step, $validityHours]
        );

        // Revenue-Event loggen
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

    /**
     * Gutschein einloesen (vom Checkout-Webhook aufgerufen).
     */
    public static function redeem(string $code, int $wid): bool
    {
        $db = Database::getInstance();
        $coupon = $db->queryOne(
            "SELECT id FROM sales_coupons WHERE code = ? AND webapp_id = ? AND status = 'active' AND expires_at > NOW()",
            [$code, $wid]
        );
        if (!$coupon) return false;

        $db->execute("UPDATE sales_coupons SET status = 'redeemed', redeemed_at = NOW() WHERE id = ?", [$coupon->id]);
        return true;
    }

    /**
     * Abgelaufene Gutscheine bereinigen (daily Cron).
     */
    public static function cleanupExpired(): int
    {
        $db = Database::getInstance();
        return $db->execute(
            "UPDATE sales_coupons SET status = 'expired' WHERE status = 'active' AND expires_at <= NOW()"
        );
    }

    /**
     * Baut den Prompt-Block fuer den SalesChatResponder.
     */
    public function buildCouponContext(int $wid, int $userId, int $courseId): string
    {
        $rules = $this->db->queryOne(
            "SELECT * FROM sales_discount_rules WHERE webapp_id = ? AND enabled = 1", [$wid]
        );
        if (!$rules) return '';

        $existing = $this->db->queryOne(
            "SELECT code, discount_percent, discounted_price, checkout_url, expires_at
             FROM sales_coupons
             WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND status = 'active' AND expires_at > NOW()",
            [$wid, $userId, $courseId]
        );

        if ($existing) {
            $hours = max(1, (int)ceil((strtotime($existing->expires_at) - time()) / 3600));
            return "\nAKTIVER GUTSCHEIN: {$existing->discount_percent}% Rabatt mit Code \"{$existing->code}\" "
                . "(noch {$hours}h gueltig). Preis: {$existing->discounted_price} EUR. "
                . "Checkout: {$existing->checkout_url}\n"
                . "→ Erwaehne den Gutschein! Er laeuft bald ab (Urgency).\n";
        }

        // Pruefen ob ein neuer Gutschein moeglich waere
        $canGenerate = $this->canGenerateCoupon($wid, $userId, $courseId, $rules);
        if ($canGenerate) {
            return "\nRABATT MOEGLICH: Du kannst einen Gutschein anbieten (bis zu {$rules->max_discount_percent}%). "
                . "Sage: 'Ich hab da was fuer dich — ich kann dir X% Rabatt geben.' "
                . "Nutze die Funktion [GENERATE_COUPON] um den Gutschein zu erstellen.\n";
        }

        return '';
    }

    private function canGenerateCoupon(int $wid, int $userId, int $courseId, object $rules): bool
    {
        $todayCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM sales_coupons WHERE webapp_id = ? AND created_at > CURDATE() AND issued_by = 'ki_auto'",
            [$wid]
        );
        if ((int)($todayCount->cnt ?? 0) >= (int)$rules->max_coupons_per_day) return false;

        $memberCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM sales_coupons WHERE webapp_id = ? AND user_id = ? AND course_id = ?",
            [$wid, $userId, $courseId]
        );
        if ((int)($memberCount->cnt ?? 0) >= (int)$rules->max_coupons_per_member) return false;

        return true;
    }

    private function createStripeCoupon(int $wid, string $code, int $percent, int $hours): ?string
    {
        try {
            $stripeKey = IntegrationKeyHelper::getKey('stripe', $wid);
            if (!$stripeKey) $stripeKey = getenv('STRIPE_SECRET_KEY') ?: '';
            if (empty($stripeKey)) return null;

            $ch = curl_init('https://api.stripe.com/v1/coupons');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ["Authorization: Bearer {$stripeKey}"],
                CURLOPT_POSTFIELDS => http_build_query([
                    'id' => $code,
                    'percent_off' => $percent,
                    'duration' => 'once',
                    'max_redemptions' => 1,
                    'redeem_by' => time() + ($hours * 3600),
                ]),
                CURLOPT_TIMEOUT => 15,
            ]);
            $body = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode >= 200 && $httpCode < 300) {
                $data = json_decode($body, true);
                return $data['id'] ?? $code;
            }
            error_log("Stripe Coupon Error: HTTP {$httpCode} — {$body}");
        } catch (\Throwable $e) {
            error_log("Stripe Coupon: " . $e->getMessage());
        }
        return null;
    }

    private function generateCode(): string
    {
        return 'GL' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    }
}
