<?php
/**
 * glulando.de — SpaceCheckoutController v1.0
 * POST /spaces/{id}/checkout → Stripe Checkout Session fuer Space-Kauf
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\StripeService;

class SpaceCheckoutController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function createCheckout(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }

        $spaceId = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $space = $this->db->queryOne(
            "SELECT * FROM community_spaces WHERE id = ? AND webapp_id = ? AND status = 'active'",
            [$spaceId, $wid]
        );
        if (!$space) { Response::error('Space nicht gefunden.', 404); return; }

        if ($space->access_type !== 'paid') {
            Response::error('Dieser Space ist nicht kostenpflichtig.', 422); return;
        }

        // Bereits Mitglied?
        $existing = $this->db->queryOne(
            "SELECT id, payment_status FROM community_space_members WHERE space_id = ? AND user_id = ? AND payment_status = 'active'",
            [$spaceId, $user->sub]
        );
        if ($existing) { Response::error('Du bist bereits Mitglied.', 409); return; }

        $stripe = new StripeService($wid);
        if (!$stripe->isConfigured()) {
            Response::error('Zahlungen sind noch nicht eingerichtet.', 503); return;
        }

        $priceEur  = (float)$space->price_eur;
        $interval  = $space->price_interval ?? 'once';
        $isSubscription = in_array($interval, ['monthly', 'yearly']);
        $mode = $isSubscription ? 'subscription' : 'payment';

        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $base = "{$protocol}://{$host}";

        // Price-Data fuer Stripe
        $lineItem = [
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => 'eur',
            'line_items[0][price_data][unit_amount]' => (int)($priceEur * 100),
            'line_items[0][price_data][product_data][name]' => "Space: {$space->name}",
            'line_items[0][price_data][product_data][description]' => $space->teaser_text ?: $space->description ?: '',
        ];

        if ($isSubscription) {
            $stripeInterval = $interval === 'yearly' ? 'year' : 'month';
            $lineItem['line_items[0][price_data][recurring][interval]'] = $stripeInterval;
            $lineItem['line_items[0][price_data][recurring][interval_count]'] = 1;
        }

        $sessionData = array_merge($lineItem, [
            'mode' => $mode,
            'success_url' => "{$base}/spaces/{$spaceId}?checkout=success",
            'cancel_url'  => "{$base}/spaces/{$spaceId}/preview?checkout=cancelled",
            'customer_creation' => 'always',
            'metadata[type]'       => 'space_purchase',
            'metadata[space_id]'   => $spaceId,
            'metadata[user_id]'    => $user->sub,
            'metadata[webapp_id]'  => $wid,
            'metadata[interval]'   => $interval,
        ]);

        if ($isSubscription) {
            $sessionData['subscription_data[metadata][type]']      = 'space_purchase';
            $sessionData['subscription_data[metadata][space_id]']  = $spaceId;
            $sessionData['subscription_data[metadata][user_id]']   = $user->sub;
            $sessionData['subscription_data[metadata][webapp_id]'] = $wid;
        }

        try {
            $result = $stripe->rawPost('/checkout/sessions', $sessionData);
            if (empty($result['url'])) {
                $err = $result['error']['message'] ?? 'Unbekannter Fehler';
                error_log("[SpaceCheckout] Stripe Error: {$err}");
                Response::error('Checkout konnte nicht erstellt werden.', 500);
                return;
            }

            Response::success([
                'checkout_url' => $result['url'],
                'session_id'   => $result['id'],
            ]);
        } catch (\Throwable $e) {
            error_log("[SpaceCheckout] Exception: " . $e->getMessage());
            Response::error('Zahlungsfehler: ' . $e->getMessage(), 500);
        }
    }
}
