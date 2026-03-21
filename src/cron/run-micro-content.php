<?php
/**
 * glulando.de — Cron Hourly Extension: Micro Content
 * Inkludiert nach run.php fuer Micro-Content-Engine.
 * 
 * In cli/cron-hourly.php ergaenzen:
 *   require __DIR__ . '/../src/cron/run.php';
 *   require __DIR__ . '/../src/cron/run-micro-content.php';
 */

// Nur im hourly-Modus ausfuehren
$cronMode = $argv[1] ?? 'hourly';
if ($cronMode !== 'hourly') return;

require_once __DIR__ . '/micro-content-runner.php';

echo "  --- Micro-Content Engine ---\n";
runMicroContent();
