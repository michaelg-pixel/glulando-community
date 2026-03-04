<?php
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;

class BookingController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function bookingStats(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $total = $this->db->queryOne("SELECT COUNT(*) as c FROM bookings WHERE webapp_id = ?", [$wid])->c ?? 0;
        $upcoming = $this->db->queryOne("SELECT COUNT(*) as c FROM bookings WHERE webapp_id = ? AND status = 'confirmed' AND booked_date >= CURDATE()", [$wid])->c ?? 0;
        $completed = $this->db->queryOne("SELECT COUNT(*) as c FROM bookings WHERE webapp_id = ? AND status = 'completed'", [$wid])->c ?? 0;
        $cancelled = $this->db->queryOne("SELECT COUNT(*) as c FROM bookings WHERE webapp_id = ? AND status = 'cancelled'", [$wid])->c ?? 0;
        Response::success(['overview' => compact('total', 'upcoming', 'completed', 'cancelled')]);
    }

    public function bookingSlots(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $slots = $this->db->query("SELECT * FROM booking_slots WHERE webapp_id = ? ORDER BY created_at DESC", [$wid]);
        Response::success(['slots' => $slots]);
    }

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

        $id = $this->db->insert("INSERT INTO booking_slots (webapp_id, admin_user_id, title, description, duration_minutes, buffer_minutes,
            available_hours_start, available_hours_end, available_days, max_bookings_per_day, meeting_type, meeting_url,
            color, cover_image_url, is_free, price_eur, booking_page_slug, questions, active)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1)", [
            $wid, $uid, $title, $data['description'] ?? null,
            (int)($data['duration_minutes'] ?? 30), (int)($data['buffer_minutes'] ?? 15),
            $data['available_hours_start'] ?? '09:00', $data['available_hours_end'] ?? '18:00',
            $data['available_days'] ?? 'mon,tue,wed,thu,fri', (int)($data['max_bookings_per_day'] ?? 5),
            $data['meeting_type'] ?? 'google_meet', $data['meeting_url'] ?? null,
            $data['color'] ?? '#1E40AF', $data['cover_image_url'] ?? null,
            (int)($data['is_free'] ?? 1), (float)($data['price_eur'] ?? 0), $slug, $data['questions'] ?? '[]'
        ]);
        Response::success(['id' => $id, 'slug' => $slug]);
    }

    public function bookingAppointments(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $appts = $this->db->query("SELECT b.*, s.title as slot_title, s.meeting_type
            FROM bookings b JOIN booking_slots s ON b.slot_id = s.id
            WHERE b.webapp_id = ? ORDER BY b.booked_date DESC, b.booked_time_start DESC", [$wid]);
        Response::success(['appointments' => $appts]);
    }

    public function bookingMyAppointments(array $params = []): void
    {
        $uid = $GLOBALS['user_id'] ?? 0;
        $wid = $GLOBALS['webapp_id'];
        $appts = $this->db->query("SELECT b.*, s.title as slot_title FROM bookings b
            JOIN booking_slots s ON b.slot_id = s.id
            WHERE b.webapp_id = ? AND b.booker_user_id = ? ORDER BY b.booked_date DESC", [$wid, $uid]);
        Response::success(['appointments' => $appts]);
    }

    public function bookingUpdateSlot(string $id = ''): void
    {
        $wid = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $fields = []; $vals = [];
        $allowed = ['title','description','duration_minutes','buffer_minutes','available_hours_start',
            'available_hours_end','available_days','max_bookings_per_day','meeting_type','meeting_url',
            'color','cover_image_url','is_free','price_eur','booking_page_slug','questions','active'];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $data)) { $fields[] = "$f = ?"; $vals[] = $data[$f]; }
        }
        if (empty($fields)) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id; $vals[] = $wid;
        $this->db->execute("UPDATE booking_slots SET " . implode(', ', $fields) . " WHERE id = ? AND webapp_id = ?", $vals);
        Response::success(['updated' => true]);
    }

    public function bookingDeleteSlot(string $id = ''): void
    {
        $wid = $GLOBALS['webapp_id'];
        $this->db->execute("DELETE FROM booking_slots WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        Response::success(['deleted' => true]);
    }

    public function bookingUpdateAppointment(string $id = ''): void
    {
        $wid = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $status = $data['status'] ?? '';
        if (!in_array($status, ['confirmed','completed','cancelled','no_show'])) {
            Response::error('Ungueltiger Status', 422); return;
        }
        $extra = $status === 'cancelled' ? ", cancelled_at = NOW()" : "";
        $this->db->execute("UPDATE bookings SET status = ?{$extra} WHERE id = ? AND webapp_id = ?", [$status, $id, $wid]);
        Response::success(['updated' => true]);
    }

    public function bookingCancelMember(string $id = ''): void
    {
        $uid = $GLOBALS['user_id'] ?? 0;
        $wid = $GLOBALS['webapp_id'];
        $this->db->execute("UPDATE bookings SET status = 'cancelled', cancelled_at = NOW() WHERE id = ? AND webapp_id = ? AND booker_user_id = ?", [$id, $wid, $uid]);
        Response::success(['cancelled' => true]);
    }

    public function bookingAvailable(string $slug = ''): void
    {
        $slot = $this->db->queryOne("SELECT * FROM booking_slots WHERE booking_page_slug = ? AND active = 1", [$slug]);
        if (!$slot) { Response::error('Slot nicht gefunden', 404); return; }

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

            $existing = $this->db->queryOne("SELECT COUNT(*) as c FROM bookings WHERE slot_id = ? AND booked_date = ? AND status != 'cancelled'",
                [$slot->id, $date])->c ?? 0;
            if ($existing >= $maxPerDay) continue;

            $booked = $this->db->query("SELECT booked_time_start, booked_time_end FROM bookings WHERE slot_id = ? AND booked_date = ? AND status != 'cancelled'",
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
                if (!$conflict) { $slots[] = ['start' => date('H:i', $cur), 'end' => date('H:i', $slotEnd)]; }
                $cur += ($duration + $buffer) * 60;
            }
            if (!empty($slots)) { $available[] = ['date' => $date, 'slots' => $slots]; }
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

    // ═══════════════════════════════════════════════════════════
    // BOOKING + COACHING SESSION BRIDGE
    // ═══════════════════════════════════════════════════════════

    public function bookingBook(string $slug = ''): void
    {
        $slot = $this->db->queryOne("SELECT * FROM booking_slots WHERE booking_page_slug = ? AND active = 1", [$slug]);
        if (!$slot) { Response::error('Slot nicht gefunden', 404); return; }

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

        // Member per E-Mail finden (falls registriert)
        $member = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON u.tenant_id = w.tenant_id WHERE u.email = ? AND w.id = ?",
            [$email, $slot->webapp_id]
        );
        $memberUserId = $member ? (int)$member->id : null;

        $bookingId = $this->db->insert("INSERT INTO bookings (slot_id, webapp_id, booker_name, booker_email, booker_phone,
            topic, booked_date, booked_time_start, booked_time_end, notes, answers, meeting_link, booker_user_id, status)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [
            $slot->id, $slot->webapp_id, $name, $email,
            $data['phone'] ?? null, $data['topic'] ?? null,
            $date, $time, $timeEnd, $data['notes'] ?? null,
            isset($data['answers']) ? json_encode($data['answers']) : null,
            $slot->meeting_url ?? null, $memberUserId, 'confirmed'
        ]);

        // ── BRIDGE: Coaching-Session automatisch erstellen ──
        $sessionId = null;
        if ($memberUserId) {
            try {
                $dateFmt = date('d.m.Y', strtotime($date));
                $sessionTitle = $slot->title . ' – ' . $dateFmt . ' ' . $time;

                $sessionId = $this->db->insert(
                    "INSERT INTO coaching_sessions (webapp_id, coach_id, member_id, booking_id, title, status, created_at)
                     VALUES (?, ?, ?, ?, ?, 'scheduled', NOW())",
                    [$slot->webapp_id, $slot->admin_user_id, $memberUserId, $bookingId, $sessionTitle]
                );

                // System-Nachricht
                $this->db->insert(
                    "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, created_at) VALUES (?, ?, ?, 'system', NOW())",
                    [$sessionId, $slot->admin_user_id, "Coaching-Session geplant für {$dateFmt} um {$time} Uhr"]
                );

                // KI-Begrüßung wenn Agent aktiv
                $agentCfg = $this->db->queryOne(
                    "SELECT greeting_message FROM coaching_agent_config WHERE webapp_id = ? AND agent_enabled = 1",
                    [$slot->webapp_id]
                );
                if ($agentCfg && !empty($agentCfg->greeting_message)) {
                    $this->db->insert(
                        "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, is_ai_generated, created_at) VALUES (?, ?, ?, 'text', 1, NOW())",
                        [$sessionId, $slot->admin_user_id, $agentCfg->greeting_message]
                    );
                }
            } catch (\Throwable $e) {
                error_log("BookingController: Session-Bridge Fehler: " . $e->getMessage());
            }
        }

        // ── Bestätigungs-E-Mail ──
        if ($slot->confirmation_email) {
            try {
                $mail = new MailService();
                $dateFmt = date('d.m.Y', strtotime($date));

                $sent = $mail->sendBookingConfirmation($email, $name, [
                    'slot_title' => $slot->title, 'date' => $dateFmt,
                    'time' => $time . ' – ' . $timeEnd . ' Uhr', 'duration' => $duration,
                    'meeting_url' => $slot->meeting_url ?? '',
                ], (int)$slot->webapp_id);

                if (!$sent && $mail->isConfigured()) {
                    $this->sendBookingConfirmFallback($mail, $email, $name, $slot, $date, $time, $timeEnd, $duration);
                }

                // Admin-Benachrichtigung
                $admin = $this->db->queryOne("SELECT email, name FROM users WHERE id = ?", [$slot->admin_user_id]);
                if ($admin) {
                    $adminSent = $mail->sendByType('booking_admin_notify', $admin->email, $admin->name ?? 'Admin', [
                        'slot_title' => $slot->title, 'booker_name' => $name,
                        'booker_email' => $email, 'booking_date' => $dateFmt,
                        'booking_time' => $time . ' – ' . $timeEnd . ' Uhr',
                    ], (int)$slot->webapp_id);
                    if (!$adminSent && $mail->isConfigured()) {
                        $mail->send($admin->email, $admin->name ?? 'Admin',
                            "📅 Neue Buchung: {$slot->title} – {$dateFmt}",
                            $this->buildAdminNotifyHtml($name, $email, $slot->title, $dateFmt, $time, $timeEnd)
                        );
                    }
                }
            } catch (\Throwable $e) {
                error_log("BookingController: Mail-Fehler: " . $e->getMessage());
            }
        }

        Response::success([
            'booked' => true, 'booking_id' => $bookingId,
            'session_id' => $sessionId, 'time' => $time . '-' . $timeEnd,
            'meeting_link' => $slot->meeting_url, 'meeting_type' => $slot->meeting_type
        ]);
    }

    private function sendBookingConfirmFallback(MailService $mail, string $email, string $name, object $slot, string $date, string $time, string $timeEnd, int $duration): void
    {
        $dateFmt = date('d.m.Y', strtotime($date));
        $meetingBlock = '';
        if ($slot->meeting_url) {
            $label = match ($slot->meeting_type) {
                'google_meet' => '🎥 Google Meet beitreten', 'zoom' => '📹 Zoom beitreten', default => '🔗 Meeting beitreten'
            };
            $meetingBlock = "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:20px auto;'>
                <tr><td style='background-color:#1E40AF;border-radius:6px;padding:12px 24px;'>
                <a href='" . htmlspecialchars($slot->meeting_url) . "' style='color:#fff;text-decoration:none;font-weight:600;'>{$label}</a>
                </td></tr></table>";
        }
        $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head>
<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>
<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'>
<tr><td align='center'>
<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;'>
    <tr><td style='background:#1E40AF;padding:20px 24px;'><span style='color:#fff;font-size:20px;font-weight:700;'>📅 Termin bestätigt</span></td></tr>
    <tr><td style='padding:32px 24px;'>
        <p style='font-size:16px;color:#1e293b;margin:0 0 16px;'>Hallo {$name},</p>
        <p style='font-size:15px;color:#475569;margin:0 0 20px;'>Dein Termin wurde erfolgreich gebucht!</p>
        <table width='100%' cellspacing='0' cellpadding='0' style='background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0;'>
            <tr><td style='padding:20px;'>
                <table width='100%' cellspacing='0' cellpadding='0'>
                    <tr><td style='padding:6px 0;font-size:14px;color:#64748b;width:100px;'>Termin:</td><td style='padding:6px 0;font-size:14px;font-weight:600;color:#1e293b;'>" . htmlspecialchars($slot->title) . "</td></tr>
                    <tr><td style='padding:6px 0;font-size:14px;color:#64748b;'>Datum:</td><td style='padding:6px 0;font-size:14px;font-weight:600;color:#1e293b;'>{$dateFmt}</td></tr>
                    <tr><td style='padding:6px 0;font-size:14px;color:#64748b;'>Uhrzeit:</td><td style='padding:6px 0;font-size:14px;font-weight:600;color:#1e293b;'>{$time} – {$timeEnd} Uhr</td></tr>
                    <tr><td style='padding:6px 0;font-size:14px;color:#64748b;'>Dauer:</td><td style='padding:6px 0;font-size:14px;color:#1e293b;'>{$duration} Minuten</td></tr>
                </table></td></tr></table>
        {$meetingBlock}
    </td></tr>
    <tr><td style='padding:16px 24px;background:#f8fafc;font-size:12px;color:#94a3b8;text-align:center;'>Powered by glulando.de</td></tr>
</table></td></tr></table></body></html>";
        $mail->send($email, $name, "✅ Termin bestätigt: {$slot->title} am {$dateFmt}", $html);
    }

    private function buildAdminNotifyHtml(string $name, string $email, string $title, string $date, string $time, string $timeEnd): string
    {
        return "<!DOCTYPE html><html><head><meta charset='utf-8'></head>
<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>
<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'>
<tr><td align='center'>
<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;'>
    <tr><td style='background:#059669;padding:20px 24px;'><span style='color:#fff;font-size:20px;font-weight:700;'>📅 Neue Buchung</span></td></tr>
    <tr><td style='padding:32px 24px;'>
        <p style='font-size:15px;color:#475569;'>Neue Buchung erhalten:</p>
        <table width='100%' cellspacing='0' cellpadding='0' style='background:#f8fafc;border-radius:8px;border:1px solid #e2e8f0;margin:16px 0;'>
            <tr><td style='padding:20px;'>
                <table width='100%' cellspacing='0' cellpadding='0'>
                    <tr><td style='padding:6px 0;font-size:14px;color:#64748b;width:100px;'>Termin:</td><td style='padding:6px 0;font-size:14px;font-weight:600;color:#1e293b;'>" . htmlspecialchars($title) . "</td></tr>
                    <tr><td style='padding:6px 0;font-size:14px;color:#64748b;'>Name:</td><td style='padding:6px 0;font-size:14px;font-weight:600;color:#1e293b;'>" . htmlspecialchars($name) . "</td></tr>
                    <tr><td style='padding:6px 0;font-size:14px;color:#64748b;'>E-Mail:</td><td style='padding:6px 0;font-size:14px;color:#1e293b;'>" . htmlspecialchars($email) . "</td></tr>
                    <tr><td style='padding:6px 0;font-size:14px;color:#64748b;'>Datum:</td><td style='padding:6px 0;font-size:14px;font-weight:600;color:#1e293b;'>{$date}</td></tr>
                    <tr><td style='padding:6px 0;font-size:14px;color:#64748b;'>Uhrzeit:</td><td style='padding:6px 0;font-size:14px;font-weight:600;color:#1e293b;'>{$time} – {$timeEnd} Uhr</td></tr>
                </table></td></tr></table>
    </td></tr>
    <tr><td style='padding:16px 24px;background:#f8fafc;font-size:12px;color:#94a3b8;text-align:center;'>Powered by glulando.de</td></tr>
</table></td></tr></table></body></html>";
    }

    public function bookingCancel(string $id = ''): void
    {
        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $this->db->execute("UPDATE bookings SET status = 'cancelled', cancelled_at = NOW(), cancel_reason = ? WHERE id = ?",
            [$data['reason'] ?? null, $id]);

        // Verknüpfte Session auch stornieren
        $this->db->execute(
            "UPDATE coaching_sessions SET status = 'cancelled' WHERE booking_id = ? AND status IN ('scheduled', 'active')",
            [$id]
        );

        Response::success(['cancelled' => true]);
    }
}
