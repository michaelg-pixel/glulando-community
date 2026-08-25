<?php
/**
 * ar-flow-cron.php v1.0 (25.08.2026)
 *
 * Eigenstaendiger Cron fuer die grafischen Kampagnen (ArFlowRunnerService).
 *
 * WARUM NICHT IN run.php: run.php ist gewachsen und dicht; ein zusaetzlicher
 * Eintrag dort haette die ganze Datei angefasst. Dieser Lauf ist unabhaengig,
 * hat eigene Fehlergrenzen und laesst sich einzeln abschalten, indem der
 * Crontab-Eintrag entfernt wird.
 *
 * CRONTAB (minuetlich — Wartezeiten koennen in Minuten aufgeloest sein):
 *   * * * * * php /home/glulando/htdocs/glulando.de/src/cron/ar-flow-cron.php >> /var/log/ar-flow.log 2>&1
 *
 * FILE-LOCK: verhindert, dass sich zwei Laeufe ueberholen. Zusaetzlich
 * schuetzt der atomare Claim im Service — doppelter Versand ist damit auch
 * bei Lock-Versagen ausgeschlossen.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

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

$lockFile = sys_get_temp_dir() . '/glulando_ar_flow.lock';
$fp = @fopen($lockFile, 'c');
if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
    if ($fp) fclose($fp);
    exit(0); // laeuft bereits
}

try {
    $s = \Glulando\Services\ArFlowRunnerService::tick();
    if ($s['enrolled'] || $s['steps'] || $s['mails']) {
        echo date('Y-m-d H:i:s') . "  ArFlow: {$s['enrolled']} neu, {$s['steps']} Schritte, " .
             "{$s['mails']} Mails, {$s['done']} beendet\n";
    }
} catch (\Throwable $e) {
    echo date('Y-m-d H:i:s') . '  ArFlow Fehler: ' . $e->getMessage() . "\n";
} finally {
    flock($fp, LOCK_UN);
    fclose($fp);
}
