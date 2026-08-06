<?php
/**
 * glulando.de — WsfRunService v1.1 (06.08.2026)
 *
 * Workshop-Funnel: Enrollment, Zeitachse, Laufsteuerung.
 *
 * v1.1: + cancelForPurchase() — beendet den Lauf, sobald der Teilnehmer
 *       gekauft hat, UND raeumt das Angebot aus seinen Funnel-Posts.
 *       Ohne das bekaeme ein Kaeufer weiterhin Einwand-Post, Last-Call
 *       ("noch 8 Stunden") und Push — ausgerechnet direkt nach dem Kauf,
 *       wo Vertrauen am empfindlichsten ist. Der angepinnte Post haette
 *       ausserdem weiter einen laufenden Countdown gezeigt.
 *
 * Kernidee: Ein Teilnehmer waehlt bei der Anmeldung einen Termin. Dieser
 * Termin ist sein T0. Alle Schritte der Sequenz (wsf_steps) haben einen
 * Offset in Minuten relativ zu T0 — negativ = Erinnerung davor, positiv =
 * Recap/Pitch danach. Beim Enrollment werden ALLE Faelligkeiten EINMALIG
 * ausgerechnet und als wsf_run_steps festgeschrieben. Der Runner muss danach
 * nur noch "faellig ja/nein" pruefen und nichts mehr rechnen.
 *
 * ZEITZONEN (kritisch): MySQL laeuft auf UTC, PHP-Web auf Europe/Berlin.
 * selected_date/selected_time in webinar_registrations sind die dem Nutzer
 * ANGEZEIGTE Ortszeit (Berlin). Deshalb wird hier explizit Berlin -> UTC
 * konvertiert und ausschliesslich UTC in wsf_runs.start_at / due_at
 * geschrieben. Niemals date() gegen NOW() vergleichen — das ist der bekannte
 * Offset-Bug.
 *
 * Idempotenz: UNIQUE (sequence_id, registration_id) auf wsf_runs +
 * UNIQUE (run_id, step_id) auf wsf_run_steps. Ein doppelter IPN/Reload
 * erzeugt daher keinen zweiten Funnel.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WsfRunService
{
    /** Ortszeit, in der Termine dem Teilnehmer angezeigt werden. */
    private const LOCAL_TZ = 'Europe/Berlin';

    /** Sicherheitsnetz: mehr Schritte pro Sequenz sind ein Konfigurationsfehler. */
    private const MAX_STEPS = 40;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ────────────────────────────────────────────── Sequenz-Aufloesung

    /** Aktive Sequenz zu einem Webinar. Null, wenn keine hinterlegt/aktiv ist. */
    public function activeSequence(int $webappId, int $webinarId): ?object
    {
        $row = $this->db->queryOne(
            "SELECT id, webapp_id, webinar_id, digistore_product_id, name FROM wsf_sequences
             WHERE webapp_id = ? AND webinar_id = ? AND is_active = 1
             ORDER BY id DESC LIMIT 1",
            [$webappId, $webinarId]
        );
        return $row ?: null;
    }

    // ────────────────────────────────────────────── Zeit-Aufloesung

    /**
     * Baut den UTC-Startzeitpunkt aus selected_date + selected_time.
     * Beide Felder sind Berliner Ortszeit. Fehlt etwas -> null.
     *
     * @return string|null 'Y-m-d H:i:s' in UTC
     */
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

    /** Bequemlichkeit: direkt aus einem Registrierungs-Datensatz. */
    public function startAtFromRegistration(object $reg): ?string
    {
        return $this->startAtUtc($reg->selected_date ?? null, $reg->selected_time ?? null);
    }

    // ────────────────────────────────────────────── Enrollment

    /**
     * Legt einen Funnel-Lauf an und schreibt alle Faelligkeiten fest.
     *
     * @param string $startAtUtc 'Y-m-d H:i:s' UTC (T0 = gewaehlter Termin)
     * @return int|null run_id, oder null bei fehlender Sequenz/ungueltigem Input
     */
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

            foreach ($steps as $s) {
                $dueAt = gmdate('Y-m-d H:i:s', $baseTs + ((int)$s->offset_minutes * 60));
                $this->db->execute(
                    "INSERT IGNORE INTO wsf_run_steps (run_id, step_id, due_at, status, attempts)
                     VALUES (?, ?, ?, 'pending', 0)",
                    [$runId, (int)$s->id, $dueAt]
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

    /** Aktive Schritte der Sequenz, chronologisch. */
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

    // ────────────────────────────────────────────── Laufsteuerung

    /**
     * Sehquote festhalten. Nur nach oben korrigieren: ein spaeterer Beacon mit
     * kleinerem Wert (Reload, Zweitgeraet) darf den erreichten Fortschritt
     * nicht senken.
     */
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
     * v1.1: Lauf nach einem Kauf beenden.
     *
     * Zwei Dinge muessen passieren, sonst wirkt der Funnel wie ein Autopilot,
     * der seinen Kunden nicht kennt:
     *  1) Alle offenen Schritte entfallen (Einwand-Post, Last-Call, Push).
     *  2) Das Angebot verschwindet aus den bereits stehenden Funnel-Posts —
     *     ein weiterlaufender 48h-Countdown vor einem Kaeufer ist das
     *     schlechteste denkbare Signal.
     *
     * Der Beitragstext bleibt bewusst unveraendert: er ist vom Admin
     * geschrieben, und ein automatisches Umschreiben waere ein Eingriff in
     * seine Worte. Entfernt werden nur CTA, Verknappung und Countdown.
     */
    public function cancelForPurchase(int $runId): bool
    {
        if ($runId <= 0) return false;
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
