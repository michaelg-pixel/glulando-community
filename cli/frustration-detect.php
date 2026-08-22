<?php
/**
 * Frust-Detektor CLI
 *
 * Aufruf:
 *   php cli/frustration-detect.php 1 --dry    (nur analysieren)
 *   php cli/frustration-detect.php 1          (scharf, schreibt in Queue)
 */
require_once __DIR__ . '/../vendor/autoload.php';

$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k); $v = trim($v, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$k])) { $_ENV[$k] = $v; putenv("{$k}={$v}"); }
    }
}

use Glulando\Services\FrustrationDetectorService;

$webappId = (int)($argv[1] ?? 1);
$dry      = in_array('--dry', $argv, true);

echo "=== Frust-Detektor (webapp_id={$webappId}" . ($dry ? ', DRY-RUN' : '') . ") ===\n";

try {
    $res = FrustrationDetectorService::run($webappId, $dry);
} catch (\Throwable $e) {
    echo "[EXCEPTION] " . $e->getMessage() . "\n";
    exit(1);
}

echo "Geprueft:   {$res['checked']}\n";
echo "Erkannt:    {$res['detected']}\n";
echo "Queued:     {$res['queued']}\n";
echo "High-Risk:  {$res['high_risk']}\n\n";

foreach ($res['items'] as $it) {
    $reasons = implode(', ', $it['reasons']);
    $flag    = $it['score'] >= 80 ? ' [!] ' : '     ';
    echo "{$flag}user {$it['user_id']}  score {$it['score']}  ({$reasons})\n";
}

if (!$res['items']) echo "Keine frustrierten Mitglieder gefunden.\n";
