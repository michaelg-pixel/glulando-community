<?php
/**
 * glulando.de — Cron: Minutely v1.9
 * v1.9 (27.05.2026): EventReminders-Block ENTFERNT. runEventReminders() ist
 *         bereits in src/cron/run.php (v6.2, inline) deklariert UND wird dort
 *         im minutely-Block aufgerufen. Das zusaetzliche require von
 *         event-reminders-runner.php (das dieselbe Funktion deklariert) fuehrte
 *         zu "Cannot redeclare function runEventReminders()" → Fatal → alle
 *         nachfolgenden Jobs (u.a. Boost-Cleanup) liefen nicht. run.php
 *         uebernimmt die Event-Reminder bereits; hier daher kein eigenes
 *         require/Aufruf mehr noetig (war redundant).
 * v1.8: + BoostCleanup (abgelaufene Post-Boosts is_pinned=0 / boost_until=NULL)
 * v1.7: + EventReminders (60min/15min/start Push fuer RSVP=going)
 * v1.6: FIX — register() entfernt (existierte nicht, crashte den gesamten Cron)
 * v1.5: + FakeMemberLangPatch registrieren (EN-Communities posten auf Englisch)
 * v1.4: + BulkAvatarQueue (Coach-Avatar-Generierung)
 * v1.3: + FunnelAutopilot Queue (Growth Features)
 * v1.2: + CommunityPushService
 *
 * CloudPanel Crontab (jede Minute):
 *   /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-minutely.php
 */

$argv = ['cron', 'minutely'];

$lockFile = '/tmp/glulando_cron_minutely.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 120) {
    exit(0);
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

// Autoloader laden (LangPatch wird automatisch per Autoloader geladen wenn benoetigt)
require_once __DIR__ . '/../vendor/autoload.php';

require __DIR__ . '/../src/cron/run.php';

// v1.2: Zentraler Community Push
require_once __DIR__ . '/../src/cron/community-push-runner.php';
runCommunityPush();

// v1.3: Growth Features (Funnel-Autopilot Queue)
require_once __DIR__ . '/../src/cron/growth-features-runner.php';
runFunnelAutopilotQueue();

// v1.4: Bulk Avatar Queue (Coach-Avatare via fal.ai)
require_once __DIR__ . '/../src/cron/bulk-avatar-runner.php';
runBulkAvatarQueue();

// v1.7: Event-Reminder Pushes laufen bereits in run.php (minutely-Block) —
//        kein separates require/Aufruf mehr (Redeclare-Fix v1.9).

// v1.8: Boost-Cleanup (abgelaufene Post-Boosts wieder einsortieren)
require_once __DIR__ . '/../src/cron/boost-cleanup-runner.php';
runBoostCleanup();
