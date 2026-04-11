<?php
/**
 * glulando.de — LearningPathPaymentHandler v1.0
 * Verarbeitet Zahlungen fuer AI-Lernpfade aus beiden Payment-Providern.
 *
 * Wird aufgerufen von:
 * - MemberDigistoreController (custom=lp_{id})
 * - Stripe Webhook (metadata.learning_path_id)
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Controllers\LearningPathController;

class LearningPathPaymentHandler
{
    /**
     * Prueft ob ein Digistore24-Event einen Lernpfad betrifft.
     * Gibt true zurueck wenn verarbeitet, false wenn nicht zustaendig.
     */
    public static function handleDigistorePayment(array $data, int $webappId): bool
    {
        $custom = $data['custom'] ?? '';
        if (!str_starts_with($custom, 'lp_')) return false;

        $pathId = (int)substr($custom, 3);
        if ($pathId <= 0) return false;

        $orderId = $data['order_id'] ?? '';
        $email = trim($data['email'] ?? '');
        $event = $data['event'] ?? '';

        $db = Database::getInstance();

        if ($event === 'refund') {
            // Lernpfad wieder auf proposed setzen
            $db->execute(
                "UPDATE ai_learning_paths SET status = 'proposed', purchased_at = NULL, payment_provider = NULL, digistore_order_id = NULL WHERE id = ? AND webapp_id = ?",
                [$pathId, $webappId]
            );
            // Items zuruecksetzen
            $db->execute(
                "UPDATE ai_learning_path_items SET completed = 0, completed_at = NULL WHERE learning_path_id = ?",
                [$pathId]
            );
            error_log("[LP-Payment] DS24 Refund: Path #{$pathId}, Order {$orderId}");
            return true;
        }

        // Payment: Lernpfad freischalten
        $activated = LearningPathController::activatePath($pathId, 'digistore24', $orderId);

        if ($activated) {
            error_log("[LP-Payment] DS24 Kauf: Path #{$pathId}, Email {$email}, Order {$orderId}");

            // Revenue-Event loggen
            $path = $db->queryOne("SELECT price_cents, user_id FROM ai_learning_paths WHERE id = ?", [$pathId]);
            if ($path) {
                $db->insert(
                    "INSERT INTO agent_revenue_events (webapp_id, user_id, event_type, amount_eur, source, reference_id, created_at)
                     VALUES (?, ?, 'learning_path', ?, 'digistore24', ?, NOW())",
                    [$webappId, (int)$path->user_id, (int)$path->price_cents / 100, "lp_{$pathId}"]
                );
            }
        } else {
            error_log("[LP-Payment] DS24: Path #{$pathId} konnte nicht aktiviert werden (bereits purchased oder nicht gefunden)");
        }

        return true;
    }

    /**
     * Prueft ob ein Stripe-Event einen Lernpfad betrifft.
     */
    public static function handleStripePayment(array $session, int $webappId): bool
    {
        $metadata = $session['metadata'] ?? [];
        $pathId = (int)($metadata['learning_path_id'] ?? 0);
        if ($pathId <= 0) return false;

        $paymentId = $session['payment_intent'] ?? $session['id'] ?? '';

        $activated = LearningPathController::activatePath($pathId, 'stripe', $paymentId);

        if ($activated) {
            error_log("[LP-Payment] Stripe Kauf: Path #{$pathId}, Payment {$paymentId}");

            $db = Database::getInstance();
            $path = $db->queryOne("SELECT price_cents, user_id FROM ai_learning_paths WHERE id = ?", [$pathId]);
            if ($path) {
                $db->insert(
                    "INSERT INTO agent_revenue_events (webapp_id, user_id, event_type, amount_eur, source, reference_id, created_at)
                     VALUES (?, ?, 'learning_path', ?, 'stripe', ?, NOW())",
                    [$webappId, (int)$path->user_id, (int)$path->price_cents / 100, "lp_{$pathId}"]
                );
            }
        }

        return true;
    }
}
