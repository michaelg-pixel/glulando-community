<?php
/**
 * glulando.de — Weekly Cron (CloudPanel)
 * Aufruf: /usr/bin/php8.5 /home/glulando/htdocs/glulando.de/scripts/cron-weekly.php
 *
 * Stripe Payout Gebühren abrufen → lexoffice Belege erstellen
 */
$argv[1] = 'weekly';
require __DIR__ . '/../src/cron/run.php';
