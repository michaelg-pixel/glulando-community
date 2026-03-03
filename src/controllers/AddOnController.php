<?php
/**
 * glulando.de — Add-On Controller v2
 * Block 17 (Phase 9): ContentFlow, SmartCRM, SmartBooking.
 * UPDATE 03.03.2026: SmartBooking v2 — Calendly-Style (questions, meeting_type, topic, answers)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AddOnController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ╔═══════════════════════════════════════════════════════════╗
    // ║  CONTENTFLOW (9 Endpunkte)                               ║
    // ╚═══════════════════════════════════════════════════════════╝

    public function contentIndex(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $userId   = $GLOBALS['user_id'];
        $status   = $_GET['status'] ?? null;
        $platform = $_GET['platform'] ?? null;
        $month    = $_GET['month'] ?? date('Y-m');

        $where  = ['webapp_id = ?', 'user_id = ?'];
        $params = [$webappId, $userId];

        if ($status && in_array($status, ['idea', 'draft', 'scheduled', 'published', 'archived'])) {
            $where[] = 'status = ?'; $params[] = $status;
        }
        if ($platform) { $where[] = 'platform = ?'; $params[] = $platform; }
        if ($month) { $where[] = "DATE_FORMAT(COALESCE(scheduled_at, created_at), '%Y-%m') = ?"; $params[] = $month; }

        $items = $this->db->query(
            "SELECT * FROM content_calendar WHERE " . implode(' AND ', $where) . " ORDER BY COALESCE(scheduled_at, created_at) ASC", $params
        );
        Response::success(['items' => $items]);
    }

    public function contentCreate(): void
    {
        $webappId = $GLOBALS['webapp_id']; $userId = $GLOBALS['user_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $title = trim($data['title'] ?? '');
        if (empty($title)) { Response::error('Titel erforderlich.', 422); return; }

        $this->db->query(
            "INSERT INTO content_calendar (webapp_id, user_id, title, content, platform, post_type, status, scheduled_at, hashtags) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$webappId, $userId, $title, $data['content'] ?? null, $data['platform'] ?? 'other', $data['post_type'] ?? 'text', $data['status'] ?? 'idea', $data['scheduled_at'] ?? null, isset($data['hashtags']) ? json_encode($data['hashtags']) : null]
        );
        Response::success(['id' => $this->db->lastInsertId(), 'message' => 'Content erstellt.'], 201);
    }

    public function contentUpdate(int $id): void
    {
        $userId = $GLOBALS['user_id']; $data = json_decode(file_get_contents('php://input'), true);
        $item = $this->db->query("SELECT id FROM content_calendar WHERE id = ? AND user_id = ?", [$id, $userId]);
        if (empty($item)) { Response::error('Nicht gefunden.', 404); return; }

        $allowed = ['title', 'content', 'platform', 'post_type', 'status', 'scheduled_at', 'notes'];
        $updates = []; $params = [];
        foreach ($data as $k => $v) { if (in_array($k, $allowed)) { $updates[] = "{$k} = ?"; $params[] = $v; } }
        if (isset($data['hashtags'])) { $updates[] = "hashtags = ?"; $params[] = json_encode($data['hashtags']); }
        if (empty($updates)) { Response::error('Keine Änderungen.', 422); return; }
        $params[] = $id;
        $this->db->query("UPDATE content_calendar SET " . implode(', ', $updates) . " WHERE id = ?", $params);
        Response::success(['message' => 'Aktualisiert.']);
    }

    public function contentDelete(int $id): void
    {
        $userId = $GLOBALS['user_id'];
        $item = $this->db->query("SELECT id FROM content_calendar WHERE id = ? AND user_id = ?", [$id, $userId]);
        if (empty($item)) { Response::error('Nicht gefunden.', 404); return; }
        $this->db->query("DELETE FROM content_calendar WHERE id = ?", [$id]);
        Response::success(['message' => 'Gelöscht.']);
    }

    public function contentStats(): void
    {
        $webappId = $GLOBALS['webapp_id']; $userId = $GLOBALS['user_id'];
        $stats = $this->db->query("SELECT status, platform, COUNT(*) as count FROM content_calendar WHERE webapp_id = ? AND user_id = ? GROUP BY status, platform", [$webappId, $userId]);
        $monthly = $this->db->query("SELECT DATE_FORMAT(COALESCE(scheduled_at, created_at), '%Y-%m') as month, COUNT(*) as count FROM content_calendar WHERE webapp_id = ? AND user_id = ? AND COALESCE(scheduled_at, created_at) >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY month ORDER BY month ASC", [$webappId, $userId]);
        Response::success(['by_status_platform' => $stats, 'monthly' => $monthly]);
    }

    public function contentAiIdeas(): void
    {
        $webappId = $GLOBALS['webapp_id']; $data = json_decode(file_get_contents('php://input'), true);
        $niche = $data['niche'] ?? 'Online-Business'; $platform = $data['platform'] ?? 'instagram';
        $count = min((int) ($data['count'] ?? 10), 30);
        $prompt = "Generiere {$count} kreative Content-Ideen für {$platform} in \"{$niche}\". JSON-Array: [{\"title\",\"post_type\",\"caption_preview\"}]";
        Response::success(['ideas' => $this->callAi($webappId, $prompt), 'credits_used' => $count <= 10 ? 1 : 2]);
    }

    public function contentAiCaption(): void
    {
        $webappId = $GLOBALS['webapp_id']; $data = json_decode(file_get_contents('php://input'), true);
        $title = $data['title'] ?? ''; if (empty($title)) { Response::error('Titel erforderlich.', 422); return; }
        $prompt = "Schreibe eine {$data['platform'] ?? 'instagram'}-Caption für \"{$title}\". Ton: {$data['tone'] ?? 'professionell'}. JSON: {\"caption\",\"hashtags\":[]}";
        Response::success(['result' => $this->callAi($webappId, $prompt), 'credits_used' => 1]);
    }

    public function contentSchedule(int $id): void
    {
        $userId = $GLOBALS['user_id']; $data = json_decode(file_get_contents('php://input'), true);
        if (empty($data['scheduled_at'])) { Response::error('scheduled_at erforderlich.', 422); return; }
        $item = $this->db->query("SELECT id FROM content_calendar WHERE id = ? AND user_id = ?", [$id, $userId]);
        if (empty($item)) { Response::error('Nicht gefunden.', 404); return; }
        $this->db->query("UPDATE content_calendar SET status = 'scheduled', scheduled_at = ? WHERE id = ?", [$data['scheduled_at'], $id]);
        Response::success(['message' => 'Geplant.']);
    }

    public function contentPublish(int $id): void
    {
        $userId = $GLOBALS['user_id'];
        $item = $this->db->query("SELECT id FROM content_calendar WHERE id = ? AND user_id = ?", [$id, $userId]);
        if (empty($item)) { Response::error('Nicht gefunden.', 404); return; }
        $this->db->query("UPDATE content_calendar SET status = 'published', published_at = NOW() WHERE id = ?", [$id]);
        Response::success(['message' => 'Als veröffentlicht markiert.']);
    }

    // ╔═══════════════════════════════════════════════════════════╗
    // ║  SMARTCRM (11 Endpunkte)                                 ║
    // ╚═══════════════════════════════════════════════════════════╝

    public function crmLeads(): void
    {
        $webappId = $GLOBALS['webapp_id']; $stage = $_GET['stage'] ?? null; $search = $_GET['search'] ?? null;
        $sort = $_GET['sort'] ?? 'created_at'; $page = max(1, (int) ($_GET['page'] ?? 1)); $limit = 50; $offset = ($page - 1) * $limit;
        $where = ['webapp_id = ?']; $params = [$webappId];
        if ($stage && in_array($stage, ['new', 'contacted', 'qualified', 'proposal', 'negotiation', 'won', 'lost'])) { $where[] = 'stage = ?'; $params[] = $stage; }
        if ($search) { $where[] = "(first_name LIKE ? OR last_name LIKE ? OR email LIKE ? OR company LIKE ?)"; $params = array_merge($params, array_fill(0, 4, "%{$search}%")); }
        $sortCol = in_array($sort, ['created_at', 'score', 'value_eur', 'last_contact_at', 'next_followup_at']) ? $sort : 'created_at';
        $leads = $this->db->query("SELECT * FROM crm_leads WHERE " . implode(' AND ', $where) . " ORDER BY {$sortCol} DESC LIMIT {$limit} OFFSET {$offset}", $params);
        $total = $this->db->query("SELECT COUNT(*) as cnt FROM crm_leads WHERE " . implode(' AND ', $where), $params);
        Response::success(['leads' => $leads, 'pagination' => ['page' => $page, 'total' => (int) ($total[0]->cnt ?? 0)]]);
    }

    public function crmCreateLead(): void
    {
        $webappId = $GLOBALS['webapp_id']; $userId = $GLOBALS['user_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $email = trim($data['email'] ?? ''); if (empty($email)) { Response::error('Email erforderlich.', 422); return; }
        $this->db->query("INSERT INTO crm_leads (webapp_id, user_id, first_name, last_name, email, phone, company, source, stage, value_eur, tags, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'new', ?, ?, ?)",
            [$webappId, $userId, $data['first_name'] ?? '', $data['last_name'] ?? '', $email, $data['phone'] ?? null, $data['company'] ?? null, $data['source'] ?? 'manual', $data['value_eur'] ?? 0, isset($data['tags']) ? json_encode($data['tags']) : null, $data['notes'] ?? null]);
        Response::success(['id' => $this->db->lastInsertId(), 'message' => 'Lead erstellt.'], 201);
    }

    public function crmUpdateLead(int $id): void
    {
        $webappId = $GLOBALS['webapp_id']; $data = json_decode(file_get_contents('php://input'), true);
        $lead = $this->db->query("SELECT id FROM crm_leads WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($lead)) { Response::error('Lead nicht gefunden.', 404); return; }
        $allowed = ['first_name', 'last_name', 'email', 'phone', 'company', 'stage', 'value_eur', 'notes', 'next_followup_at', 'lost_reason'];
        $updates = []; $params = [];
        foreach ($data as $k => $v) { if (in_array($k, $allowed)) { $updates[] = "{$k} = ?"; $params[] = $v; } }
        if (isset($data['tags'])) { $updates[] = "tags = ?"; $params[] = json_encode($data['tags']); }
        if (isset($data['stage'])) {
            if ($data['stage'] === 'won') $updates[] = 'won_at = NOW()';
            if ($data['stage'] === 'lost') $updates[] = 'lost_at = NOW()';
            if ($data['stage'] === 'contacted') $updates[] = 'last_contact_at = NOW()';
        }
        if (empty($updates)) { Response::error('Keine Änderungen.', 422); return; }
        $params[] = $id;
        $this->db->query("UPDATE crm_leads SET " . implode(', ', $updates) . " WHERE id = ?", $params);
        Response::success(['message' => 'Lead aktualisiert.']);
    }

    public function crmDeleteLead(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $lead = $this->db->query("SELECT id FROM crm_leads WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($lead)) { Response::error('Nicht gefunden.', 404); return; }
        $this->db->query("DELETE FROM crm_activities WHERE lead_id = ?", [$id]);
        $this->db->query("DELETE FROM crm_leads WHERE id = ?", [$id]);
        Response::success(['message' => 'Lead gelöscht.']);
    }

    public function crmActivities(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $lead = $this->db->query("SELECT id FROM crm_leads WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($lead)) { Response::error('Lead nicht gefunden.', 404); return; }
        $activities = $this->db->query("SELECT * FROM crm_activities WHERE lead_id = ? ORDER BY created_at DESC", [$id]);
        Response::success(['activities' => $activities]);
    }

    public function crmAddActivity(int $id): void
    {
        $webappId = $GLOBALS['webapp_id']; $userId = $GLOBALS['user_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $lead = $this->db->query("SELECT id FROM crm_leads WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($lead)) { Response::error('Lead nicht gefunden.', 404); return; }
        $type = $data['activity_type'] ?? 'note';
        $this->db->query("INSERT INTO crm_activities (lead_id, webapp_id, user_id, activity_type, subject, content, due_at) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$id, $webappId, $userId, $type, $data['subject'] ?? '', $data['content'] ?? '', $data['due_at'] ?? null]);
        if (in_array($type, ['email', 'call', 'meeting'])) { $this->db->query("UPDATE crm_leads SET last_contact_at = NOW() WHERE id = ?", [$id]); }
        Response::success(['id' => $this->db->lastInsertId(), 'message' => 'Aktivität hinzugefügt.'], 201);
    }

    public function crmAiScore(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $lead = $this->db->query("SELECT * FROM crm_leads WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($lead)) { Response::error('Lead nicht gefunden.', 404); return; }
        $l = $lead[0]; $activities = $this->db->query("SELECT activity_type, subject, created_at FROM crm_activities WHERE lead_id = ? ORDER BY created_at DESC LIMIT 10", [$id]);
        $prompt = "Bewerte Lead 0-100: {$l->first_name} {$l->last_name}, {$l->email}, {$l->company}, {$l->source}, {$l->stage}, €{$l->value_eur}. Aktivitäten: " . json_encode($activities) . ". JSON: {\"score\",\"reasoning\",\"next_action\"}";
        $response = $this->callAi($webappId, $prompt);
        $scoreData = json_decode($response, true); $score = $scoreData['score'] ?? 50;
        $this->db->query("UPDATE crm_leads SET score = ?, score_updated_at = NOW() WHERE id = ?", [$score, $id]);
        Response::success(['result' => $response, 'score' => $score, 'credits_used' => 1]);
    }

    public function crmAiEmail(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $lead = $this->db->query("SELECT * FROM crm_leads WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($lead)) { Response::error('Lead nicht gefunden.', 404); return; }
        $l = $lead[0]; $data = json_decode(file_get_contents('php://input'), true);
        $prompt = "Schreibe {$data['purpose'] ?? 'follow_up'}-Email an {$l->first_name} {$l->last_name} ({$l->company}). Stage: {$l->stage}. Ton: {$data['tone'] ?? 'professionell'}. JSON: {\"subject\",\"body\"}";
        Response::success(['result' => $this->callAi($webappId, $prompt), 'credits_used' => 1]);
    }

    public function crmPipeline(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $stages = ['new', 'contacted', 'qualified', 'proposal', 'negotiation', 'won', 'lost'];
        $pipeline = [];
        foreach ($stages as $stage) {
            $leads = $this->db->query("SELECT id, first_name, last_name, email, company, score, value_eur, last_contact_at FROM crm_leads WHERE webapp_id = ? AND stage = ? ORDER BY score DESC LIMIT 50", [$webappId, $stage]);
            $total = $this->db->query("SELECT COUNT(*) as cnt, COALESCE(SUM(value_eur), 0) as total_value FROM crm_leads WHERE webapp_id = ? AND stage = ?", [$webappId, $stage]);
            $pipeline[$stage] = ['leads' => $leads, 'count' => (int) ($total[0]->cnt ?? 0), 'total_value' => (float) ($total[0]->total_value ?? 0)];
        }
        Response::success(['pipeline' => $pipeline]);
    }

    public function crmStats(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $overview = $this->db->query("SELECT COUNT(*) as total, COALESCE(SUM(value_eur), 0) as total_value, AVG(score) as avg_score, SUM(CASE WHEN stage = 'won' THEN 1 ELSE 0 END) as won, SUM(CASE WHEN stage = 'lost' THEN 1 ELSE 0 END) as lost, SUM(CASE WHEN stage = 'won' THEN value_eur ELSE 0 END) as won_value FROM crm_leads WHERE webapp_id = ?", [$webappId]);
        $bySource = $this->db->query("SELECT source, COUNT(*) as count FROM crm_leads WHERE webapp_id = ? GROUP BY source", [$webappId]);
        $monthly = $this->db->query("SELECT DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count FROM crm_leads WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH) GROUP BY month ORDER BY month", [$webappId]);
        Response::success(['overview' => $overview[0] ?? null, 'by_source' => $bySource, 'monthly' => $monthly]);
    }

    public function crmImport(): void
    {
        $webappId = $GLOBALS['webapp_id']; $userId = $GLOBALS['user_id'];
        $data = json_decode(file_get_contents('php://input'), true); $leads = $data['leads'] ?? [];
        if (empty($leads) || !is_array($leads)) { Response::error('leads-Array erforderlich.', 422); return; }
        $imported = 0; $skipped = 0;
        foreach ($leads as $lead) {
            $email = trim($lead['email'] ?? '');
            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $skipped++; continue; }
            $existing = $this->db->query("SELECT id FROM crm_leads WHERE webapp_id = ? AND email = ?", [$webappId, $email]);
            if (!empty($existing)) { $skipped++; continue; }
            $this->db->query("INSERT INTO crm_leads (webapp_id, user_id, first_name, last_name, email, phone, company, source) VALUES (?, ?, ?, ?, ?, ?, ?, 'import')",
                [$webappId, $userId, $lead['first_name'] ?? '', $lead['last_name'] ?? '', $email, $lead['phone'] ?? null, $lead['company'] ?? null]);
            $imported++;
        }
        Response::success(['imported' => $imported, 'skipped' => $skipped]);
    }

    // ╔═══════════════════════════════════════════════════════════╗
    // ║  SMARTBOOKING v2 — Calendly-Style (10 Endpunkte)         ║
    // ╚═══════════════════════════════════════════════════════════╝

    /** GET /api/v1/admin/booking/slots */
    public function bookingSlots(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $slots = $this->db->query("SELECT * FROM booking_slots WHERE webapp_id = ? ORDER BY created_at DESC", [$webappId]);
        Response::success(['slots' => $slots]);
    }

    /** POST /api/v1/admin/booking/slots — v2: +description, questions, meeting_type, color */
    public function bookingCreateSlot(): void
    {
        $webappId = $GLOBALS['webapp_id']; $adminId = $GLOBALS['user_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $title = trim($data['title'] ?? 'Coaching-Call');
        $slug = $data['booking_page_slug'] ?? preg_replace('/[^a-z0-9-]/', '', strtolower(str_replace(' ', '-', $title)));
        $questions = isset($data['questions']) ? (is_string($data['questions']) ? $data['questions'] : json_encode($data['questions'])) : null;

        $this->db->query(
            "INSERT INTO booking_slots (webapp_id, admin_user_id, title, description, cover_image_url, questions,
             meeting_type, meeting_url, color, duration_minutes, price_eur, is_free, buffer_minutes,
             max_bookings_per_day, timezone, available_days, available_hours_start, available_hours_end,
             reminder_hours_before, booking_page_slug, active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, TRUE)",
            [$webappId, $adminId, $title,
             $data['description'] ?? null, $data['cover_image_url'] ?? null, $questions,
             $data['meeting_type'] ?? 'google_meet', $data['meeting_url'] ?? null, $data['color'] ?? '#1E40AF',
             $data['duration_minutes'] ?? 30, $data['price_eur'] ?? 0, (int) ($data['is_free'] ?? 1),
             $data['buffer_minutes'] ?? 15, $data['max_bookings_per_day'] ?? 5,
             $data['timezone'] ?? 'Europe/Berlin', $data['available_days'] ?? 'mon,tue,wed,thu,fri',
             $data['available_hours_start'] ?? '09:00', $data['available_hours_end'] ?? '18:00',
             $data['reminder_hours_before'] ?? 24, $slug]
        );
        Response::success(['id' => $this->db->lastInsertId(), 'slug' => $slug, 'message' => 'Slot erstellt.'], 201);
    }

    /** PATCH /api/v1/admin/booking/slots/{id} — v2: +new fields */
    public function bookingUpdateSlot(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $slot = $this->db->query("SELECT id FROM booking_slots WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($slot)) { Response::error('Slot nicht gefunden.', 404); return; }

        $allowed = ['title', 'description', 'cover_image_url', 'meeting_type', 'meeting_url', 'color',
                     'duration_minutes', 'price_eur', 'is_free', 'buffer_minutes', 'max_bookings_per_day',
                     'timezone', 'available_days', 'available_hours_start', 'available_hours_end',
                     'reminder_hours_before', 'active', 'booking_page_slug'];
        $updates = []; $params = [];
        foreach ($data as $k => $v) { if (in_array($k, $allowed)) { $updates[] = "{$k} = ?"; $params[] = $v; } }
        if (isset($data['questions'])) {
            $updates[] = "questions = ?";
            $params[] = is_string($data['questions']) ? $data['questions'] : json_encode($data['questions']);
        }
        if (empty($updates)) { Response::error('Keine Änderungen.', 422); return; }
        $params[] = $id;
        $this->db->query("UPDATE booking_slots SET " . implode(', ', $updates) . " WHERE id = ?", $params);
        Response::success(['message' => 'Slot aktualisiert.']);
    }

    /** DELETE /api/v1/admin/booking/slots/{id} */
    public function bookingDeleteSlot(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $slot = $this->db->query("SELECT id FROM booking_slots WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($slot)) { Response::error('Nicht gefunden.', 404); return; }
        $this->db->query("DELETE FROM bookings WHERE slot_id = ? AND status = 'confirmed' AND booked_date > CURDATE()", [$id]);
        $this->db->query("DELETE FROM booking_slots WHERE id = ?", [$id]);
        Response::success(['message' => 'Slot gelöscht.']);
    }

    /** GET /api/v1/booking/{slug}/available — ÖFFENTLICH, v2: +questions, meeting_type, description */
    public function bookingAvailable(string $slug): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        $slot = $this->db->query(
            "SELECT * FROM booking_slots WHERE booking_page_slug = ? AND active = TRUE" . ($webappId ? " AND webapp_id = ?" : ""),
            $webappId ? [$slug, $webappId] : [$slug]
        );
        if (empty($slot)) { Response::error('Buchungsseite nicht gefunden.', 404); return; }

        $s = $slot[0];
        $days = explode(',', $s->available_days);
        $available = [];

        for ($i = 0; $i < 14; $i++) {
            $date = date('Y-m-d', strtotime("+{$i} days"));
            $dayName = strtolower(substr(date('D', strtotime($date)), 0, 3));
            if (!in_array($dayName, $days)) continue;
            if (!empty($s->blocked_dates)) {
                $blocked = json_decode($s->blocked_dates, true) ?: [];
                if (in_array($date, $blocked)) continue;
            }
            $booked = $this->db->query("SELECT booked_time_start, booked_time_end FROM bookings WHERE slot_id = ? AND booked_date = ? AND status = 'confirmed'", [$s->id, $date]);
            if (count($booked) >= $s->max_bookings_per_day) continue;

            $slots = []; $start = strtotime($s->available_hours_start); $end = strtotime($s->available_hours_end);
            $duration = $s->duration_minutes * 60; $buffer = $s->buffer_minutes * 60;
            while ($start + $duration <= $end) {
                $ts = date('H:i', $start); $te = date('H:i', $start + $duration);
                $conflict = false;
                foreach ($booked as $b) { if ($ts < $b->booked_time_end && $te > $b->booked_time_start) { $conflict = true; break; } }
                if (!$conflict) $slots[] = ['start' => $ts, 'end' => $te];
                $start += $duration + $buffer;
            }
            if (!empty($slots)) $available[] = ['date' => $date, 'day' => $dayName, 'slots' => $slots];
        }

        Response::success([
            'slot_info' => [
                'title'           => $s->title,
                'description'     => $s->description,
                'cover_image_url' => $s->cover_image_url,
                'questions'       => $s->questions ? json_decode($s->questions) : [],
                'meeting_type'    => $s->meeting_type ?? 'google_meet',
                'color'           => $s->color ?? '#1E40AF',
                'duration'        => $s->duration_minutes,
                'price'           => (float) $s->price_eur,
                'is_free'         => (bool) $s->is_free,
                'timezone'        => $s->timezone,
            ],
            'available' => $available,
        ]);
    }

    /** POST /api/v1/booking/{slug}/book — ÖFFENTLICH, v2: +topic, answers, meeting_link */
    public function bookingBook(string $slug): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $slot = $this->db->query("SELECT * FROM booking_slots WHERE booking_page_slug = ? AND active = TRUE", [$slug]);
        if (empty($slot)) { Response::error('Buchungsseite nicht gefunden.', 404); return; }

        $s = $slot[0];
        $name = trim($data['name'] ?? ''); $email = trim($data['email'] ?? '');
        $date = $data['date'] ?? ''; $time = $data['time'] ?? '';
        if (empty($name) || empty($email) || empty($date) || empty($time)) { Response::error('Name, Email, Datum und Uhrzeit erforderlich.', 422); return; }
        $timeEnd = date('H:i', strtotime($time) + ($s->duration_minutes * 60));

        $existing = $this->db->query("SELECT id FROM bookings WHERE slot_id = ? AND booked_date = ? AND booked_time_start = ? AND status = 'confirmed'", [$s->id, $date, $time]);
        if (!empty($existing)) { Response::error('Dieser Zeitslot ist bereits vergeben.', 409); return; }

        $this->db->query(
            "INSERT INTO bookings (slot_id, webapp_id, booker_name, booker_email, booker_phone, topic, booker_user_id,
             booked_date, booked_time_start, booked_time_end, timezone, notes, answers, meeting_link)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$s->id, $s->webapp_id, $name, $email, $data['phone'] ?? null, $data['topic'] ?? null,
             $GLOBALS['user_id'] ?? null, $date, $time, $timeEnd, $s->timezone, $data['notes'] ?? null,
             isset($data['answers']) ? json_encode($data['answers']) : null, $s->meeting_url ?? null]
        );

        Response::success([
            'booking_id'   => $this->db->lastInsertId(),
            'date'         => $date,
            'time'         => "{$time} – {$timeEnd}",
            'meeting_link' => $s->meeting_url ?? null,
            'meeting_type' => $s->meeting_type ?? 'google_meet',
            'message'      => 'Termin gebucht!',
        ], 201);
    }

    /** GET /api/v1/admin/booking/appointments */
    public function bookingAppointments(): void
    {
        $webappId = $GLOBALS['webapp_id']; $status = $_GET['status'] ?? null; $from = $_GET['from'] ?? date('Y-m-d');
        $where = ['b.webapp_id = ?']; $params = [$webappId];
        if ($status && in_array($status, ['confirmed', 'cancelled', 'completed', 'no_show'])) { $where[] = 'b.status = ?'; $params[] = $status; }
        $where[] = 'b.booked_date >= ?'; $params[] = $from;
        $bookings = $this->db->query("SELECT b.*, bs.title as slot_title, bs.duration_minutes, bs.meeting_type, bs.meeting_url FROM bookings b JOIN booking_slots bs ON bs.id = b.slot_id WHERE " . implode(' AND ', $where) . " ORDER BY b.booked_date ASC, b.booked_time_start ASC", $params);
        Response::success(['appointments' => $bookings]);
    }

    /** PATCH /api/v1/admin/booking/appointments/{id} */
    public function bookingUpdateAppointment(int $id): void
    {
        $webappId = $GLOBALS['webapp_id']; $data = json_decode(file_get_contents('php://input'), true);
        $booking = $this->db->query("SELECT id FROM bookings WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($booking)) { Response::error('Nicht gefunden.', 404); return; }
        $status = $data['status'] ?? '';
        if (!in_array($status, ['confirmed', 'cancelled', 'completed', 'no_show'])) { Response::error('Ungültiger Status.', 422); return; }
        $updates = ['status = ?']; $params = [$status];
        if ($status === 'cancelled') { $updates[] = 'cancelled_at = NOW()'; $updates[] = 'cancel_reason = ?'; $params[] = $data['cancel_reason'] ?? null; }
        $params[] = $id;
        $this->db->query("UPDATE bookings SET " . implode(', ', $updates) . " WHERE id = ?", $params);
        Response::success(['message' => 'Termin aktualisiert.']);
    }

    /** GET /api/v1/admin/booking/stats */
    public function bookingStats(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $stats = $this->db->query("SELECT COUNT(*) as total, SUM(CASE WHEN status = 'confirmed' AND booked_date >= CURDATE() THEN 1 ELSE 0 END) as upcoming, SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled, SUM(CASE WHEN status = 'no_show' THEN 1 ELSE 0 END) as no_shows FROM bookings WHERE webapp_id = ?", [$webappId]);
        $weekly = $this->db->query("SELECT booked_date, COUNT(*) as count FROM bookings WHERE webapp_id = ? AND booked_date >= CURDATE() AND booked_date <= DATE_ADD(CURDATE(), INTERVAL 14 DAY) AND status = 'confirmed' GROUP BY booked_date ORDER BY booked_date", [$webappId]);
        Response::success(['overview' => $stats[0] ?? null, 'upcoming_by_date' => $weekly]);
    }

    /** POST /api/v1/booking/{id}/cancel */
    public function bookingCancel(int $id): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $email = trim($data['email'] ?? '');
        $booking = $this->db->query("SELECT * FROM bookings WHERE id = ? AND booker_email = ? AND status = 'confirmed' AND booked_date > CURDATE()", [$id, $email]);
        if (empty($booking)) { Response::error('Buchung nicht gefunden oder nicht stornierbar.', 404); return; }
        $this->db->query("UPDATE bookings SET status = 'cancelled', cancelled_at = NOW(), cancel_reason = ? WHERE id = ?", [$data['reason'] ?? 'Vom Bucher storniert', $id]);
        Response::success(['message' => 'Termin storniert.']);
    }

    // ═══════════════════════════════════════════════
    // KI-HELPER
    // ═══════════════════════════════════════════════

    private function callAi(int $webappId, string $prompt): string
    {
        $config = $this->db->query("SELECT gemini_api_key FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
        $apiKey = $config[0]->gemini_api_key ?? null;
        if (empty($apiKey)) return json_encode(['error' => 'KI nicht konfiguriert']);
        $payload = json_encode(['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['maxOutputTokens' => 1000, 'temperature' => 0.7]]);
        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key={$apiKey}");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => $payload, CURLOPT_TIMEOUT => 30]);
        $body = curl_exec($ch); curl_close($ch);
        $data = json_decode($body, true);
        return $data['candidates'][0]['content']['parts'][0]['text'] ?? '{"error": "Keine Antwort"}';
    }
}
