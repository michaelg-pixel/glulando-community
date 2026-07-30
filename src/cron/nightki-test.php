<?php
/**
 * nightki-test.php v1.0 (30.07.2026)
 *
 * Test-Runner NUR fuer die Nacht-KI. Ruft scheduleMorningBriefings()
 * (Tasks einplanen) und runNightTasks() (Tasks abarbeiten) direkt auf,
 * ohne den kompletten daily-Lauf abzuwarten — dort haengen davor
 * SEO-AutoPilot, ApiAutoApply & Co., die viele Minuten brauchen koennen.
 *
 * Aufruf:
 *   php src/cron/nightki-test.php          # einplanen + 5 Tasks abarbeiten
 *   php src/cron/nightki-test.php schedule # nur einplanen
 *   php src/cron/nightki-test.php run      # nur abarbeiten
 *
 * Kein Crontab-Eintrag noetig — run.php erledigt beides im Normalbetrieb
 * (scheduleMorningBriefings daily, runNightTasks hourly).
 * Diese Datei ist reines Diagnose-Werkzeug.
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/night-task-cron.php';

// ─── .env laden (identisch zu run.php) ───────────────────
$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

$mode = $argv[1] ?? 'both';
echo "[" . date('Y-m-d H:i:s') . "] Nacht-KI Test (" . $mode . ")\n";

if ($mode === 'both' || $mode === 'schedule') {
    scheduleMorningBriefings();
}

if ($mode === 'both' || $mode === 'run') {
    runNightTasks();
}

// ─── Kurzuebersicht direkt ausgeben ──────────────────────
try {
    $db = \Glulando\Core\Database::getInstance();
    $rows = $db->query(
        "SELECT task_type, status, COUNT(*) AS c
         FROM agent_tasks
         GROUP BY task_type, status
         ORDER BY task_type ASC"
    );
    echo "\n  ── agent_tasks ──\n";
    if (empty($rows)) {
        echo "  (leer — es wurde nichts eingeplant)\n";
    } else {
        foreach ($rows as $r) {
            echo "  {$r->task_type}: {$r->status} x{$r->c}\n";
        }
    }
    $errs = $db->query(
        "SELECT task_type, LEFT(error_message, 110) AS err
         FROM agent_tasks
         WHERE status = 'failed' AND error_message IS NOT NULL
         ORDER BY id DESC LIMIT 8"
    );
    if (!empty($errs)) {
        echo "\n  ── Fehler ──\n";
        foreach ($errs as $e) echo "  {$e->task_type}: {$e->err}\n";
    }
} catch (\Throwable $e) {
    echo "  Uebersicht-Fehler: " . $e->getMessage() . "\n";
}

echo "  Fertig.\n";
