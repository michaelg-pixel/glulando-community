<?php
/**
 * glulando.de — Cron: Hourly v2.5
 * v2.5 (03.09.2026): + runMailSendSnapshot() — schreibt das tatsaechliche
 *      Versandvolumen nach mail_send_log. GRUND: die Seite
 *      "Zustellbarkeit" rechnete gegen ar_mail_sends, eine Tabelle, in
 *      die kein aktiver Versandweg schreibt (0 Zeilen am 03.09.2026).
 *      Ohne Nenner sind Bounce- und Beschwerdequote nicht berechenbar —
 *      die Seite meldete dauerhaft "keine Daten", waehrend ueber WLC und
 *      WSF taeglich gesendet wurde. Der Runner greift NICHT in den
 *      Versand ein, er liest nur bereits gefuehrte Zaehler und legt die
 *      Differenz zum letzten Lauf ab. Definiert in
 *      src/cron/mail-send-snapshot-runner.php.
 *      STUENDLICH und nicht taeglich, damit der Wert auf dem richtigen
 *      Tag landet.
 * v2.4 (21.08.2026): + runMailQuotaAlert() — warnt per Mail, wenn die
 *      Hochrechnung 70/85/95 % des Mailjet-Kontingents erreicht. BEWUSST
 *      warn-only: kein Throttle, kein Blocker im Sendepfad. Ein Zaehl-
 *      oder Klassifikationsfehler wuerde sonst transaktionale Mails
 *      (Zugangsdaten, Double-Opt-in) unterdruecken — das Risiko ist
 *      groesser als der Nutzen. Definiert in
 *      src/cron/mail-quota-alert-runner.php.
 * v2.3 (19.08.2026): + runWsfHeartbeatCheck() — prueft, ob der MINUETLICHE
 *      Cron noch laeuft, und alarmiert per Mail. Bewusst hier: am 19.08.
 *      fehlte der Crontab-Eintrag fuer cron-minutely.php, der Workshop-Funnel
 *      stand vier Stunden still, waehrend alle stuendlichen Jobs normal
 *      liefen. Ein Runner kann seinen eigenen Ausfall nicht melden — die
 *      Pruefung muss also von aussen kommen. Definiert in
 *      src/cron/wsf-runner.php (ueber run.php bereits geladen).
 * v2.2 (08.07.2026): + Booking-Reminder (24h-Erinnerung Terminbuchung)
 * v2.1 (20.05.2026): + WP-Plugin Onboarding Mails (Day 1/3/7/14)
 * v2.0: + Archive-Countdown-Runner
 * v1.9: + Space Auto-Post
 * v1.8: + LaunchMailEngine
 * v1.7: + Cross-Community Discovery Emails
 * v1.6: + Email Sequence Queue
 * v1.5: + PremiumSpaceContentEngine
 *
 * CloudPanel Crontab (jede Stunde):
 *   /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-hourly.php
 */

$argv = ['cron', 'hourly'];

$lockFile = '/tmp/glulando_cron_hourly.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 3000) {
    exit(0);
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

require __DIR__ . '/../src/cron/run.php';
require __DIR__ . '/../src/cron/run-micro-content.php';

require_once __DIR__ . '/../src/cron/onboarding-runner.php';
runOnboardingSequence();

require_once __DIR__ . '/../src/cron/feed-reactions-runner.php';
runFeedReactions();

require_once __DIR__ . '/../src/cron/autopilot-runner.php';
runAutopilot();

// v1.5: Premium Space Content
require_once __DIR__ . '/../src/cron/premium-space-content-runner.php';
runPremiumSpaceContent();

// v1.6: Email-Sequenz-Queue laeuft im hourly-Block von src/cron/run.php, hier nicht noch einmal.

// v1.7: Cross-Community Discovery Emails (2-6h nach Registration)
require_once __DIR__ . '/../src/cron/cross-community-runner.php';
runCrossCommunityEmails();

// v1.8: Launch Mail Engine (KI-Mails fuer aktive Launches)
require_once __DIR__ . '/../src/cron/launch-mail-runner.php';
runLaunchMailEngine();

// v1.9: Space Auto-Post laeuft im hourly-Block von src/cron/run.php, hier nicht noch einmal.

// v2.0: Archive Countdown-Posts (24h nach CTA-Ablauf)
require_once __DIR__ . '/../src/cron/archive-countdown-runner.php';
runArchiveCountdown();

// v2.1: WP-Plugin Onboarding-Mails (Day 1/3/7/14)
require_once __DIR__ . '/../src/cron/wp-plugin-onboarding-runner.php';
runWpPluginOnboarding();

// v2.2: Booking 24h-Reminder (Terminbuchung)
require_once __DIR__ . '/../src/cron/booking-reminder-runner.php';
runBookingReminders();

// v2.3: Waechter fuer den minuetlichen Cron (Funktion aus src/cron/wsf-runner.php)
if (function_exists('runWsfHeartbeatCheck')) {
    runWsfHeartbeatCheck();
}

// v2.4: Mail-Kontingent-Warnung (warn-only, blockiert nichts)
require_once __DIR__ . '/../src/cron/mail-quota-alert-runner.php';
runMailQuotaAlert();

// v2.5: Versandvolumen protokollieren (Nenner der Zustellkennzahlen)
require_once __DIR__ . '/../src/cron/mail-send-snapshot-runner.php';
runMailSendSnapshot();

// v2.6: Waechter fuer die E-Mail-Serien (warnt per Mail, wenn Mails liegen bleiben)
require_once __DIR__ . '/../src/cron/ar-sequence-watch-runner.php';
runArSequenceWatch();
