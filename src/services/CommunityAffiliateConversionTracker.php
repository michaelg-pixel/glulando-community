<?php
/**
 * glulando.de — CommunityAffiliateConversionTracker v1.0 (LITE Phase 3.5)
 *
 * Wird vom DS24-IPN-Webhook (BillingController::digistore24Webhook) per
 * dispatch() aufgerufen und prueft, ob der campaignkey im IPN-Payload
 * unsere Form `gl_{wid}_{post_id}_{click_id}` hat. Wenn ja → markiert
 * den passenden Eintrag in community_affiliate_clicks als converted.
 *
 * Bei refund: setzt converted=0 + Beträge zurueck.
 *
 * Idempotent — verarbeitet jeden Klick nur einmal als converted.
 * Silent fail bei Nicht-Match (anderer Affiliate-Pfad oder Plattform-Sale).
 *
 * campaignkey wird in mehreren moeglichen Feldern gesucht (DS24 streut):
 *   - campaignkey
 *   - campaign_key
 *   - tracking_id (Fallback)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CommunityAffiliateConversionTracker
{
    public static function dispatch(string $event, array $data): void
    {
        try {
            $self = new self();
            switch ($event) {
                case 'payment':
                case 'subscription_payment':
                    $self->markConverted($data);
                    break;
                case 'refund':
                    $self->markRefunded($data);
                    break;
            }
        } catch (\Throwable $e) {
            error_log('[CommunityAffConv] ' . $e->getMessage());
        }
    }

    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    private function markConverted(array $data): void
    {
        $key = $this->extractCampaignKey($data);
        if ($key === '') return;

        $parsed = $this->parseKey($key);
        if (!$parsed) return; // Kein gl_-Format → anderer Affiliate-Pfad

        $click = $this->db->queryOne(
            "SELECT cac.id, cac.product_id, cac.converted, pc.commission_percent
             FROM community_affiliate_clicks cac
             LEFT JOIN product_catalog pc ON pc.id = cac.product_id
             WHERE cac.id = ? AND cac.webapp_id = ? AND cac.campaign_key = ?
             LIMIT 1",
            [$parsed['click_id'], $parsed['wid'], $key]
        );
        if (!$click) {
            error_log("[CommunityAffConv] Click nicht gefunden: {$key}");
            return;
        }
        if ((int)$click->converted === 1) return; // Schon getrackt

        $amount  = (float)($data['amount_brutto'] ?? $data['billing_amount'] ?? 0);
        $orderId = (string)($data['order_id'] ?? '');

        // Provision: bevorzugt aus DS24-IPN, sonst commission_percent aus product_catalog
        $commission = (float)($data['amount_partner'] ?? $data['partner_share'] ?? 0);
        if ($commission <= 0 && $amount > 0 && !empty($click->commission_percent)) {
            $commission = round($amount * ((float)$click->commission_percent / 100), 2);
        }

        $this->db->execute(
            "UPDATE community_affiliate_clicks
             SET converted = 1,
                 converted_at = NOW(),
                 sale_value_eur = ?,
                 sale_commission_eur = ?,
                 ds24_order_id = ?
             WHERE id = ?",
            [$amount, $commission, $orderId, (int)$click->id]
        );

        error_log("[CommunityAffConv] OK click_id={$click->id} amount={$amount} commission={$commission} order={$orderId}");
    }

    private function markRefunded(array $data): void
    {
        $orderId = (string)($data['order_id'] ?? '');
        if ($orderId === '') return;

        $rows = $this->db->query(
            "SELECT id FROM community_affiliate_clicks
             WHERE ds24_order_id = ? AND converted = 1",
            [$orderId]
        );
        if (empty($rows)) return;

        $this->db->execute(
            "UPDATE community_affiliate_clicks
             SET converted = 0,
                 sale_value_eur = 0,
                 sale_commission_eur = 0
             WHERE ds24_order_id = ?",
            [$orderId]
        );
        error_log("[CommunityAffConv] Refund: " . count($rows) . " click(s) reset, order={$orderId}");
    }

    private function extractCampaignKey(array $data): string
    {
        foreach (['campaignkey', 'campaign_key', 'tracking_id'] as $field) {
            $v = trim((string)($data[$field] ?? ''));
            if ($v !== '' && stripos($v, 'gl_') === 0) return $v;
        }
        return '';
    }

    /**
     * Format: gl_{wid}_{post_id}_{click_id}
     * Beispiel: gl_42_789_5123 → wid=42, post=789, click=5123
     */
    private function parseKey(string $key): ?array
    {
        if (!preg_match('/^gl_(\d+)_(\d+)_(\d+)$/', $key, $m)) return null;
        return [
            'wid'      => (int)$m[1],
            'post_id'  => (int)$m[2],
            'click_id' => (int)$m[3],
        ];
    }
}
