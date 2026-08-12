<?php
/**
 * glulando.de — Community-Insights Cron v1.0 (12.08.2026)
 *
 * Erzeugt 1x pro Woche je aktivem Tenant die Bedarfsanalyse
 * (CommunityInsightsService). Bewusst STANDALONE (nicht in run.php
 * eingehaengt), damit ein Fehler hier den uebrigen Cron-Stack nicht kippt.
 *
 * Aufruf (via cron.sh weekly):
 *   /usr/bin/php8.5 src/cron/community-insights.php
 *
 * Idempotent: der Service legt je (webapp_id, period_start) genau einen
 * Datensatz an und ueberspringt bereits vorhandene Wochen.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

// .env laden (analog run.php)
$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

date_default_timezone_set('Europe/Berlin');

use Glulando\Services\CommunityInsightsService;

$lockFile = sys_get_temp_dir() . '/glulando_community_insights.lock';
$fp = @fopen($lockFile, 'c');
if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
    if ($fp) fclose($fp);
    echo "Community-Insights: laeuft bereits, uebersprungen\n";
    exit(0);
}

$done = 0; $skipped = 0; $failed = 0;

try {
    $svc  = new CommunityInsightsService();
    $wids = CommunityInsightsService::activeWebappIds();

    foreach ($wids as $wid) {
        try {
            $res = $svc->generate($wid, false);
            if ($res === null) { $skipped++; continue; }
            $done++;
            echo "  wid={$wid} status={$res['status']}\n";
        } catch (\Throwable $e) {
            $failed++;
            error_log("[CommunityInsights] wid={$wid}: " . $e->getMessage());
            echo "  wid={$wid} FEHLER: " . $e->getMessage() . "\n";
        }
        // KI-Last entzerren
        sleep(2);
    }
} catch (\Throwable $e) {
    error_log('[CommunityInsights] fatal: ' . $e->getMessage());
    echo "Community-Insights Fatal: " . $e->getMessage() . "\n";
} finally {
    flock($fp, LOCK_UN);
    fclose($fp);
}

echo date('Y-m-d H:i:s') . " — Community-Insights: {$done} erstellt, {$skipped} uebersprungen, {$failed} Fehler\n";
