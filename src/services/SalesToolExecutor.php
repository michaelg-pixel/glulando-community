<?php
/**
 * glulando.de — Sales Tool Executor v1.0
 *
 * Router fuer die 7 sales_* Tool-Calls der KI.
 * Delegiert an bestehende Services wo moeglich:
 *  - ProductRecommendationService (Tracking, Matching)
 *  - SalesCouponService            (Coupon-Generierung)
 *  - StripeService / DigistoreTrackingService (Checkout-Links)
 *
 * Einheitliches Response-Format:
 *   [
 *     'status' => 'success'|'error'|'skipped',
 *     'tool'   => 'sales_xxx',
 *     'output' => [...],   // tool-spezifisch
 *     'ui_card'=> null|array,  // optionale Pitch-/CTA-Karte fuer Chat
 *   ]
 *
 * Wird vom ChatActionMiddleware / AgentToolRequestParser aufgerufen
 * wenn der Sales-Agent einen tool_call liefert.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesToolExecutor
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function execute(string $toolName, array $args, int $webappId, int $actorUserId): array
    {
        // Feature-Flag-Guard
        $flag = $this->db->queryOne(
            "SELECT enabled FROM feature_flags WHERE webapp_id = ? AND feature = 'sales_agent'",
            [$webappId]
        );
        if (!$flag || (int)$flag->enabled !== 1) {
            return $this->err($toolName, 'sales_agent_not_enabled');
        }

        return match ($toolName) {
            'sales_present_offer'     => $this->presentOffer($args, $webappId, $actorUserId),
            'sales_create_checkout'   => $this->createCheckout($args, $webappId, $actorUserId),
            'sales_handle_objection'  => $this->handleObjection($args, $webappId, $actorUserId),
            'sales_schedule_call'     => $this->scheduleCall($args, $webappId, $actorUserId),
            'sales_followup_sequence' => $this->followupSequence($args, $webappId, $actorUserId),
            'sales_trigger_upsell'    => $this->triggerUpsell($args, $webappId, $actorUserId),
            'sales_track_funnel'      => $this->trackFunnel($args, $webappId, $actorUserId),
            default                   => $this->err($toolName, 'unknown_tool'),
        };
    }

    /** Tool 1: Produkt im Chat pitchen */
    private function presentOffer(array $args, int $webappId, int $actorUserId): array
    {
        $productId = (int)($args['product_id'] ?? 0);
        $userId    = (int)($args['user_id'] ?? $actorUserId);
        $angle     = $args['angle'] ?? 'benefit';

        $p = $this->db->queryOne(
            "SELECT id, name, description, price_eur, billing_type, category,
                    purchase_url, image_url, ai_pitch_hint, pain_points, benefits,
                    upsell_product_id
             FROM product_catalog WHERE id = ? AND webapp_id = ? AND active = 1",
            [$productId, $webappId]
        );
        if (!$p) return $this->err('sales_present_offer', 'product_not_found');

        // Revenue-Tracking nutzen
        try {
            (new ProductRecommendationService())->trackRecommendationShown(
                $webappId, $userId, (int)$p->id, 0.9
            );
        } catch (\Throwable $e) { /* non-fatal */ }

        $this->logFunnel($webappId, $userId, 'pitched', (int)$p->id, "angle={$angle}");

        return [
            'status' => 'success',
            'tool'   => 'sales_present_offer',
            'output' => ['product_id' => (int)$p->id, 'angle' => $angle],
            'ui_card' => [
                'type'        => 'product_offer',
                'title'       => $p->name,
                'description' => $p->description,
                'image'       => $p->image_url,
                'price_eur'   => (float)$p->price_eur,
                'billing'     => $p->billing_type,
                'cta_label'   => '\ud83d\udecd\ufe0f Jetzt ansehen',
                'cta_action'  => 'create_checkout',
                'product_id'  => (int)$p->id,
                'angle'       => $angle,
            ],
        ];
    }

    /** Tool 2: Checkout-Link erstellen (Stripe/Digistore/custom) */
    private function createCheckout(array $args, int $webappId, int $actorUserId): array
    {
        $productId = (int)($args['product_id'] ?? 0);
        $userId    = (int)($args['user_id'] ?? $actorUserId);
        $couponCode = trim((string)($args['coupon'] ?? ''));

        $p = $this->db->queryOne(
            "SELECT id, name, price_eur, purchase_url, affiliate_promo_url,
                    ref_stripe_product_id, ref_digistore_product_id, source
             FROM product_catalog WHERE id = ? AND webapp_id = ?",
            [$productId, $webappId]
        );
        if (!$p) return $this->err('sales_create_checkout', 'product_not_found');

        $url = null;

        // Prioritaet: Stripe > Digistore > purchase_url > affiliate
        if ($p->ref_stripe_product_id && class_exists(StripeService::class)) {
            try {
                $svc = new StripeService();
                if (method_exists($svc, 'createCheckoutSession')) {
                    $url = $svc->createCheckoutSession(
                        $webappId, $userId, (int)$p->ref_stripe_product_id, $couponCode ?: null
                    );
                }
            } catch (\Throwable $e) { error_log('[SalesToolExecutor] Stripe error: ' . $e->getMessage()); }
        }
        if (!$url && $p->ref_digistore_product_id) {
            $url = "https://www.digistore24.com/product/{$p->ref_digistore_product_id}";
            if ($couponCode) $url .= '?coupon=' . urlencode($couponCode);
        }
        if (!$url) $url = $p->purchase_url ?: $p->affiliate_promo_url;

        if (!$url) return $this->err('sales_create_checkout', 'no_checkout_url_configured');

        $this->logFunnel($webappId, $userId, 'checkout', (int)$p->id, "coupon={$couponCode}");

        return [
            'status' => 'success',
            'tool'   => 'sales_create_checkout',
            'output' => ['checkout_url' => $url, 'product_id' => (int)$p->id],
            'ui_card' => [
                'type'        => 'checkout_cta',
                'title'       => $p->name,
                'price_eur'   => (float)$p->price_eur,
                'cta_label'   => '\ud83d\udcb3 Zum Checkout',
                'cta_url'     => $url,
                'coupon'      => $couponCode ?: null,
            ],
        ];
    }

    /** Tool 3: Einwand behandeln (Feel-Felt-Found) */
    private function handleObjection(array $args, int $webappId, int $actorUserId): array
    {
        $type       = $args['objection_type'] ?? 'other';
        $memberText = $args['member_text'] ?? '';
        $productId  = (int)($args['product_id'] ?? 0);
        $userId     = $actorUserId;

        // Bei Preis-Einwand: Coupon anbieten wenn SalesCouponService existiert
        $coupon = null;
        if ($type === 'price' && class_exists(SalesCouponService::class) && $productId) {
            try {
                $svc = new SalesCouponService();
                if (method_exists($svc, 'generateForUser')) {
                    $coupon = $svc->generateForUser($webappId, $userId, $productId);
                }
            } catch (\Throwable $e) { /* non-fatal */ }
        }

        $this->logFunnel($webappId, $userId, 'objection', $productId, $type);

        // Keine UI-Card - die Antwort gibt die LLM basierend auf Hint
        return [
            'status' => 'success',
            'tool'   => 'sales_handle_objection',
            'output' => [
                'objection_type' => $type,
                'coupon_code'    => $coupon['code'] ?? null,
                'strategy_hint'  => $this->objectionStrategy($type),
            ],
            'ui_card' => null,
        ];
    }

    /** Tool 4: Discovery-Call buchen */
    private function scheduleCall(array $args, int $webappId, int $actorUserId): array
    {
        $userId    = (int)($args['user_id'] ?? $actorUserId);
        $bookingId = (int)($args['booking_id'] ?? 0);
        $topic     = $args['topic'] ?? 'Discovery-Call';

        if (!$bookingId) {
            // Fallback: aktivsten Booking-Slot der Webapp nutzen
            $b = $this->db->queryOne(
                "SELECT id FROM booking_setups WHERE webapp_id = ? AND active = 1 ORDER BY id ASC LIMIT 1",
                [$webappId]
            );
            if ($b) $bookingId = (int)$b->id;
        }
        if (!$bookingId) return $this->err('sales_schedule_call', 'no_booking_setup_available');

        $w = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        $bookingUrl = "https://{$w->subdomain}.glulando.de/booking/{$bookingId}";

        return [
            'status' => 'success',
            'tool'   => 'sales_schedule_call',
            'output' => ['booking_url' => $bookingUrl, 'booking_id' => $bookingId],
            'ui_card' => [
                'type'      => 'booking_cta',
                'title'     => $topic,
                'cta_label' => '\ud83d\udcc5 Termin buchen',
                'cta_url'   => $bookingUrl,
            ],
        ];
    }

    /** Tool 5: Follow-up-Sequence triggern */
    private function followupSequence(array $args, int $webappId, int $actorUserId): array
    {
        $userId    = (int)($args['user_id'] ?? $actorUserId);
        $productId = (int)($args['product_id'] ?? 0);
        $sequence  = $args['sequence'] ?? 'warm';

        // sales_reply_queue nutzen oder eigene sales_followups Tabelle? Wir nutzen existing.
        // Fuer jetzt: in crm_activities loggen + Admin-Notification
        try {
            $this->db->insert(
                "INSERT INTO crm_activities
                    (webapp_id, user_id, activity_type, metadata, created_at)
                 VALUES (?, ?, 'followup_queued', ?, NOW())",
                [$webappId, $userId, json_encode([
                    'product_id' => $productId,
                    'sequence'   => $sequence,
                    'triggered_by' => 'sales_agent',
                ])]
            );
        } catch (\Throwable $e) { /* non-fatal */ }

        $this->logFunnel($webappId, $userId, 'pitched', $productId, "followup={$sequence}");

        return [
            'status' => 'success',
            'tool'   => 'sales_followup_sequence',
            'output' => ['queued' => true, 'sequence' => $sequence],
            'ui_card' => null,
        ];
    }

    /** Tool 6: Upsell anbieten (nach Kauf) */
    private function triggerUpsell(array $args, int $webappId, int $actorUserId): array
    {
        $userId             = (int)($args['user_id'] ?? $actorUserId);
        $purchasedProductId = (int)($args['purchased_product_id'] ?? 0);

        $p = $this->db->queryOne(
            "SELECT upsell_product_id FROM product_catalog WHERE id = ? AND webapp_id = ?",
            [$purchasedProductId, $webappId]
        );
        if (!$p || !$p->upsell_product_id) {
            return $this->err('sales_trigger_upsell', 'no_upsell_configured');
        }

        // Delegiere an presentOffer fuer das Upsell-Produkt
        return $this->presentOffer([
            'product_id' => (int)$p->upsell_product_id,
            'user_id'    => $userId,
            'angle'      => 'urgency',
        ], $webappId, $actorUserId);
    }

    /** Tool 7: CRM-Funnel-Event loggen */
    private function trackFunnel(array $args, int $webappId, int $actorUserId): array
    {
        $userId    = (int)($args['user_id'] ?? $actorUserId);
        $stage     = $args['stage'] ?? 'signal';
        $productId = (int)($args['product_id'] ?? 0);
        $notes     = $args['notes'] ?? '';

        $this->logFunnel($webappId, $userId, $stage, $productId, $notes);

        return [
            'status' => 'success',
            'tool'   => 'sales_track_funnel',
            'output' => ['stage' => $stage, 'logged' => true],
            'ui_card' => null,
        ];
    }

    // =========================================================
    // Helpers
    // =========================================================

    /** Einheitliches Funnel-Log → crm_activities + agent_revenue_events */
    private function logFunnel(int $webappId, int $userId, string $stage, int $productId, string $notes): void
    {
        try {
            $this->db->insert(
                "INSERT INTO crm_activities
                    (webapp_id, user_id, activity_type, metadata, created_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$webappId, $userId, 'sales_' . $stage, json_encode([
                    'product_id' => $productId ?: null,
                    'notes'      => $notes,
                    'source'     => 'sales_agent',
                ])]
            );
            ProductRecommendationService::logEvent(
                $webappId, 'sales_funnel_' . $stage, $userId,
                $productId ?: null, 0, 0, ['notes' => $notes]
            );
        } catch (\Throwable $e) {
            error_log('[SalesToolExecutor] logFunnel failed: ' . $e->getMessage());
        }
    }

    private function objectionStrategy(string $type): string
    {
        return match ($type) {
            'price' => 'Validiere das Preis-Empfinden. Zeige ROI (Einsparung/Gewinn vs Preis). Biete bei Bedarf Coupon an.',
            'time'  => 'Validiere die Zeit-Sorge. Zeige realistischen Aufwand (z.B. 15 min/Tag). Biete Lifetime-Zugang an.',
            'trust' => 'Validiere die Unsicherheit. Zeige Testimonials/Garantie. Biete Probe-Modul/14-Tage-Garantie.',
            'fit'   => 'Frage nach: was genau passt nicht? Oft ist es Missverstaendnis. Zeige spezifische Use-Cases.',
            default => 'Frage nach dem WAHREN Einwand ("was ist der eine Grund warum du heute NICHT kaufen wuerdest?")',
        };
    }

    private function err(string $tool, string $reason): array
    {
        return ['status' => 'error', 'tool' => $tool, 'output' => ['error' => $reason], 'ui_card' => null];
    }
}
