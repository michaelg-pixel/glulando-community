<?php
/**
 * glulando.de — CLI: RAG-Reindex
 *
 * Nutzung:
 *   php cli/rag-reindex.php            # alle pending/error Sources
 *   php cli/rag-reindex.php 42         # nur Source ID 42
 *   php cli/rag-reindex.php 42 1       # Source 42 für webapp_id 1
 *
 * Ruft RagService::reindexSource() auf → Chunking + Embedding + Qdrant.
 */

require_once __DIR__ . '/../vendor/autoload.php';

// .env laden (analog zu src/cron/run.php)
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) {
            $_ENV[$key] = $val;
            putenv("{$key}={$val}");
        }
    }
}

use Glulando\Core\Database;
use Glulando\Services\RagService;

$db = Database::getInstance();
$rag = new RagService();

$sourceId = isset($argv[1]) ? (int)$argv[1] : 0;
$webappIdArg = isset($argv[2]) ? (int)$argv[2] : 0;

if ($sourceId > 0) {
    $src = $db->queryOne(
        "SELECT id, webapp_id, title, status FROM knowledge_sources WHERE id = ?",
        [$sourceId]
    );
    if (!$src) {
        fwrite(STDERR, "Source #{$sourceId} nicht gefunden\n");
        exit(1);
    }
    $wid = $webappIdArg ?: (int)$src->webapp_id;
    echo "Reindex #{$src->id} (webapp {$wid}): {$src->title} [status={$src->status}]\n";
    $ok = $rag->reindexSource($wid, (int)$src->id);
    echo $ok ? "  ✓ OK\n" : "  ✗ fehlgeschlagen\n";
    exit($ok ? 0 : 1);
}

$pending = $db->query(
    "SELECT id, webapp_id, title, status FROM knowledge_sources
     WHERE status IN ('pending','error') ORDER BY id ASC"
);
if (empty($pending)) {
    echo "Keine pending/error Sources.\n";
    exit(0);
}
echo "Gefunden: " . count($pending) . " Source(s)\n\n";
$ok = 0;
$fail = 0;
foreach ($pending as $s) {
    echo "#{$s->id} (webapp {$s->webapp_id}): {$s->title} [{$s->status}] ... ";
    try {
        if ($rag->reindexSource((int)$s->webapp_id, (int)$s->id)) {
            echo "✓\n";
            $ok++;
        } else {
            echo "✗ (reindex returned false)\n";
            $fail++;
        }
    } catch (\Throwable $e) {
        echo "✗ " . $e->getMessage() . "\n";
        $fail++;
    }
}
echo "\nFertig. OK: {$ok}, Fehler: {$fail}\n";
exit($fail > 0 ? 1 : 0);
