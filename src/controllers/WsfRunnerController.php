<?php
/**
 * glulando.de — WsfRunnerController v1.4 (28.08.2026)
 *
 * v1.4: NACHHOLEN von Schritten, die nur an der Sehquote gescheitert sind.
 *       Bisher war ein Schritt endgueltig verloren, sobald der Runner ihn
 *       zu seiner Faelligkeit mit 'watch_pct X ausserhalb Fenster'
 *       verworfen hatte. Das trifft genau die Teilnehmer, die den Workshop
 *       zwar zu Ende sehen, zum Verzweigungszeitpunkt aber noch nicht weit
 *       genug waren — weil sie spaeter eingestiegen sind, pausiert haben
 *       oder der Beacon die Quote zu niedrig gemeldet hat (Tab im
 *       Hintergrund). Fall vom 28.08.2026: Lauf 174 stand bei cta_update
 *       auf 31 %, das Angebot wurde verworfen, der Teilnehmer sah nur den
 *       Re-Watch-Beitrag — und konnte danach nichts mehr kaufen, obwohl er
 *       weiterschaute.
 *       Jetzt prueft jeder Beacon: gibt es geskippte Schritte, deren
 *       Sehquoten-Fenster die AKTUELLE Quote enthaelt? Dann werden sie neu
 *       faellig gestellt und der naechste Runner-Durchgang fuehrt sie aus.
 *       Vier Sicherungen, damit daraus kein Nachversand-Automat wird:
 *         1) nur Schritte mit dem Marker 'watch_pct ' — Zeit-Skips (v1.3
 *            Enrollment), Kauf-Stopps und Fehlversuche bleiben unberuehrt
 *         2) nur innerhalb von CATCHUP_HOURS nach der urspruenglichen
 *            Faelligkeit — eine Erinnerung von gestern hat keinen Zweck
 *         3) nie nach einem erkannten Kauf
 *         4) nur bei Laeufen mit status = 'active'
 *       attempts wird zurueckgesetzt, weil der Skip kein Fehlversuch war.
 * v1.3: FIX "attended trotz 0% Sehquote". Der Beacon feuert bereits beim
 *       Oeffnen der Seite (pct = 0) — bis v1.2 setzte das sofort attended = 1.
 *       Neu getrennt:
 *         room_opened_at  = Raum wurde geoeffnet (jeder Beacon, auch 0%)
 *         attended        = tatsaechlich zugesehen (ab PARTIAL_PCT)
 *       "Aufgemacht und sofort weg" ist kein Teilnehmen — und genau diese
 *       Leute sind die, die eine Erinnerung am dringendsten brauchen.
 * v1.2: + Teilnahme-Tags im Watch-Beacon (gesehen / teilweise / noshow).
 * v1.1: Batch-Logik nach WsfRunnerService ausgelagert.
 *
 * Endpunkte:
 *   GET  /api/v1/cron/wsf-runner?secret=...   (manueller Trigger / Fallback)
 *   POST /api/v1/wsf/watch                    (Beacon aus dem Webinarraum)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\TagService;
use Glulando\Services\WsfRunService;
use Glulando\Services\WsfRunnerService;

class WsfRunnerController
{
    /** Schwellen identisch zu den Verzweigungen der Sequenz. */
    private const WATCHED_PCT = 40;
    private const PARTIAL_PCT = 5;

    /**
     * v1.4: Wie lange ein an der Sehquote gescheiterter Schritt nachgeholt
     * werden darf, gerechnet ab seiner urspruenglichen Faelligkeit.
     * Bewusst identisch zu WsfRunnerService::STALE_HOURS — ein laenger
     * zurueckliegender Schritt wuerde dort ohnehin sofort wieder als
     * ueberfaellig verworfen.
     */
    private const CATCHUP_HOURS = 12;

    /** v1.4: Marker, den WsfRunnerService bei einem Sehquoten-Skip schreibt. */
    private const WATCH_SKIP_MARK = 'watch_pct ';

    /** v1.4: Marker aus WsfRunService::PURCHASE_MARK. */
    private const PURCHASE_MARK = 'Kauf erkannt';

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ────────────────────────────────────────────────── Cron

    public function cron(array $params = []): void
    {
        $secret   = $_GET['secret'] ?? '';
        $expected = $_ENV['CRON_SECRET'] ?? getenv('CRON_SECRET') ?? '';
        if (!$expected || !hash_equals((string)$expected, (string)$secret)) {
            Response::error('Unauthorized', 401); return;
        }
        Response::success((new WsfRunnerService())->processDue());
    }

    // ───────────────────────────────────────────────── Beacon

    /**
     * POST /api/v1/wsf/watch — Body: { reg: "<optin_token>", pct: 0..100 }
     *
     * Wird per navigator.sendBeacon aus dem Webinarraum gefeuert (auch beim
     * Schliessen des Tabs). Authentifizierung ueber den Registrierungs-Token,
     * NICHT ueber die Session: der Raum ist SSR und der Teilnehmer kann dort
     * ohne Login sein.
     *
     * Der 0%-Beacon beim Seitenaufruf ist erwuenscht — er belegt, dass der
     * Raum geoeffnet wurde. Er darf nur nicht als Teilnahme zaehlen.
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
            "SELECT id, wsf_run_id, user_id, webapp_id, watch_pct FROM webinar_registrations WHERE optin_token = ? LIMIT 1",
            [$token]
        );
        if (!$reg) { Response::error('Nicht gefunden.', 404); return; }

        // v1.3: room_opened_at bei JEDEM Beacon (erstmalig), attended erst ab
        // PARTIAL_PCT. GREATEST beim Prozentwert, damit ein spaeterer
        // niedrigerer Beacon (Reload, Zweitgeraet) nichts zurueckdreht.
        try {
            $this->db->execute(
                "UPDATE webinar_registrations
                 SET watch_pct      = GREATEST(watch_pct, ?),
                     room_opened_at = COALESCE(room_opened_at, NOW()),
                     attended       = IF(GREATEST(watch_pct, ?) >= ?, 1, attended)
                 WHERE id = ?",
                [$pct, $pct, self::PARTIAL_PCT, (int)$reg->id]
            );
        } catch (\Throwable $e) {
            error_log('[WsfRunner] watch reg: ' . $e->getMessage());
        }

        if (!empty($reg->wsf_run_id)) {
            (new WsfRunService())->updateWatchPct((int)$reg->wsf_run_id, $pct);
            // v1.4: erst NACH updateWatchPct — sonst wird gegen die alte
            // Quote geprueft und der eben erreichte Sprung faellt durch.
            $this->catchUpWatchSteps((int)$reg->wsf_run_id);
        }

        $this->applyWatchTags($reg, $pct);

        Response::success(['pct' => $pct]);
    }

    /**
     * v1.4: Schritte reaktivieren, die nur an der Sehquote gescheitert sind
     * und deren Fenster die inzwischen erreichte Quote enthaelt.
     *
     * Die Quote wird bewusst aus wsf_runs gelesen statt aus dem Beacon-Wert:
     * updateWatchPct() korrigiert nur nach oben, und massgeblich ist der
     * Hoechststand des Laufs, nicht der Momentwert dieses einen Beacons
     * (ein Reload meldet kurzzeitig weniger).
     *
     * Ausfuehren tut der naechste Runner-Durchgang — hier wird nur wieder
     * faellig gestellt. Damit bleibt der Beacon schnell (er laeuft per
     * sendBeacon auch beim Schliessen des Tabs) und die gesamte Versand-
     * logik an einer Stelle.
     */
    private function catchUpWatchSteps(int $runId): void
    {
        if ($runId <= 0) return;

        try {
            $run = $this->db->queryOne(
                "SELECT watch_pct FROM wsf_runs WHERE id = ? AND status = 'active' LIMIT 1",
                [$runId]
            );
            if (!$run) return;
            $pct = (int)$run->watch_pct;

            // Nach einem Kauf wird nichts nachgeholt — der Lauf kann wegen
            // des Geschenks noch 'active' sein (WsfRunService v1.4).
            $bought = $this->db->queryOne(
                "SELECT 1 AS x FROM wsf_run_steps
                 WHERE run_id = ? AND error_msg LIKE ? LIMIT 1",
                [$runId, self::PURCHASE_MARK . '%']
            );
            if ($bought) return;

            $n = (int)$this->db->execute(
                "UPDATE wsf_run_steps rs
                 JOIN wsf_steps s ON s.id = rs.step_id AND s.is_active = 1
                 SET rs.status    = 'pending',
                     rs.due_at    = UTC_TIMESTAMP(),
                     rs.attempts  = 0,
                     rs.error_msg = 'nachgeholt: Sehquote erreicht'
                 WHERE rs.run_id = ?
                   AND rs.status = 'skipped'
                   AND rs.error_msg LIKE ?
                   AND rs.due_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL " . self::CATCHUP_HOURS . " HOUR)
                   AND ? >= s.min_watch_pct
                   AND ? <= s.max_watch_pct",
                [$runId, self::WATCH_SKIP_MARK . '%', $pct, $pct]
            );

            if ($n > 0) {
                error_log("[WsfRunner] Lauf {$runId}: {$n} Schritt(e) nachgeholt (watch_pct {$pct}).");
            }
        } catch (\Throwable $e) {
            error_log('[WsfRunner] catchUpWatchSteps: ' . $e->getMessage());
        }
    }

    /**
     * Teilnahme einordnen. Bewusst nur nach OBEN korrigierend — wer einmal
     * als 'gesehen' markiert ist, faellt durch einen spaeteren niedrigeren
     * Beacon nicht zurueck in 'noshow'. Deshalb wird der bisherige
     * Hoechstwert aus der Registrierung mitberuecksichtigt.
     */
    private function applyWatchTags(object $reg, int $pct): void
    {
        $uid = (int)($reg->user_id ?? 0);
        $wid = (int)($reg->webapp_id ?? 0);
        if ($uid <= 0 || $wid <= 0) return;

        $best = max($pct, (int)($reg->watch_pct ?? 0));

        if ($best >= self::WATCHED_PCT) {
            $set = 'workshop-gesehen';
            $drop = ['workshop-teilweise', 'workshop-noshow'];
        } elseif ($best >= self::PARTIAL_PCT) {
            $set = 'workshop-teilweise';
            $drop = ['workshop-noshow'];
        } else {
            $set = 'workshop-noshow';
            $drop = [];
        }

        try {
            TagService::tag($uid, $wid, $set, 'system');
            foreach ($drop as $d) TagService::untag($uid, $wid, $d);
        } catch (\Throwable $e) {
            error_log('[WsfRunner] watch tags: ' . $e->getMessage());
        }
    }
}
