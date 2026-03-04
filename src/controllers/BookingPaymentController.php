<?php
/**
 * glulando — Booking Payment Webhook
 * Wird von Stripe Checkout Session completed aufgerufen.
 * Prüft ob pending_payment Bookings mit passender Session-ID existieren.
 *
 * Kann als Cron oder via Stripe Webhook-Event getriggert werden.
 * Pragmatischer Ansatz: Polling statt Webhook-Erweiterung,
 * da BillingController zu groß für sichere Updates ist.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BookingPaymentController
{
    /**
     * GET /api/v1/booking/verify-payment?booking_id=X
     * Prüft ob Zahlung für eine Buchung eingegangen ist.
     * Wird vom Frontend nach Redirect von Stripe aufgerufen.
     */
    public function verifyPayment(array $params = []): void
    {
        $bookingId = (int)($_GET['booking_id'] ?? 0);
        if (!$bookingId) { Response::error('booking_id fehlt', 422); return; }

        $db = Database::getInstance();
        $booking = $db->queryOne(
            "SELECT id, status, meeting_link as stripe_session_id, webapp_id
             FROM bookings WHERE id = ?",
            [$bookingId]
        );

        if (!$booking) { Response::error('Buchung nicht gefunden', 404); return; }

        // Bereits bestätigt
        if ($booking->status === 'confirmed') {
            Response::success(['status' => 'confirmed', 'booking_id' => $bookingId]);
            return;
        }

        // Noch pending → Stripe Session prüfen
        if ($booking->status === 'pending_payment' && !empty($booking->stripe_session_id)) {
            try {
                $stripe = new \Glulando\Services\StripeService((int)$booking->webapp_id);
                if (!$stripe->isConfigured()) {
                    Response::error('Stripe nicht konfiguriert', 500);
                    return;
                }

                $session = $stripe->getSession($booking->stripe_session_id);
                if ($session && ($session['payment_status'] ?? '') === 'paid') {
                    // Zahlung erfolgreich → Buchung bestätigen
                    BookingCheckoutController::confirmPaidBooking($bookingId);
                    Response::success(['status' => 'confirmed', 'booking_id' => $bookingId]);
                    return;
                }

                Response::success(['status' => 'pending', 'booking_id' => $bookingId]);
            } catch (\Throwable $e) {
                error_log("BookingPayment verify error: " . $e->getMessage());
                Response::success(['status' => 'pending', 'booking_id' => $bookingId]);
            }
            return;
        }

        Response::success(['status' => $booking->status, 'booking_id' => $bookingId]);
    }
}
