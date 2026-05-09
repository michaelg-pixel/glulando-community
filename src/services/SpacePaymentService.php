<?php
/**
 * glulando.de — SpacePaymentService v2.2
 * v2.2: + unlockByPoints() — Space freischalten via Gamification-Punkte (type='spend')
 *       Cost aus community_spaces.credit_cost, Interval credit_interval (once/monthly).
 * v2.1: Bugfix — joined_at bleibt bei Reaktivierung erhalten (nur INSERT setzt es)
 * v2.0: + Digistore24 Support (activateFromDs24, cancelFromDs24*)
 * v1.1: + static dispatch() fuer Webhook-Integration
 * v1.0: Stripe Webhooks fuer Space-Kaeufe
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class SpacePaymentService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Stripe Webhook Dispatcher */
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

    /** ═══ STRIPE ═══ */
    public function handleCheckoutCompleted(array $session): void
    {
        $meta = $session['metadata'] ?? [];
        if (($meta['type'] ?? '') !== 'space_purchase') return;
        $spaceId  = (int)($meta['space_id'] ?? 0);
        $userId   = (int)($meta['user_id'] ?? 0);
        if (!$spaceId || !$userId) return;
        $mode = $session['mode'] ?? 'payment';
        $subId = $session['subscription'] ?? null;
        $customerId = $session['customer'] ?? null;
        $payType = $mode === 'subscription' ? 'subscription' : 'once';
        $this->upsertActive($spaceId, $userId, $payType, ['stripe_subscription_id'=>$subId, 'stripe_customer_id'=>$customerId]);
        error_log("[SpacePayment] Stripe Zugang: User {$userId} \u{2192} Space {$spaceId} ({$payType})");
    }

    public function handleSubscriptionDeleted(array $sub): void
    {
        $subId = $sub['id'] ?? ''; if (!$subId) return;
        $this->db->execute("UPDATE community_space_members SET payment_status = 'cancelled' WHERE stripe_subscription_id = ?", [$subId]);
    }

    public function handleInvoiceFailed(array $invoice): void
    {
        $subId = $invoice['subscription'] ?? ''; if (!$subId) return;
        $this->db->execute("UPDATE community_space_members SET payment_status = 'past_due' WHERE stripe_subscription_id = ? AND payment_type = 'subscription'", [$subId]);
    }

    public function handleInvoicePaid(array $invoice): void
    {
        $subId = $invoice['subscription'] ?? ''; if (!$subId) return;
        $this->db->execute("UPDATE community_space_members SET payment_status = 'active' WHERE stripe_subscription_id = ? AND payment_type = 'subscription'", [$subId]);
    }

    /** ═══ DIGISTORE24 ═══ */

    public function resolveSpacePurchase(array $data): ?array
    {
        $custom = (string)($data['custom'] ?? '');
        if ($custom !== '' && preg_match('/space-(\d+)-user-(\d+)-webapp-(\d+)/', $custom, $m)) {
            return ['space_id' => (int)$m[1], 'user_id' => (int)$m[2], 'webapp_id' => (int)$m[3]];
        }

        $productId = (string)($data['product_id'] ?? '');
        $email = strtolower(trim((string)($data['email'] ?? '')));
        if ($productId === '' || $email === '') return null;

        $space = $this->db->queryOne(
            "SELECT id, webapp_id FROM community_spaces WHERE digistore_product_id = ? AND status = 'active' LIMIT 1",
            [$productId]
        );
        if (!$space) return null;

        $user = $this->db->queryOne("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]);
        if (!$user) return null;

        return ['space_id' => (int)$space->id, 'user_id' => (int)$user->id, 'webapp_id' => (int)$space->webapp_id];
    }

    public function activateFromDs24(array $data): bool
    {
        $resolved = $this->resolveSpacePurchase($data);
        if (!$resolved) return false;

        $spaceId = $resolved['space_id'];
        $userId = $resolved['user_id'];

        $payType = 'once';
        $billingType = (string)($data['billing_type'] ?? '');
        if (in_array($billingType, ['installment', 'subscription', 'rebill'], true)) $payType = 'subscription';
        if (!empty($data['subscription_id'])) $payType = 'subscription';

        $this->upsertActive($spaceId, $userId, $payType, [
            'digistore_order_id'    => (string)($data['order_id'] ?? ''),
            'digistore_purchase_id' => (string)($data['purchase_id'] ?? $data['subscription_id'] ?? ''),
            'digistore_product_id'  => (string)($data['product_id'] ?? ''),
        ]);

        error_log("[SpacePayment] DS24 Zugang: User {$userId} \u{2192} Space {$spaceId} (Order {$data['order_id']})");
        return true;
    }

    public function cancelFromDs24Refund(array $data): bool
    {
        $orderId = (string)($data['order_id'] ?? '');
        if ($orderId === '') return false;
        $row = $this->db->queryOne("SELECT id FROM community_space_members WHERE digistore_order_id = ?", [$orderId]);
        if (!$row) return false;
        $this->db->execute("UPDATE community_space_members SET payment_status = 'cancelled' WHERE id = ?", [$row->id]);
        error_log("[SpacePayment] DS24 Refund \u{2192} Member {$row->id} gesperrt");
        return true;
    }

    public function cancelFromDs24Subscription(array $data): bool
    {
        $purchaseId = (string)($data['subscription_id'] ?? $data['purchase_id'] ?? '');
        $orderId = (string)($data['order_id'] ?? '');
        $where = ''; $param = '';
        if ($purchaseId !== '') { $where = 'digistore_purchase_id = ?'; $param = $purchaseId; }
        elseif ($orderId !== '') { $where = 'digistore_order_id = ?'; $param = $orderId; }
        else return false;
        $this->db->execute("UPDATE community_space_members SET payment_status = 'cancelled' WHERE {$where}", [$param]);
        error_log("[SpacePayment] DS24 Sub Cancel \u{2192} {$where}={$param}");
        return true;
    }

    /** ═══ PUNKTE-EINTAUSCH (v2.2) ═══
     * Returns:
     *   ['ok'=>true,  'space_name'=>str, 'points_spent'=>int, 'remaining'=>int, 'expires_at'=>?str]
     *   ['ok'=>false, 'error'=>str, 'code'=>int, 'balance'=>?int, 'required'=>?int]
     */
    public function unlockByPoints(int $spaceId, int $userId, int $webappId): array
    {
        $space = $this->db->queryOne(
            "SELECT id, access_type, credit_cost, credit_interval, webapp_id, name
             FROM community_spaces WHERE id = ? AND status = 'active'",
            [$spaceId]
        );
        if (!$space) return ['ok'=>false, 'error'=>'Space nicht gefunden.', 'code'=>404];
        if ((int)$space->webapp_id !== $webappId) return ['ok'=>false, 'error'=>'Kein Zugriff auf diese Community.', 'code'=>403];
        if ($space->access_type !== 'credits') return ['ok'=>false, 'error'=>'Dieser Space ist nicht \u{00FC}ber Punkte freischaltbar.', 'code'=>422];

        $cost = (int)$space->credit_cost;
        if ($cost <= 0) return ['ok'=>false, 'error'=>'Punkte-Kosten f\u{00FC}r diesen Space sind nicht konfiguriert.', 'code'=>500];

        // Bereits aktive (nicht abgelaufene) Mitgliedschaft?
        $existing = $this->db->queryOne(
            "SELECT id, expires_at FROM community_space_members
             WHERE space_id = ? AND user_id = ? AND payment_status = 'active'",
            [$spaceId, $userId]
        );
        if ($existing && (!$existing->expires_at || strtotime($existing->expires_at) > time())) {
            return ['ok'=>false, 'error'=>'Du bist bereits Mitglied dieses Spaces.', 'code'=>409];
        }

        // Balance via GamificationService (live aus gamification_points aggregiert)
        $gam = new GamificationService();
        $profile = $gam->getProfile($webappId, $userId);
        $balance = (int)($profile['balance'] ?? 0);
        if ($balance < $cost) {
            return [
                'ok'       => false,
                'error'    => "Nicht genug Punkte. Du hast {$balance}, ben\u{00F6}tigt werden {$cost}.",
                'code'     => 402,
                'balance'  => $balance,
                'required' => $cost,
            ];
        }

        // Punkte abziehen (type='spend')
        $this->db->insert(
            "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type, reference_id)
             VALUES (?, ?, ?, 'spend', ?, 'space_unlock', ?)",
            [$webappId, $userId, $cost, "Space freigeschaltet: {$space->name}", $spaceId]
        );
        $gam->updateLevel($webappId, $userId);

        // Membership aktivieren (payment_type 'once', mit/ohne expires_at)
        $expiresAt = ($space->credit_interval === 'monthly')
            ? date('Y-m-d H:i:s', strtotime('+30 days'))
            : null;

        $this->upsertActive($spaceId, $userId, 'once', []);
        $this->db->execute(
            "UPDATE community_space_members SET expires_at = ? WHERE space_id = ? AND user_id = ?",
            [$expiresAt, $spaceId, $userId]
        );

        error_log("[SpacePayment] Punkte-Eintausch: User {$userId} \u{2192} Space {$spaceId} (-{$cost} Pkt, expires={$expiresAt})");

        return [
            'ok'           => true,
            'space_id'     => $spaceId,
            'space_name'   => $space->name,
            'points_spent' => $cost,
            'remaining'    => $balance - $cost,
            'expires_at'   => $expiresAt,
        ];
    }

    /**
     * Gemeinsamer Insert/Update.
     * v2.1: joined_at wird NUR beim INSERT gesetzt (nicht bei Reaktivierung).
     */
    private function upsertActive(int $spaceId, int $userId, string $payType, array $extra): void
    {
        $existing = $this->db->queryOne("SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ?", [$spaceId, $userId]);
        $cols = ['payment_status' => 'active', 'payment_type' => $payType];
        foreach ($extra as $k => $v) { if ($v !== null && $v !== '') $cols[$k] = $v; }

        if ($existing) {
            $sets = []; $vals = [];
            foreach ($cols as $k => $v) { $sets[] = "$k = ?"; $vals[] = $v; }
            $vals[] = $existing->id;
            $this->db->execute("UPDATE community_space_members SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
        } else {
            $cols['space_id'] = $spaceId; $cols['user_id'] = $userId; $cols['role'] = 'member';
            $fields = array_keys($cols);
            $placeholders = array_fill(0, count($fields), '?');
            $sql = "INSERT INTO community_space_members (" . implode(', ', $fields) . ", joined_at) VALUES (" . implode(', ', $placeholders) . ", NOW())";
            $this->db->insert($sql, array_values($cols));
        }
    }
}
