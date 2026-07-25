<?php
/**
 * glulando.de — Daily Recipe Runner v1.2
 * v1.2 (25.07.2026): + runMealPlanPush() (mealplan-push-runner.php) —
 *      Sonntag 18 Uhr "Plane deine Woche", taeglich 9 Uhr "Dein Plan fuer
 *      heute". Zeitfenster + Idempotenz liegen im Runner selbst.
 * v1.1 (19.07.2026): + DailyRecipeRecapService (Sonntags-Wochenplan).
 * v1.0 (19.07.2026): Standalone-Runner: postet 1x taeglich ein Tagesrezept
 * (Text + Bild) pro Community mit aktiver 'Tagesrezept-Koechin'. Wird aus
 * cron.sh (hourly) NACH run.php aufgerufen — bewusst NICHT in run.php
 * verdrahtet, damit das Feature vollstaendig unabhaengig bleibt.
 * Aufruf: php8.5 src/cron/daily-recipe-runner.php
 */

require_once __DIR__ . '/../../vendor/autoload.php';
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

// File-Lock gegen Parallel-Laeufe (Muster wie publishScheduledPosts v6.4)
$lockFile = sys_get_temp_dir() . '/glulando_daily_recipe.lock';
$fp = @fopen($lockFile, 'c');
if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
    if ($fp) fclose($fp);
    exit(0);
}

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
    flock($fp, LOCK_UN);
    fclose($fp);
}
