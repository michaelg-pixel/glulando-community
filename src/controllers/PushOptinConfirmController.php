<?php
/**
 * glulando.de — Push Opt-in Confirm Controller v1.0 (21.08.2026)
 *
 * PROBLEM (Endlos-Banner):
 *   member-push-optin-guard-patch.js v2.0 liest GET /push/optin-status
 *   (users.push_optin). Steht dort 0, obwohl Notification.permission
 *   'granted' ist, loescht der Guard die Subscription und zeigt den Banner
 *   "Verpasse nichts in der Community!". Klickt der Member auf "Aktivieren",
 *   wird zwar neu subscribed — users.push_optin wurde aber von KEINEM
 *   Opt-in-Pfad je gesetzt. Beim naechsten Seitenaufruf wiederholt sich
 *   alles: Subscription weg, Banner wieder da.
 *   Messbar am 21.08.2026: User 420 hatte 3 Subscriptions in 6 Minuten,
 *   jedes Mal mit neuem Endpoint (= gedroppt und neu abonniert).
 *
 * LOESUNG:
 *   Dieser Endpunkt schreibt das serverseitige Opt-in — aber NUR, wenn
 *   tatsaechlich eine Subscription vorliegt (Anti-Farming) und der Client
 *   ihn nach einer bewussten Nutzeraktion ruft (gl-push-optin-persist.js
 *   prueft die Klick-Herkunft). Der Auto-Subscribe aus
 *   push-notifications.js init() ruft ihn NICHT — der Schutz gegen
 *   Punkte ohne Zustimmung bei ueber Ref-Links geworbenen Membern
 *   (Permission haengt an der Origin, nicht am User) bleibt bestehen.
 *
 * POST /api/v1/push/optin-confirm
 * Antwort: { opted_in: bool, reason?: string }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class PushOptinConfirmController
{
    private function authUserId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user) return (int)($user->sub ?? $user->id ?? 0);
        return 0;
    }

    public function confirm(array $params = []): void
    {
        $userId   = $this->authUserId();
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);

        if (!$userId) {
            http_response_code(401);
            echo json_encode(['error' => 'Nicht eingeloggt']);
            return;
        }

        $db = Database::getInstance();

        // Anti-Farming: ohne echte Subscription kein Opt-in-Vermerk.
        $sub = null;
        try {
            $sub = ($webappId > 0)
                ? $db->queryOne(
                    "SELECT id FROM push_subscriptions WHERE user_id = ? AND webapp_id = ? LIMIT 1",
                    [$userId, $webappId]
                )
                : $db->queryOne(
                    "SELECT id FROM push_subscriptions WHERE user_id = ? LIMIT 1",
                    [$userId]
                );
        } catch (\Throwable $e) {
            error_log('[PushOptinConfirm] subscription lookup failed: ' . $e->getMessage());
        }

        if (empty($sub)) {
            echo json_encode(['opted_in' => false, 'reason' => 'no_subscription']);
            return;
        }

        try {
            $db->insert(
                "UPDATE users
                    SET push_optin = 1,
                        push_optin_at = COALESCE(push_optin_at, NOW())
                  WHERE id = ?
                    AND (push_optin IS NULL OR push_optin = 0)",
                [$userId]
            );
        } catch (\Throwable $e) {
            error_log('[PushOptinConfirm] update failed: ' . $e->getMessage());
            echo json_encode(['opted_in' => false, 'reason' => 'db_error']);
            return;
        }

        echo json_encode(['opted_in' => true]);
    }
}
