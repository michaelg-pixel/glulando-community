<?php
/**
 * glulando.de — Cron: Minutely v2.7
 * v2.7 (03.09.2026): + ArFlow / ArYear (ar-flow-runner.php). Der Aufbau der
 *         Dauer-Kampagnen (Links einlesen -> ar_year_offers, Mailtexte ->
 *         ar_year_mails, Wochenbericht) lag ausschliesslich in
 *         src/cron/ar-flow-cron.php — und dieser Aufruf stand NIE in der
 *         Crontab (cli/setup-crons.sh kennt ihn nicht). Folge: die Auftraege
 *         in ar_year_jobs blieben auf 'queued' mit cursor_pos 0 stehen, es
 *         entstanden weder Angebote noch Mails. Die Kampagne zeigte ihre
 *         Boxen, aber keine einzige E-Mail. Gleiche Ursache und gleiche
 *         Loesung wie bei den Webinar-Mails in v2.0.
 *         Ganz am Ende, weil Import und Texte die KI rufen und fremde Seiten
 *         lesen (bis ~30 Sekunden); der eigene File-Lock im Runner verhindert
 *         Ueberholen, falls ar-flow-cron.php doch noch eingetragen wird.
 * v2.6 (25.08.2026): + CampaignSalesCleanup (campaign-pin-runner.php v1.1).
 *         Eine Kampagne enthaelt zwei Verkaufs-Posts (Angebot + Last Call).
 *         Erschien der Last Call, stand der Angebots-Post vom Vortag weiter
 *         im Feed -> zwei Pitches derselben Aktion untereinander. Der neue
 *         Job archiviert den aelteren Verkaufs-Post, sobald ein neuerer
 *         derselben Kampagne (gleiche cta_url) veroeffentlicht ist.
 *         MUSS direkt NACH runCampaignPin() stehen: erst wird der neue
 *         Last Call gepinnt, dann verliert der alte Post Pin + Sichtbarkeit.
 * v2.5 (22.08.2026): + Post-Mail-Benachrichtigung (PostMailNotifyService).
 *         Aktiviert der Admin im Composer zusaetzlich "E-Mail", legt
 *         PostBroadcastService einen Job in post_mail_queue; hier wird er in
 *         Baetchen von 30 Mails pro Minute abgearbeitet. Gleiche Begruendung
 *         wie beim Kurs-Publish: synchroner Versand wuerde den Composer
 *         blockieren. Steht direkt hinter dem Kurs-Job, ebenfalls defensiv
 *         umschlossen — beide Jobs teilen sich die Minute, ohne die uebrigen
 *         Runner zu verzoegern (jeweils ~5 Sekunden bei vollem Batch).
 * v2.4 (22.08.2026): + Kurs-Publish-Benachrichtigung
 *         (CoursePublishNotifyService). Veroeffentlicht der Admin einen Kurs,
 *         legt der Controller-Hook einen Job in course_publish_queue; hier
 *         wird er abgearbeitet: Push + Glocke einmalig, danach die E-Mails in
 *         Baetchen von 30 pro Minute. Bewusst NICHT im Publish-Request selbst
 *         — ein synchroner Versand an alle Mitglieder wuerde die Admin-
 *         Oberflaeche minutenlang blockieren und bei Timeout mitten in der
 *         Liste abbrechen. Ganz am Ende, damit ein Mail-Problem die uebrigen
 *         Minutenjobs nicht verzoegert; defensiv umschlossen.
 * v2.3 (18.08.2026): + error_log-Ziel gesetzt. Nur public/index.php hat
 *         bisher ini_set('error_log', storage/logs/php-error.log) gesetzt.
 *         Im CLI-Kontext fehlte das: error_log() schrieb nach stderr, und
 *         der Crontab-Aufruf leitet stderr nirgendwohin -> alle Meldungen
 *         aus Cron-Jobs waren verloren. Konkret betraf das die
 *         "MailService: angenommen -> ... uuid=..."-Zeilen der Kampagnen-
 *         Mails (WlcRunnerService laeuft ausschliesslich hier), aber auch
 *         jede Fehlermeldung der uebrigen Minutenjobs. Genau diese Blind-
 *         stelle hat am 18.08. die Pruefung des getrennten Werbe-Absenders
 *         verhindert — im Log standen nur Web-Requests.
 *         Dasselbe Ziel wie im Web, damit alles in EINER Datei liegt.
 *         Reine Diagnose, keine Logik geaendert.
 * v2.2 (26.07.2026): + CampaignPin (campaign-pin-runner.php). Haelt den
 *         LAST-CALL-Post einer Kampagne bis zum Countdown-Ende oben im Feed
 *         (is_pinned=1 + boost_until=countdown_target). Das Entpinnen macht
 *         der bereits vorhandene runBoostCleanup() -> kein Extra-Job.
 *         MUSS nach runBoostCleanup() stehen: der Pin setzt boost_until immer
 *         in die Zukunft, der Cleanup raeumt nur Abgelaufenes ab.
 * v2.1 (16.07.2026): + Webinar-Sequenz-Mails (WebinarSequenceService). Pro
 *         Webinar anpassbare Follow-up-Kette nach DOI/Termin
 *         (webinars.followup_sequence). Dedup ueber webinar_email_log
 *         (event 'seq_{index}'). Im selben try-Block wie die uebrigen
 *         Webinar-Mails, defensiv.
 * v2.0 (16.07.2026): + Webinar-Mails eingebunden. Der eigenstaendige
 *         cli/webinar-cron.php stand NICHT in der Crontab → Reminder- UND
 *         Nachher-Mails (Replay/No-Show/Pitch) liefen nie. Statt das Skript
 *         zu require-en (eigenes Lock + exit() wuerden den Minutely-Cron
 *         killen) rufen wir die Service-Methoden direkt auf — konsistent mit
 *         den anderen Runnern hier. Jeder Aufruf ist defensiv umschlossen,
 *         damit ein Webinar-Fehler die restlichen Jobs nicht stoppt.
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

// v2.3: Logziel wie im Web. Ohne diese Zeile schreibt error_log() im CLI
// nach stderr — und das verschwindet im Crontab-Aufruf spurlos.
// Verzeichnis defensiv anlegen, damit ein fehlender Ordner den Cron nicht
// stoert (der Web-Pfad legt ihn nicht an).
$glLogDir = __DIR__ . '/../storage/logs';
if (!is_dir($glLogDir)) { @mkdir($glLogDir, 0775, true); }
ini_set('log_errors', '1');
ini_set('error_log', $glLogDir . '/php-error.log');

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

// v2.2: Kampagnen-Last-Call bis Countdown-Ende oben halten.
//        Nach dem Cleanup, damit frisch gesetzte (zukuenftige) boost_until-
//        Werte nicht im selben Lauf geprueft werden.
require_once __DIR__ . '/../src/cron/campaign-pin-runner.php';
runCampaignPin();

// v2.6: Nur EIN Verkaufs-Post pro Kampagne im Feed. Direkt nach dem Pin,
//        damit der neue Last Call bereits oben steht, bevor der aeltere
//        Angebots-Post archiviert wird.
runCampaignSalesCleanup();

// v2.0/2.1: Webinar-Mails — Reminder (24h/1h vorher) + Evergreen Nachher-Mails
//       (Replay + No-Show) + anpassbare Follow-up-Sequenz (followup_sequence).
//       Dedup laeuft ueber webinar_email_log; defensiv, damit Fehler die
//       anderen Jobs nicht stoppen.
try {
    $webinarMail = new \Glulando\Services\WebinarEmailService();
    $webinarMail->sendReminders();
    $webinarMail->sendEvergreenReplays();
    $webinarMail->sendEvergreenNoShows();

    $webinarSeq = new \Glulando\Services\WebinarSequenceService();
    $webinarSeq->sendDueSequenceMails();
} catch (\Throwable $e) {
    error_log('cron-minutely webinar mails error: ' . $e->getMessage());
}

// v2.4: Kurs-Publish -> Push + Glocke + E-Mail an die Mitglieder.
//       Steht bewusst zuletzt: der Batch darf bis zu ~5 Sekunden brauchen
//       (30 Mails mit Drossel) und soll die uebrigen Minutenjobs nicht
//       verzoegern. Ohne offenen Job kostet der Aufruf eine Query.
try {
    (new \Glulando\Services\CoursePublishNotifyService())->run();
} catch (\Throwable $e) {
    error_log('cron-minutely course publish notify error: ' . $e->getMessage());
}

// v2.5: Post-Mail -> E-Mail zu einem Community-Post (z.B. neues Video).
//       Push + Glocke sind zu diesem Zeitpunkt schon im Post-Request raus;
//       hier laeuft nur der Mailversand nach. Wie oben in Baetchen von 30.
try {
    (new \Glulando\Services\PostMailNotifyService())->run();
} catch (\Throwable $e) {
    error_log('cron-minutely post mail notify error: ' . $e->getMessage());
}

// v2.7: Autoresponder — Flow-Versand + Aufbau der Dauer-Kampagnen.
//       Ganz am Schluss: Import und Texte rufen die KI und lesen fremde
//       Seiten. Eigener File-Lock im Runner.
try {
    require_once __DIR__ . '/../src/cron/ar-flow-runner.php';
    runArFlowYear();
} catch (\Throwable $e) {
    error_log('cron-minutely ar-flow error: ' . $e->getMessage());
}

// v2.8: Autoresponder — Wochen-Newsletter aus der Social-Media-Software
//       (ArNewsletterService, 50 Mails pro Minute und Newsletter, eigener File-Lock).
try {
    \Glulando\Services\ArNewsletterService::tick();
} catch (\Throwable $e) {
    error_log('cron-minutely ar-newsletter error: ' . $e->getMessage());
}
