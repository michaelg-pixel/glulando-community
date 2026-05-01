<?php
/**
 * glulando.de — SpaceCheckoutController v2.0
 * v2.0: Digistore24 statt Stripe (Affiliate-Tracking + custom-Param fuer IPN-Mapping)
 * v1.0: Stripe Checkout Session
 *
 * POST /spaces/{id}/checkout
 *   Optional Body: { "ref": "AFFILIATE_ID" } um einen werbenden Affiliate zu setzen
 * Returns: { checkout_url }
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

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
            "SELECT s.*, w.tenant_id, t.ds24_affiliate_id
             FROM community_spaces s
             JOIN webapps w ON w.id = s.webapp_id
             JOIN tenants t ON t.id = w.tenant_id
             WHERE s.id = ? AND s.status = 'active'",
            [$spaceId]
        );
        if (!$space) { Response::error('Space nicht gefunden.', 404); return; }

        if ($space->access_type !== 'paid') {
            Response::error('Dieser Space ist nicht kostenpflichtig.', 422); return;
        }
        if (empty($space->digistore_product_id)) {
            Response::error('Digistore24 ist fuer diesen Space nicht eingerichtet.', 503); return;
        }

        // Mitgliedschaft pruefen
        $existing = $this->db->queryOne(
            "SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ? AND payment_status = 'active'",
            [$spaceId, $user->sub]
        );
        if ($existing) { Response::error('Du bist bereits Mitglied.', 409); return; }

        // User-Daten fuer Vorbefuellung
        $userRow = $this->db->queryOne("SELECT email, first_name, last_name, name FROM users WHERE id = ?", [$user->sub]);
        $email = $userRow->email ?? '';
        $firstName = $userRow->first_name ?? ($userRow->name ?? '');
        $lastName = $userRow->last_name ?? '';

        // custom-Param fuer IPN-Mapping
        $custom = "space-{$spaceId}-user-{$user->sub}-webapp-{$space->webapp_id}";

        // Optionaler Affiliate (vom Werbenden, ueber ?ref im Frontend)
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
}
