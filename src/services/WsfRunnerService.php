<?php
/**
 * glulando.de — WsfRunnerService v1.2 (06.08.2026)
 *
 * v1.2: Kauf-Stopp erkennt den Kauf jetzt primaer ueber
 *       wsf_sequences.course_id (der Kurs, den der Admin als Angebot
 *       ausgewaehlt hat). Damit stammen Checkout-Link und Kauf-Erkennung aus
 *       DERSELBEN Quelle und koennen nicht mehr auseinanderlaufen.
 *       digistore_product_id bleibt als Fallback fuer Sequenzen ohne Kurs.
 * v1.1: + cancelPurchasedRuns() — Kauf-Stopp. Laeuft bei JEDEM Durchgang,
 *       unabhaengig davon ob gerade ein Schritt faellig ist. Sonst haette ein
 *       Kaeufer seinen 48h-Countdown noch stundenlang vor sich, bis zufaellig
 *       der naechste Schritt ansteht.
 *
 *       Bewusst hier und NICHT im DS24-IPN-Controller: MemberDigistoreController
 *       ist rund 800 dichte Zeilen und verarbeitet saemtliche Zahlungen der
 *       Plattform. Ein Eingriff dort haette ein Risiko fuer alle Kaufwege
 *       bedeutet, um ein Problem eines einzelnen Funnels zu loesen. Der Preis
 *       dieser Entscheidung ist bis zu 1 Minute Verzoegerung (Cron-Takt) —
 *       vertretbar, weil der Kaeufer in dieser Minute ohnehin auf der
 *       DS24-Dankeseite ist.
 *
 * ZEITBASIS: MySQL laeuft auf UTC, due_at ist UTC. Verglichen wird deshalb mit
 * UTC_TIMESTAMP() und NICHT mit PHP-date().
 *
 * NEBENLAEUFIGKEIT: Jeder Schritt wird per bedingtem UPDATE auf 'processing'
 * reserviert. Nur wer dabei affectedRows = 1 sieht, fuehrt aus.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WsfRunnerService
{
    /** Obergrenze pro Lauf — schuetzt vor Timeout bei Rueckstau. */
    public const BATCH = 200;

    /** Danach gilt ein Schritt als endgueltig fehlgeschlagen. */
    private const MAX_ATTEMPTS = 3;

    /** Ueberfaellige Schritte werden uebersprungen, nicht nachgeholt. */
    private const STALE_HOURS = 12;

    /** Fenster fuer die Kauf-Pruefung — aeltere Laeufe sind ohnehin durch. */
    private const PURCHASE_LOOKBACK_DAYS = 30;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * @return array{due:int,sent:int,skipped:int,failed:int,stale:int,purchased:int}
     */
    public function processDue(int $limit = self::BATCH): array
    {
        $limit = max(1, min(1000, $limit));
        $stats = ['due' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0, 'stale' => 0, 'purchased' => 0];

        // ZUERST die Kaeufer aussortieren — danach sind ihre Schritte nicht
        // mehr 'pending' und koennen unten gar nicht erst faellig werden.
        $stats['purchased'] = $this->cancelPurchasedRuns();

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
     * Kauf-Stopp. Beendet aktive Laeufe, deren Teilnehmer seit dem
     * Workshop-Termin ueber Digistore24 gekauft hat.
     *
     * Erkennung, in dieser Reihenfolge:
     *  1) wsf_sequences.course_id gesetzt -> nur der Kauf GENAU dieses Kurses
     *     zaehlt. Das ist derselbe Kurs, aus dem der Checkout-Link gebaut wird.
     *  2) sonst digistore_product_id (Alt-Konfiguration ohne Kurs).
     *  3) sonst jeder DS24-Kurskauf in dieser Community. Grosszuegig, aber im
     *     Zweifel ist "Funnel zu frueh gestoppt" deutlich harmloser als
     *     "Last-Call an einen Kunden".
     *
     * @return int Anzahl beendeter Laeufe
     */
    private function cancelPurchasedRuns(): int
    {
        try {
            $rows = $this->db->query(
                "SELECT r.id
                 FROM wsf_runs r
                 JOIN wsf_sequences s ON s.id = r.sequence_id
                 WHERE r.status = 'active'
                   AND r.start_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL " . self::PURCHASE_LOOKBACK_DAYS . " DAY)
                   AND EXISTS (
                         SELECT 1
                         FROM course_enrollments ce
                         JOIN courses c ON c.id = ce.course_id
                         WHERE ce.user_id = r.user_id
                           AND ce.webapp_id = r.webapp_id
                           AND ce.source = 'digistore24'
                           AND ce.created_at >= r.start_at
                           AND (
                                 (s.course_id IS NOT NULL AND ce.course_id = s.course_id)
                              OR (s.course_id IS NULL AND s.digistore_product_id IS NOT NULL
                                  AND s.digistore_product_id <> ''
                                  AND c.digistore_product_id = s.digistore_product_id)
                              OR (s.course_id IS NULL AND (s.digistore_product_id IS NULL OR s.digistore_product_id = ''))
                           )
                   )
                 LIMIT 200"
            );
        } catch (\Throwable $e) {
            error_log('[WsfRunner] cancelPurchasedRuns Query: ' . $e->getMessage());
            return 0;
        }
        if (empty($rows)) return 0;

        $svc = new WsfRunService();
        $n = 0;
        foreach ($rows as $r) {
            if ($svc->cancelForPurchase((int)$r->id)) {
                $n++;
                error_log('[WsfRunner] Kauf-Stopp: Lauf ' . (int)$r->id . ' beendet');
            }
        }
        return $n;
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
