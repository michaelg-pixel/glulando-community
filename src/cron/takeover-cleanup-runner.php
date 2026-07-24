<?php
/**
 * glulando.de — Takeover Cleanup Runner v1.0
 *
 * Raeumt abgelaufene Feed-Takeover auf (Top-Belohnung, 5.000 P):
 *  - boost_until zuruecksetzen
 *  - is_pinned NUR entfernen, wenn der Post nicht schon VOR dem Takeover
 *    gepinnt war (metadata.pin_before) — sonst wuerde ein Admin-Pin
 *    stillschweigend verschwinden
 *  - Takeover-Flags aus den Metadaten entfernen, damit der Slot frei wird
 *
 * Bewusst als Standalone-Runner statt als Aufruf in run.php: das Feature
 * bleibt damit unabhaengig, und run.php (sehr gross) muss nicht angefasst
 * werden. Gleiches Muster wie daily-recipe-runner.php.
 *
 * Der Endpoint /api/v1/cron/takeover-cleanup macht dasselbe und bleibt als
 * manueller Ausloeser bestehen.
 *
 * Aufruf (stuendlich):
 *   /usr/bin/php8.5 /home/glulando/htdocs/glulando.de/src/cron/takeover-cleanup-runner.php
 */

require_once __DIR__ . '/../../vendor/autoload.php';

$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

// File-Lock gegen Parallel-Laeufe
$lockFile = sys_get_temp_dir() . '/glulando_takeover_cleanup.lock';
$fp = @fopen($lockFile, 'c');
if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
    if ($fp) fclose($fp);
    exit(0);
}

try {
    $db = \Glulando\Core\Database::getInstance();

    $cleaned = $db->execute(
        "UPDATE posts
         SET is_pinned = CASE
                 WHEN JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.pin_before')) = '1' THEN 1
                 ELSE 0 END,
             boost_until = NULL,
             metadata = JSON_REMOVE(metadata, '$.takeover', '$.takeover_until', '$.pin_before')
         WHERE boost_until IS NOT NULL AND boost_until <= NOW()
           AND JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.takeover')) = '1'"
    );

    if ($cleaned > 0) echo "  Takeover-Cleanup: {$cleaned} abgelaufene(r) Takeover beendet\n";
} catch (\Throwable $e) {
    echo "  Takeover-Cleanup Error: " . $e->getMessage() . "\n";
} finally {
    flock($fp, LOCK_UN);
    fclose($fp);
}
