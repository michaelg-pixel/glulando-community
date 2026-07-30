<?php
/**
 * engagement-daily.php v1.0 (30.07.2026)
 *
 * Standalone-Cron fuer den MemberEngagementService.
 *
 * Hintergrund: MemberEngagementService v3.0 + member-engagement-cron.php
 * (runMemberEngagement) waren vollstaendig gebaut, wurden aber NIE in
 * run.php required oder aufgerufen -> member_engagement_log blieb leer,
 * es ging nie ein Reaktivierungs-Push raus.
 *
 * Bewusst als eigenstaendiger Runner statt Patch in run.php:
 * run.php ist gross und github_update_file arbeitet destruktiv.
 *
 * Aufruf (1x taeglich, z.B. 10:00):
 *   0 10 * * * cd /home/glulando/htdocs/glulando.de && php src/cron/engagement-daily.php >> /var/log/glulando-engagement.log 2>&1
 *
 * Manueller Testlauf:
 *   php src/cron/engagement-daily.php
 *
 * ACHTUNG: sendet echte Web-Pushes an ALLE aktiven Webapps.
 * Schutz liegt im Service: 3 Tage Cooldown pro Member,
 * max. 15% der Member pro Tenant/Tag (min 20 / max 500), max 2000/Lauf.
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/member-engagement-cron.php';

// ─── .env laden (identisch zu run.php) ───────────────────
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

// ─── Lock: kein Parallel-Lauf ────────────────────────────
$lockFile = sys_get_temp_dir() . '/glulando_engagement_daily.lock';
$fp = @fopen($lockFile, 'c');
if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
    if ($fp) fclose($fp);
    echo "  Engagement: laeuft bereits, Abbruch.\n";
    exit(0);
}

echo "[" . date('Y-m-d H:i:s') . "] Engagement-Runner Start\n";

try {
    runMemberEngagement();
} catch (\Throwable $e) {
    echo "  Engagement Fatal: " . $e->getMessage() . "\n";
} finally {
    flock($fp, LOCK_UN);
    fclose($fp);
}

echo "  Fertig.\n";
