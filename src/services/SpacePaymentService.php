<?php
/**
 * glulando.de — SpacePaymentService v1.1
 * v1.1: + static dispatch() fuer Webhook-Integration
 * v1.0: Verarbeitet Stripe Webhooks fuer Space-Kaeufe + Abo-Verwaltung
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class SpacePaymentService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Zentraler Dispatcher — wird von BillingController::stripeWebhook aufgerufen */
    public static function dispatch(string $type, array $object): void
    {
        $svc = new self();
        match ($type) {
            'checkout.session.completed'    => $svc->handleCheckoutCompleted($object),
            'customer.subscription.deleted' => $svc->handleSubscriptionDeleted($object),
            'invoice.payment_failed'        => $svc->handleInvoiceFailed($object),
            'invoice.payment_succeeded'     => $svc->handleInvoicePaid($object),
            default => null,
        };
    }

    /** Checkout abgeschlossen → Zugang gewaehren */
    public function handleCheckoutCompleted(array $session): void
    {
        $meta = $session['metadata'] ?? [];
        if (($meta['type'] ?? '') !== 'space_purchase') return;

        $spaceId  = (int)($meta['space_id'] ?? 0);
        $userId   = (int)($meta['user_id'] ?? 0);
        if (!$spaceId || !$userId) return;

        $mode        = $session['mode'] ?? 'payment';
        $subId       = $session['subscription'] ?? null;
        $customerId  = $session['customer'] ?? null;
        $payType     = $mode === 'subscription' ? 'subscription' : 'once';

        $existing = $this->db->queryOne(
            "SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ?",
            [$spaceId, $userId]
        );

        if ($existing) {
            $this->db->execute(
                "UPDATE community_space_members SET payment_status = 'active', payment_type = ?,
                        stripe_subscription_id = ?, stripe_customer_id = ?, joined_at = NOW() WHERE id = ?",
                [$payType, $subId, $customerId, $existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO community_space_members (space_id, user_id, role, payment_status, payment_type,
                        stripe_subscription_id, stripe_customer_id, joined_at)
                 VALUES (?, ?, 'member', 'active', ?, ?, ?, NOW())",
                [$spaceId, $userId, $payType, $subId, $customerId]
            );
        }
        error_log("[SpacePayment] Zugang gewaehrt: User {$userId} → Space {$spaceId} ({$payType})");
    }

    /** Abo gekuendigt → Zugang sperren */
    public function handleSubscriptionDeleted(array $sub): void
    {
        $subId = $sub['id'] ?? '';
        if (!$subId) return;
        $member = $this->db->queryOne(
            "SELECT id FROM community_space_members WHERE stripe_subscription_id = ?", [$subId]
        );
        if (!$member) return;

        $this->db->execute(
            "UPDATE community_space_members SET payment_status = 'cancelled' WHERE stripe_subscription_id = ?",
            [$subId]
        );
        error_log("[SpacePayment] Abo gekuendigt, Zugang gesperrt: Sub {$subId}");
    }

    /** Zahlung fehlgeschlagen → past_due */
    public function handleInvoiceFailed(array $invoice): void
    {
        $subId = $invoice['subscription'] ?? '';
        if (!$subId) return;
        $this->db->execute(
            "UPDATE community_space_members SET payment_status = 'past_due'
             WHERE stripe_subscription_id = ? AND payment_type = 'subscription'",
            [$subId]
        );
    }

    /** Zahlung erfolgreich (Verlaengerung) → reaktivieren */
    public function handleInvoicePaid(array $invoice): void
    {
        $subId = $invoice['subscription'] ?? '';
        if (!$subId) return;
        $this->db->execute(
            "UPDATE community_space_members SET payment_status = 'active'
             WHERE stripe_subscription_id = ? AND payment_type = 'subscription'",
            [$subId]
        );
    }
}
