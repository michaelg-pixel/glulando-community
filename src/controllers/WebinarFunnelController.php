<?php
/**
 * glulando.de — WebinarFunnelController v1.0
 *
 * SSR-Controller fuer den Evergreen-Webinarraum.
 * Routen (Dispatch in public/index.php, host-fest nach Tenant-Resolution):
 *   /webinarraum/{slug}/live    → live()    Vollbild-Raum (Player + KI-Chat)
 *   /webinarraum/{slug}/replay  → replay()  Replay (frei spulbar)
 *   /webinarraum/{slug}/danke   → danke()   Danke nach Anmeldung
 *   (Alias /w/{slug}/... bleibt aktiv)
 *
 * webapp_id wird aus $GLOBALS gezogen (nach TenantMiddleware gesetzt).
 * Nur status != 'ended' wird ausgeliefert.
 *
 * v1.0 25.06.2026: Initial (Wiederherstellung nach Lite-Cleanup).
 *      Nutzt View public/views/webinarraum.php + JS webinar-room.js.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class WebinarFunnelController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Vollbild-Webinarraum: /webinarraum/{slug}/live */
    public function live(string $slug): void
    {
        $w = $this->loadWebinar($slug);
        if (!$w) { $this->notFound(); return; }

        // Optionaler Reg-Token (aus Anmeldemail). Kein Zwang, wenn registration_required=0.
        $token = isset($_GET['reg']) ? substr(preg_replace('/[^a-zA-Z0-9]/', '', (string)$_GET['reg']), 0, 64) : '';
        $reg = null;
        if ($token !== '') {
            $reg = $this->db->queryOne(
                "SELECT id, name, email, selected_time, selected_date, attended
                 FROM webinar_registrations
                 WHERE webinar_id = ? AND optin_token = ? LIMIT 1",
                [(int)$w->id, $token]
            );
            if ($reg && !$reg->attended) {
                $this->db->execute(
                    "UPDATE webinar_registrations SET attended = 1 WHERE id = ?",
                    [(int)$reg->id]
                );
            }
        }

        // Wenn Registrierung Pflicht und kein gueltiger Token → zurueck zur Anmeldung
        if ((int)($w->registration_required ?? 0) === 1 && !$reg) {
            header('Location: /webinarraum/' . rawurlencode($slug), true, 302);
            return;
        }

        $mode = 'live';
        $this->renderRoom($w, $reg, $mode);
    }

    /** Replay (frei spulbar, kein Live-Sync): /webinarraum/{slug}/replay */
    public function replay(string $slug): void
    {
        $w = $this->loadWebinar($slug);
        if (!$w || (int)($w->replay_available ?? 1) !== 1) { $this->notFound(); return; }

        $token = isset($_GET['reg']) ? substr(preg_replace('/[^a-zA-Z0-9]/', '', (string)$_GET['reg']), 0, 64) : '';
        $reg = null;
        if ($token !== '') {
            $reg = $this->db->queryOne(
                "SELECT id, name, email FROM webinar_registrations
                 WHERE webinar_id = ? AND optin_token = ? LIMIT 1",
                [(int)$w->id, $token]
            );
        }

        $mode = 'replay';
        $this->renderRoom($w, $reg, $mode);
    }

    /** Danke-Seite nach Anmeldung: /webinarraum/{slug}/danke */
    public function danke(string $slug): void
    {
        $w = $this->loadWebinar($slug);
        if (!$w) { $this->notFound(); return; }

        $cfg = [];
        if (!empty($w->thank_you_config)) {
            $decoded = json_decode($w->thank_you_config, true);
            if (is_array($decoded)) $cfg = $decoded;
        }

        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex');
        $webinarVar = $w;
        $cfgVar = $cfg;
        require __DIR__ . '/../../public/views/webinar-danke.php';
    }

    // ── Helpers ──────────────────────────────────────────────────────

    /** Laedt Webinar nach slug + aktueller webapp_id. */
    private function loadWebinar(string $slug): ?object
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) return null;
        return $this->db->queryOne(
            "SELECT * FROM webinars
             WHERE slug = ? AND webapp_id = ? AND status != 'ended'
             LIMIT 1",
            [$slug, $wid]
        );
    }

    /**
     * Rendert den Raum. Stellt der View bereit:
     *   $webinarVar (object), $regVar (object|null), $modeVar (string),
     *   $scheduleVar (array), $fakeChatsVar (array)
     */
    private function renderRoom(object $w, ?object $reg, string $mode): void
    {
        // Evergreen-Schedule fuer Live-Sync (nur im Live-Modus relevant)
        $schedule = [];
        if (!empty($w->evergreen_schedule)) {
            $decoded = json_decode($w->evergreen_schedule, true);
            if (is_array($decoded)) $schedule = $decoded;
        }

        // Vorgeplante Fake-Chat-Nachrichten (zeitgesteuert im Player eingeblendet)
        $fakeChats = $this->db->query(
            "SELECT name, message, show_at_second
             FROM webinar_fake_chats
             WHERE webinar_id = ?
             ORDER BY show_at_second ASC",
            [(int)$w->id]
        ) ?: [];

        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex');
        header('Cache-Control: private, no-cache');

        $webinarVar   = $w;
        $regVar       = $reg;
        $modeVar      = $mode;
        $scheduleVar  = $schedule;
        $fakeChatsVar = $fakeChats;
        require __DIR__ . '/../../public/views/webinarraum.php';
    }

    private function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex');
        echo "<!DOCTYPE html><html lang='de'><head><meta charset='UTF-8'>"
           . "<meta name='viewport' content='width=device-width,initial-scale=1'>"
           . "<title>Webinar nicht gefunden</title>"
           . "<style>body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;"
           . "background:#0f172a;color:#e2e8f0;display:flex;align-items:center;justify-content:center;"
           . "min-height:100dvh;padding:16px}.b{text-align:center;max-width:420px}"
           . "h1{font-size:22px;margin:0 0 8px}p{color:#94a3b8;margin:0 0 18px}"
           . "a{color:#8b5cf6;font-weight:700;text-decoration:none}</style></head>"
           . "<body><div class='b'><h1>Webinar nicht gefunden</h1>"
           . "<p>Dieses Webinar existiert nicht oder ist beendet.</p>"
           . "<a href='/'>← Zur Startseite</a></div></body></html>";
    }
}
