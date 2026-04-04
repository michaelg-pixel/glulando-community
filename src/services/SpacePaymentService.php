<?php
/**
 * glulando.de — SpacePaymentService v1.0
 * Verarbeitet Stripe Webhooks fuer Space-Kaeufe + Abo-Verwaltung
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class SpacePaymentService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Checkout abgeschlossen → Zugang gewaehren */
    public function handleCheckoutCompleted(array $session): void
    {
        $meta = $session['metadata'] ?? [];
        if (($meta['type'] ?? '') !== 'space_purchase') return;

        $spaceId  = (int)($meta['space_id'] ?? 0);
        $userId   = (int)($meta['user_id'] ?? 0);
        $webappId = (int)($meta['webapp_id'] ?? 0);
        if (!$spaceId || !$userId) return;

        $mode        = $session['mode'] ?? 'payment';
        $subId       = $session['subscription'] ?? null;
        $customerId  = $session['customer'] ?? null;
        $payType     = $mode === 'subscription' ? 'subscription' : 'once';

        // Existierende Membership updaten oder neu erstellen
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

        $affected = $this->db->execute(
            "UPDATE community_space_members SET payment_status = 'cancelled'
             WHERE stripe_subscription_id = ? AND payment_type = 'subscription'",
            [$subId]
        );

        if ($affected) {
            error_log("[SpacePayment] Abo gekuendigt, Zugang gesperrt: Sub {$subId}");
        }
    }

    /** Zahlung fehlgeschlagen → past_due markieren */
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

    /** Pruefen ob ein Webhook Space-relevant ist */
    public static function isSpacePurchase(array $session): bool
    {
        return ($session['metadata']['type'] ?? '') === 'space_purchase';
    }

    public static function isSpaceSubscription(string $subscriptionId): bool
    {
        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT id FROM community_space_members WHERE stripe_subscription_id = ?",
            [$subscriptionId]
        );
        return (bool)$row;
    }
}
