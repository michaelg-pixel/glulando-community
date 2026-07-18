<?php
/**
 * glulando.de — ToolSalesController v1.0
 * Tool-Verkauf via Digistore24 (Pattern analog SpaceCheckoutController).
 *
 * Admin:  PUT  /api/v1/admin/tools/generated/{id}/pricing
 * Member: GET  /api/v1/tools/my-access        — gekaufte Tool-IDs
 *         POST /api/v1/tools/{id}/checkout    — DS24-Checkout-URL
 *         GET  /api/v1/tools/{id}/access      — signierte Tool-URL (falls gekauft/gratis)
 * IPN:    static activateFromIpn($data)       — Dispatch aus SpaceDigistoreController
 *         custom-Format: tool-{id}-user-{uid}-webapp-{wid}
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ToolSalesController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    private static function secret(): string
    {
        return getenv('JWT_SECRET') ?: ($_ENV['JWT_SECRET'] ?? 'gl-tool-fallback');
    }

    /** Tages-Token: stateless, heute + gestern gueltig. */
    public static function accessToken(int $toolId, string $day = ''): string
    {
        $day = $day ?: date('Ymd');
        return substr(hash_hmac('sha256', 'tool-' . $toolId . '-' . $day, self::secret()), 0, 24);
    }

    public static function verifyToken(int $toolId, string $token): bool
    {
        if ($token === '') return false;
        return hash_equals(self::accessToken($toolId), $token)
            || hash_equals(self::accessToken($toolId, date('Ymd', strtotime('-1 day'))), $token);
    }

    /** PUT /admin/tools/generated/{id}/pricing  Body: { is_paid, price_eur, digistore_product_id } */
    public function setPricing(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $id = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $tool = $this->db->queryOne("SELECT id, webapp_id FROM generated_tools WHERE id = ?", [$id]);
        if (!$tool || ($webappId && (int)$tool->webapp_id !== $webappId)) {
            Response::error('Tool nicht gefunden.', 404); return;
        }

        $isPaid = !empty($input['is_paid']) ? 1 : 0;
        $price  = isset($input['price_eur']) ? round((float)$input['price_eur'], 2) : null;
        $ds24   = trim((string)($input['digistore_product_id'] ?? ''));

        if ($isPaid && ($price === null || $price <= 0)) {
            Response::error('Preis erforderlich (groesser 0).', 422); return;
        }
        if ($isPaid && $ds24 === '') {
            Response::error('Digistore24 Produkt-ID erforderlich.', 422); return;
        }

        $this->db->execute(
            "UPDATE generated_tools SET is_paid = ?, price_eur = ?, digistore_product_id = ? WHERE id = ?",
            [$isPaid, $isPaid ? $price : null, $isPaid ? $ds24 : null, $id]
        );
        Response::success(['is_paid' => $isPaid, 'price_eur' => $price], $isPaid ? 'Tool ist jetzt kostenpflichtig.' : 'Tool ist jetzt kostenlos.');
    }

    /** GET /tools/my-access */
    public function myAccess(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $rows = $this->db->query(
            "SELECT tool_id FROM tool_purchases WHERE user_id = ? AND status = 'active'",
            [$user->sub]
        );
        Response::success(['tool_ids' => array_map(fn($r) => (int)$r->tool_id, $rows ?: [])]);
    }

    /** GET /tools/{id}/access — liefert URL mit Token, wenn gratis oder gekauft. */
    public function access(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $id = (int)($params['id'] ?? 0);

        $tool = $this->db->queryOne(
            "SELECT id, is_paid, price_eur, digistore_product_id, title FROM generated_tools WHERE id = ? AND status = 'active'",
            [$id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        $roleRow = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = ($roleRow->role ?? '') === 'admin';
        $allowed = !$tool->is_paid || $isAdmin;

        if (!$allowed) {
            $p = $this->db->queryOne(
                "SELECT id FROM tool_purchases WHERE tool_id = ? AND user_id = ? AND status = 'active'",
                [$id, $user->sub]
            );
            $allowed = (bool)$p;
        }

        Response::success([
            'allowed'   => $allowed,
            'is_paid'   => (int)$tool->is_paid,
            'price_eur' => $tool->price_eur,
            'url'       => $allowed ? ('/tool/' . $id . '?k=' . self::accessToken($id)) : null,
        ]);
    }

    /** POST /tools/{id}/checkout — DS24-URL (analog SpaceCheckoutController). */
    public function checkout(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $id = (int)($params['id'] ?? 0);

        $tool = $this->db->queryOne(
            "SELECT id, webapp_id, is_paid, digistore_product_id FROM generated_tools WHERE id = ? AND status = 'active'",
            [$id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }
        if (!$tool->is_paid) { Response::error('Dieses Tool ist kostenlos.', 422); return; }
        if (empty($tool->digistore_product_id)) { Response::error('Digistore24 nicht eingerichtet.', 503); return; }

        $existing = $this->db->queryOne(
            "SELECT id FROM tool_purchases WHERE tool_id = ? AND user_id = ? AND status = 'active'",
            [$id, $user->sub]
        );
        if ($existing) { Response::error('Bereits gekauft.', 409); return; }

        $u = $this->db->queryOne("SELECT email, first_name, last_name, name FROM users WHERE id = ?", [$user->sub]);
        $custom = "tool-{$id}-user-{$user->sub}-webapp-{$tool->webapp_id}";

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $query = [
            'email'      => $u->email ?? '',
            'first_name' => $u->first_name ?? ($u->name ?? ''),
            'last_name'  => $u->last_name ?? '',
            'custom'     => $custom,
        ];
        $aff = trim((string)($body['ref'] ?? ''));
        if ($aff !== '') $query['affiliate'] = $aff;

        $url = 'https://www.digistore24.com/product/' . urlencode($tool->digistore_product_id) . '/?' . http_build_query($query);
        Response::success(['provider' => 'digistore24', 'checkout_url' => $url]);
    }

    /** IPN-Aktivierung: custom = tool-{id}-user-{uid}-webapp-{wid}. Fallback: product_id + email. */
    public static function activateFromIpn(array $data): bool
    {
        $db = Database::getInstance();
        $custom  = (string)($data['custom'] ?? '');
        $email   = strtolower(trim((string)($data['email'] ?? $data['buyer_email'] ?? '')));
        $orderId = (string)($data['order_id'] ?? '');
        $amount  = isset($data['amount']) ? (float)$data['amount'] : null;

        $toolId = 0; $userId = null; $webappId = 0;
        if (preg_match('/^tool-(\d+)-user-(\d+)-webapp-(\d+)$/', $custom, $m)) {
            $toolId = (int)$m[1]; $userId = (int)$m[2]; $webappId = (int)$m[3];
        } elseif (!empty($data['product_id']) && $email !== '') {
            $t = $db->queryOne(
                "SELECT id, webapp_id FROM generated_tools WHERE digistore_product_id = ? AND is_paid = 1 LIMIT 1",
                [(string)$data['product_id']]
            );
            if ($t) { $toolId = (int)$t->id; $webappId = (int)$t->webapp_id; }
            if ($toolId) {
                $u = $db->queryOne("SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1", [$email]);
                if ($u) $userId = (int)$u->id;
            }
        }
        if (!$toolId) return false;

        $db->execute(
            "INSERT INTO tool_purchases (webapp_id, tool_id, user_id, email, order_id, amount_eur, status)
             VALUES (?, ?, ?, ?, ?, ?, 'active')
             ON DUPLICATE KEY UPDATE status = 'active', order_id = VALUES(order_id)",
            [$webappId, $toolId, $userId, $email ?: null, $orderId ?: null, $amount]
        );
        return true;
    }

    /** IPN Refund/Chargeback. */
    public static function refundFromIpn(array $data): void
    {
        $db = Database::getInstance();
        $orderId = (string)($data['order_id'] ?? '');
        if ($orderId === '') return;
        $db->execute("UPDATE tool_purchases SET status = 'refunded' WHERE order_id = ?", [$orderId]);
    }
}
