<?php
/**
 * glulando.de — Booking Checkout Controller v1.0
 * Stripe Checkout für kostenpflichtige Booking-Slots.
 *
 * Flow:
 * 1. POST /api/v1/booking/{slug}/checkout → Stripe Session erstellen
 * 2. Kunde bezahlt auf Stripe → Redirect zu success_url
 * 3. Stripe Webhook → Buchung + Session + Account erstellen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\StripeService;

class BookingCheckoutController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /api/v1/booking/{slug}/checkout
     * Erstellt Stripe Checkout Session für kostenpflichtigen Slot.
     */
    public function createCheckout(string $slug = ''): void
    {
        $slot = $this->db->queryOne(
            "SELECT * FROM booking_slots WHERE booking_page_slug = ? AND active = 1",
            [$slug]
        );
        if (!$slot) { Response::error('Slot nicht gefunden', 404); return; }

        // Kostenlose Slots brauchen keinen Checkout
        if ($slot->is_free || (float)$slot->price_eur <= 0) {
            Response::error('Slot ist kostenlos — direkt buchen.', 422);
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true);
        $name  = trim($data['name'] ?? '');
        $email = strtolower(trim($data['email'] ?? ''));
        $date  = $data['date'] ?? '';
        $time  = $data['time'] ?? '';
        $phone = $data['phone'] ?? null;
        $topic = $data['topic'] ?? null;

        if (!$name || !$email || !$date || !$time) {
            Response::error('Name, E-Mail, Datum und Zeit erforderlich.', 422);
            return;
        }

        // Stripe-Service mit WebApp-Keys laden
        $stripe = new StripeService((int)$slot->webapp_id);
        if (!$stripe->isConfigured()) {
            Response::error('Stripe ist nicht konfiguriert. Bitte Admin kontaktieren.', 422);
            return;
        }

        // Pending Booking erstellen (status = pending_payment)
        $duration = (int)$slot->duration_minutes;
        $timeEnd = date('H:i', strtotime($time) + $duration * 60);

        $bookingId = $this->db->insert(
            "INSERT INTO bookings (slot_id, webapp_id, booker_name, booker_email, booker_phone,
                topic, booked_date, booked_time_start, booked_time_end, status)
             VALUES (?,?,?,?,?,?,?,?,?,?)",
            [$slot->id, $slot->webapp_id, $name, $email, $phone, $topic,
             $date, $time, $timeEnd, 'pending_payment']
        );

        // Stripe Checkout Session
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $baseUrl = "{$protocol}://{$host}";
        $dateFmt = date('d.m.Y', strtotime($date));

        try {
            $session = $stripe->createCheckoutSession([
                'id' => $bookingId,
                'name' => "{$slot->title} — {$dateFmt} {$time}",
                'credits' => 0,
                'price_eur' => (float)$slot->price_eur,
            ], 0, (int)$slot->webapp_id,
                "{$baseUrl}/booking/success?booking_id={$bookingId}",
                "{$baseUrl}/booking/{$slug}?cancelled=1"
            );

            // Booking mit Stripe-Session verknüpfen
            $this->db->execute(
                "UPDATE bookings SET meeting_link = ? WHERE id = ?",
                [$session['session_id'], $bookingId]
            );

            Response::success([
                'checkout_url' => $session['checkout_url'],
                'session_id' => $session['session_id'],
                'booking_id' => $bookingId,
            ]);
        } catch (\Throwable $e) {
            // Pending Booking löschen bei Fehler
            $this->db->execute("DELETE FROM bookings WHERE id = ? AND status = 'pending_payment'", [$bookingId]);
            error_log("BookingCheckout: Stripe Fehler: " . $e->getMessage());
            Response::error('Checkout konnte nicht erstellt werden: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Wird vom Stripe Webhook aufgerufen (via BillingController).
     * Bestätigt die Buchung nach erfolgreicher Zahlung.
     */
    public static function confirmPaidBooking(int $bookingId): void
    {
        $db = Database::getInstance();

        $booking = $db->queryOne(
            "SELECT b.*, s.title as slot_title, s.admin_user_id, s.meeting_url, s.meeting_type,
                    s.webapp_id, s.confirmation_email, s.duration_minutes
             FROM bookings b JOIN booking_slots s ON s.id = b.slot_id
             WHERE b.id = ? AND b.status = 'pending_payment'",
            [$bookingId]
        );
        if (!$booking) return;

        // Status auf confirmed
        $db->execute("UPDATE bookings SET status = 'confirmed' WHERE id = ?", [$bookingId]);

        // Auto-Account erstellen falls nötig
        $webapp = $db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ?", [$booking->webapp_id]);
        $member = $db->queryOne(
            "SELECT id FROM users WHERE email = ? AND tenant_id = ?",
            [$booking->booker_email, $webapp->tenant_id ?? 0]
        );

        $memberUserId = $member ? (int)$member->id : null;
        $tempPassword = null;

        if (!$memberUserId) {
            $tempPassword = bin2hex(random_bytes(4));
            $nameParts = explode(' ', $booking->booker_name, 2);
            $memberUserId = $db->insert(
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'member', 'free', 'active', 'invite', NOW())",
                [$webapp->tenant_id, $booking->booker_email, password_hash($tempPassword, PASSWORD_BCRYPT),
                 $booking->booker_name, $nameParts[0], $nameParts[1] ?? '']
            );
            $db->execute("UPDATE bookings SET booker_user_id = ? WHERE id = ?", [$memberUserId, $bookingId]);
        }

        // Coaching-Session erstellen
        try {
            $dateFmt = date('d.m.Y', strtotime($booking->booked_date));
            $sessionTitle = ($booking->slot_title ?? 'Coaching') . ' – ' . $dateFmt . ' ' . $booking->booked_time_start;

            $sessionId = $db->insert(
                "INSERT INTO coaching_sessions (webapp_id, coach_id, member_id, booking_id, title, status, created_at)
                 VALUES (?, ?, ?, ?, ?, 'scheduled', NOW())",
                [$booking->webapp_id, $booking->admin_user_id, $memberUserId, $bookingId, $sessionTitle]
            );

            $db->insert(
                "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, created_at) VALUES (?, ?, ?, 'system', NOW())",
                [$sessionId, $booking->admin_user_id, "✅ Bezahlt & geplant für {$dateFmt} um {$booking->booked_time_start} Uhr"]
            );

            // KI-Begrüßung
            $agentCfg = $db->queryOne("SELECT greeting_message FROM coaching_agent_config WHERE webapp_id = ? AND agent_enabled = 1", [$booking->webapp_id]);
            if ($agentCfg && !empty($agentCfg->greeting_message)) {
                $db->insert(
                    "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, is_ai_generated, created_at) VALUES (?, ?, ?, 'text', 1, NOW())",
                    [$sessionId, $booking->admin_user_id, $agentCfg->greeting_message]
                );
            }
        } catch (\Throwable $e) {
            error_log("BookingCheckout: Session-Bridge Fehler: " . $e->getMessage());
        }

        // E-Mail senden (mit oder ohne Account-Daten)
        try {
            $mail = new \Glulando\Services\MailService();
            $dateFmt = date('d.m.Y', strtotime($booking->booked_date));
            $mail->sendBookingConfirmation($booking->booker_email, $booking->booker_name, [
                'slot_title' => $booking->slot_title, 'date' => $dateFmt,
                'time' => $booking->booked_time_start . ' – ' . $booking->booked_time_end . ' Uhr',
                'duration' => $booking->duration_minutes, 'meeting_url' => $booking->meeting_url ?? '',
            ], (int)$booking->webapp_id);
        } catch (\Throwable $e) {
            error_log("BookingCheckout: Mail-Fehler: " . $e->getMessage());
        }

        error_log("[BookingCheckout] Booking #{$bookingId} confirmed after payment");
    }
}
