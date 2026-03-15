<?php
/**
 * glulando.de — CoachingCheckoutController
 * 
 * Handles Stripe & Digistore24 checkout for paid coaching sessions.
 * Reuses existing payment keys from webapp_api_configs / digistore_settings.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CoachingCheckoutController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /api/v1/coaching/{id}/checkout
     * Member initiiert Kauf einer Coaching-Session
     */
    public function createCheckout(array $params): void
    {
        $user   = $this->auth();
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT r.*, w.id AS wid, w.subdomain
             FROM group_coaching_rooms r
             JOIN webapps w ON r.webapp_id = w.id
             WHERE r.id = ? AND r.status IN ('scheduled','live')",
            [$roomId]
        );
        if (!$room) Response::error('Session nicht gefunden', 404);

        // Bereits gebucht?
        $existing = $this->db->queryOne(
            "SELECT id, payment_status FROM group_coaching_bookings WHERE room_id = ? AND user_id = ?",
            [$roomId, $user->sub]
        );
        if ($existing && $existing->payment_status === 'completed') {
            Response::error('Du hast bereits gebucht', 409);
        }

        // Kostenlos → direkt buchen
        if ($room->pricing_type === 'free' || !$room->price_amount) {
            $this->completeBooking($roomId, $user->sub, $room->wid, 'free', 0);
            Response::success(['status' => 'completed', 'redirect' => null], 'Erfolgreich gebucht');
            return;
        }

        if ($room->pricing_type === 'stripe') {
            $this->createStripeCheckout($room, $user, $existing);
            return;
        }

        if ($room->pricing_type === 'digistore24') {
            $this->createDigistoreLink($room, $user, $existing);
            return;
        }

        Response::error('Ungültiger Pricing-Typ', 422);
    }

    /**
     * GET /api/v1/coaching/{id}/booking-status
     * Prüft ob Member bereits gebucht hat
     */
    public function bookingStatus(array $params): void
    {
        $user   = $this->auth();
        $roomId = (int)($params['id'] ?? 0);

        $booking = $this->db->queryOne(
            "SELECT payment_status, payment_provider, amount, created_at, completed_at
             FROM group_coaching_bookings WHERE room_id = ? AND user_id = ?",
            [$roomId, $user->sub]
        );

        Response::success([
            'booked'  => $booking && $booking->payment_status === 'completed',
            'booking' => $booking ?: null,
        ]);
    }

    /**
     * Admin: GET /admin/group-coaching/{id}/bookings
     */
    public function adminListBookings(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        $bookings = $this->db->query(
            "SELECT b.*, u.name, u.email
             FROM group_coaching_bookings b
             JOIN users u ON b.user_id = u.id
             JOIN group_coaching_rooms r ON b.room_id = r.id
             WHERE b.room_id = ? AND r.webapp_id = ?
             ORDER BY b.created_at DESC",
            [$roomId, $webapp->id]
        );

        $stats = $this->db->queryOne(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN payment_status='completed' THEN 1 ELSE 0 END) AS paid,
                    SUM(CASE WHEN payment_status='completed' THEN amount ELSE 0 END) AS revenue
             FROM group_coaching_bookings WHERE room_id = ?",
            [$roomId]
        );

        Response::success(['bookings' => $bookings, 'stats' => $stats]);
    }

    // ═══════════════════════════════════════════════════
    // STRIPE
    // ═══════════════════════════════════════════════════

    private function createStripeCheckout(object $room, object $user, ?object $existing): void
    {
        $keys = $this->db->queryOne(
            "SELECT stripe_secret_key FROM webapp_api_configs WHERE webapp_id = ?",
            [$room->wid]
        );
        if (!$keys || !$keys->stripe_secret_key) {
            Response::error('Stripe ist nicht konfiguriert. Bitte unter Integrationen einrichten.', 422);
        }

        $sk = $this->decrypt($keys->stripe_secret_key);
        $baseUrl = "https://{$room->subdomain}.glulando.de";

        // Booking-Eintrag anlegen (pending)
        $bookingId = $existing->id ?? $this->db->insert(
            "INSERT INTO group_coaching_bookings (room_id, user_id, webapp_id, payment_provider, amount, currency)
             VALUES (?,?,?,'stripe',?,?)
             ON DUPLICATE KEY UPDATE payment_status='pending', amount=VALUES(amount)",
            [$room->id, $user->sub, $room->wid, $room->price_amount, $room->price_currency ?? 'EUR']
        );

        $ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$sk}"],
            CURLOPT_POSTFIELDS     => http_build_query([
                'payment_method_types' => ['card'],
                'line_items[0][price_data][currency]'                 => strtolower($room->price_currency ?? 'eur'),
                'line_items[0][price_data][unit_amount]'              => (int)($room->price_amount * 100),
                'line_items[0][price_data][product_data][name]'       => "Coaching: {$room->title}",
                'line_items[0][price_data][product_data][description]'=> $room->description ?? '',
                'line_items[0][quantity]'                              => 1,
                'mode'        => 'payment',
                'success_url' => "{$baseUrl}/coaching/{$room->id}?booked=1",
                'cancel_url'  => "{$baseUrl}/coaching/{$room->id}?cancelled=1",
                'metadata[room_id]'    => $room->id,
                'metadata[user_id]'    => $user->sub,
                'metadata[webapp_id]'  => $room->wid,
                'metadata[booking_id]' => $bookingId,
                'metadata[type]'       => 'coaching_session',
            ]),
        ]);

        $res = json_decode(curl_exec($ch), true);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200 || empty($res['url'])) {
            $err = $res['error']['message'] ?? 'Stripe-Fehler';
            Response::error("Checkout fehlgeschlagen: {$err}", 502);
        }

        $this->db->execute(
            "UPDATE group_coaching_bookings SET stripe_session_id = ? WHERE room_id = ? AND user_id = ?",
            [$res['id'], $room->id, $user->sub]
        );

        Response::success(['checkout_url' => $res['url'], 'status' => 'redirect']);
    }

    // ═══════════════════════════════════════════════════
    // DIGISTORE24
    // ═══════════════════════════════════════════════════

    private function createDigistoreLink(object $room, object $user, ?object $existing): void
    {
        if (empty($room->digistore_product_id)) {
            Response::error('Digistore24 Produkt-ID fehlt', 422);
        }

        $userData = $this->db->queryOne("SELECT email, name FROM users WHERE id = ?", [$user->sub]);

        // Booking pending anlegen
        $this->db->insert(
            "INSERT INTO group_coaching_bookings (room_id, user_id, webapp_id, payment_provider, amount, currency)
             VALUES (?,?,?,'digistore24',?,?)
             ON DUPLICATE KEY UPDATE payment_status='pending'",
            [$room->id, $user->sub, $room->wid, $room->price_amount ?? 0, $room->price_currency ?? 'EUR']
        );

        // Digistore Orderlink generieren
        $dsUrl = "https://www.digistore24.com/product/{$room->digistore_product_id}";
        $params = http_build_query(array_filter([
            'custom'  => "coaching_{$room->id}_{$user->sub}",
            'email'   => $userData->email ?? null,
        ]));

        Response::success([
            'checkout_url' => "{$dsUrl}?{$params}",
            'status'       => 'redirect',
        ]);
    }

    // ═══════════════════════════════════════════════════
    // WEBHOOK: Stripe → Coaching Booking vervollständigen
    // Wird aus dem bestehenden Stripe-Webhook aufgerufen
    // ═══════════════════════════════════════════════════

    public static function handleStripeWebhook(object $session): bool
    {
        $meta = $session->metadata ?? new \stdClass();
        if (($meta->type ?? '') !== 'coaching_session') return false;

        $db = Database::getInstance();
        $db->execute(
            "UPDATE group_coaching_bookings
             SET payment_status = 'completed',
                 stripe_payment_intent = ?,
                 completed_at = NOW()
             WHERE room_id = ? AND user_id = ? AND payment_status = 'pending'",
            [$session->payment_intent ?? null, (int)$meta->room_id, (int)$meta->user_id]
        );

        // Auto-Join: Member als Participant eintragen
        $existing = $db->queryOne(
            "SELECT id FROM group_coaching_participants WHERE room_id = ? AND user_id = ?",
            [(int)$meta->room_id, (int)$meta->user_id]
        );
        if (!$existing) {
            $db->insert(
                "INSERT INTO group_coaching_participants (room_id, user_id) VALUES (?,?)",
                [(int)$meta->room_id, (int)$meta->user_id]
            );
        }

        return true;
    }

    // ═══════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════

    private function completeBooking(int $roomId, int $userId, int $webappId, string $provider, float $amount): void
    {
        $this->db->insert(
            "INSERT INTO group_coaching_bookings (room_id, user_id, webapp_id, payment_provider, payment_status, amount, completed_at)
             VALUES (?,?,?,?,'completed',?, NOW())
             ON DUPLICATE KEY UPDATE payment_status='completed', completed_at=NOW()",
            [$roomId, $userId, $webappId, $provider, $amount]
        );

        // Auto-Join
        $existing = $this->db->queryOne(
            "SELECT id FROM group_coaching_participants WHERE room_id = ? AND user_id = ?",
            [$roomId, $userId]
        );
        if (!$existing) {
            $this->db->insert(
                "INSERT INTO group_coaching_participants (room_id, user_id) VALUES (?,?)",
                [$roomId, $userId]
            );
        }
    }

    private function decrypt(string $val): string
    {
        if (function_exists('decrypt_value')) return decrypt_value($val);
        $key = getenv('APP_ENCRYPTION_KEY') ?: '';
        if (str_starts_with($val, 'enc:')) {
            $raw = base64_decode(substr($val, 4));
            $iv = substr($raw, 0, 16);
            return openssl_decrypt(substr($raw, 16), 'AES-256-CBC', $key, 0, $iv) ?: $val;
        }
        return $val;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function webapp(object $user): object
    {
        $w = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp', 404); exit; }
        return $w;
    }
}
