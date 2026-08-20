<?php
/**
 * glulando.de — PushHealthController v1.0 (20.08.2026)
 *
 * PROBLEM: Meldet ein Push-Dienst (FCM/APNs/Mozilla) eine Subscription als
 * abgelaufen (HTTP 410), loescht PushService die Zeile aus push_subscriptions.
 * Der Browser weiss davon nichts — er behaelt sein lokales Subscription-Objekt.
 * push-notifications.js schickt beim naechsten Login genau dieses tote Abo
 * wieder an den Server. Ergebnis: Die Zeile existiert, der Versand meldet
 * "sent", aber es kommt nie etwas an. Stille Zustellungsverluste.
 *
 * FIX: Jedes vom Server als tot erkannte Endpoint wird in push_dead_endpoints
 * protokolliert (SHA-256, kein Klartext-Abgleich noetig). Der Client fragt
 * beim Laden nach seinem eigenen Endpoint. Ist es tot, verwirft er das lokale
 * Abo (unsubscribe) und legt ein frisches an.
 *
 * Die Dead-Markierung ist ein Einmal-Signal: Sie wird beim Abruf geloescht.
 * Scheitert das Re-Subscribe, meldet der naechste Versand erneut 410 und
 * setzt das Flag neu — der Mechanismus korrigiert sich selbst.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class PushHealthController
{
    private function authUserId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user) return (int)($user->sub ?? $user->id ?? 0);
        return 0;
    }

    /**
     * POST /api/v1/push/endpoint-status
     * Body: { "endpoint": "https://fcm.googleapis.com/fcm/send/..." }
     * Antwort: { dead: bool, known: bool }
     *   dead  = Push-Dienst hat dieses Abo als abgelaufen gemeldet
     *   known = Abo liegt (noch) in push_subscriptions fuer diesen User
     */
    public function endpointStatus(array $params = []): void
    {
        header('Content-Type: application/json');

        $userId = $this->authUserId();
        if (!$userId) {
            http_response_code(401);
            echo json_encode(['error' => 'Nicht eingeloggt']);
            return;
        }

        $data     = json_decode(file_get_contents('php://input'), true) ?? [];
        $endpoint = trim((string)($data['endpoint'] ?? ''));
        if ($endpoint === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Endpoint fehlt']);
            return;
        }

        $hash = hash('sha256', $endpoint);
        $db   = Database::getInstance();

        $dead  = false;
        $known = false;

        try {
            $deadRow = $db->queryOne(
                "SELECT endpoint_hash FROM push_dead_endpoints WHERE endpoint_hash = ? LIMIT 1",
                [$hash]
            );
            $dead = (bool)$deadRow;

            // Einmal-Signal: Flag nach Auslieferung entfernen.
            if ($dead) {
                $db->execute("DELETE FROM push_dead_endpoints WHERE endpoint_hash = ?", [$hash]);
            }

            $subRow = $db->queryOne(
                "SELECT id FROM push_subscriptions WHERE user_id = ? AND endpoint = ? LIMIT 1",
                [$userId, $endpoint]
            );
            $known = (bool)$subRow;
        } catch (\Throwable $e) {
            error_log('[PushHealthController] endpointStatus: ' . $e->getMessage());
        }

        echo json_encode(['dead' => $dead, 'known' => $known]);
    }
}
