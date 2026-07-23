<?php
/**
 * glulando.de — Push Opt-in Status Controller v1.0 (23.07.2026)
 *
 * Liefert den serverseitigen Push-Opt-in-Status des eingeloggten Members.
 *
 * Hintergrund:
 *   Notification.permission haengt an der ORIGIN, nicht am User. Ein ueber
 *   einen Empfehlungslink geworbener Member konnte daher auf einem Browser
 *   landen, der fuer community.glulando.de bereits 'granted' hatte — und
 *   bekam Push-Punkte, obwohl er die Checkbox bei der Registrierung nicht
 *   gesetzt hatte. Der Client braucht deshalb eine verlaessliche Quelle:
 *   users.push_optin (gesetzt bei Registrierung bzw. bewusstem Aktivieren).
 *
 * GET /api/v1/push/optin-status
 * Antwort: { opted_in: bool, opted_in_at: string|null, has_subscription: bool }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class PushOptinStatusController
{
    private function authUserId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user) return (int)($user->sub ?? $user->id ?? 0);
        return 0;
    }

    public function status(array $params = []): void
    {
        $userId   = $this->authUserId();
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);

        if (!$userId) {
            http_response_code(401);
            echo json_encode(['error' => 'Nicht eingeloggt']);
            return;
        }

        $db = Database::getInstance();

        $optedIn   = false;
        $optedInAt = null;

        try {
            $row = $db->queryOne(
                "SELECT push_optin, push_optin_at FROM users WHERE id = ? LIMIT 1",
                [$userId]
            );
            if ($row) {
                $optedIn   = (int)($row->push_optin ?? 0) === 1;
                $optedInAt = $row->push_optin_at ?? null;
            }
        } catch (\Throwable $e) {
            // Spalte fehlt (Migration noch nicht gelaufen) -> Fallback auf
            // consent_log, damit der Endpoint nie hart bricht.
            error_log('[PushOptinStatus] users.push_optin lookup failed: ' . $e->getMessage());
            try {
                $c = $db->queryOne(
                    "SELECT created_at FROM consent_log
                     WHERE user_id = ? AND consent_type = 'push' AND action = 'accepted'
                     ORDER BY created_at ASC LIMIT 1",
                    [$userId]
                );
                if ($c) { $optedIn = true; $optedInAt = $c->created_at ?? null; }
            } catch (\Throwable $e2) {
                error_log('[PushOptinStatus] consent_log fallback failed: ' . $e2->getMessage());
            }
        }

        $hasSub = false;
        try {
            $s = $db->queryOne(
                "SELECT id FROM push_subscriptions WHERE user_id = ? AND webapp_id = ? LIMIT 1",
                [$userId, $webappId]
            );
            $hasSub = !empty($s);
        } catch (\Throwable $e) {
            error_log('[PushOptinStatus] subscription lookup failed: ' . $e->getMessage());
        }

        echo json_encode([
            'opted_in'         => $optedIn,
            'opted_in_at'      => $optedInAt,
            'has_subscription' => $hasSub,
        ]);
    }
}
