<?php
/**
 * glulando.de — WsfRunnerController v1.0 (06.08.2026)
 *
 * Cron-Runner des Workshop-Funnels. Laeuft alle 5 Minuten, holt faellige
 * Schritte und uebergibt sie an WsfStepExecutor.
 *
 * Endpunkte:
 *   GET  /api/v1/cron/wsf-runner?secret=...   (Cron, kein Login)
 *   POST /api/v1/wsf/watch                    (Beacon aus dem Webinarraum)
 *
 * ZEITBASIS: MySQL laeuft auf UTC, due_at ist UTC. Verglichen wird deshalb
 * mit UTC_TIMESTAMP() und NICHT mit PHP-date() — der Server laeuft auf
 * Europe/Berlin, ein date()-Vergleich waere je nach Jahreszeit 1-2 Stunden
 * daneben und wuerde Schritte zu frueh oder zu spaet feuern.
 *
 * NEBENLAEUFIGKEIT: Ein Schritt wird zuerst per bedingtem UPDATE auf
 * 'processing' gesetzt. Nur wer dabei affectedRows = 1 sieht, fuehrt ihn aus.
 * Damit kann ein zweiter, ueberlappender Cron-Lauf denselben Schritt nicht
 * doppelt feuern (sonst: doppelter Post, doppelte Mail).
 *
 * WATCH-GATE: min_watch_pct / max_watch_pct pro Schritt. Wer den Workshop
 * kaum gesehen hat, bekommt statt des Pitches den Re-Watch-Zweig. Schritte
 * VOR dem Termin laufen immer durch (watch_pct = 0, min = 0).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WsfRunService;
use Glulando\Services\WsfStepExecutor;

class WsfRunnerController
{
    private Database $db;

    /** Obergrenze pro Lauf — schuetzt vor Timeout bei Rueckstau. */
    private const BATCH = 200;

    /** Danach gilt ein Schritt als endgueltig fehlgeschlagen. */
    private const MAX_ATTEMPTS = 3;

    /**
     * Sicherheitsnetz: Schritte, die laenger als X Stunden ueberfaellig sind,
     * werden uebersprungen statt nachgeholt. Sonst wuerde nach einem
     * Cron-Ausfall die komplette Sequenz auf einen Schlag feuern — der
     * Teilnehmer bekaeme Reminder, Pitch und Last-Call in derselben Minute.
     */
    private const STALE_HOURS = 12;

    public function __construct() { $this->db = Database::getInstance(); }

    // ────────────────────────────────────────────────── Cron

    public function cron(array $params = []): void
    {
        $secret   = $_GET['secret'] ?? '';
        $expected = $_ENV['CRON_SECRET'] ?? getenv('CRON_SECRET') ?? '';
        if (!$expected || !hash_equals((string)$expected, (string)$secret)) {
            Response::error('Unauthorized', 401); return;
        }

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
             LIMIT " . self::BATCH
        );

        $executor = new WsfStepExecutor();
        $runSvc   = new WsfRunService();
        $touched  = [];

        foreach ($rows as $row) {
            $stats['due']++;
            $rsId = (int)$row->rs_id;

            // Zu lange ueberfaellig -> nicht nachholen (siehe STALE_HOURS).
            if ($this->isStale((string)$row->due_at)) {
                $this->finish($rsId, 'skipped', null, 'ueberfaellig > ' . self::STALE_HOURS . 'h');
                $stats['stale']++;
                $touched[(int)$row->run_id] = true;
                continue;
            }

            // Claim — nur der Gewinner fuehrt aus.
            if (!$this->claim($rsId)) continue;

            // Watch-Gate
            $pct = (int)$row->watch_pct;
            if ($pct < (int)$row->min_watch_pct || $pct > (int)$row->max_watch_pct) {
                $this->finish($rsId, 'skipped', null, 'watch_pct ' . $pct . ' ausserhalb Fenster');
                $stats['skipped']++;
                $touched[(int)$row->run_id] = true;
                continue;
            }

            $payload = $this->decodePayload($row->payload);
            $run  = (object)[
                'id' => (int)$row->r_id, 'webapp_id' => (int)$row->webapp_id,
                'user_id' => (int)$row->user_id, 'start_at' => (string)$row->start_at,
                'watch_pct' => $pct, 'sequence_id' => (int)$row->sequence_id,
            ];
            $step = (object)[
                'step_key' => (string)$row->step_key, 'channel' => (string)$row->channel,
                'anchor_key' => $row->anchor_key, 'offset_minutes' => (int)$row->offset_minutes,
            ];

            $res = $executor->execute($run, $step, $payload);

            if (!empty($res['ok'])) {
                $this->finish($rsId, 'sent', $res['post_id'] ?? null, null);
                $stats['sent']++;
            } else {
                $attempts = (int)$row->attempts + 1;
                $final = $attempts >= self::MAX_ATTEMPTS;
                $this->finish($rsId, $final ? 'failed' : 'pending', null, $res['error'] ?? 'unbekannt');
                if ($final) $stats['failed']++;
                error_log('[WsfRunner] Schritt ' . $rsId . ' (' . $row->channel . '): ' . ($res['error'] ?? '?'));
            }
            $touched[(int)$row->run_id] = true;
        }

        foreach (array_keys($touched) as $runId) {
            $runSvc->closeIfDone((int)$runId);
        }

        Response::success($stats);
    }

    // ───────────────────────────────────────────────── Beacon

    /**
     * POST /api/v1/wsf/watch — Body: { reg: "<optin_token>", pct: 0..100 }
     *
     * Wird per navigator.sendBeacon aus dem Webinarraum gefeuert (auch beim
     * Schliessen des Tabs). Authentifizierung ueber den Registrierungs-Token,
     * NICHT ueber die Session: der Raum ist SSR und der Teilnehmer kann dort
     * ohne Login sein. Der Token identifiziert genau eine Anmeldung.
     */
    public function watch(array $params = []): void
    {
        $body = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($body)) $body = [];

        $token = trim((string)($body['reg'] ?? $_POST['reg'] ?? ''));
        $pct   = (int)($body['pct'] ?? $_POST['pct'] ?? -1);
        if ($token === '' || $pct < 0) { Response::error('Ungueltig.', 422); return; }
        $pct = min(100, $pct);

        $reg = $this->db->queryOne(
            "SELECT id, wsf_run_id FROM webinar_registrations WHERE optin_token = ? LIMIT 1",
            [$token]
        );
        if (!$reg) { Response::error('Nicht gefunden.', 404); return; }

        // Auch ohne Funnel-Lauf festhalten — die Quote ist fuer die Auswertung
        // des Webinars unabhaengig vom Funnel nuetzlich.
        try {
            $this->db->execute(
                "UPDATE webinar_registrations SET watch_pct = GREATEST(watch_pct, ?), attended = 1 WHERE id = ?",
                [$pct, (int)$reg->id]
            );
        } catch (\Throwable $e) {
            error_log('[WsfRunner] watch reg: ' . $e->getMessage());
        }

        if (!empty($reg->wsf_run_id)) {
            (new WsfRunService())->updateWatchPct((int)$reg->wsf_run_id, $pct);
        }

        Response::success(['pct' => $pct]);
    }

    // ──────────────────────────────────────────────── Helpers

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
