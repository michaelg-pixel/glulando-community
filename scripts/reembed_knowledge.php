<?php
/**
 * scripts/reembed_knowledge.php  —  EINMAL-MIGRATION
 *
 * Bettet alle knowledge_chunks ohne embedding neu ein (Qdrant-Cloud-Vektoren
 * gingen mit Account-Schliessung verloren; chunk_text ist erhalten).
 *
 * Aufruf auf dem Server:
 *   cd /home/glulando/htdocs/glulando.de && php scripts/reembed_knowledge.php
 *
 * Idempotent: verarbeitet nur Chunks mit embedding IS NULL. Mehrfach-Aufruf
 * embeddet nur das, was noch fehlt. Nach Erfolg kann die Datei geloescht werden.
 */

require __DIR__ . '/../vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\EmbeddingService;

$db = Database::getInstance();

$rows = $db->query(
    "SELECT id, webapp_id, chunk_text FROM knowledge_chunks
     WHERE (embedding IS NULL OR embedding = '') AND chunk_text IS NOT NULL
     ORDER BY webapp_id, id"
);

$total = count($rows);
echo "Zu verarbeiten: {$total} Chunks\n";
if ($total === 0) { echo "Nichts zu tun.\n"; exit(0); }

// Nach webapp_id gruppieren (Key + Batch pro Tenant)
$byWid = [];
foreach ($rows as $r) { $byWid[(int)$r->webapp_id][] = $r; }

$dims = EmbeddingService::dims();
$ok = 0; $fail = 0;

foreach ($byWid as $wid => $chunks) {
    $embedder = new EmbeddingService($wid);
    if (!$embedder->isReady()) {
        echo "  wid=$wid: KEIN OpenAI-Key — uebersprungen (" . count($chunks) . ")\n";
        $fail += count($chunks);
        continue;
    }

    // in 50er-Batches embedden
    foreach (array_chunk($chunks, 50) as $batch) {
        $texts = array_map(fn($c) => $c->chunk_text, $batch);
        $vectors = $embedder->embedBatch($texts);

        if (count($vectors) !== count($batch)) {
            echo "  wid=$wid: Batch-Mismatch (" . count($vectors) . "/" . count($batch) . ") — uebersprungen\n";
            $fail += count($batch);
            continue;
        }

        foreach ($batch as $i => $c) {
            $vec = $vectors[$i] ?? null;
            if (!is_array($vec) || empty($vec)) { $fail++; continue; }
            $db->execute(
                "UPDATE knowledge_chunks SET embedding = ?, embedding_dims = ?, embedded = 1 WHERE id = ?",
                [json_encode($vec), $dims, (int)$c->id]
            );
            $ok++;
        }
        echo "  wid=$wid: " . $ok . " ok, " . $fail . " fail\r";
        usleep(200000); // 0.2s Rate-Limit-Puffer
    }
    echo "\n";
}

echo "\nFertig. Embedded: {$ok}, Fehlgeschlagen: {$fail}\n";
