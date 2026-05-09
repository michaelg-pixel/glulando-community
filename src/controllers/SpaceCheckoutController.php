<?php
/**
 * glulando.de — SpaceCheckoutController v2.2
 * v2.2: + redeemPoints() — Punkte-Eintausch via SpacePaymentService::unlockByPoints
 * v2.1: Bugfix — User muss Mitglied der Space-Webapp sein (verhindert cross-tenant Checkout)
 * v2.0: Digistore24 statt Stripe (Affiliate-Tracking + custom-Param fuer IPN-Mapping)
 *
 * POST /spaces/{id}/checkout       — DS24-Checkout-URL erzeugen
 *   Optional Body: { "ref": "AFFILIATE_ID" }
 * POST /spaces/{id}/redeem-points  — Punkte-Eintausch (v2.2)
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SpacePaymentService;

class SpaceCheckoutController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function createCheckout(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }

        $spaceId = (int)($params['id'] ?? 0);
        $space = $this->db->queryOne(
            "SELECT s.id, s.name, s.access_type, s.price_eur, s.price_interval, s.digistore_product_id,
                    s.teaser_text, s.description, s.webapp_id, w.tenant_id
             FROM community_spaces s
             JOIN webapps w ON w.id = s.webapp_id
             WHERE s.id = ? AND s.status = 'active'",
            [$spaceId]
        );
        if (!$space) { Response::error('Space nicht gefunden.', 404); return; }

        $hasAccess = $this->db->queryOne(
            "SELECT 1 AS ok FROM users u WHERE u.id = ? AND u.tenant_id = ?
             UNION ALL
             SELECT 1 AS ok FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?
             LIMIT 1",
            [$user->sub, $space->tenant_id, $user->sub, $space->webapp_id]
        );
        if (!$hasAccess) { Response::error('Kein Zugriff auf diese Community.', 403); return; }

        if ($space->access_type !== 'paid') {
            Response::error('Dieser Space ist nicht kostenpflichtig.', 422); return;
        }
        if (empty($space->digistore_product_id)) {
            Response::error('Digistore24 ist fuer diesen Space nicht eingerichtet.', 503); return;
        }

        $existing = $this->db->queryOne(
            "SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ? AND payment_status = 'active'",
            [$spaceId, $user->sub]
        );
        if ($existing) { Response::error('Du bist bereits Mitglied.', 409); return; }

        $userRow = $this->db->queryOne("SELECT email, first_name, last_name, name FROM users WHERE id = ?", [$user->sub]);
        $email = $userRow->email ?? '';
        $firstName = $userRow->first_name ?? ($userRow->name ?? '');
        $lastName = $userRow->last_name ?? '';

        $custom = "space-{$spaceId}-user-{$user->sub}-webapp-{$space->webapp_id}";

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $affiliate = trim((string)($body['ref'] ?? ''));

        $query = [
            'email'      => $email,
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'custom'     => $custom,
        ];
        if ($affiliate !== '') $query['affiliate'] = $affiliate;

        $url = 'https://www.digistore24.com/product/' . urlencode($space->digistore_product_id) . '/?' . http_build_query($query);

        Response::success([
            'provider'     => 'digistore24',
            'checkout_url' => $url,
            'product_id'   => $space->digistore_product_id,
        ]);
    }

    /**
     * v2.2: Punkte-Eintausch fuer Space-Zugang
     * POST /spaces/{id}/redeem-points
     * Returns 200 + { space_name, points_spent, remaining, expires_at } bei Erfolg.
     */
    public function redeemPoints(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }

        $spaceId = (int)($params['id'] ?? 0);
        if (!$spaceId) { Response::error('Space-ID fehlt.', 400); return; }

        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('Community-Kontext fehlt.', 400); return; }

        $svc = new SpacePaymentService();
        $res = $svc->unlockByPoints($spaceId, (int)$user->sub, $webappId);

        if (!empty($res['ok'])) {
            Response::success([
                'space_id'     => $res['space_id'],
                'space_name'   => $res['space_name'],
                'points_spent' => $res['points_spent'],
                'remaining'    => $res['remaining'],
                'expires_at'   => $res['expires_at'],
            ]);
            return;
        }

        Response::error($res['error'] ?? 'Eintausch fehlgeschlagen.', (int)($res['code'] ?? 500));
    }
}
