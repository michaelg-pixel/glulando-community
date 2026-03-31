<?php
/**
 * GroupCoachingExtController.php
 * 
 * Erweiterungen für Gruppen-Coaching:
 * - Coach kann direkt Nachrichten senden
 * - KI-AutoPilot Steuerung (Welcome, Progress, WrapUp)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\GroupCoachingEnhanceService;

class GroupCoachingExtController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // COACH: Direkt-Nachrichten im Raum
    // ═══════════════════════════════════════════════════════════

    public function adminSendMessage(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $d      = $this->input();
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT * FROM group_coaching_rooms WHERE id = ? AND webapp_id = ? AND status = 'live'",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden oder nicht live', 404);

        $content = trim($d['content'] ?? '');
        if (empty($content)) Response::error('Nachricht darf nicht leer sein', 422);

        $svc = new GroupCoachingEnhanceService();
        $msg = $svc->sendCoachMessage($roomId, $user->sub, $content);

        // Optional: KI-Antwort auf Coach-Nachricht generieren
        $aiResponse = null;
        if (!empty($d['trigger_ai']) && $room->ai_enabled) {
            $aiResponse = $svc->autoProgress($roomId, $content);
        }

        Response::success(['message' => $msg, 'ai_response' => $aiResponse]);
    }

    // ═══════════════════════════════════════════════════════════
    // KI-AUTOPILOT: Session-Steuerung
    // ═══════════════════════════════════════════════════════════

    /**
     * KI eröffnet die Session mit Begrüßung + Agenda
     */
    public function adminAutoWelcome(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT id FROM group_coaching_rooms WHERE id = ? AND webapp_id = ? AND status = 'live'",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden oder nicht live', 404);

        $svc = new GroupCoachingEnhanceService();
        $msg = $svc->autoWelcome($roomId);

        if (!$msg) Response::error('KI konnte keine Begr\u00fc\u00dfung generieren', 500);
        Response::success(['message' => $msg], 'Session er\u00f6ffnet');
    }

    /**
     * KI leitet zum nächsten Thema über
     */
    public function adminAutoProgress(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $d      = $this->input();
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT id FROM group_coaching_rooms WHERE id = ? AND webapp_id = ? AND status = 'live'",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden oder nicht live', 404);

        $topic = trim($d['topic'] ?? '');
        $svc = new GroupCoachingEnhanceService();
        $msg = $svc->autoProgress($roomId, $topic ?: null);

        if (!$msg) Response::error('KI konnte keinen \u00dcbergang generieren', 500);
        Response::success(['message' => $msg]);
    }

    /**
     * KI beendet die Session mit Zusammenfassung
     */
    public function adminAutoWrapUp(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT id FROM group_coaching_rooms WHERE id = ? AND webapp_id = ? AND status = 'live'",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden oder nicht live', 404);

        $svc = new GroupCoachingEnhanceService();
        $msg = $svc->autoWrapUp($roomId);

        if (!$msg) Response::error('KI konnte keinen Abschluss generieren', 500);
        Response::success(['message' => $msg], 'Session wird abgeschlossen');
    }

    // ═══════════════════════════════════════════════════════════
    // Helpers
    // ═══════════════════════════════════════════════════════════

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function webapp(object $user): object
    {
        $w = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp', 404); exit; }
        return $w;
    }

    private function input(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
