<?php
/**
 * glulando.de — Cron Lock Helper v1.0 (26.07.2026)
 *
 * HINTERGRUND (Vorfall 23.–26.07.2026):
 * Ein Handlauf als root legte /tmp/glulando_daily_recipe.lock mit root:root
 * und 664 an. Der Cron laeuft als 'glulando' (sudo -u glulando) und konnte
 * die Datei danach nicht mehr zum Schreiben oeffnen. Das alte Muster
 *   $fp = @fopen($lockFile, 'c'); if (!$fp) exit(0);
 * beendete den Runner daraufhin STUMM — 3 Tage lang kein Tagesrezept, ohne
 * eine einzige Zeile in Log oder DB. Die Ursache war nur ueber ein
 * ls -l auf die Lock-Datei zu finden.
 *
 * Dieser Helper loest beides:
 *  1. Lock liegt primaer in storage/locks/ INNERHALB des Projekts (gehoert
 *     dem Deploy-User, ueberlebt /tmp-Cleanups, ist auffindbar).
 *  2. Fallback /tmp traegt die UID im Dateinamen — root und glulando koennen
 *     sich damit prinzipiell nicht mehr gegenseitig aussperren.
 *  3. Ein fehlgeschlagenes fopen ist LAUT (echo + error_log), nie stumm.
 *
 * Ein bereits laufender Parallel-Prozess (flock scheitert) bleibt bewusst
 * leise — das ist der Normalfall und kein Fehler.
 *
 * Verwendung:
 *   require_once __DIR__ . '/lock-helper.php';
 *   $fp = glCronLock('daily_recipe');
 *   if (!$fp) exit(0);
 *   try { ... } finally { glCronUnlock($fp); }
 *
 * Rein additiv. Keine DB-Aenderung, keine Abhaengigkeit zum Framework.
 */

if (!function_exists('glCronLock')) {

    /**
     * Exklusiven Cron-Lock holen.
     *
     * @param string $name Kurzname ohne Pfad/Endung, z.B. 'daily_recipe'
     * @return resource|false Handle bei Erfolg, false wenn uebersprungen werden soll
     */
    function glCronLock(string $name)
    {
        $name = preg_replace('/[^a-z0-9_\-]/i', '', $name);
        if ($name === '') $name = 'cron';

        $dir = dirname(__DIR__, 2) . '/storage/locks';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);

        if (is_dir($dir) && is_writable($dir)) {
            $file = $dir . '/' . $name . '.lock';
        } else {
            // Fallback: /tmp, aber mit UID — verhindert User-Kollisionen.
            $uid  = function_exists('posix_geteuid') ? (string)posix_geteuid() : (string)(getenv('USER') ?: 'x');
            $file = sys_get_temp_dir() . '/glulando_' . $name . '_' . $uid . '.lock';
        }

        $fp = @fopen($file, 'c');
        if (!$fp) {
            $msg = "[CronLock] Lock nicht schreibbar: {$file} — Lauf uebersprungen. "
                 . "Pruefen: ls -l {$file} (Owner/Rechte vs. Cron-User).";
            echo '  ' . $msg . "\n";
            error_log($msg);
            return false;
        }

        if (!flock($fp, LOCK_EX | LOCK_NB)) {
            fclose($fp);
            return false;   // Paralleler Lauf aktiv — Normalfall, bewusst leise.
        }

        return $fp;
    }

    /**
     * Lock freigeben. Tolerant gegenueber false/bereits geschlossen.
     *
     * @param mixed $fp Rueckgabewert von glCronLock()
     */
    function glCronUnlock($fp): void
    {
        if (is_resource($fp)) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }
}
