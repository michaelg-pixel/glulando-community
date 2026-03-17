<?php
/**
 * glulando.de — Cron: Minutely v1.0
 * Auto-Reply Queue verarbeiten (KI-Antworten auf Kommentare).
 *
 * CloudPanel Crontab (jede Minute):
 *   /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-minutely.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

$lockFile = '/tmp/glulando_cron_minutely.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 120) {
    exit(0);
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

require __DIR__ . '/../src/cron/run.php';
