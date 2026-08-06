<?php
/**
 * glulando.de — WsfRunnerService v1.0 (06.08.2026)
 *
 * Verarbeitet faellige Schritte des Workshop-Funnels. Bewusst als Service und
 * nicht im Controller, damit CLI-Cron (src/cron/wsf-runner.php, Modus
 * minutely) und der HTTP-Fallback (WsfRunnerController::cron) EXAKT dieselbe
 * Implementierung nutzen — zwei Kopien wuerden frueher oder spaeter
 * auseinanderlaufen.
 *
 * ZEITBASIS: MySQL laeuft auf UTC, due_at ist UTC. Verglichen wird deshalb mit
 * UTC_TIMESTAMP() und NICHT mit PHP-date() — der Server laeuft auf
 * Europe/Berlin, ein date()-Vergleich waere je nach Jahreszeit 1-2 Stunden
 * daneben.
 *
 * NEBENLAEUFIGKEIT: Jeder Schritt wird per bedingtem UPDATE auf 'processing'
 * reserviert. Nur wer dabei affectedRows = 1 sieht, fuehrt aus. Damit kann ein
 * ueberlappender Lauf denselben Schritt nicht doppelt feuern (sonst: doppelter
 * Post, doppelte Mail). Gleiches Muster wie publishScheduledPosts (run.php).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WsfRunnerService
{
    /** Obergrenze pro Lauf — schuetzt vor Timeout bei Rueckstau. */
    public const BATCH = 200;

    /** Danach gilt ein Schritt als endgueltig fehlgeschlagen. */
    private const MAX_ATTEMPTS = 3;

    /**
     * Schritte, die laenger als X Stunden ueberfaellig sind, werden
     * uebersprungen statt nachgeholt. Sonst wuerde nach einem Cron-Ausfall die
     * komplette Sequenz auf einen Schlag feuern — der Teilnehmer bekaeme
     * Reminder, Pitch und Last-Call in derselben Minute.
     */
    private const STALE_HOURS = 12;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * @return array{due:int,sent:int,skipped:int,failed:int,stale:int}
     */
    public function processDue(int $limit = self::BATCH): array
    {
        $limit = max(1, min(1000, $limit));
        $stats = ['due' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0, 'stale' => 0];

        $rows = $this->db->query(
            "SELECT rs.id AS rs_id, rs.run_id, rs.step_id, rs.attempts, rs.due_at,
                    r.id AS r_id, r.webapp_id, r.user_id, r.start_at, r.watch_pct, r.sequence_id,
                    s.step_key, s.channel, s.anchor_key, s.offset_minutes,
                    s.min_watch_pct, s.max_watch_pct, s.payload
             FROM wsf_run_steps rs
             JOIN wsf_runs  r ON r.id = rs.run_id  AND r.status = 'active'
             JOIN wsf_steps s ON s.id = rs.step_id AND s.is_active = 1
             WHERE rs.status = 'pending' AND rs.due_at <= UTC_TIMESTAMP()
             ORDER BY rs.due_at ASC
             LIMIT {$limit}"
        );
        if (empty($rows)) return $stats;

        $executor = new WsfStepExecutor();
        $runSvc   = new WsfRunService();
        $touched  = [];

        foreach ($rows as $row) {
            $stats['due']++;
            $rsId  = (int)$row->rs_id;
            $runId = (int)$row->run_id;

            if ($this->isStale((string)$row->due_at)) {
                $this->finish($rsId, 'skipped', null, 'ueberfaellig > ' . self::STALE_HOURS . 'h');
                $stats['stale']++;
                $touched[$runId] = true;
                continue;
            }

            if (!$this->claim($rsId)) continue;

            // Watch-Gate: Schritte VOR dem Termin laufen immer durch
            // (watch_pct = 0, min_watch_pct = 0).
            $pct = (int)$row->watch_pct;
            if ($pct < (int)$row->min_watch_pct || $pct > (int)$row->max_watch_pct) {
                $this->finish($rsId, 'skipped', null, 'watch_pct ' . $pct . ' ausserhalb Fenster');
                $stats['skipped']++;
                $touched[$runId] = true;
                continue;
            }

            $run = (object)[
                'id' => (int)$row->r_id, 'webapp_id' => (int)$row->webapp_id,
                'user_id' => (int)$row->user_id, 'start_at' => (string)$row->start_at,
                'watch_pct' => $pct, 'sequence_id' => (int)$row->sequence_id,
            ];
            $step = (object)[
                'step_key' => (string)$row->step_key, 'channel' => (string)$row->channel,
                'anchor_key' => $row->anchor_key, 'offset_minutes' => (int)$row->offset_minutes,
            ];

            $res = $executor->execute($run, $step, $this->decodePayload($row->payload));

            if (!empty($res['ok'])) {
                $this->finish($rsId, 'sent', $res['post_id'] ?? null, null);
                $stats['sent']++;
            } else {
                // attempts wurde bereits im claim() hochgezaehlt.
                $final = ((int)$row->attempts + 1) >= self::MAX_ATTEMPTS;
                $this->finish($rsId, $final ? 'failed' : 'pending', null, $res['error'] ?? 'unbekannt');
                if ($final) $stats['failed']++;
                error_log('[WsfRunner] Schritt ' . $rsId . ' (' . $row->channel . '): ' . ($res['error'] ?? '?'));
            }
            $touched[$runId] = true;
        }

        foreach (array_keys($touched) as $runId) {
            $runSvc->closeIfDone((int)$runId);
        }
        return $stats;
    }

    /**
     * Bedingter Claim. Nur wenn der Schritt noch 'pending' ist, wird er auf
     * 'processing' gesetzt — affectedRows entscheidet, wer ausfuehren darf.
     */
    private function claim(int $rsId): bool
    {
        try {
            $affected = $this->db->execute(
                "UPDATE wsf_run_steps SET status = 'processing', attempts = attempts + 1
                 WHERE id = ? AND status = 'pending'",
                [$rsId]
            );
            return (int)$affected === 1;
        } catch (\Throwable $e) {
            error_log('[WsfRunner] claim: ' . $e->getMessage());
            return false;
        }
    }

    private function finish(int $rsId, string $status, ?int $postId, ?string $err): void
    {
        try {
            $this->db->execute(
                "UPDATE wsf_run_steps
                 SET status = ?, post_id = COALESCE(?, post_id),
                     sent_at = CASE WHEN ? = 'sent' THEN UTC_TIMESTAMP() ELSE sent_at END,
                     error_msg = ?
                 WHERE id = ?",
                [$status, $postId, $status, $err !== null ? mb_substr($err, 0, 240) : null, $rsId]
            );
        } catch (\Throwable $e) {
            error_log('[WsfRunner] finish: ' . $e->getMessage());
        }
    }

    private function isStale(string $dueAt): bool
    {
        $due = strtotime($dueAt . ' UTC');
        if ($due === false) return false;
        return (time() - $due) > (self::STALE_HOURS * 3600);
    }

    private function decodePayload($raw): array
    {
        if (is_array($raw)) return $raw;
        if (!is_string($raw) || $raw === '') return [];
        $d = json_decode($raw, true);
        return is_array($d) ? $d : [];
    }
}
