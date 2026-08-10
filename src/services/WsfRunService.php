<?php
/**
 * glulando.de — WsfRunService v1.3 (10.08.2026)
 *
 * Workshop-Funnel: Enrollment, Zeitachse, Laufsteuerung.
 *
 * v1.3: FIX "in 1 Stunde geht es los" direkt nach der Anmeldung. Wer sich
 *       kurz vor dem Termin einschreibt (JIT-Slot in 5 Minuten), hatte die
 *       Vor-Termin-Schritte (-60 Min, -10 Min) beim Enrollment bereits in
 *       der Vergangenheit. Der Runner sah sie als faellig und schickte sie
 *       im selben Moment wie die Bestaetigungsmail — drei Mails in einer
 *       Minute, zwei davon inhaltlich falsch. Solche Schritte werden jetzt
 *       beim Enrollment als 'skipped' festgeschrieben. Nachgeholt wird
 *       nichts: eine Erinnerung, deren Zeitpunkt vorbei ist, hat keinen
 *       Zweck — der Raum-Link steckt ohnehin in der Bestaetigungsmail.
 *       Betrifft ausschliesslich Schritte mit negativem Offset; alles ab
 *       T0 laeuft unveraendert.
 * v1.2: + Tag 'workshop-gekauft' beim Kauf-Stopp. Erst dadurch wird das
 *       wichtigste Segment ueberhaupt bildbar: wer den Workshop gesehen, aber
 *       nicht gekauft hat. Ohne diesen Tag liesse sich "gesehen" nur gegen
 *       "alle" abgrenzen, nicht gegen "gekauft".
 * v1.1: + cancelForPurchase() — beendet den Lauf, sobald der Teilnehmer
 *       gekauft hat, UND raeumt das Angebot aus seinen Funnel-Posts.
 *       Ohne das bekaeme ein Kaeufer weiterhin Einwand-Post, Last-Call
 *       ("noch 8 Stunden") und Push — ausgerechnet direkt nach dem Kauf,
 *       wo Vertrauen am empfindlichsten ist.
 *
 * Kernidee: Ein Teilnehmer waehlt bei der Anmeldung einen Termin. Dieser
 * Termin ist sein T0. Alle Schritte der Sequenz (wsf_steps) haben einen
 * Offset in Minuten relativ zu T0. Beim Enrollment werden ALLE Faelligkeiten
 * EINMALIG ausgerechnet und festgeschrieben — der Runner prueft danach nur
 * noch "faellig ja/nein".
 *
 * ZEITZONEN (kritisch): MySQL laeuft auf UTC, PHP-Web auf Europe/Berlin.
 * selected_date/selected_time sind die dem Nutzer ANGEZEIGTE Ortszeit
 * (Berlin). Deshalb explizit Berlin -> UTC konvertieren und ausschliesslich
 * UTC schreiben. Niemals date() gegen NOW() vergleichen.
 *
 * Idempotenz: UNIQUE (sequence_id, registration_id) + UNIQUE (run_id, step_id).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WsfRunService
{
    private const LOCAL_TZ = 'Europe/Berlin';
    private const MAX_STEPS = 40;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ────────────────────────────────────────────── Sequenz

    public function activeSequence(int $webappId, int $webinarId): ?object
    {
        $row = $this->db->queryOne(
            "SELECT id, webapp_id, webinar_id, digistore_product_id, course_id, name FROM wsf_sequences
             WHERE webapp_id = ? AND webinar_id = ? AND is_active = 1
             ORDER BY id DESC LIMIT 1",
            [$webappId, $webinarId]
        );
        return $row ?: null;
    }

    // ────────────────────────────────────────────── Zeit

    /** @return string|null 'Y-m-d H:i:s' in UTC */
    public function startAtUtc(?string $selectedDate, ?string $selectedTime): ?string
    {
        $d = trim((string)$selectedDate);
        $t = trim((string)$selectedTime);
        if ($d === '' || $t === '') return null;
        $t = substr($t, 0, 5);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return null;
        if (!preg_match('/^\d{2}:\d{2}$/', $t)) return null;

        try {
            $local = new \DateTime($d . ' ' . $t . ':00', new \DateTimeZone(self::LOCAL_TZ));
            $local->setTimezone(new \DateTimeZone('UTC'));
            return $local->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            error_log('[WsfRunService] startAtUtc: ' . $e->getMessage());
            return null;
        }
    }

    public function startAtFromRegistration(object $reg): ?string
    {
        return $this->startAtUtc($reg->selected_date ?? null, $reg->selected_time ?? null);
    }

    // ────────────────────────────────────────────── Enrollment

    public function enroll(
        int $webappId,
        int $sequenceId,
        int $userId,
        ?int $registrationId,
        string $startAtUtc
    ): ?int {
        if ($webappId <= 0 || $sequenceId <= 0 || $userId <= 0) return null;
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $startAtUtc)) return null;

        $existing = $this->findExistingRun($sequenceId, $registrationId, $userId);
        if ($existing) return (int)$existing->id;

        $steps = $this->loadSteps($sequenceId);
        if (empty($steps)) {
            error_log("[WsfRunService] Sequenz {$sequenceId} hat keine aktiven Schritte — kein Enrollment.");
            return null;
        }

        $this->db->beginTransaction();
        try {
            $runId = (int)$this->db->insert(
                "INSERT INTO wsf_runs (sequence_id, webapp_id, user_id, registration_id, start_at, watch_pct, status, created_at)
                 VALUES (?, ?, ?, ?, ?, 0, 'active', NOW())",
                [$sequenceId, $webappId, $userId, $registrationId, $startAtUtc]
            );
            if (!$runId) throw new \RuntimeException('wsf_runs INSERT lieferte keine ID.');

            $baseTs = strtotime($startAtUtc . ' UTC');
            if ($baseTs === false) throw new \RuntimeException('start_at nicht parsebar.');

            $nowTs = time();

            foreach ($steps as $s) {
                $offset = (int)$s->offset_minutes;
                $dueTs  = $baseTs + ($offset * 60);
                $dueAt  = gmdate('Y-m-d H:i:s', $dueTs);

                // v1.3: Vor-Termin-Schritt, dessen Zeitpunkt beim Enrollment
                // schon vorbei ist -> gar nicht erst faellig stellen.
                $skip = ($offset < 0 && $dueTs <= $nowTs);

                $this->db->execute(
                    "INSERT IGNORE INTO wsf_run_steps (run_id, step_id, due_at, status, attempts, error_msg)
                     VALUES (?, ?, ?, ?, 0, ?)",
                    [
                        $runId,
                        (int)$s->id,
                        $dueAt,
                        $skip ? 'skipped' : 'pending',
                        $skip ? 'Zeitpunkt lag bei der Anmeldung bereits in der Vergangenheit' : null,
                    ]
                );
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            error_log('[WsfRunService] enroll Rollback: ' . $e->getMessage());
            return null;
        }

        if ($registrationId) {
            try {
                $this->db->execute(
                    "UPDATE webinar_registrations SET wsf_run_id = ? WHERE id = ? AND wsf_run_id IS NULL",
                    [$runId, $registrationId]
                );
            } catch (\Throwable $e) {
                error_log('[WsfRunService] Registrierung verknuepfen: ' . $e->getMessage());
            }
        }

        return $runId;
    }

    private function findExistingRun(int $sequenceId, ?int $registrationId, int $userId): ?object
    {
        if ($registrationId) {
            $row = $this->db->queryOne(
                "SELECT id FROM wsf_runs WHERE sequence_id = ? AND registration_id = ? LIMIT 1",
                [$sequenceId, $registrationId]
            );
            if ($row) return $row;
        }
        $row = $this->db->queryOne(
            "SELECT id FROM wsf_runs WHERE sequence_id = ? AND user_id = ? AND status = 'active' LIMIT 1",
            [$sequenceId, $userId]
        );
        return $row ?: null;
    }

    private function loadSteps(int $sequenceId): array
    {
        $rows = $this->db->query(
            "SELECT id, step_key, offset_minutes, channel, anchor_key, min_watch_pct, max_watch_pct
             FROM wsf_steps
             WHERE sequence_id = ? AND is_active = 1
             ORDER BY offset_minutes ASC, sort_order ASC, id ASC
             LIMIT " . self::MAX_STEPS,
            [$sequenceId]
        );
        return $rows ?: [];
    }

    // ────────────────────────────────────────────── Steuerung

    /** Nur nach oben korrigieren — ein Reload darf den Fortschritt nicht senken. */
    public function updateWatchPct(int $runId, int $pct): bool
    {
        if ($runId <= 0) return false;
        $pct = max(0, min(100, $pct));
        try {
            $this->db->execute(
                "UPDATE wsf_runs SET watch_pct = GREATEST(watch_pct, ?) WHERE id = ?",
                [$pct, $runId]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[WsfRunService] updateWatchPct: ' . $e->getMessage());
            return false;
        }
    }

    /** Lauf abbrechen. Offene Schritte entfallen. */
    public function cancel(int $runId): bool
    {
        if ($runId <= 0) return false;
        try {
            $this->db->execute("UPDATE wsf_runs SET status = 'cancelled' WHERE id = ?", [$runId]);
            $this->db->execute(
                "UPDATE wsf_run_steps SET status = 'skipped', error_msg = 'Lauf beendet'
                 WHERE run_id = ? AND status = 'pending'",
                [$runId]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[WsfRunService] cancel: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Lauf nach einem Kauf beenden.
     *
     * Drei Dinge muessen passieren:
     *  1) Alle offenen Schritte entfallen (Einwand-Post, Last-Call, Push).
     *  2) Das Angebot verschwindet aus den bereits stehenden Funnel-Posts —
     *     ein weiterlaufender 48h-Countdown vor einem Kaeufer ist das
     *     schlechteste denkbare Signal.
     *  3) v1.2: Tag 'workshop-gekauft' setzen. Ohne ihn liesse sich spaeter
     *     nicht zwischen "hat gesehen" und "hat gesehen und gekauft"
     *     unterscheiden — genau die Trennung, auf der jede sinnvolle
     *     Nachfass-Kampagne beruht.
     *
     * Der Beitragstext bleibt bewusst unveraendert: er ist vom Admin
     * geschrieben, und ein automatisches Umschreiben waere ein Eingriff in
     * seine Worte. Entfernt werden nur CTA, Verknappung und Countdown.
     */
    public function cancelForPurchase(int $runId): bool
    {
        if ($runId <= 0) return false;

        $run = $this->db->queryOne("SELECT user_id, webapp_id FROM wsf_runs WHERE id = ?", [$runId]);
        if (!$this->cancel($runId)) return false;

        try {
            $rows = $this->db->query(
                "SELECT DISTINCT post_id FROM wsf_run_steps WHERE run_id = ? AND post_id IS NOT NULL",
                [$runId]
            );
            foreach (($rows ?: []) as $r) {
                $pid = (int)$r->post_id;
                if ($pid <= 0) continue;
                $this->db->execute(
                    "UPDATE posts
                     SET metadata = JSON_SET(
                           JSON_REMOVE(
                             COALESCE(metadata, JSON_OBJECT()),
                             '$.cta', '$.scarcity', '$.countdown_target',
                             '$.countdown_url', '$.countdown_cta_expires', '$.countdown_label'
                           ),
                           '$.countdown_expired_text',
                           'Du hast dir den Zugang gesichert. Viel Erfolg!'
                         )
                     WHERE id = ?",
                    [$pid]
                );
            }
        } catch (\Throwable $e) {
            error_log('[WsfRunService] cancelForPurchase Aufraeumen: ' . $e->getMessage());
        }

        if ($run && (int)$run->user_id > 0 && (int)$run->webapp_id > 0) {
            try {
                TagService::tag((int)$run->user_id, (int)$run->webapp_id, 'workshop-gekauft', 'system');
            } catch (\Throwable $e) {
                error_log('[WsfRunService] Kauf-Tag: ' . $e->getMessage());
            }
        }
        return true;
    }

    /**
     * Post-ID eines frueheren Schritts im selben Lauf (fuer post_update und
     * comment). Aufloesung ueber den sprechenden step_key, nicht ueber eine
     * Auto-ID — so bleibt eine kopierte Sequenz funktionsfaehig.
     */
    public function anchorPostId(int $runId, ?string $anchorKey): ?int
    {
        $key = trim((string)$anchorKey);
        if ($runId <= 0 || $key === '') return null;
        $row = $this->db->queryOne(
            "SELECT rs.post_id FROM wsf_run_steps rs
             JOIN wsf_steps s ON s.id = rs.step_id
             WHERE rs.run_id = ? AND s.step_key = ? AND rs.post_id IS NOT NULL
             LIMIT 1",
            [$runId, $key]
        );
        return $row && $row->post_id ? (int)$row->post_id : null;
    }

    /** Lauf als abgeschlossen markieren, wenn nichts mehr offen ist. */
    public function closeIfDone(int $runId): void
    {
        try {
            $open = $this->db->queryOne(
                "SELECT COUNT(*) AS c FROM wsf_run_steps WHERE run_id = ? AND status = 'pending'",
                [$runId]
            );
            if ($open && (int)$open->c === 0) {
                $this->db->execute("UPDATE wsf_runs SET status = 'done' WHERE id = ? AND status = 'active'", [$runId]);
            }
        } catch (\Throwable $e) {
            error_log('[WsfRunService] closeIfDone: ' . $e->getMessage());
        }
    }
}
