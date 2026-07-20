<?php
/**
 * glulando.de — RagService v2.1 (MySQL-Vektorsuche)
 *
 * v2.1: + getSourceText() — laedt den Rohtext EINER Quelle direkt (kein
 *       Embedding/keine Vektorsuche). Fuer gezielte Auto-Posts aus genau
 *       einem Video/Dokument (CommunityAutoPostController buildRagBlock).
 *
 * Ersetzt die tote Qdrant-Cloud-Anbindung. Embeddings liegen als JSON in
 * knowledge_chunks.embedding; Aehnlichkeit wird in PHP (Cosine) berechnet.
 * Kein externer Dienst, 0 Kosten, im DB-Backup enthalten.
 *
 * Bedient alle bestehenden Call-Sites unveraendert:
 *   ChatController     : new RagService(); retrieve($wid,$q); buildContextBlock($chunks)
 *   RagEnforcer        : new RagService(); retrieve($wid,$q); buildContextBlock($chunks)
 *   ContentRagEnricher : new RagService($wid); search($q,$limit)
 *   RagVisionBridge    : new RagService(); ingestText($wid,$title,$text)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class RagService
{
    private Database $db;
    private ?int $webappId;

    private const DEFAULT_TOP_K      = 5;
    private const DEFAULT_THRESHOLD  = 0.70;
    private const DEFAULT_CHUNK      = 500;  // Tokens (~Worte) pro Chunk
    private const CHUNK_OVERLAP      = 50;
    private const CANDIDATE_LIMIT    = 2000; // max. Chunks die in den RAM geladen werden

    public function __construct(?int $webappId = null)
    {
        $this->db       = Database::getInstance();
        $this->webappId = $webappId;
    }

    /* ----------------------------------------------------------------------
     * RETRIEVAL
     * -------------------------------------------------------------------- */

    /**
     * Vektorsuche fuer ChatController/RagEnforcer.
     * @return array<int, array{text:string, score:float, source:string, meta_type:string}>
     */
    public function retrieve(int $webappId, string $query): array
    {
        $query = trim($query);
        if ($query === '') return [];

        $settings  = $this->getSettings($webappId);
        if (empty($settings->rag_enabled)) return [];

        $topK      = (int)($settings->top_k ?? self::DEFAULT_TOP_K);
        $threshold = (float)($settings->similarity_threshold ?? self::DEFAULT_THRESHOLD);

        $embedder = new EmbeddingService($webappId);
        if (!$embedder->isReady()) return [];

        $qVec = $embedder->embed($query);
        if (!$qVec) return [];

        $rows = $this->db->query(
            "SELECT c.chunk_text, c.embedding, c.meta_type, s.title AS source
             FROM knowledge_chunks c
             JOIN knowledge_sources s ON s.id = c.source_id
             WHERE c.webapp_id = ? AND s.status = 'active'
               AND c.embedding IS NOT NULL AND c.embedding != ''
             ORDER BY c.id DESC LIMIT " . self::CANDIDATE_LIMIT,
            [$webappId]
        );
        if (empty($rows)) return [];

        $scored = [];
        foreach ($rows as $r) {
            $vec = json_decode($r->embedding, true);
            if (!is_array($vec) || count($vec) !== count($qVec)) continue;
            $score = EmbeddingService::cosine($qVec, $vec);
            if ($score < $threshold) continue;
            $scored[] = [
                'text'      => $r->chunk_text,
                'score'     => round($score, 4),
                'source'    => $r->source ?? 'Dokument',
                'meta_type' => $r->meta_type ?? 'knowledge',
            ];
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($scored, 0, $topK);
    }

    /**
     * v2.1: Rohtext EINER Quelle direkt laden (kein Embedding, keine
     * Vektorsuche). Fuer gezielte Auto-Posts aus genau diesem Video/Dokument.
     * Gibt gekuerzten Rohtext (max $maxChars) + Titel zurueck oder null.
     *
     * @return array{title:string, text:string}|null
     */
    public function getSourceText(int $webappId, int $sourceId, int $maxChars = 6000): ?array
    {
        if ($sourceId <= 0) return null;
        $src = $this->db->queryOne(
            "SELECT title, raw_text FROM knowledge_sources
             WHERE id = ? AND webapp_id = ? AND status = 'active' LIMIT 1",
            [$sourceId, $webappId]
        );
        if (!$src) return null;
        $text = trim((string)($src->raw_text ?? ''));
        if ($text === '') return null;
        if (mb_strlen($text) > $maxChars) $text = mb_substr($text, 0, $maxChars);
        return [
            'title' => trim((string)($src->title ?? 'Quelle')) ?: 'Quelle',
            'text'  => $text,
        ];
    }

    /**
     * Alias-Interface fuer ContentRagEnricher: search($query,$limit).
     * Nutzt webappId aus dem Konstruktor.
     * @return array<int, array{text:string, score:float, payload:array}>
     */
    public function search(string $query, int $limit = 5): array
    {
        $wid = $this->webappId;
        if (!$wid) return [];

        $chunks = $this->retrieve($wid, $query);
        if ($limit > 0) $chunks = array_slice($chunks, 0, $limit);

        $out = [];
        foreach ($chunks as $c) {
            $out[] = [
                'text'    => $c['text'],
                'score'   => $c['score'],
                'payload' => ['source' => $c['source'], 'text' => $c['text']],
            ];
        }
        return $out;
    }

    /**
     * Baut den Prompt-Kontextblock aus retrieve()-Ergebnissen.
     */
    public function buildContextBlock(array $chunks): string
    {
        if (empty($chunks)) return '';

        $lines = ["WISSENSBASIS (relevante Auszuege aus den hinterlegten Quellen):"];
        foreach ($chunks as $i => $c) {
            $src  = $c['source'] ?? 'Dokument';
            $text = trim($c['text'] ?? '');
            if ($text === '') continue;
            $lines[] = "\n[" . ($i + 1) . "] Quelle: {$src}\n" . mb_substr($text, 0, 1200);
        }
        $lines[] = "\nNutze dieses Wissen fuer die Antwort. Erfinde nichts dazu.";
        return implode("\n", $lines);
    }

    /* ----------------------------------------------------------------------
     * INGESTION
     * -------------------------------------------------------------------- */

    /**
     * Text als neue Wissensquelle aufnehmen: Source anlegen, chunken,
     * embedden, speichern. Gibt sourceId zurueck.
     */
    public function ingestText(int $webappId, string $title, string $text): int
    {
        $text = trim($text);
        if ($text === '') {
            throw new \RuntimeException('Leerer Text — nichts zu importieren.');
        }

        $hash = hash('sha256', $webappId . '|' . $text);
        $existing = $this->db->queryOne(
            "SELECT id FROM knowledge_sources WHERE webapp_id = ? AND content_hash = ? LIMIT 1",
            [$webappId, $hash]
        );
        if ($existing) return (int)$existing->id;

        $sourceId = $this->db->insert(
            "INSERT INTO knowledge_sources
                (webapp_id, source_type, title, status, raw_text, content_hash, language, created_at)
             VALUES (?, 'text', ?, 'processing', ?, ?, 'de', NOW())",
            [$webappId, mb_substr($title, 0, 500), $text, $hash]
        );

        try {
            $count = $this->embedSource($webappId, $sourceId, $text);
            $this->db->execute(
                "UPDATE knowledge_sources SET status = 'active', chunks_count = ?, updated_at = NOW() WHERE id = ?",
                [$count, $sourceId]
            );
        } catch (\Throwable $e) {
            $this->db->execute(
                "UPDATE knowledge_sources SET status = 'error', error_message = ? WHERE id = ?",
                [mb_substr($e->getMessage(), 0, 500), $sourceId]
            );
            throw $e;
        }

        return (int)$sourceId;
    }

    /**
     * Bestehende Quelle (re-)embedden: Text chunken, Vektoren erzeugen,
     * Chunks ersetzen. Gibt Anzahl gespeicherter Chunks zurueck.
     */
    public function embedSource(int $webappId, int $sourceId, ?string $rawText = null): int
    {
        if ($rawText === null) {
            $src = $this->db->queryOne(
                "SELECT raw_text FROM knowledge_sources WHERE id = ? AND webapp_id = ?",
                [$sourceId, $webappId]
            );
            $rawText = $src->raw_text ?? '';
        }
        $rawText = trim((string)$rawText);
        if ($rawText === '') return 0;

        $embedder = new EmbeddingService($webappId);
        if (!$embedder->isReady()) {
            throw new \RuntimeException('Kein OpenAI-Key hinterlegt (Embeddings nicht moeglich).');
        }

        $settings  = $this->getSettings($webappId);
        $chunkSize = (int)($settings->chunk_size ?? self::DEFAULT_CHUNK);
        $chunks    = $this->chunkText($rawText, $chunkSize, self::CHUNK_OVERLAP);
        if (empty($chunks)) return 0;

        $vectors = $embedder->embedBatch($chunks);
        if (count($vectors) !== count($chunks)) {
            throw new \RuntimeException('Embedding-Anzahl weicht ab.');
        }

        // alte Chunks dieser Quelle entfernen (Re-Index)
        $this->db->execute("DELETE FROM knowledge_chunks WHERE source_id = ?", [$sourceId]);

        $dims = EmbeddingService::dims();
        $saved = 0;
        foreach ($chunks as $i => $chunkText) {
            $vec = $vectors[$i] ?? null;
            if (!is_array($vec) || empty($vec)) continue;
            $this->db->execute(
                "INSERT INTO knowledge_chunks
                    (webapp_id, source_id, chunk_text, chunk_index, tokens, embedding, embedding_dims, embedded, meta_type, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, 'knowledge', NOW())",
                [
                    $webappId, $sourceId, $chunkText, $i,
                    (int)ceil(mb_strlen($chunkText) / 4),
                    json_encode($vec), $dims,
                ]
            );
            $saved++;
        }
        return $saved;
    }

    /* ----------------------------------------------------------------------
     * HELPERS
     * -------------------------------------------------------------------- */

    /**
     * Semantisches Chunking: ~$size Worte je Chunk, mit $overlap Worten
     * Ueberlappung. Bewusst simpel & robust.
     * @return string[]
     */
    private function chunkText(string $text, int $size, int $overlap): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $total = count($words);
        if ($total === 0) return [];
        if ($total <= $size) return [trim($text)];

        $size    = max(50, $size);
        $overlap = max(0, min($overlap, $size - 1));
        $step    = $size - $overlap;

        $chunks = [];
        for ($start = 0; $start < $total; $start += $step) {
            $slice = array_slice($words, $start, $size);
            if (empty($slice)) break;
            $chunks[] = trim(implode(' ', $slice));
            if ($start + $size >= $total) break;
        }
        return array_values(array_filter($chunks, fn($c) => $c !== ''));
    }

    private function getSettings(int $webappId): object
    {
        $row = $this->db->queryOne(
            "SELECT rag_enabled, top_k, similarity_threshold, chunk_size, chunk_overlap
             FROM webapp_rag_settings WHERE webapp_id = ?",
            [$webappId]
        );
        if ($row) return $row;

        // Default-Settings, falls noch keine Zeile existiert
        $d = new \stdClass();
        $d->rag_enabled          = 1;
        $d->top_k                = self::DEFAULT_TOP_K;
        $d->similarity_threshold = self::DEFAULT_THRESHOLD;
        $d->chunk_size           = self::DEFAULT_CHUNK;
        $d->chunk_overlap        = self::CHUNK_OVERLAP;
        return $d;
    }
}
