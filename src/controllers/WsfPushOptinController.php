<?php
/**
 * glulando.de — WSF Push-Opt-in Controller v1.0 (18.08.2026)
 *
 *   POST /api/v1/wsf/push-optin
 *   Body: { reg: "<optin_token>", endpoint: "...", keys: { p256dh, auth } }
 *
 * WARUM ES DIESEN ENDPUNKT GIBT: /api/v1/push/subscribe haengt an der
 * AuthMiddleware und liest die User-ID aus dem JWT. Wer direkt nach der
 * Workshop-Anmeldung im Raum landet, hat aber keinen — die Session entsteht
 * erst beim Klick auf den Magic Link (/zugang). Der Teilnehmer ist im Raum
 * also anwesend, aber nicht eingeloggt; ein Push-Opt-in waere dort ohne
 * diesen Weg unmoeglich.
 *
 * Der Nutzen dahinter: die 10-Minuten-Erinnerung laeuft ueber Push
 * (wsf_steps rem_10m_push). Push kennt keine Mailjet-Warteschlange und ist
 * in Sekunden da — bei Mail sind es unter Kampagnenlast auch 25 Minuten, dann
 * kommt die Erinnerung nach dem Start. Ohne Opt-ins ist der Kanal aber wertlos:
 * am 18.08. hatten 1 von 36 Mitgliedern Push aktiv.
 *
 * KEIN ZWEITES AUTH-SYSTEM: authentifiziert wird ueber optin_token, genau wie
 * /api/v1/wsf/watch und /zugang. Der Token gewaehrt hier KEINEN Zugriff auf
 * Daten — er ordnet die Subscription nur einem bereits bestehenden User zu.
 *
 * Es wird ausschliesslich geschrieben, nie gelesen und zurueckgegeben:
 *   push_subscriptions  (ueber PushService::subscribe, ON DUPLICATE KEY)
 *   consent_log         Nachweis 'push' (DSGVO), nur beim ersten Mal
 *   users.push_optin    Quelle der Wahrheit fuer den Client
 *                       (Notification.permission haengt an der Origin,
 *                        nicht am User — siehe PushOptinStatusController)
 *
 * Antwort ist bewusst knapp und verraet nichts ueber die Existenz eines
 * Tokens hinaus, was der Aufrufer nicht schon weiss.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\PushService;

class WsfPushOptinController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function subscribe(array $params = []): void
    {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $token = preg_replace('/[^a-f0-9]/i', '', (string)($input['reg'] ?? ''));
        if ($token === '' || strlen($token) < 16) {
            Response::error('Link unvollständig.', 422);
            return;
        }

        $endpoint = trim((string)($input['endpoint'] ?? ''));
        $p256dh   = trim((string)($input['keys']['p256dh'] ?? ''));
        $auth     = trim((string)($input['keys']['auth'] ?? ''));
        if ($endpoint === '' || $p256dh === '' || $auth === '') {
            Response::error('Push-Daten unvollständig.', 422);
            return;
        }

        $reg = $this->db->queryOne(
            "SELECT r.id, r.user_id, r.webapp_id, u.tenant_id
             FROM webinar_registrations r
             JOIN users u ON u.id = r.user_id
             WHERE r.optin_token = ? LIMIT 1",
            [$token]
        );
        // Kein Treffer heisst: Token unbekannt ODER noch kein Konto verknuepft.
        // Beides ist fuer den Aufrufer dasselbe — nichts zu aktivieren.
        if (!$reg) {
            Response::error('Zu diesem Link gibt es keinen Zugang.', 404);
            return;
        }

        $userId   = (int)$reg->user_id;
        $webappId = (int)$reg->webapp_id;
        if ($userId <= 0 || $webappId <= 0) {
            Response::error('Zugang unvollständig.', 409);
            return;
        }

        $ok = (new PushService())->subscribe($userId, $webappId, [
            'endpoint'   => $endpoint,
            'keys'       => ['p256dh' => $p256dh, 'auth' => $auth],
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
        ]);
        if (!$ok) {
            Response::error('Benachrichtigungen konnten nicht aktiviert werden.', 500);
            return;
        }

        // Ab hier fail-silent: die Subscription steht, daran darf die Antwort
        // nicht mehr scheitern. Ein fehlender Nachweis ist heilbar, eine
        // Fehlermeldung nach erfolgreicher Aktivierung verwirrt nur.
        $this->markOptin($userId);
        $this->logConsent($userId, (int)($reg->tenant_id ?? 0));

        Response::success(['active' => true], 'Erinnerung aktiviert');
    }

    /**
     * users.push_optin ist die serverseitige Quelle der Wahrheit. Nur setzen,
     * nicht ueberschreiben — push_optin_at soll den ERSTEN Zeitpunkt festhalten.
     * NOW() ist hier korrekt: MySQL laeuft UTC, wie ueberall bei DB-Writes.
     */
    private function markOptin(int $userId): void
    {
        try {
            $this->db->execute(
                "UPDATE users SET push_optin = 1,
                        push_optin_at = COALESCE(push_optin_at, NOW())
                 WHERE id = ?",
                [$userId]
            );
        } catch (\Throwable $e) {
            error_log('[WsfPushOptin] push_optin u#' . $userId . ': ' . $e->getMessage());
        }
    }

    /** DSGVO-Nachweis. Doppelte Zeilen vermeiden — einmal reicht. */
    private function logConsent(int $userId, int $tenantId): void
    {
        try {
            $exists = $this->db->queryOne(
                "SELECT id FROM consent_log
                  WHERE user_id = ? AND consent_type = 'push' AND action = 'accepted'
                  LIMIT 1",
                [$userId]
            );
            if ($exists) return;

            $this->db->insert(
                "INSERT INTO consent_log
                    (user_id, tenant_id, consent_type, version, action, ip_address, user_agent, created_at)
                 VALUES (?, ?, 'push', '1.0', 'accepted', ?, ?, NOW())",
                [
                    $userId,
                    $tenantId > 0 ? $tenantId : null,
                    $_SERVER['REMOTE_ADDR'] ?? null,
                    mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
                ]
            );
        } catch (\Throwable $e) {
            error_log('[WsfPushOptin] consent u#' . $userId . ': ' . $e->getMessage());
        }
    }
}
