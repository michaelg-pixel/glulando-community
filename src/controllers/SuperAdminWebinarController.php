<?php
/**
 * glulando.de — SuperAdminWebinarController v1.3
 *
 * Webinar-Verwaltung im SuperAdmin (Tenant des SuperAdmins, i.d.R. webapp_id=1).
 * CRUD + Splittest-Auswertung (variant: Anmeldungen / Show-up; source email vs
 * whatsapp_click). Uploads laufen ueber bestehende /api/v1/upload/* Endpoints,
 * hier werden nur die URLs gespeichert.
 *
 * v1.3 16.07.2026: + followup_sequence (anpassbare Mail-Sequenz nach DOI/Termin).
 *      buildSequenceJson() validiert das Editor-Array; create/update schreiben es.
 *      show() liefert es via SELECT * automatisch mit.
 * v1.2 26.06.2026: Schedule unterstuetzt join_grace_minutes (Einlassfenster:
 *      Minuten nach Start, ab denen kein Eintritt mehr moeglich ist; 0 = aus).
 * v1.1 25.06.2026: Schedule unterstuetzt pro-Tag-Slots (slots{mon:[...]}) +
 *      show_days_ahead. Schreibt zusaetzlich days[]/times[] abgeleitet (Abwaerts-
 *      kompatibilitaet fuer altes Embed/Room-JS). Musik-Feld bleibt im Schema,
 *      wird aber nicht mehr aus dem Editor gesetzt.
 * v1.0 25.06.2026: Initial.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WebinarSequenceService;

class SuperAdminWebinarController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** webapp_id des aktuellen SuperAdmins (Tenant). */
    private function webappId(): int
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid > 0) return $wid;
        // Fallback: Master-Community
        $wa = $this->db->queryOne("SELECT id FROM webapps WHERE status = 'active' ORDER BY id ASC LIMIT 1");
        return (int)($wa->id ?? 1);
    }

    private function slugify(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss'];
        $s = strtr($s, $map);
        $s = preg_replace('/[^a-z0-9]+/', '-', $s);
        return trim($s, '-') ?: ('webinar-' . substr(bin2hex(random_bytes(3)), 0, 6));
    }

    private function uniqueSlug(string $base, int $webappId, int $exceptId = 0): string
    {
        $slug = $base; $i = 1;
        while (true) {
            $row = $this->db->queryOne(
                "SELECT id FROM webinars WHERE slug = ? AND webapp_id = ? AND id != ? LIMIT 1",
                [$slug, $webappId, $exceptId]
            );
            if (!$row) return $slug;
            $slug = $base . '-' . (++$i);
        }
    }

    /** Body lesen (JSON). */
    private function body(): array
    {
        $b = json_decode(file_get_contents('php://input'), true);
        return is_array($b) ? $b : [];
    }

    // ── Liste ───────────────────────────────────────────────────────
    public function index(array $params = []): void
    {
        $wid = $this->webappId();
        $rows = $this->db->query(
            "SELECT w.id, w.title, w.slug, w.status, w.type, w.video_url,
                    w.duration_minutes, w.created_at,
                    (SELECT COUNT(*) FROM webinar_registrations r
                       WHERE r.webinar_id = w.id AND r.source = 'email') AS reg_email,
                    (SELECT COUNT(*) FROM webinar_registrations r
                       WHERE r.webinar_id = w.id AND r.source = 'whatsapp_click') AS reg_wa
             FROM webinars w
             WHERE w.webapp_id = ? AND w.status != 'ended'
             ORDER BY w.created_at DESC",
            [$wid]
        );
        Response::success(['webinars' => $rows ?: []]);
    }

    // ── Detail ──────────────────────────────────────────────────────
    public function show(array $params = []): void
    {
        $wid = $this->webappId();
        $id = (int)($params['id'] ?? 0);
        $w = $this->db->queryOne(
            "SELECT * FROM webinars WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$id, $wid]
        );
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }
        // Effektive Sequenz mitliefern (eigene oder Defaults), damit der Editor
        // immer etwas anzeigt.
        $seqSvc = new WebinarSequenceService();
        $w->followup_sequence_effective = $seqSvc->resolveSequence($w);
        Response::success(['webinar' => $w]);
    }

    // ── Anlegen ─────────────────────────────────────────────────────
    public function create(array $params = []): void
    {
        $wid = $this->webappId();
        $b = $this->body();

        $title = trim((string)($b['title'] ?? ''));
        if ($title === '') { Response::error('Titel fehlt.', 422); return; }

        $slug = $this->uniqueSlug($this->slugify($b['slug'] ?? $title), $wid);
        $fields = $this->mapFields($b);
        $schedule = $this->buildScheduleJson($b);
        $slides = $this->buildSlidesJson($b);
        $sequence = $this->buildSequenceJson($b);

        $this->db->insert(
            "INSERT INTO webinars
             (webapp_id, title, slug, description, video_url, duration_minutes, status, type,
              chat_enabled, fake_viewer_count, fake_viewer_growth,
              cta_timestamp, cta_text, cta_button_text, cta_url, cta_urgency_text, cta_expires_after,
              whatsapp_optin_url, moderator_image_url, moderator_name, waiting_slides, waiting_music_url,
              replay_available, registration_required, evergreen_schedule, followup_sequence, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'upcoming', 'evergreen',
              ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $wid, $title, $slug, $fields['description'], $fields['video_url'], $fields['duration_minutes'],
                $fields['chat_enabled'], $fields['fake_viewer_count'], $fields['fake_viewer_growth'],
                $fields['cta_timestamp'], $fields['cta_text'], $fields['cta_button_text'], $fields['cta_url'],
                $fields['cta_urgency_text'], $fields['cta_expires_after'],
                $fields['whatsapp_optin_url'], $fields['moderator_image_url'], $fields['moderator_name'],
                $slides, $fields['waiting_music_url'],
                $fields['replay_available'], $fields['registration_required'], $schedule, $sequence,
            ]
        );
        $id = $this->db->lastInsertId();
        Response::success(['id' => $id, 'slug' => $slug], 'Webinar angelegt.');
    }

    // ── Aktualisieren ───────────────────────────────────────────────
    public function update(array $params = []): void
    {
        $wid = $this->webappId();
        $id = (int)($params['id'] ?? 0);
        $w = $this->db->queryOne("SELECT id, slug FROM webinars WHERE id = ? AND webapp_id = ? LIMIT 1", [$id, $wid]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }

        $b = $this->body();
        $f = $this->mapFields($b);
        $schedule = $this->buildScheduleJson($b);
        $slides = $this->buildSlidesJson($b);
        $sequence = $this->buildSequenceJson($b);

        // Sequenz nur ueberschreiben, wenn der Editor sie mitgeschickt hat.
        // (Verhindert versehentliches Leeren bei Teil-Updates ohne Sequenz-Feld.)
        $seqSet = ''; $seqVal = [];
        if (array_key_exists('followup_sequence', $b)) {
            $seqSet = ', followup_sequence = ?'; $seqVal = [$sequence];
        }

        $title = trim((string)($b['title'] ?? ''));
        $slugSet = ''; $slugVal = [];
        if (isset($b['slug']) && trim((string)$b['slug']) !== '') {
            $newSlug = $this->uniqueSlug($this->slugify($b['slug']), $wid, $id);
            $slugSet = ', slug = ?'; $slugVal = [$newSlug];
        }

        $this->db->execute(
            "UPDATE webinars SET
               title = COALESCE(NULLIF(?, ''), title){$slugSet},
               description = ?, video_url = ?, duration_minutes = ?,
               chat_enabled = ?, fake_viewer_count = ?, fake_viewer_growth = ?,
               cta_timestamp = ?, cta_text = ?, cta_button_text = ?, cta_url = ?,
               cta_urgency_text = ?, cta_expires_after = ?,
               whatsapp_optin_url = ?, moderator_image_url = ?, moderator_name = ?,
               waiting_slides = ?, waiting_music_url = ?,
               replay_available = ?, registration_required = ?, evergreen_schedule = ?{$seqSet}
             WHERE id = ? AND webapp_id = ?",
            array_merge(
                [$title], $slugVal,
                [
                    $f['description'], $f['video_url'], $f['duration_minutes'],
                    $f['chat_enabled'], $f['fake_viewer_count'], $f['fake_viewer_growth'],
                    $f['cta_timestamp'], $f['cta_text'], $f['cta_button_text'], $f['cta_url'],
                    $f['cta_urgency_text'], $f['cta_expires_after'],
                    $f['whatsapp_optin_url'], $f['moderator_image_url'], $f['moderator_name'],
                    $slides, $f['waiting_music_url'],
                    $f['replay_available'], $f['registration_required'], $schedule,
                ],
                $seqVal,
                [$id, $wid]
            )
        );
        Response::success(null, 'Gespeichert.');
    }

    // ── Loeschen (soft: status=ended) ───────────────────────────────
    public function destroy(array $params = []): void
    {
        $wid = $this->webappId();
        $id = (int)($params['id'] ?? 0);
        $w = $this->db->queryOne("SELECT id FROM webinars WHERE id = ? AND webapp_id = ? LIMIT 1", [$id, $wid]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }
        $this->db->execute("UPDATE webinars SET status = 'ended' WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        Response::success(null, 'Webinar entfernt.');
    }

    // ── Splittest-Auswertung ────────────────────────────────────────
    public function stats(array $params = []): void
    {
        $wid = $this->webappId();
        $id = (int)($params['id'] ?? 0);
        $w = $this->db->queryOne("SELECT id, title FROM webinars WHERE id = ? AND webapp_id = ? LIMIT 1", [$id, $wid]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }

        // Pro Variante: Anmeldungen (email) + Teilnahmen (attended) + WA-Klicks
        $rows = $this->db->query(
            "SELECT COALESCE(NULLIF(variant, ''), '(ohne)') AS variant,
                    SUM(source = 'email') AS registrations,
                    SUM(source = 'email' AND attended = 1) AS attended,
                    SUM(source = 'whatsapp_click') AS wa_clicks
             FROM webinar_registrations
             WHERE webinar_id = ?
             GROUP BY COALESCE(NULLIF(variant, ''), '(ohne)')
             ORDER BY registrations DESC",
            [$id]
        );

        $variants = [];
        foreach (($rows ?: []) as $r) {
            $reg = (int)$r->registrations;
            $att = (int)$r->attended;
            $variants[] = [
                'variant'       => $r->variant,
                'registrations' => $reg,
                'attended'      => $att,
                'wa_clicks'     => (int)$r->wa_clicks,
                'show_up_rate'  => $reg > 0 ? round($att / $reg * 100, 1) : 0.0,
            ];
        }

        $totals = $this->db->queryOne(
            "SELECT SUM(source = 'email') AS reg,
                    SUM(source = 'email' AND attended = 1) AS att,
                    SUM(source = 'whatsapp_click') AS wa,
                    SUM(source = 'email' AND newsletter_optin = 1) AS nl
             FROM webinar_registrations WHERE webinar_id = ?",
            [$id]
        );

        Response::success([
            'title'    => $w->title,
            'variants' => $variants,
            'totals'   => [
                'registrations' => (int)($totals->reg ?? 0),
                'attended'      => (int)($totals->att ?? 0),
                'wa_clicks'     => (int)($totals->wa ?? 0),
                'newsletter'    => (int)($totals->nl ?? 0),
            ],
        ]);
    }

    // ── Fake-Chats ──────────────────────────────────────────────────
    public function chats(array $params = []): void
    {
        $wid = $this->webappId();
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsWebinar($id, $wid)) { Response::error('Nicht gefunden.', 404); return; }
        $rows = $this->db->query(
            "SELECT id, name, message, show_at_second FROM webinar_fake_chats
             WHERE webinar_id = ? ORDER BY show_at_second ASC",
            [$id]
        );
        Response::success(['chats' => $rows ?: []]);
    }

    public function createChat(array $params = []): void
    {
        $wid = $this->webappId();
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsWebinar($id, $wid)) { Response::error('Nicht gefunden.', 404); return; }
        $b = $this->body();
        $name = trim((string)($b['name'] ?? 'Teilnehmer'));
        $msg = trim((string)($b['message'] ?? ''));
        $at = (int)($b['show_at_second'] ?? 0);
        if ($msg === '') { Response::error('Nachricht fehlt.', 422); return; }
        $this->db->insert(
            "INSERT INTO webinar_fake_chats (webinar_id, webapp_id, name, message, show_at_second)
             VALUES (?, ?, ?, ?, ?)",
            [$id, $wid, $name, $msg, $at]
        );
        Response::success(['id' => $this->db->lastInsertId()], 'Chat angelegt.');
    }

    public function deleteChat(array $params = []): void
    {
        $wid = $this->webappId();
        $id = (int)($params['id'] ?? 0);
        $cid = (int)($params['cid'] ?? 0);
        if (!$this->ownsWebinar($id, $wid)) { Response::error('Nicht gefunden.', 404); return; }
        $this->db->execute("DELETE FROM webinar_fake_chats WHERE id = ? AND webinar_id = ?", [$cid, $id]);
        Response::success(null, 'Chat gelöscht.');
    }

    // ── Helpers ─────────────────────────────────────────────────────
    private function ownsWebinar(int $id, int $wid): bool
    {
        $r = $this->db->queryOne("SELECT id FROM webinars WHERE id = ? AND webapp_id = ? LIMIT 1", [$id, $wid]);
        return (bool)$r;
    }

    /** Eingabe-Felder normalisieren. */
    private function mapFields(array $b): array
    {
        return [
            'description'          => trim((string)($b['description'] ?? '')),
            'video_url'            => trim((string)($b['video_url'] ?? '')),
            'duration_minutes'     => max(1, (int)($b['duration_minutes'] ?? 60)),
            'chat_enabled'         => !empty($b['chat_enabled']) ? 1 : 0,
            'fake_viewer_count'    => max(0, (int)($b['fake_viewer_count'] ?? 0)),
            'fake_viewer_growth'   => (float)($b['fake_viewer_growth'] ?? 0.1),
            'cta_timestamp'        => max(0, (int)($b['cta_timestamp'] ?? 0)),
            'cta_text'             => trim((string)($b['cta_text'] ?? '')),
            'cta_button_text'      => trim((string)($b['cta_button_text'] ?? 'Jetzt sichern')),
            'cta_url'              => trim((string)($b['cta_url'] ?? '')),
            'cta_urgency_text'     => trim((string)($b['cta_urgency_text'] ?? '')),
            'cta_expires_after'    => max(0, (int)($b['cta_expires_after'] ?? 0)),
            'whatsapp_optin_url'   => trim((string)($b['whatsapp_optin_url'] ?? '')),
            'moderator_image_url'  => trim((string)($b['moderator_image_url'] ?? '')),
            'moderator_name'       => trim((string)($b['moderator_name'] ?? '')),
            'waiting_music_url'    => trim((string)($b['waiting_music_url'] ?? '')),
            'replay_available'     => !empty($b['replay_available']) ? 1 : 0,
            'registration_required'=> !empty($b['registration_required']) ? 1 : 0,
        ];
    }

    /**
     * Follow-up-Sequenz-JSON bauen. Eingabe: followup_sequence = [ {anchor,
     * offset_minutes, subject, body_html, enabled}, ... ]. Validierung/Normali-
     * sierung uebernimmt WebinarSequenceService::sanitize(). Leeres Array -> NULL
     * (Service faellt dann auf globale Defaults zurueck).
     */
    private function buildSequenceJson(array $b): ?string
    {
        if (!array_key_exists('followup_sequence', $b)) return null;
        $raw = $b['followup_sequence'];
        if (!is_array($raw)) return null;
        $clean = (new WebinarSequenceService())->sanitize($raw);
        return empty($clean) ? null : json_encode($clean, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Schedule-JSON bauen. Neu: pro-Tag-Slots + show_days_ahead + join_grace_minutes.
     * Eingabe (bevorzugt):
     *   schedule_slots = { mon:["18:00","20:00"], tue:["19:00"], ... }
     *   show_days_ahead = int (0..7)
     *   jit_enabled / jit_interval
     *   join_grace_minutes = int (0..120, 0 = Einlass jederzeit offen)
     * Abwaertskompatibel: schedule_days[] + schedule_times[] (global) wird in
     * slots expandiert. Es werden zusaetzlich days[]/times[] abgeleitet
     * geschrieben (altes Embed/Room-JS liest sie ggf. noch).
     */
    private function buildScheduleJson(array $b): ?string
    {
        $validDayKeys = ['mon','tue','wed','thu','fri','sat','sun'];
        $timeRe = '/^([01]?\d|2[0-3]):[0-5]\d$/';

        $slots = [];

        // 1) Bevorzugt: pro-Tag-Slots
        $rawSlots = $b['schedule_slots'] ?? null;
        if (is_array($rawSlots)) {
            foreach ($validDayKeys as $dk) {
                $list = $rawSlots[$dk] ?? [];
                if (!is_array($list)) continue;
                $clean = [];
                foreach ($list as $t) {
                    $t = trim((string)$t);
                    if ($t !== '' && preg_match($timeRe, $t) && !in_array($t, $clean, true)) $clean[] = $t;
                }
                sort($clean);
                if ($clean) $slots[$dk] = $clean;
            }
        }

        // 2) Fallback: globale days[]+times[] auf gewaehlte Tage verteilen
        if (empty($slots)) {
            $days = is_array($b['schedule_days'] ?? null) ? $b['schedule_days'] : [];
            $times = is_array($b['schedule_times'] ?? null) ? $b['schedule_times'] : [];
            $validDays = array_values(array_intersect($days, $validDayKeys));
            $validTimes = [];
            foreach ($times as $t) {
                $t = trim((string)$t);
                if ($t !== '' && preg_match($timeRe, $t) && !in_array($t, $validTimes, true)) $validTimes[] = $t;
            }
            sort($validTimes);
            foreach ($validDays as $dk) {
                if ($validTimes) $slots[$dk] = $validTimes;
            }
        }

        $jitEnabled  = !empty($b['jit_enabled']);
        $jitInterval = max(5, (int)($b['jit_interval'] ?? 15));
        $daysAhead   = max(0, min(7, (int)($b['show_days_ahead'] ?? 2)));
        // Einlassfenster: Minuten nach Start, ab denen kein Eintritt mehr. 0 = aus.
        $joinGrace   = max(0, min(120, (int)($b['join_grace_minutes'] ?? 0)));

        if (empty($slots) && !$jitEnabled) return null;

        // Abgeleitete days[]/times[] (Union aller Zeiten) fuer Abwaertskompat.
        $derivedDays = array_keys($slots);
        $derivedTimes = [];
        foreach ($slots as $list) {
            foreach ($list as $t) { if (!in_array($t, $derivedTimes, true)) $derivedTimes[] = $t; }
        }
        sort($derivedTimes);

        return json_encode([
            'slots'              => (object) $slots, // {} wenn leer, nicht []
            'show_days_ahead'    => $daysAhead,
            'jit'                => ['enabled' => $jitEnabled, 'interval' => $jitInterval],
            'join_grace_minutes' => $joinGrace,
            // abgeleitet (Abwaertskompatibilitaet):
            'days'               => $derivedDays,
            'times'              => $derivedTimes,
        ], JSON_UNESCAPED_UNICODE);
    }

    /** Slides-JSON aus slides[] (URL-Array) bauen. */
    private function buildSlidesJson(array $b): ?string
    {
        $slides = $b['slides'] ?? [];
        if (!is_array($slides)) return null;
        $clean = [];
        foreach ($slides as $url) {
            $u = trim((string)$url);
            if ($u !== '') $clean[] = $u;
        }
        return empty($clean) ? null : json_encode($clean, JSON_UNESCAPED_UNICODE);
    }
}
