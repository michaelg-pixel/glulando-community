<?php
/**
 * glulando.de — WsfRunnerController v1.2 (06.08.2026)
 *
 * v1.2: + Teilnahme-Tags im Watch-Beacon. Sobald die Sehquote bekannt ist,
 *       wird der Kontakt eingeordnet: 'workshop-gesehen' (ab 40%),
 *       'workshop-teilweise' (5-39%), 'workshop-noshow' (unter 5%). Damit
 *       laesst sich spaeter genau das Segment ansprechen, das zaehlt — etwa
 *       "hat gesehen, aber nicht gekauft". Die Schwellen entsprechen den
 *       Verzweigungen der Sequenz, damit Tags und Funnel dieselbe Realitaet
 *       beschreiben.
 * v1.1: Batch-Logik nach WsfRunnerService ausgelagert. Der regulaere Lauf
 *       erfolgt ueber den CLI-Cron (src/cron/wsf-runner.php, minutely). Der
 *       HTTP-Endpunkt bleibt als manueller Ausloeser/Fallback.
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
            "SELECT id, wsf_run_id, user_id, webapp_id, watch_pct FROM webinar_registrations WHERE optin_token = ? LIMIT 1",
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

        $this->applyWatchTags($reg, $pct);

        Response::success(['pct' => $pct]);
    }

    /**
     * v1.2: Teilnahme einordnen. Bewusst nur nach OBEN korrigierend — wer
     * einmal als 'gesehen' markiert ist, faellt durch einen spaeteren
     * niedrigeren Beacon (Reload, Zweitgeraet) nicht zurueck in 'noshow'.
     * Deshalb wird der bisherige Hoechstwert aus der Registrierung
     * mitberuecksichtigt und der alte Tag entfernt.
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
