<?php
/**
 * ar-flow-runner.php v1.2 (01.01.2027)
 * v1.2: + ArSequenceRunnerService::tick() — Willkommensreihen werden versendet.
 * v1.1: + ArAiJobService::sweep() — KI-Entwuerfe im Hintergrund nachholen.
 *
 * WARUM DIESE DATEI: der Aufbau der Dauer-Kampagnen (Links einlesen,
 * Mailtexte schreiben, Wochenbericht) lag ausschliesslich in
 * src/cron/ar-flow-cron.php — und dieser Aufruf stand NIE in der Crontab
 * (cli/setup-crons.sh kennt ihn nicht). Folge: ar_year_jobs blieb auf
 * 'queued' stehen, ar_year_offers und ar_year_mails blieben leer, und die
 * Kampagne zeigte zwar ihre Boxen, aber keine einzige Mail.
 *
 * Statt einen weiteren Crontab-Eintrag zu verlangen (eine zweite Stelle,
 * die man vergessen kann), haengt sich der Aufbau hier an den Minuten-Cron,
 * der nachweislich laeuft.
 *
 * FILE-LOCK: derselbe Pfad wie in ar-flow-cron.php. Wird der eigenstaendige
 * Cron doch noch eingetragen, koennen sich die beiden Laeufe nicht ueber-
 * holen. Zusaetzlich schuetzt der atomare Claim in den Diensten.
 *
 * REIHENFOLGE: erst Versand (zeitkritisch), dann Import und Texte (rufen
 * die KI und lesen fremde Seiten, koennen zwanzig Sekunden brauchen).
 */

if (!function_exists('runArFlowYear')) {

function runArFlowYear(): void
{
    $lockFile = sys_get_temp_dir() . '/glulando_ar_flow.lock';
    $fp = @fopen($lockFile, 'c');
    if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
        if ($fp) { fclose($fp); }
        return; // laeuft bereits
    }

    // Verwaiste Auftraege stilllegen. ArYearImportService::tick() nimmt immer
    // den aeltesten Auftrag; zeigt der auf eine geloeschte Kampagne, wuerden
    // die Angebote ins Leere geschrieben und der naechste Auftrag muesste
    // unnoetig warten.
    try {
        \Glulando\Core\Database::getInstance()->execute(
            "UPDATE ar_year_jobs j
               LEFT JOIN ar_flows f ON f.id = j.flow_id
                SET j.status = 'failed', j.message = 'Kampagne existiert nicht mehr.'
              WHERE j.status IN ('queued','running') AND f.id IS NULL"
        );
    } catch (\Throwable $e) {
        error_log('ar-flow-runner orphan: ' . $e->getMessage());
    }

    // Versand der grafischen Kampagnen.
    try {
        \Glulando\Services\ArFlowRunnerService::tick();
    } catch (\Throwable $e) {
        error_log('ar-flow-runner flow: ' . $e->getMessage());
    }

    // Kontaktbasierte Sequenzen (Willkommensreihen). v1.2: der Aufruf stand nur in
    // ar-flow-cron.php, das nicht in der Crontab ist; keine Serienmail ging raus.
    try {
        \Glulando\Services\ArSequenceRunnerService::tick();
    } catch (\Throwable $e) {
        error_log('ar-flow-runner sequences: ' . $e->getMessage());
    }

    // Angebotsbibliothek aufbauen (20 Links je Lauf).
    try {
        \Glulando\Services\ArYearImportService::tick();
    } catch (\Throwable $e) {
        error_log('ar-flow-runner import: ' . $e->getMessage());
    }

    // Textbibliothek schreiben (5 Angebote je Lauf).
    try {
        \Glulando\Services\ArYearMailService::tick();
    } catch (\Throwable $e) {
        error_log('ar-flow-runner mails: ' . $e->getMessage());
    }

    // Wochenauswertung. Prueft selbst, ob etwas ansteht.
    try {
        \Glulando\Services\ArYearCoachService::tick();
    } catch (\Throwable $e) {
        error_log('ar-flow-runner coach: ' . $e->getMessage());
    }

    flock($fp, LOCK_UN);
    fclose($fp);

    // KI-Entwuerfe, die nach der Antwort nicht starten konnten (v1.1).
    // Hinter der Sperre: ein Entwurf braucht Minuten und darf den
    // Versand der naechsten Laeufe nicht aufhalten. Doppelte Arbeit
    // verhindert der atomare Claim in ArAiJobService::run().
    try {
        \Glulando\Services\ArAiJobService::sweep();
    } catch (\Throwable $e) {
        error_log('ar-flow-runner ai-jobs: ' . $e->getMessage());
    }
}

}
