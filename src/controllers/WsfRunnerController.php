<?php
/**
 * glulando.de — WsfRunnerController v1.1 (06.08.2026)
 *
 * v1.1: Batch-Logik nach Glulando\Services\WsfRunnerService ausgelagert.
 *       Der regulaere Lauf erfolgt ueber den CLI-Cron
 *       (src/cron/wsf-runner.php, Modus minutely in run.php) — passend zum
 *       bestehenden Cron-Aufbau (cron.sh -> run.php). Der HTTP-Endpunkt hier
 *       bleibt als manueller Ausloeser/Fallback bestehen (z.B. Testlauf oder
 *       externer Uptime-Cron) und ruft exakt dieselbe Service-Methode auf.
 *
 * Endpunkte:
 *   GET  /api/v1/cron/wsf-runner?secret=...   (manueller Trigger / Fallback)
 *   POST /api/v1/wsf/watch                    (Beacon aus dem Webinarraum)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WsfRunService;
use Glulando\Services\WsfRunnerService;

class WsfRunnerController
{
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
}
