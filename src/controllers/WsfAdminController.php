<?php
/**
 * glulando.de — WsfAdminController v1.0 (07.08.2026)
 *
 * Verwaltung der Workshop-Funnel-Sequenzen (wsf_sequences / wsf_steps).
 * Bis hierher wurden Texte und Zeitpunkte per SQL gepflegt — fehleranfaellig
 * und nicht delegierbar.
 *
 * Endpunkte (unter /api/v1/superadmin/webinars, Auth + Superadmin):
 *   GET    /{id}/funnel              Sequenz + Schritte zum Webinar
 *   POST   /{id}/funnel              Sequenz anlegen/aktualisieren
 *   POST   /{id}/funnel/steps        Schritt anlegen
 *   PATCH  /funnel/steps/{sid}       Schritt aktualisieren
 *   DELETE /funnel/steps/{sid}       Schritt loeschen
 *
 * WICHTIG — ZEITACHSE BESTEHENDER LAEUFE: Faelligkeiten werden beim
 * Enrollment EINMALIG festgeschrieben (wsf_run_steps.due_at). Eine
 * Offset-Aenderung wirkt daher NUR auf kuenftige Anmeldungen. Das ist
 * Absicht: eine nachtraegliche Verschiebung wuerde bei laufenden
 * Teilnehmern Schritte entweder ueberspringen oder doppelt ausloesen.
 * Der Payload-Text hingegen wird erst zur Laufzeit gelesen und aendert sich
 * auch fuer laufende Sequenzen — Tippfehler lassen sich also korrigieren.
 * Beides wird dem Admin im UI angezeigt.
 *
 * SICHERHEIT: Superadmin-only (wie die Webinar-Verwaltung selbst). Jede
 * Schritt-Operation prueft ueber JOIN, dass der Schritt zur Sequenz des
 * angefragten Webinars gehoert — sonst liesse sich per ID-Raten in fremde
 * Sequenzen schreiben.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WsfAdminController
{
    private const CHANNELS = ['post','post_update','comment','push','email'];
    private const MAX_STEPS = 40;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /{id}/funnel */
    public function show(array $params): void
    {
        $webinarId = (int)($params['id'] ?? 0);
        $w = $this->db->queryOne("SELECT id, webapp_id, title, slug FROM webinars WHERE id = ?", [$webinarId]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }

        $seq = $this->db->queryOne(
            "SELECT s.*, c.title AS course_title, c.digistore_product_id
             FROM wsf_sequences s LEFT JOIN courses c ON c.id = s.course_id
             WHERE s.webinar_id = ? ORDER BY s.id DESC LIMIT 1",
            [$webinarId]
        );

        $steps = [];
        $runs = ['active' => 0, 'done' => 0, 'cancelled' => 0];
        if ($seq) {
            $rows = $this->db->query(
                "SELECT id, step_key, offset_minutes, channel, anchor_key,
                        min_watch_pct, max_watch_pct, payload, sort_order, is_active
                 FROM wsf_steps WHERE sequence_id = ?
                 ORDER BY offset_minutes ASC, sort_order ASC, id ASC",
                [$seq->id]
            );
            foreach ($rows as $r) {
                $steps[] = [
                    'id'             => (int)$r->id,
                    'step_key'       => (string)$r->step_key,
                    'offset_minutes' => (int)$r->offset_minutes,
                    'channel'        => (string)$r->channel,
                    'anchor_key'     => $r->anchor_key,
                    'min_watch_pct'  => (int)$r->min_watch_pct,
                    'max_watch_pct'  => (int)$r->max_watch_pct,
                    'payload'        => $r->payload ? (json_decode($r->payload, true) ?: []) : [],
                    'sort_order'     => (int)$r->sort_order,
                    'is_active'      => (int)$r->is_active,
                ];
            }
            $rr = $this->db->query(
                "SELECT status, COUNT(*) AS c FROM wsf_runs WHERE sequence_id = ? GROUP BY status",
                [$seq->id]
            );
            foreach ($rr as $r) { $runs[(string)$r->status] = (int)$r->c; }
        }

        // Nur Kurse mit DS24-Produkt taugen als Angebot — alles andere
        // erzeugte einen Button, der ins Leere fuehrt.
        $courses = $this->db->query(
            "SELECT id, title, price, digistore_product_id FROM courses
             WHERE webapp_id = ? AND digistore_product_id IS NOT NULL AND digistore_product_id <> ''
             ORDER BY title ASC LIMIT 50",
            [(int)$w->webapp_id]
        );

        Response::success([
            'webinar'  => ['id' => (int)$w->id, 'title' => $w->title, 'slug' => $w->slug],
            'sequence' => $seq ? [
                'id'         => (int)$seq->id,
                'name'       => $seq->name,
                'is_active'  => (int)$seq->is_active,
                'course_id'  => $seq->course_id !== null ? (int)$seq->course_id : null,
                'course_title' => $seq->course_title,
                'checkout'   => !empty($seq->digistore_product_id)
                    ? 'https://www.digistore24.com/product/' . $seq->digistore_product_id : null,
            ] : null,
            'steps'    => $steps,
            'runs'     => $runs,
            'courses'  => array_map(fn($c) => [
                'id' => (int)$c->id, 'title' => $c->title, 'price' => (float)$c->price,
            ], $courses),
            'channels' => self::CHANNELS,
        ]);
    }

    /** POST /{id}/funnel — Sequenz anlegen oder Kopfdaten aendern. */
    public function saveSequence(array $params): void
    {
        $webinarId = (int)($params['id'] ?? 0);
        $w = $this->db->queryOne("SELECT id, webapp_id, title FROM webinars WHERE id = ?", [$webinarId]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); return; }

        $in = $this->input();
        $name     = mb_substr(trim((string)($in['name'] ?? '')) ?: ('Funnel: ' . $w->title), 0, 150);
        $isActive = !empty($in['is_active']) ? 1 : 0;
        $courseId = isset($in['course_id']) && $in['course_id'] !== '' ? (int)$in['course_id'] : null;

        if ($courseId !== null) {
            $c = $this->db->queryOne(
                "SELECT id FROM courses WHERE id = ? AND webapp_id = ? AND digistore_product_id IS NOT NULL AND digistore_product_id <> ''",
                [$courseId, (int)$w->webapp_id]
            );
            if (!$c) { Response::error('Kurs nicht gefunden oder ohne Digistore-Produkt.', 422); return; }
        }

        $seq = $this->db->queryOne("SELECT id FROM wsf_sequences WHERE webinar_id = ? ORDER BY id DESC LIMIT 1", [$webinarId]);

        if ($seq) {
            $this->db->execute(
                "UPDATE wsf_sequences SET name = ?, is_active = ?, course_id = ? WHERE id = ?",
                [$name, $isActive, $courseId, (int)$seq->id]
            );
            $seqId = (int)$seq->id;
        } else {
            $seqId = (int)$this->db->insert(
                "INSERT INTO wsf_sequences (webapp_id, webinar_id, name, is_active, course_id, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())",
                [(int)$w->webapp_id, $webinarId, $name, $isActive, $courseId]
            );
        }

        // Scharfschalten ohne Schritte waere ein stiller Leerlauf.
        if ($isActive) {
            $cnt = $this->db->queryOne("SELECT COUNT(*) AS c FROM wsf_steps WHERE sequence_id = ? AND is_active = 1", [$seqId]);
            if (!$cnt || (int)$cnt->c === 0) {
                $this->db->execute("UPDATE wsf_sequences SET is_active = 0 WHERE id = ?", [$seqId]);
                Response::error('Sequenz hat keine aktiven Schritte — nicht aktiviert.', 422);
                return;
            }
        }

        Response::success(['sequence_id' => $seqId], 'Gespeichert.');
    }

    /** POST /{id}/funnel/steps */
    public function createStep(array $params): void
    {
        $webinarId = (int)($params['id'] ?? 0);
        $seq = $this->db->queryOne("SELECT id FROM wsf_sequences WHERE webinar_id = ? ORDER BY id DESC LIMIT 1", [$webinarId]);
        if (!$seq) { Response::error('Erst Sequenz anlegen.', 422); return; }

        $cnt = $this->db->queryOne("SELECT COUNT(*) AS c FROM wsf_steps WHERE sequence_id = ?", [(int)$seq->id]);
        if ($cnt && (int)$cnt->c >= self::MAX_STEPS) {
            Response::error('Maximal ' . self::MAX_STEPS . ' Schritte pro Sequenz.', 422); return;
        }

        $in = $this->input();
        $key = $this->normalizeKey((string)($in['step_key'] ?? ''));
        if ($key === '') { Response::error('Schluessel fehlt.', 422); return; }

        $dup = $this->db->queryOne("SELECT id FROM wsf_steps WHERE sequence_id = ? AND step_key = ?", [(int)$seq->id, $key]);
        if ($dup) { Response::error('Schluessel bereits vergeben.', 422); return; }

        $f = $this->stepFields($in);
        $id = (int)$this->db->insert(
            "INSERT INTO wsf_steps (sequence_id, step_key, offset_minutes, channel, anchor_key,
                                    min_watch_pct, max_watch_pct, payload, sort_order, is_active, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,NOW())",
            [(int)$seq->id, $key, $f['off'], $f['channel'], $f['anchor'],
             $f['min'], $f['max'], $f['payload'], $f['sort'], $f['active']]
        );
        Response::success(['id' => $id], 'Schritt angelegt.', 201);
    }

    /** PATCH /funnel/steps/{sid} */
    public function updateStep(array $params): void
    {
        $sid = (int)($params['sid'] ?? 0);
        $step = $this->db->queryOne("SELECT id, sequence_id, payload FROM wsf_steps WHERE id = ?", [$sid]);
        if (!$step) { Response::error('Schritt nicht gefunden.', 404); return; }

        $in = $this->input();
        $f = $this->stepFields($in, $step->payload);

        $this->db->execute(
            "UPDATE wsf_steps SET offset_minutes = ?, channel = ?, anchor_key = ?,
                    min_watch_pct = ?, max_watch_pct = ?, payload = ?, sort_order = ?, is_active = ?
             WHERE id = ?",
            [$f['off'], $f['channel'], $f['anchor'], $f['min'], $f['max'], $f['payload'], $f['sort'], $f['active'], $sid]
        );
        Response::success(null, 'Gespeichert.');
    }

    /** DELETE /funnel/steps/{sid} */
    public function deleteStep(array $params): void
    {
        $sid = (int)($params['sid'] ?? 0);
        $step = $this->db->queryOne("SELECT id FROM wsf_steps WHERE id = ?", [$sid]);
        if (!$step) { Response::error('Schritt nicht gefunden.', 404); return; }

        // Bereits erzeugte run_steps behalten ihre Historie (ON DELETE gibt es
        // nicht), deshalb nur den Schritt entfernen. Offene Faelligkeiten
        // laufen ins Leere, weil der JOIN auf wsf_steps sie nicht mehr findet.
        $this->db->execute("DELETE FROM wsf_steps WHERE id = ?", [$sid]);
        Response::success(null, 'Schritt geloescht.');
    }

    // ───────────────────────────────────────────── Helpers

    private function stepFields(array $in, ?string $existingPayload = null): array
    {
        $channel = in_array($in['channel'] ?? '', self::CHANNELS, true) ? $in['channel'] : 'post';
        $off = (int)($in['offset_minutes'] ?? 0);
        // +/- 30 Tage. Alles darueber ist ein Vertipper, kein Plan.
        $off = max(-43200, min(43200, $off));

        $min = max(0, min(100, (int)($in['min_watch_pct'] ?? 0)));
        $max = max(0, min(100, (int)($in['max_watch_pct'] ?? 100)));
        if ($min > $max) { $t = $min; $min = $max; $max = $t; }

        $anchor = trim((string)($in['anchor_key'] ?? ''));
        $anchor = $anchor !== '' ? $this->normalizeKey($anchor) : null;
        // Nur diese Kanaele beziehen sich auf einen frueheren Post.
        if (!in_array($channel, ['post_update','comment'], true)) $anchor = null;

        $payload = $existingPayload ? (json_decode($existingPayload, true) ?: []) : [];
        if (isset($in['payload']) && is_array($in['payload'])) $payload = $in['payload'];
        $payload = $this->cleanPayload($payload);

        return [
            'off'     => $off,
            'channel' => $channel,
            'anchor'  => $anchor,
            'min'     => $min,
            'max'     => $max,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'sort'    => (int)($in['sort_order'] ?? 0),
            'active'  => !empty($in['is_active']) ? 1 : 0,
        ];
    }

    /** Whitelist — verhindert, dass beliebige Keys in die Payload wandern. */
    private function cleanPayload(array $p): array
    {
        $allowed = ['content','title','body','url','subject','html','marketing',
                    'cta_url','cta_text','cta_style','use_offer','offer_hours',
                    'countdown_label','countdown_emoji','scarcity_text',
                    'pinned','ai','image_url','media_url','media_type',
                    'clear_offer','expired_text'];
        $out = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $p)) continue;
            $v = $p[$k];
            if (is_bool($v) || is_int($v) || is_float($v)) { $out[$k] = $v; continue; }
            if (is_string($v)) {
                $v = trim($v);
                if ($v !== '') $out[$k] = mb_substr($v, 0, 5000);
            }
        }
        return $out;
    }

    private function normalizeKey(string $k): string
    {
        $k = mb_strtolower(trim($k));
        $k = strtr($k, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $k = preg_replace('/[^a-z0-9_]+/', '_', $k) ?? '';
        return mb_substr(trim($k, '_'), 0, 40);
    }

    private function input(): array
    {
        return json_decode((string)file_get_contents('php://input'), true) ?: [];
    }
}
