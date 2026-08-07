<?php
/**
 * glulando.de — WsfRunnerController v1.3 (07.08.2026)
 *
 * v1.3: FIX "attended trotz 0% Sehquote". Der Beacon feuert bereits beim
 *       Oeffnen der Seite (pct = 0) — bis v1.2 setzte das sofort attended = 1.
 *       Folgen im Testlauf vom 07.08.:
 *         - WebinarEmailService::sendEvergreenNoShows() filtert auf
 *           attended = 0 und haette daher NIE eine No-Show-Mail verschickt.
 *         - Gleichzeitig vergab der Tag-Pfad korrekt 'workshop-noshow'.
 *           Zwei Systeme mit widerspruechlicher Wahrheit.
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
        }

        $this->applyWatchTags($reg, $pct);

        Response::success(['pct' => $pct]);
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
