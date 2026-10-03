<?php
/**
 * glulando.de — BookingController v1.4 (Calendly-Clone)
 * v1.4: + Option no_same_day pro Termin-Typ: Neubuchungen fruehestens ab dem
 *       naechsten Kalendertag (Europe/Berlin). Gilt fuer Slot-Anzeige UND
 *       serverseitig beim Buchen. Bestehende Buchungen bleiben unberuehrt.
 * v1.3: + Benutzerdefinierte Fragen pro Termin-Typ (text | radio | multi),
 *       Admin konfiguriert questions_json, Gast beantwortet im Formular,
 *       Antworten in booking_appointments.answers_json ([{label,answer}]).
 *       Server-seitige Validierung: Pflichtfragen, nur erlaubte Optionen.
 * v1.2: E-Mail-Hooks via BookingMailService (fail-safe).
 * v1.1: Unicode-Escapes in Double-Quotes.
 *
 * Admin (Auth, /api/v1/admin/booking/*):
 *   GET/POST /event-types · PATCH/DELETE /event-types/{id}
 *   GET /appointments · POST /appointments/{id}/cancel
 * Public (kein Auth, /api/v1/booking/*):
 *   GET /public/{slug} · GET /public/{slug}/slots · POST /public/{slug}/book
 *   GET /cancel/{token}
 * Zeitzone fix Europe/Berlin (DACH).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\BookingMailService;

class BookingController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /* ─────────── Helpers ─────────── */

    private function adminCtx(): ?array
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $role = (string)($u->role ?? '');
        if (!$u || !in_array($role, ['admin', 'superadmin'], true)) {
            Response::error('Nicht autorisiert.', 403);
            return null;
        }
        $wid = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Kein WebApp-Kontext.', 400); return null; }
        return ['wid' => $wid, 'uid' => (int)($u->sub ?? $u->id ?? 0)];
    }

    private function slugify(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $s = preg_replace('/[^a-z0-9]+/', '-', $s);
        return trim(substr($s, 0, 70), '-') ?: 'termin';
    }

    private function body(): array
    {
        $b = json_decode(file_get_contents('php://input'), true);
        return is_array($b) ? $b : [];
    }

    private function findEventBySlug(string $slug, int $wid): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM booking_event_types WHERE slug = ? AND webapp_id = ? AND is_active = 1 LIMIT 1",
            [$slug, $wid]
        );
    }

    private function notify(callable $fn): void
    {
        try { $fn(new BookingMailService()); } catch (\Throwable $e) { error_log('Booking notify: ' . $e->getMessage()); }
    }

    /** v1.4: Fruehester buchbarer Start (Vorlauf + optional "nicht am selben Tag"). */
    private function earliestStart(object $et, \DateTimeZone $tz): \DateTime
    {
        $min = (new \DateTime('now', $tz))->modify('+' . (int)$et->min_notice_min . ' minutes');
        if (!empty($et->no_same_day)) {
            $tomorrow = new \DateTime('tomorrow', $tz);
            if ($min < $tomorrow) $min = $tomorrow;
        }
        return $min;
    }

    /** v1.3: Fragen-Definition bereinigen. Max 10 Fragen, type text|radio|multi. */
    private function cleanQuestions($qs): string
    {
        $out = [];
        if (is_array($qs)) {
            foreach (array_slice($qs, 0, 10) as $q) {
                if (!is_array($q)) continue;
                $label = mb_substr(trim((string)($q['label'] ?? '')), 0, 200);
                if ($label === '') continue;
                $type = in_array($q['type'] ?? '', ['text', 'radio', 'multi'], true) ? $q['type'] : 'text';
                $opts = [];
                if ($type !== 'text' && is_array($q['options'] ?? null)) {
                    foreach (array_slice($q['options'], 0, 10) as $o) {
                        $o = mb_substr(trim((string)$o), 0, 100);
                        if ($o !== '') $opts[] = $o;
                    }
                }
                if ($type !== 'text' && count($opts) < 2) $type = 'text'; // ohne Optionen -> Textfrage
                $out[] = ['label' => $label, 'type' => $type, 'required' => (int)!empty($q['required']), 'options' => $opts];
            }
        }
        return json_encode($out, JSON_UNESCAPED_UNICODE);
    }

    /* ─────────── Admin ─────────── */

    public function adminList(array $params = []): void
    {
        if (!$ctx = $this->adminCtx()) return;
        $rows = $this->db->query(
            "SELECT et.*, (SELECT COUNT(*) FROM booking_appointments a
                WHERE a.event_type_id = et.id AND a.status = 'confirmed' AND a.starts_at >= NOW()) AS upcoming_count
             FROM booking_event_types et WHERE et.webapp_id = ? ORDER BY et.created_at DESC",
            [$ctx['wid']]
        );
        Response::success(['event_types' => $rows ?: []]);
    }

    public function adminCreate(array $params = []): void
    {
        if (!$ctx = $this->adminCtx()) return;
        $b = $this->body();
        $title = trim((string)($b['title'] ?? ''));
        if ($title === '') { Response::error('Titel fehlt.', 422); return; }

        $slug = $this->slugify((string)($b['slug'] ?? $title));
        $i = 1; $base = $slug;
        while ($this->db->queryOne("SELECT id FROM booking_event_types WHERE webapp_id=? AND slug=?", [$ctx['wid'], $slug])) {
            $slug = $base . '-' . (++$i);
        }

        $avail = $b['availability'] ?? null;
        if (!is_array($avail)) {
            // Default: Mo–Fr 09–17 Uhr (ISO 1=Mo … 7=So)
            $avail = ['1' => [['09:00','17:00']], '2' => [['09:00','17:00']], '3' => [['09:00','17:00']],
                      '4' => [['09:00','17:00']], '5' => [['09:00','17:00']]];
        }

        $this->db->execute(
            "INSERT INTO booking_event_types
             (webapp_id,user_id,title,slug,description,duration_min,buffer_min,min_notice_min,no_same_day,date_range_days,
              location_type,location_value,availability_json,questions_json,color,is_active)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)",
            [
                $ctx['wid'], $ctx['uid'], $title, $slug,
                trim((string)($b['description'] ?? '')),
                max(5, min(480, (int)($b['duration_min'] ?? 30))),
                max(0, min(120, (int)($b['buffer_min'] ?? 0))),
                max(0, min(10080, (int)($b['min_notice_min'] ?? 60))),
                (int)!empty($b['no_same_day']),
                max(1, min(365, (int)($b['date_range_days'] ?? 30))),
                in_array($b['location_type'] ?? '', ['jitsi','phone','custom','in_person'], true) ? $b['location_type'] : 'jitsi',
                trim((string)($b['location_value'] ?? '')),
                json_encode($avail, JSON_UNESCAPED_UNICODE),
                $this->cleanQuestions($b['questions'] ?? null),
                preg_match('/^#[0-9a-fA-F]{6}$/', (string)($b['color'] ?? '')) ? $b['color'] : '#6366f1',
            ]
        );
        $row = $this->db->queryOne("SELECT * FROM booking_event_types WHERE webapp_id=? AND slug=?", [$ctx['wid'], $slug]);
        Response::success(['event_type' => $row]);
    }

    public function adminUpdate(array $params = []): void
    {
        if (!$ctx = $this->adminCtx()) return;
        $id = (int)($params['id'] ?? 0);
        $et = $this->db->queryOne("SELECT id FROM booking_event_types WHERE id=? AND webapp_id=?", [$id, $ctx['wid']]);
        if (!$et) { Response::error('Nicht gefunden.', 404); return; }

        $b = $this->body();
        $set = []; $vals = [];
        $map = [
            'title' => fn($v) => trim((string)$v),
            'description' => fn($v) => trim((string)$v),
            'duration_min' => fn($v) => max(5, min(480, (int)$v)),
            'buffer_min' => fn($v) => max(0, min(120, (int)$v)),
            'min_notice_min' => fn($v) => max(0, min(10080, (int)$v)),
            'no_same_day' => fn($v) => (int)!empty($v),
            'date_range_days' => fn($v) => max(1, min(365, (int)$v)),
            'location_value' => fn($v) => trim((string)$v),
            'is_active' => fn($v) => (int)!!$v,
        ];
        foreach ($map as $k => $fn) {
            if (array_key_exists($k, $b)) { $set[] = "$k = ?"; $vals[] = $fn($b[$k]); }
        }
        if (isset($b['location_type']) && in_array($b['location_type'], ['jitsi','phone','custom','in_person'], true)) {
            $set[] = "location_type = ?"; $vals[] = $b['location_type'];
        }
        if (isset($b['color']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$b['color'])) {
            $set[] = "color = ?"; $vals[] = $b['color'];
        }
        if (isset($b['availability']) && is_array($b['availability'])) {
            $set[] = "availability_json = ?"; $vals[] = json_encode($b['availability'], JSON_UNESCAPED_UNICODE);
        }
        if (array_key_exists('questions', $b)) {
            $set[] = "questions_json = ?"; $vals[] = $this->cleanQuestions($b['questions']);
        }
        if ($set) {
            $vals[] = $id; $vals[] = $ctx['wid'];
            $this->db->execute("UPDATE booking_event_types SET " . implode(',', $set) . " WHERE id=? AND webapp_id=?", $vals);
        }
        $row = $this->db->queryOne("SELECT * FROM booking_event_types WHERE id=?", [$id]);
        Response::success(['event_type' => $row]);
    }

    public function adminDelete(array $params = []): void
    {
        if (!$ctx = $this->adminCtx()) return;
        $id = (int)($params['id'] ?? 0);
        $this->db->execute("DELETE FROM booking_appointments WHERE event_type_id=? AND webapp_id=?", [$id, $ctx['wid']]);
        $this->db->execute("DELETE FROM booking_event_types WHERE id=? AND webapp_id=?", [$id, $ctx['wid']]);
        Response::success(['deleted' => true]);
    }

    public function adminAppointments(array $params = []): void
    {
        if (!$ctx = $this->adminCtx()) return;
        $scope = ($_GET['scope'] ?? 'upcoming') === 'past' ? 'past' : 'upcoming';
        $op = $scope === 'past' ? '<' : '>=';
        $order = $scope === 'past' ? 'DESC' : 'ASC';
        $rows = $this->db->query(
            "SELECT a.*, et.title AS event_title, et.color, et.location_type
             FROM booking_appointments a JOIN booking_event_types et ON et.id = a.event_type_id
             WHERE a.webapp_id = ? AND a.starts_at $op NOW()
             ORDER BY a.starts_at $order LIMIT 100",
            [$ctx['wid']]
        );
        Response::success(['appointments' => $rows ?: []]);
    }

    public function adminCancelAppointment(array $params = []): void
    {
        if (!$ctx = $this->adminCtx()) return;
        $id = (int)($params['id'] ?? 0);
        $appt = $this->db->queryOne(
            "SELECT a.*, et.title, et.duration_min, et.user_id, et.location_value
             FROM booking_appointments a JOIN booking_event_types et ON et.id = a.event_type_id
             WHERE a.id=? AND a.webapp_id=? AND a.status='confirmed' LIMIT 1",
            [$id, $ctx['wid']]
        );
        $this->db->execute(
            "UPDATE booking_appointments SET status='cancelled' WHERE id=? AND webapp_id=?",
            [$id, $ctx['wid']]
        );
        if ($appt) {
            $a = (array)$appt;
            $this->notify(fn(BookingMailService $m) => $m->onHostCancelled($appt, $a));
        }
        Response::success(['cancelled' => true]);
    }

    /* ─────────── Public ─────────── */

    public function publicConfig(array $params = []): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $et = $this->findEventBySlug((string)($params['slug'] ?? ''), $wid);
        if (!$et) { Response::error('Termin-Typ nicht gefunden.', 404); return; }
        $w = $this->db->queryOne("SELECT name, logo_url, primary_color FROM webapps WHERE id=?", [$wid]);
        $questions = json_decode((string)($et->questions_json ?? ''), true);
        Response::success(['event_type' => [
            'title' => $et->title, 'description' => $et->description,
            'duration_min' => (int)$et->duration_min, 'location_type' => $et->location_type,
            'date_range_days' => (int)$et->date_range_days, 'color' => $et->color,
            'questions' => is_array($questions) ? $questions : [],
        ], 'host' => ['name' => $w->name ?? '', 'logo_url' => $w->logo_url ?? '', 'primary_color' => $w->primary_color ?? '']]);
    }

    /** Freie Slots eines Monats: {"days":{"2026-07-09":["09:00",...]}} */
    public function publicSlots(array $params = []): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $et = $this->findEventBySlug((string)($params['slug'] ?? ''), $wid);
        if (!$et) { Response::error('Nicht gefunden.', 404); return; }

        $tz = new \DateTimeZone('Europe/Berlin');
        $month = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['month'] ?? '')) ? $_GET['month'] : (new \DateTime('now', $tz))->format('Y-m');
        $now = new \DateTime('now', $tz);
        $minStart = $this->earliestStart($et, $tz); // v1.4
        $maxDate = (clone $now)->modify('+' . (int)$et->date_range_days . ' days')->setTime(23, 59, 59);

        $avail = json_decode((string)$et->availability_json, true) ?: [];
        $step = (int)$et->duration_min + (int)$et->buffer_min;
        $dur = (int)$et->duration_min;

        $first = new \DateTime($month . '-01 00:00:00', $tz);
        $last = (clone $first)->modify('last day of this month')->setTime(23, 59, 59);

        // Bestehende Buchungen des Monats laden
        $booked = $this->db->query(
            "SELECT starts_at, ends_at FROM booking_appointments
             WHERE event_type_id=? AND status='confirmed' AND starts_at BETWEEN ? AND ?",
            [(int)$et->id, $first->format('Y-m-d H:i:s'), $last->format('Y-m-d H:i:s')]
        ) ?: [];

        $days = [];
        for ($d = clone $first; $d <= $last; $d->modify('+1 day')) {
            if ($d > $maxDate) break;
            $iso = (string)$d->format('N'); // 1=Mo … 7=So
            $ranges = $avail[$iso] ?? [];
            if (!$ranges) continue;
            $daySlots = [];
            foreach ($ranges as $r) {
                if (!is_array($r) || count($r) < 2) continue;
                $from = new \DateTime($d->format('Y-m-d') . ' ' . $r[0], $tz);
                $to = new \DateTime($d->format('Y-m-d') . ' ' . $r[1], $tz);
                for ($s = clone $from; (clone $s)->modify("+$dur minutes") <= $to; $s->modify("+$step minutes")) {
                    if ($s < $minStart) continue;
                    $e = (clone $s)->modify("+$dur minutes");
                    $free = true;
                    foreach ($booked as $bk) {
                        if ($s->format('Y-m-d H:i:s') < $bk->ends_at && $e->format('Y-m-d H:i:s') > $bk->starts_at) { $free = false; break; }
                    }
                    if ($free) $daySlots[] = $s->format('H:i');
                }
            }
            if ($daySlots) $days[$d->format('Y-m-d')] = array_values(array_unique($daySlots));
        }
        Response::success(['month' => $month, 'days' => $days]);
    }

    public function publicBook(array $params = []): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $et = $this->findEventBySlug((string)($params['slug'] ?? ''), $wid);
        if (!$et) { Response::error('Nicht gefunden.', 404); return; }

        $b = $this->body();
        $name = trim((string)($b['name'] ?? ''));
        $email = trim((string)($b['email'] ?? ''));
        $date = (string)($b['date'] ?? '');
        $time = (string)($b['time'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { Response::error("Name und g\u{00FC}ltige E-Mail erforderlich.", 422); return; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time)) { Response::error("Ung\u{00FC}ltiger Termin.", 422); return; }

        // v1.3: Benutzerdefinierte Fragen validieren
        $questions = json_decode((string)($et->questions_json ?? ''), true) ?: [];
        $ansIn = is_array($b['answers'] ?? null) ? $b['answers'] : [];
        $answers = [];
        foreach ($questions as $i => $q) {
            $type = (string)($q['type'] ?? 'text');
            $opts = is_array($q['options'] ?? null) ? $q['options'] : [];
            $raw = $ansIn[$i] ?? '';
            if ($type === 'multi') {
                $vals = is_array($raw) ? array_map(fn($x) => mb_substr(trim((string)$x), 0, 200), $raw) : [];
                $vals = array_values(array_intersect($vals, $opts));
                if (!empty($q['required']) && !$vals) { Response::error('Bitte alle Pflichtfragen beantworten.', 422); return; }
                $val = implode(', ', $vals);
            } else {
                $val = mb_substr(trim((string)$raw), 0, 500);
                if ($type === 'radio' && $val !== '' && !in_array($val, $opts, true)) $val = '';
                if (!empty($q['required']) && $val === '') { Response::error('Bitte alle Pflichtfragen beantworten.', 422); return; }
            }
            if ($val !== '') $answers[] = ['label' => (string)$q['label'], 'answer' => $val];
        }

        $tz = new \DateTimeZone('Europe/Berlin');
        $start = new \DateTime("$date $time:00", $tz);
        $end = (clone $start)->modify('+' . (int)$et->duration_min . ' minutes');
        if ($start < $this->earliestStart($et, $tz)) { // v1.4
            Response::error(!empty($et->no_same_day) ? "Termine sind fr\u{00FC}hestens ab morgen buchbar." : 'Dieser Slot liegt zu kurzfristig.', 422); return;
        }

        // Doppelbuchung verhindern
        $clash = $this->db->queryOne(
            "SELECT id FROM booking_appointments WHERE event_type_id=? AND status='confirmed'
             AND starts_at < ? AND ends_at > ? LIMIT 1",
            [(int)$et->id, $end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]
        );
        if ($clash) { Response::error("Dieser Slot wurde gerade vergeben. Bitte anderen Slot w\u{00E4}hlen.", 409); return; }

        $meetUrl = null;
        if ($et->location_type === 'jitsi') {
            $meetUrl = 'https://meet.jit.si/glulando-' . $et->slug . '-' . bin2hex(random_bytes(4));
        } elseif ($et->location_type === 'custom') {
            $meetUrl = (string)$et->location_value;
        }
        $token = bin2hex(random_bytes(16));

        $appt = [
            'guest_name' => mb_substr($name, 0, 120),
            'guest_email' => mb_substr($email, 0, 190),
            'guest_phone' => mb_substr(trim((string)($b['phone'] ?? '')), 0, 60),
            'guest_note' => mb_substr(trim((string)($b['note'] ?? '')), 0, 1000),
            'answers_json' => $answers ? json_encode($answers, JSON_UNESCAPED_UNICODE) : null,
            'starts_at' => $start->format('Y-m-d H:i:s'),
            'ends_at' => $end->format('Y-m-d H:i:s'),
            'meet_url' => $meetUrl,
            'cancel_token' => $token,
        ];

        $this->db->execute(
            "INSERT INTO booking_appointments
             (webapp_id,event_type_id,starts_at,ends_at,guest_name,guest_email,guest_phone,guest_note,answers_json,meet_url,cancel_token)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)",
            [$wid, (int)$et->id, $appt['starts_at'], $appt['ends_at'], $appt['guest_name'], $appt['guest_email'],
             $appt['guest_phone'], $appt['guest_note'], $appt['answers_json'], $meetUrl, $token]
        );

        // v1.2: Bestaetigungs-Mail an Gast + Benachrichtigung an Host (fail-safe)
        $this->notify(fn(BookingMailService $m) => $m->onBooked($et, $appt));

        Response::success([
            'booked' => true, 'starts_at' => $start->format('Y-m-d H:i'), 'ends_at' => $end->format('Y-m-d H:i'),
            'meet_url' => $meetUrl, 'location_type' => $et->location_type,
            'location_value' => $et->location_type === 'jitsi' ? '' : (string)$et->location_value,
            'cancel_token' => $token, 'title' => $et->title,
        ]);
    }

    /** GET /api/v1/booking/cancel/{token} — simple HTML */
    public function publicCancel(array $params = []): void
    {
        $token = (string)($params['token'] ?? '');
        $ok = false;
        if (preg_match('/^[a-f0-9]{32}$/', $token)) {
            $row = $this->db->queryOne(
                "SELECT a.*, et.title, et.duration_min, et.user_id, et.location_value
                 FROM booking_appointments a JOIN booking_event_types et ON et.id = a.event_type_id
                 WHERE a.cancel_token=? AND a.status='confirmed' LIMIT 1",
                [$token]
            );
            if ($row) {
                $this->db->execute("UPDATE booking_appointments SET status='cancelled' WHERE id=?", [(int)$row->id]);
                $ok = true;
                // v1.2: Host informieren (fail-safe)
                $a = (array)$row;
                $this->notify(fn(BookingMailService $m) => $m->onGuestCancelled($row, $a));
            }
        }
        header('Content-Type: text/html; charset=utf-8');
        $msg = $ok ? '&#9989; Dein Termin wurde storniert.' : 'Termin nicht gefunden oder bereits storniert.';
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Termin</title><body style="font-family:system-ui;text-align:center;padding:60px 20px;color:#1e293b">' . $msg . '</body>';
    }
}
