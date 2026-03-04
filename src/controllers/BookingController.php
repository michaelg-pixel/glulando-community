<?php
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BookingController
{
    private function db() { return Database::getInstance(); }

    // ── Admin: Stats ──
    public function bookingStats(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $db = $this->db();
        $total = $db->query("SELECT COUNT(*) as c FROM bookings WHERE webapp_id = ?", [$wid])[0]->c ?? 0;
        $upcoming = $db->query("SELECT COUNT(*) as c FROM bookings WHERE webapp_id = ? AND status = 'confirmed' AND booked_date >= CURDATE()", [$wid])[0]->c ?? 0;
        $completed = $db->query("SELECT COUNT(*) as c FROM bookings WHERE webapp_id = ? AND status = 'completed'", [$wid])[0]->c ?? 0;
        $cancelled = $db->query("SELECT COUNT(*) as c FROM bookings WHERE webapp_id = ? AND status = 'cancelled'", [$wid])[0]->c ?? 0;
        Response::success(['overview' => compact('total', 'upcoming', 'completed', 'cancelled')]);
    }

    // ── Admin: List slots ──
    public function bookingSlots(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $slots = $this->db()->query("SELECT * FROM booking_slots WHERE webapp_id = ? ORDER BY created_at DESC", [$wid]);
        Response::success(['slots' => $slots]);
    }

    // ── Admin: Create slot ──
    public function bookingCreateSlot(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $uid = $GLOBALS['user_id'] ?? 0;
        $data = json_decode(file_get_contents('php://input'), true);
        $title = trim($data['title'] ?? '');
        if (empty($title)) { Response::error('Titel erforderlich', 422); return; }

        $slug = $data['booking_page_slug'] ?? '';
        if (empty($slug)) {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title));
            $slug = trim($slug, '-') . '-' . substr(uniqid(), -4);
        }

        $db = $this->db();
        $db->execute("INSERT INTO booking_slots (webapp_id, admin_user_id, title, description, duration_minutes, buffer_minutes,
            available_hours_start, available_hours_end, available_days, max_bookings_per_day, meeting_type, meeting_url,
            color, cover_image_url, is_free, price_eur, booking_page_slug, questions, active)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)", [
            $wid, $uid, $title,
            $data['description'] ?? null,
            (int)($data['duration_minutes'] ?? 30),
            (int)($data['buffer_minutes'] ?? 15),
            $data['available_hours_start'] ?? '09:00',
            $data['available_hours_end'] ?? '18:00',
            $data['available_days'] ?? 'mon,tue,wed,thu,fri',
            (int)($data['max_bookings_per_day'] ?? 5),
            $data['meeting_type'] ?? 'google_meet',
            $data['meeting_url'] ?? null,
            $data['color'] ?? '#1E40AF',
            $data['cover_image_url'] ?? null,
            (int)($data['is_free'] ?? 1),
            (float)($data['price_eur'] ?? 0),
            $slug,
            $data['questions'] ?? '[]'
        ]);
        Response::success(['id' => $db->lastInsertId(), 'slug' => $slug]);
    }

    // ── Admin: Update slot ──
    public function bookingUpdateSlot(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $id = $params['id'] ?? 0;
        $data = json_decode(file_get_contents('php://input'), true);
        $fields = []; $vals = [];
        $allowed = ['title','description','duration_minutes','buffer_minutes','available_hours_start',
            'available_hours_end','available_days','max_bookings_per_day','meeting_type','meeting_url',
            'color','cover_image_url','is_free','price_eur','booking_page_slug','questions','active'];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $data)) { $fields[] = "$f = ?"; $vals[] = $data[$f]; }
        }
        if (empty($fields)) { Response::error('Keine Änderungen', 422); return; }
        $vals[] = $id; $vals[] = $wid;
        $this->db()->execute("UPDATE booking_slots SET " . implode(', ', $fields) . " WHERE id = ? AND webapp_id = ?", $vals);
        Response::success(['updated' => true]);
    }

    // ── Admin: Delete slot ──
    public function bookingDeleteSlot(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $this->db()->execute("DELETE FROM booking_slots WHERE id = ? AND webapp_id = ?", [$params['id'], $wid]);
        Response::success(['deleted' => true]);
    }

    // ── Admin: List appointments ──
    public function bookingAppointments(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $appts = $this->db()->query("SELECT b.*, s.title as slot_title, s.meeting_type
            FROM bookings b JOIN booking_slots s ON b.slot_id = s.id
            WHERE b.webapp_id = ? ORDER BY b.booked_date DESC, b.booked_time_start DESC", [$wid]);
        Response::success(['appointments' => $appts]);
    }

    // ── Admin: Update appointment status ──
    public function bookingUpdateAppointment(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $status = $data['status'] ?? '';
        if (!in_array($status, ['confirmed','completed','cancelled','no_show'])) {
            Response::error('Ungültiger Status', 422); return;
        }
        $extra = $status === 'cancelled' ? ", cancelled_at = NOW()" : "";
        $this->db()->execute("UPDATE bookings SET status = ?{$extra} WHERE id = ? AND webapp_id = ?",
            [$status, $params['id'], $wid]);
        Response::success(['updated' => true]);
    }

    // ── Public: Available slots ──
    public function bookingAvailable(array $params = []): void
    {
        $slug = $params['slug'] ?? '';
        $db = $this->db();
        $slot = $db->query("SELECT * FROM booking_slots WHERE booking_page_slug = ? AND active = 1", [$slug]);
        if (empty($slot)) { Response::error('Slot nicht gefunden', 404); return; }
        $slot = $slot[0];
        $days = explode(',', $slot->available_days ?? 'mon,tue,wed,thu,fri');
        $dayMap = ['mon'=>1,'tue'=>2,'wed'=>3,'thu'=>4,'fri'=>5,'sat'=>6,'sun'=>0];
        $duration = (int)$slot->duration_minutes;
        $buffer = (int)$slot->buffer_minutes;
        $start = $slot->available_hours_start;
        $end = $slot->available_hours_end;
        $maxPerDay = (int)$slot->max_bookings_per_day;

        $available = [];
        for ($i = 1; $i <= 30; $i++) {
            $date = date('Y-m-d', strtotime("+{$i} days"));
            $dow = (int)date('w', strtotime($date));
            $validDay = false;
            foreach ($days as $d) { if (($dayMap[$d] ?? -1) === $dow) { $validDay = true; break; } }
            if (!$validDay) continue;

            $existing = $db->query("SELECT COUNT(*) as c FROM bookings WHERE slot_id = ? AND booked_date = ? AND status != 'cancelled'",
                [$slot->id, $date])[0]->c ?? 0;
            if ($existing >= $maxPerDay) continue;

            $booked = $db->query("SELECT booked_time_start, booked_time_end FROM bookings WHERE slot_id = ? AND booked_date = ? AND status != 'cancelled'",
                [$slot->id, $date]);
            $slots = [];
            $cur = strtotime($date . ' ' . $start);
            $endTs = strtotime($date . ' ' . $end);
            while ($cur + $duration * 60 <= $endTs) {
                $slotEnd = $cur + $duration * 60;
                $conflict = false;
                foreach ($booked as $b) {
                    $bs = strtotime($date . ' ' . $b->booked_time_start);
                    $be = strtotime($date . ' ' . $b->booked_time_end);
                    if ($cur < $be && $slotEnd > $bs) { $conflict = true; break; }
                }
                if (!$conflict) {
                    $slots[] = ['start' => date('H:i', $cur), 'end' => date('H:i', $slotEnd)];
                }
                $cur += ($duration + $buffer) * 60;
            }
            if (!empty($slots)) {
                $available[] = ['date' => $date, 'slots' => $slots];
            }
        }

        $questions = $slot->questions ? (is_string($slot->questions) ? json_decode($slot->questions, true) : $slot->questions) : [];
        Response::success([
            'slot_info' => [
                'title' => $slot->title, 'description' => $slot->description,
                'duration' => $duration, 'meeting_type' => $slot->meeting_type,
                'is_free' => (bool)$slot->is_free, 'price' => (float)$slot->price_eur,
                'color' => $slot->color, 'cover_image_url' => $slot->cover_image_url,
                'timezone' => $slot->timezone ?? 'Europe/Berlin', 'questions' => $questions
            ],
            'available' => $available
        ]);
    }

    // ── Public: Book ──
    public function bookingBook(array $params = []): void
    {
        $slug = $params['slug'] ?? '';
        $db = $this->db();
        $slot = $db->query("SELECT * FROM booking_slots WHERE booking_page_slug = ? AND active = 1", [$slug]);
        if (empty($slot)) { Response::error('Slot nicht gefunden', 404); return; }
        $slot = $slot[0];
        $data = json_decode(file_get_contents('php://input'), true);
        $name = trim($data['name'] ?? '');
        $email = trim($data['email'] ?? '');
        $date = $data['date'] ?? '';
        $time = $data['time'] ?? '';
        if (!$name || !$email || !$date || !$time) {
            Response::error('Name, E-Mail, Datum und Zeit sind Pflichtfelder', 422); return;
        }
        $duration = (int)$slot->duration_minutes;
        $timeEnd = date('H:i', strtotime($time) + $duration * 60);

        $db->execute("INSERT INTO bookings (slot_id, webapp_id, booker_name, booker_email, booker_phone,
            topic, booked_date, booked_time_start, booked_time_end, notes, answers, meeting_link, status)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)", [
            $slot->id, $slot->webapp_id, $name, $email,
            $data['phone'] ?? null, $data['topic'] ?? null,
            $date, $time, $timeEnd,
            $data['notes'] ?? null,
            isset($data['answers']) ? json_encode($data['answers']) : null,
            $slot->meeting_url ?? null, 'confirmed'
        ]);
        Response::success(['booked' => true, 'time' => $time . '–' . $timeEnd,
            'meeting_link' => $slot->meeting_url, 'meeting_type' => $slot->meeting_type]);
    }

    // ── Public: Cancel ──
    public function bookingCancel(array $params = []): void
    {
        $id = $params['id'] ?? 0;
        $data = json_decode(file_get_contents('php://input'), true);
        $this->db()->execute("UPDATE bookings SET status = 'cancelled', cancelled_at = NOW(), cancel_reason = ? WHERE id = ?",
            [$data['reason'] ?? null, $id]);
        Response::success(['cancelled' => true]);
    }

    // ── Member: My appointments ──
    public function bookingMyAppointments(array $params = []): void
    {
        $uid = $GLOBALS['user_id'] ?? 0;
        $wid = $GLOBALS['webapp_id'];
        $appts = $this->db()->query("SELECT b.*, s.title as slot_title FROM bookings b
            JOIN booking_slots s ON b.slot_id = s.id
            WHERE b.webapp_id = ? AND b.booker_user_id = ? ORDER BY b.booked_date DESC", [$wid, $uid]);
        Response::success(['appointments' => $appts]);
    }

    // ── Member: Cancel ──
    public function bookingCancelMember(array $params = []): void
    {
        $uid = $GLOBALS['user_id'] ?? 0;
        $wid = $GLOBALS['webapp_id'];
        $this->db()->execute("UPDATE bookings SET status = 'cancelled', cancelled_at = NOW() WHERE id = ? AND webapp_id = ? AND booker_user_id = ?",
            [$params['id'], $wid, $uid]);
        Response::success(['cancelled' => true]);
    }
}
