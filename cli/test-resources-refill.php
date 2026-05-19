<?php
/**
 * glulando.de — CLI Test: Resource-Refill manuell triggern
 *
 * Vollstaendiger Bootstrap (vendor + .env + Autoload) damit DB-Verbindung
 * funktioniert. Aufruf:
 *   php /home/glulando/htdocs/glulando.de/cli/test-resources-refill.php
 *
 * Optional: --webapp=<id> um nur eine einzige Webapp zu seeden (z.B. fuer Test).
 *   php cli/test-resources-refill.php --webapp=2
 */

require_once __DIR__ . '/../vendor/autoload.php';

// .env laden (gleiche Logik wie src/cron/run.php)
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k); $v = trim($v, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$k])) { $_ENV[$k] = $v; putenv("{$k}={$v}"); }
    }
}

echo "==== Glulando Resource Test ====\n";

// Optional: einzelne Webapp testen
$webappArg = null;
foreach ($argv as $a) {
    if (preg_match('/^--webapp=(\d+)$/', $a, $m)) $webappArg = (int)$m[1];
}

try {
    $db = \Glulando\Core\Database::getInstance();
    echo "DB-Connection: OK\n";

    if ($webappArg) {
        $w = $db->queryOne("SELECT id, niche, name FROM webapps WHERE id = ?", [$webappArg]);
        if (!$w) { echo "Webapp {$webappArg} nicht gefunden.\n"; exit(1); }
        echo "Triggere Refill fuer Webapp #{$w->id} '{$w->name}' (Nische: {$w->niche})...\n";
        $svc = new \Glulando\Services\ResourceLibraryService();
        $ids = $svc->generateForNiche((int)$w->id, (string)$w->niche, 2);
        echo "  -> " . count($ids) . " neue Resources erstellt: " . implode(', ', $ids) . "\n";
    } else {
        echo "Triggere Refill fuer alle Webapps unter Target...\n";
        $stats = \Glulando\Services\ResourceRefillCronService::run();
        echo "  -> processed: {$stats['processed']}\n";
        echo "  -> created_total: {$stats['created_total']}\n";
        echo "  -> skipped: {$stats['skipped']}\n";
    }

    echo "\n==== Aktuelle Resources pro Webapp ====\n";
    $rows = $db->query(
        "SELECT w.id AS wid, w.name, w.niche,
                COALESCE(pr.cnt, 0) AS resource_count
         FROM webapps w
         LEFT JOIN (SELECT webapp_id, COUNT(*) AS cnt FROM pdf_resources
                    WHERE is_public = 1 AND status = 'active' GROUP BY webapp_id) pr
                ON pr.webapp_id = w.id
         WHERE w.status = 'active' AND w.id > 1
         ORDER BY w.id"
    );
    foreach ($rows as $r) {
        printf("  Webapp #%d (%s, %s): %d Resources\n", $r->wid, $r->name, $r->niche ?: '-', $r->resource_count);
    }
    echo "\nFertig.\n";
} catch (\Throwable $e) {
    echo "FEHLER: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}
