<?php
/**
 * glulando.de — Daily Recipe Runner v1.3
 * v1.3 (26.07.2026): LOCK-HAERTUNG. Vorfall 23.–26.07.2026: ein Handlauf als
 *      root legte /tmp/glulando_daily_recipe.lock (root:root, 664) an. Der
 *      Cron laeuft als 'glulando' und konnte die Datei danach nicht mehr
 *      oeffnen -> @fopen false -> stummes exit(0). Ergebnis: 3 Tage kein
 *      Tagesrezept, ohne eine einzige Logzeile. Lock laeuft jetzt ueber
 *      glCronLock() (storage/locks/ im Projekt, /tmp-Fallback mit UID im
 *      Dateinamen, lautes Log statt stummem Abbruch).
 * v1.2 (25.07.2026): + runMealPlanPush() (mealplan-push-runner.php) —
 *      Sonntag 18 Uhr "Plane deine Woche", taeglich 9 Uhr "Dein Plan fuer
 *      heute". Zeitfenster + Idempotenz liegen im Runner selbst.
 * v1.1 (19.07.2026): + DailyRecipeRecapService (Sonntags-Wochenplan).
 * v1.0 (19.07.2026): Standalone-Runner: postet 1x taeglich ein Tagesrezept
 * (Text + Bild) pro Community mit aktiver 'Tagesrezept-Koechin'. Wird aus der
 * Crontab (hourly) aufgerufen — bewusst NICHT in run.php verdrahtet, damit
 * das Feature vollstaendig unabhaengig bleibt.
 * Aufruf: php8.5 src/cron/daily-recipe-runner.php
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/lock-helper.php';
require_once __DIR__ . '/mealplan-push-runner.php';

$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

// v1.3: Lock ueber Helper — meldet sich, wenn er nicht schreiben kann.
$fp = glCronLock('daily_recipe');
if (!$fp) exit(0);

try {
    $count = \Glulando\Services\DailyRecipePostService::cronRun();
    if ($count > 0) echo "  Tagesrezept: {$count} Post(s) erstellt\n";
} catch (\Throwable $e) {
    echo "  Tagesrezept Error: " . $e->getMessage() . "\n";
}

// v1.1: Sonntags-Wochenplan (eigenes Zeitfenster + 1x/Woche-Grenze im Service)
try {
    $recap = \Glulando\Services\DailyRecipeRecapService::cronRun();
    if ($recap > 0) echo "  Rezept-Wochenplan: {$recap} Post(s) erstellt\n";
} catch (\Throwable $e) {
    echo "  Rezept-Wochenplan Error: " . $e->getMessage() . "\n";
}

// v1.2: Push-Trigger fuer den KI-Ernaehrungsplan
try {
    runMealPlanPush();
} catch (\Throwable $e) {
    echo "  MealPlan-Push Error: " . $e->getMessage() . "\n";
} finally {
    glCronUnlock($fp);
}
