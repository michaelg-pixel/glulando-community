<?php
/**
 * ar-flow-cron.php v1.6 (25.09.2026)
 * v1.6: + Meta-Wiederholung (ArMetaService::retryFailed). Fehlgeschlagene
 *       Lead-Meldungen an die Conversions API bis zu 3x erneut senden.
 *       Nach dem Versand — nicht zeitkritisch.
 * v1.5: + Gewinnspiel-Start (ArRaffleStartService). Teilnehmer ausgeloster
 *       Gewinnspiele in Kampagnen mit Startelement "Gewinnspiel ausgelost"
 *       einschreiben. Ebenfalls vor dem Runner, eigener Try-Block.
 * v1.4: + Klick-Start (ArClickStartService). Schreibt Kontakte in
 *       Kampagnen mit Startelement "Link geklickt" ein. Laeuft VOR dem
 *       Runner, damit neu Eingeschriebene im selben Durchgang ihren
 *       ersten Schritt machen. Eigener Try-Block: ein Fehler dort darf den
 *       Versand der uebrigen Kampagnen nicht aufhalten.
 * v1.3: + kontaktbasierte Sequenzen (ArSequenceRunnerService). Sie hatten
 *       bisher gar keinen Versand: AutoresponderSequenceService legt
 *       Schritte und Einschreibungen an, EmailSequenceService bedient nur
 *       Mitglieder (JOIN users). Zwischen beidem lag eine Luecke, in der
 *       Sequenzen aussahen, als liefen sie.
 *
 *       WARUM HIER UND NICHT IN EINEM EIGENEN CRON: der Lauf ist bereits
 *       minuetlich, hat dieselbe Sperre und dieselbe Zeitgrenze. Ein
 *       zweiter Eintrag waere eine zweite Stelle, an der jemand vergisst,
 *       ihn einzutragen — und genau daran ist der Versand schon einmal
 *       gescheitert.
 *
 *       WARUM NACH DEN KAMPAGNEN: die grafischen Kampagnen sind der
 *       zeitkritische Teil (Bedingungen mit Fristen). Bricht der Lauf in
 *       der Zeitgrenze ab, sollen sie bereits durch sein.
 * v1.2: + Wochenauswertung (ArYearCoachService). Sie prueft selbst, ob
 *       eine Kampagne faellig ist — der Zeitstempel in ar_year_jobs ist
 *       zugleich die Sperre. Ein eigener Wochen-Cron waere eine zweite
 *       Stelle, an der etwas fehlschlagen kann, und wuerde bei einem
 *       ausgefallenen Lauf eine ganze Woche verlieren. So holt der
 *       naechste Durchgang es nach.
 * v1.1: Zusaetzlich die Hintergrundarbeit der Dauer-Kampagnen — Links
 *       einlesen (ArYearImportService) und Mailtexte schreiben
 *       (ArYearMailService). Beides gehoert hierher, weil es denselben
 *       Kampagnen dient und dieselbe Sperre nutzen kann.
 *
 *       WARUM IMPORT UND TEXTE NACH DEM VERSAND LAUFEN: beide rufen die
 *       KI und lesen fremde Seiten, koennen also zwanzig Sekunden und
 *       mehr brauchen. Der Versand ist zeitkritisch, sie sind es nicht —
 *       also zuerst senden, dann bauen. Bricht der Lauf danach in der
 *       Zeitgrenze ab, ist nur der Aufbau verzoegert, kein Versand.
 *
 *       WARUM JE LAUF NUR EIN STUECK: die Auftraege halten ihren Zeiger
 *       selbst (ar_year_jobs.cursor_pos). Hundert Links brauchen damit
 *       fuenf Minuten statt eines Aufrufs, der in die Zeitgrenze laeuft
 *       und beim naechsten Versuch wieder von vorn anfinge.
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

// ── Klick-Start (v1.4). Vor dem Runner, siehe Kopfkommentar.
try {
    $n = \Glulando\Services\ArClickStartService::tick();
    if ($n) echo date('Y-m-d H:i:s') . "  ArClick: {$n} per Klick eingeschrieben\n";
} catch (\Throwable $e) {
    echo date('Y-m-d H:i:s') . '  ArClick Fehler: ' . $e->getMessage() . "\n";
}

// ── Gewinnspiel-Start (v1.5). Vor dem Runner, eigener Try-Block.
try {
    $n = \Glulando\Services\ArRaffleStartService::tick();
    if ($n) echo date('Y-m-d H:i:s') . "  ArRaffle: {$n} Teilnehmer eingeschrieben\n";
} catch (\Throwable $e) {
    echo date('Y-m-d H:i:s') . '  ArRaffle Fehler: ' . $e->getMessage() . "\n";
}

try {
    $s = \Glulando\Services\ArFlowRunnerService::tick();
    if ($s['enrolled'] || $s['steps'] || $s['mails']) {
        echo date('Y-m-d H:i:s') . "  ArFlow: {$s['enrolled']} neu, {$s['steps']} Schritte, " .
             "{$s['mails']} Mails, {$s['done']} beendet\n";
    }
} catch (\Throwable $e) {
    echo date('Y-m-d H:i:s') . '  ArFlow Fehler: ' . $e->getMessage() . "\n";
}

// ── Kontaktbasierte Sequenzen (v1.3). Eigener Try-Block: faellt der
//    Sequenzversand aus, sollen die Kampagnen trotzdem gelaufen sein.
try {
    $q = \Glulando\Services\ArSequenceRunnerService::tick();
    if ($q['enrolled'] || $q['sent'] || $q['done']) {
        echo date('Y-m-d H:i:s') . "  ArSeq: {$q['enrolled']} neu, {$q['sent']} Mails, " .
             "{$q['done']} beendet\n";
    }
} catch (\Throwable $e) {
    echo date('Y-m-d H:i:s') . '  ArSeq Fehler: ' . $e->getMessage() . "\n";
}

// ── Meta-Wiederholung (v1.6). Eigener Try-Block, nicht zeitkritisch.
try {
    $n = \Glulando\Services\ArMetaService::retryFailed();
    if ($n) echo date('Y-m-d H:i:s') . "  ArMeta: {$n} Leads nachgemeldet\n";
} catch (\Throwable $e) {
    echo date('Y-m-d H:i:s') . '  ArMeta Fehler: ' . $e->getMessage() . "\n";
}

// ── Aufbau der Dauer-Kampagnen. Jeder Schritt eigenstaendig gekapselt:
//    faellt das Einlesen aus, sollen die Texte trotzdem entstehen.
try {
    $n = \Glulando\Services\ArYearImportService::tick();
    if ($n) echo date('Y-m-d H:i:s') . "  ArYear: {$n} Angebote eingelesen\n";
} catch (\Throwable $e) {
    echo date('Y-m-d H:i:s') . '  ArYear Import Fehler: ' . $e->getMessage() . "\n";
}

try {
    $n = \Glulando\Services\ArYearMailService::tick();
    if ($n) echo date('Y-m-d H:i:s') . "  ArYear: {$n} Mails geschrieben\n";
} catch (\Throwable $e) {
    echo date('Y-m-d H:i:s') . '  ArYear Texte Fehler: ' . $e->getMessage() . "\n";
}

// ── Wochenauswertung. Der Dienst sucht sich selbst eine faellige Kampagne
//    und tut nichts, wenn keine ansteht — deshalb kein eigener Zeitplan.
try {
    if (\Glulando\Services\ArYearCoachService::tick()) {
        echo date('Y-m-d H:i:s') . "  ArYear: Wochenbericht erstellt\n";
    }
} catch (\Throwable $e) {
    echo date('Y-m-d H:i:s') . '  ArYear Bericht Fehler: ' . $e->getMessage() . "\n";
}

flock($fp, LOCK_UN);
fclose($fp);
