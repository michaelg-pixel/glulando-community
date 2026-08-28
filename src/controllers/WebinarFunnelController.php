<?php
/**
 * glulando.de — WebinarFunnelController v1.3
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
 * v1.3 28.08.2026: FIX Einlassfenster wirkte praktisch nie. Die v1.2-Regel
 *      "attended=1 → immer offen" hat den Zugang dauerhaft geoeffnet: attended
 *      wird beim ERSTEN Raumaufruf gesetzt, danach kam derselbe Link auch
 *      Stunden oder Tage spaeter noch durch. Jetzt ist die Rueckkehr auf die
 *      Laufzeit des gebuchten Slots begrenzt (Start + duration_minutes).
 *      Danach greift die Sperrseite wieder. Zusaetzlich wird selected_date
 *      defensiv auf Y-m-d gekuerzt (DATETIME-Strings aus aelteren Zeilen).
 * v1.2 10.08.2026: Einlassfenster sperrt Rueckkehrer nicht mehr aus. Wer
 *      waehrend des Workshops in die Community klickt und danach zurueck
 *      will, lief nach Ablauf der Grace-Minuten in die Sperrseite — die
 *      Grace ist aber ein Einlassfenster fuer Verspaetete, kein Rauswurf
 *      fuer bereits Eingelassene. Zugleich wird attended erst NACH dem Check
 *      gesetzt; vorher markierte der Aufruf den Verspaeteten als anwesend,
 *      obwohl er gesperrt wurde — beim zweiten Versuch kam er dadurch durch.
 * v1.1 26.06.2026: Einlassfenster (join_grace_minutes). Kommt jemand spaeter
 *      als Slot-Start + Grace, wird statt des Raums eine Sperrseite mit dem
 *      naechsten verfuegbaren Termin gezeigt. Grace=0 → Feature aus.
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
        }

        // Wenn Registrierung Pflicht und kein gueltiger Token → zurueck zur Anmeldung
        if ((int)($w->registration_required ?? 0) === 1 && !$reg) {
            header('Location: /webinarraum/' . rawurlencode($slug), true, 302);
            return;
        }

        // Einlassfenster: zu spaet → Sperrseite mit naechstem Termin.
        // Muss VOR dem attended-Update stehen — sonst gilt der gerade
        // Abgewiesene beim naechsten Aufruf als Rueckkehrer.
        if ($this->joinClosed($w, $reg)) {
            $this->renderClosed($w, $slug);
            return;
        }

        if ($reg && !$reg->attended) {
            $this->db->execute(
                "UPDATE webinar_registrations SET attended = 1 WHERE id = ?",
                [(int)$reg->id]
            );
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

    /** Schedule-JSON dekodieren (defensiv). */
    private function schedule(object $w): array
    {
        if (empty($w->evergreen_schedule)) return [];
        $d = json_decode($w->evergreen_schedule, true);
        return is_array($d) ? $d : [];
    }

    /**
     * Prueft, ob der Einlass fuer den gebuchten Slot bereits geschlossen ist.
     * Einlassfenster = selected_time + join_grace_minutes. 0 = nie schliessen.
     * Ohne gebuchten Slot (kein reg / keine Zeit) bleibt offen — wir sperren
     * nur Teilnehmer aus, deren konkreter Slot-Start + Grace ueberschritten ist.
     *
     * v1.3: Rueckkehrer (attended=1) duerfen nur waehrend der Laufzeit des
     * gebuchten Slots zurueck (Start + duration_minutes), nicht unbegrenzt.
     */
    private function joinClosed(object $w, ?object $reg): bool
    {
        $sched = $this->schedule($w);
        $grace = (int)($sched['join_grace_minutes'] ?? 0);
        if ($grace <= 0) return false;                 // Feature aus
        if (!$reg || empty($reg->selected_time)) return false; // kein fixer Slot

        $time = trim((string)$reg->selected_time);
        if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $time)) return false;

        $tz = new \DateTimeZone('Europe/Berlin');
        $now = new \DateTime('now', $tz);

        // Datum: gebuchtes selected_date, sonst heute. DATETIME-Reste kuerzen.
        $dateStr = trim((string)($reg->selected_date ?? ''));
        if (strlen($dateStr) > 10) $dateStr = substr($dateStr, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
            $dateStr = $now->format('Y-m-d');
        }
        [$h, $m] = array_pad(explode(':', $time), 2, '0');
        $start = \DateTime::createFromFormat('Y-m-d H:i', $dateStr . ' ' . sprintf('%02d:%02d', (int)$h, (int)$m), $tz);
        if (!$start) return false;

        // 1) Innerhalb des Einlassfensters → offen.
        $deadline = (clone $start)->modify('+' . $grace . ' minutes');
        if ($now <= $deadline) return false;

        // 2) Rueckkehrer: nur solange das Webinar noch laeuft.
        if ((int)($reg->attended ?? 0) === 1) {
            $dur = (int)($w->duration_minutes ?? 0);
            if ($dur <= 0) $dur = 60;
            $end = (clone $start)->modify('+' . $dur . ' minutes');
            if ($now < $end) return false;
        }

        return true;
    }

    /**
     * Naechsten verfuegbaren Termin berechnen (gespiegelt zu Embed::buildSlots).
     * JIT bevorzugt (naechster X-Min-Start), sonst naechster fester Slot heute..+7.
     * Gibt Label-String zurueck oder '' wenn nichts findbar.
     */
    private function nextSlotLabel(object $w): string
    {
        $sched = $this->schedule($w);
        $tz = new \DateTimeZone('Europe/Berlin');
        $now = new \DateTime('now', $tz);

        // JIT: naechster Start in X Minuten
        if (!empty($sched['jit']['enabled'])) {
            $interval = max(5, (int)($sched['jit']['interval'] ?? 15));
            $min = (int)$now->format('i');
            $add = $interval - ($min % $interval);
            if ($add === 0) $add = $interval;
            $next = (clone $now)->modify("+{$add} minutes");
            return 'in ' . $add . ' Min (' . $next->format('H:i') . ' Uhr)';
        }

        // Feste Slots: pro-Tag bevorzugt, sonst days[]+times[]
        $bySlots = (isset($sched['slots']) && is_array($sched['slots'])) ? $sched['slots'] : [];
        if (empty($bySlots)) {
            $days  = is_array($sched['days'] ?? null) ? $sched['days'] : [];
            $times = is_array($sched['times'] ?? null) ? $sched['times'] : [];
            foreach ($days as $dk) { if (is_string($dk) && $times) $bySlots[$dk] = $times; }
        }
        if (empty($bySlots)) return '';

        $dayMap = ['sun'=>0,'mon'=>1,'tue'=>2,'wed'=>3,'thu'=>4,'fri'=>5,'sat'=>6];
        $weekdays = ['So','Mo','Di','Mi','Do','Fr','Sa'];
        for ($i = 0; $i <= 7; $i++) {
            $day = (clone $now)->modify("+{$i} days");
            $dow = (int)$day->format('w');
            $dayKey = array_search($dow, $dayMap, true);
            if ($dayKey === false || empty($bySlots[$dayKey]) || !is_array($bySlots[$dayKey])) continue;
            $times = $bySlots[$dayKey];
            sort($times);
            foreach ($times as $t) {
                $t = trim((string)$t);
                if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $t)) continue;
                [$h, $m] = array_pad(explode(':', $t), 2, '0');
                $slot = (clone $day)->setTime((int)$h, (int)$m, 0);
                if ($slot <= $now) continue;
                if ($i === 0) return 'heute um ' . $slot->format('H:i') . ' Uhr';
                if ($i === 1) return 'morgen um ' . $slot->format('H:i') . ' Uhr';
                return $weekdays[$dow] . '. ' . $slot->format('d.m.') . ' um ' . $slot->format('H:i') . ' Uhr';
            }
        }
        return '';
    }

    /**
     * Rendert den Raum. Stellt der View bereit:
     *   $webinarVar (object), $regVar (object|null), $modeVar (string),
     *   $scheduleVar (array), $fakeChatsVar (array)
     */
    private function renderRoom(object $w, ?object $reg, string $mode): void
    {
        // Evergreen-Schedule fuer Live-Sync (nur im Live-Modus relevant)
        $schedule = $this->schedule($w);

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

    /**
     * Sperrseite: Einlass geschlossen. Zeigt naechsten Termin + Anmelde-Button.
     * Mobil-optimiert, gleiche Farbwelt wie notFound() (dark, lila Akzent).
     */
    private function renderClosed(object $w, string $slug): void
    {
        $next = $this->nextSlotLabel($w);
        $title = htmlspecialchars((string)$w->title, ENT_QUOTES, 'UTF-8');
        $signup = '/webinarraum/' . rawurlencode($slug);

        $nextHtml = $next !== ''
            ? "<p class='next'>Nächster Start: <strong>" . htmlspecialchars($next, ENT_QUOTES, 'UTF-8') . "</strong></p>"
            : "";

        http_response_code(403);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex');
        header('Cache-Control: private, no-cache');

        echo "<!DOCTYPE html><html lang='de'><head><meta charset='UTF-8'>"
           . "<meta name='viewport' content='width=device-width,initial-scale=1'>"
           . "<title>Einlass geschlossen</title>"
           . "<style>"
           . "*{box-sizing:border-box}"
           . "body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;"
           . "background:#0f172a;color:#e2e8f0;display:flex;align-items:center;justify-content:center;"
           . "min-height:100dvh;padding:20px}"
           . ".b{text-align:center;max-width:440px;width:100%}"
           . ".ic{font-size:44px;margin-bottom:12px}"
           . "h1{font-size:22px;line-height:1.3;margin:0 0 10px}"
           . ".sub{color:#94a3b8;font-size:15px;margin:0 0 16px}"
           . ".next{background:rgba(139,92,246,.12);border:1px solid rgba(139,92,246,.35);"
           . "border-radius:12px;padding:14px 16px;font-size:15px;margin:0 0 22px}"
           . ".next strong{color:#c4b5fd}"
           . "a.btn{display:block;width:100%;background:#8b5cf6;color:#fff;font-weight:700;"
           . "font-size:16px;text-decoration:none;padding:15px 18px;border-radius:12px}"
           . "a.btn:active{background:#7c3aed}"
           . "</style></head>"
           . "<body><div class='b'>"
           . "<div class='ic'>⏰</div>"
           . "<h1>Das Webinar läuft bereits</h1>"
           . "<p class='sub'>Der Einlass für deinen Termin ist geschlossen. Damit du nichts verpasst, sichere dir einfach den nächsten freien Platz.</p>"
           . $nextHtml
           . "<a class='btn' href='" . htmlspecialchars($signup, ENT_QUOTES, 'UTF-8') . "'>Nächsten Termin sichern →</a>"
           . "</div></body></html>";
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
