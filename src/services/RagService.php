<?php
/**
 * glulando.de — RAG Service
 * Orchestriert: Quellen-Ingestion, Chunking, Embedding, Retrieval.
 * 
 * UPDATE 03.03.2026: Keys aus DB via IntegrationKeyHelper
 * UPDATE 10.03.2026: ingestUrl erkennt eingebettete Videos (VideoExtractorService)
 * UPDATE 12.04.2026: YouTube fix — GeminiYouTubeHelper mit Model-Fallback
 * UPDATE 27.04.2026: reindexSource ruft ensureCollection auf + error_message wird bei Erfolg gecleart
 * Abhaengigkeiten: QdrantService, EmbeddingService, IntegrationKeyHelper, VideoExtractorService, GeminiYouTubeHelper
 * Tabellen: knowledge_sources, knowledge_chunks, webapp_rag_settings
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class RagService
{
    private Database $db;
    private QdrantService $qdrant;
    private EmbeddingService $embedding;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->qdrant = new QdrantService();
        $this->embedding = new EmbeddingService();
    }

    public function retrieve(int $webappId, string $query): array
    {
        $settings = $this->getRagSettings($webappId);
        if (!$settings || !$settings->rag_enabled) return [];
        $queryVector = $this->embedding->embed($query, $webappId);
        if (empty($queryVector)) return [];
        $results = $this->qdrant->search($webappId, $queryVector, (int)($settings->top_k ?? 5), (float)($settings->similarity_threshold ?? 0.70));
        if (empty($results)) return [];
        $chunks = [];
        foreach ($results as $result) {
            $chunks[] = ['text' => $result['payload']['text'] ?? '', 'source' => $result['payload']['source_title'] ?? 'Unbekannt', 'type' => $result['payload']['source_type'] ?? 'text', 'score' => round($result['score'], 3)];
        }
        return $chunks;
    }

    public function buildContextBlock(array $chunks): string
    {
        if (empty($chunks)) return '';
        $context = "\n\n## Dein Expertenwissen (aus der Wissensdatenbank):\n";
        $context .= "Nutze die folgenden Informationen um die Frage des Users zu beantworten. Antworte basierend auf diesem Wissen. Wenn die Informationen nicht ausreichen, sage es ehrlich.\n\n";
        foreach ($chunks as $i => $chunk) {
            $num = $i + 1;
            $context .= "---\n**Quelle {$num}** ({$chunk['source']}, Relevanz: {$chunk['score']}):\n{$chunk['text']}\n";
        }
        return $context;
    }

    public function ingestText(int $webappId, string $title, string $text): int
    {
        $this->ensureCollection($webappId);
        $this->checkDuplicate($webappId, $text);
        $hash = hash('sha256', $text);
        $sourceId = $this->db->insert("INSERT INTO knowledge_sources (webapp_id, source_type, title, raw_text, content_hash, status) VALUES (?, 'text', ?, ?, ?, 'processing')", [$webappId, $title, $text, $hash]);
        $this->processSource($webappId, $sourceId, $text);
        return $sourceId;
    }

    public function ingestPdf(int $webappId, string $title, string $filePath): int
    {
        $this->ensureCollection($webappId);
        $text = $this->extractTextFromPdf($filePath);
        if (empty(trim($text))) throw new \RuntimeException("PDF enthaelt keinen extrahierbaren Text.");
        $this->checkDuplicate($webappId, $text);
        $hash = hash('sha256', $text);
        $sourceId = $this->db->insert("INSERT INTO knowledge_sources (webapp_id, source_type, title, file_path, file_size, raw_text, content_hash, status) VALUES (?, 'pdf', ?, ?, ?, ?, ?, 'processing')", [$webappId, $title, $filePath, filesize($filePath) ?: 0, $text, $hash]);
        $this->processSource($webappId, $sourceId, $text);
        return $sourceId;
    }

    public function ingestYouTube(int $webappId, string $youtubeUrl, string $title = ''): int
    {
        $this->ensureCollection($webappId);
        $hash = hash('sha256', $youtubeUrl);
        if ($this->db->queryOne("SELECT id FROM knowledge_sources WHERE webapp_id = ? AND content_hash = ? AND status = 'active'", [$webappId, $hash])) throw new \RuntimeException("Dieses Video wurde bereits importiert.");
        $sourceId = $this->db->insert("INSERT INTO knowledge_sources (webapp_id, source_type, title, source_url, content_hash, status) VALUES (?, ?, ?, ?, ?, 'processing')", [$webappId, 'youtube_video', $title ?: 'YouTube Video', $youtubeUrl, $hash]);
        $this->processYouTubeWithGemini($webappId, $sourceId, $youtubeUrl);
        return $sourceId;
    }

    /**
     * URL importieren — erkennt eingebettete Videos und transkribiert sie.
     */
    public function ingestUrl(int $webappId, string $url, string $title = ''): int
    {
        $this->ensureCollection($webappId);
        $hash = hash('sha256', $url);
        if ($this->db->queryOne("SELECT id FROM knowledge_sources WHERE webapp_id = ? AND content_hash = ? AND status = 'active'", [$webappId, $hash])) {
            throw new \RuntimeException("Diese URL wurde bereits importiert.");
        }
        $rawHtml = $this->fetchRawHtml($url);
        if (empty($rawHtml)) throw new \RuntimeException("Seite konnte nicht geladen werden.");
        $pageText = $this->extractTextFromHtml($rawHtml);
        $videoExtractor = new VideoExtractorService();
        $detectedVideos = $videoExtractor->detectVideos($rawHtml, $url);
        $videoTranscripts = [];
        $videoCount = 0;
        foreach ($detectedVideos as $video) {
            if ($videoCount >= 3) break;
            try {
                $transcript = $videoExtractor->extractTranscript($video['url'], $video['platform'], $webappId);
                if (!empty(trim($transcript))) {
                    $videoTranscripts[] = "--- Video-Transkript ({$video['platform']}): ---\n{$transcript}";
                    $videoCount++;
                }
            } catch (\Exception $e) {
                error_log("RagService: Video-Transkription fehlgeschlagen ({$video['url']}): {$e->getMessage()}");
            }
        }
        $combinedText = trim($pageText);
        if (!empty($videoTranscripts)) {
            $combinedText .= "\n\n" . implode("\n\n", $videoTranscripts);
        }
        if (empty(trim($combinedText))) {
            throw new \RuntimeException("Kein verwertbarer Inhalt auf der Seite gefunden.");
        }
        $autoTitle = $title ?: $this->extractPageTitle($rawHtml, $url);
        if (!empty($videoTranscripts)) {
            $autoTitle .= " (+{$videoCount} Video" . ($videoCount > 1 ? 's' : '') . ")";
        }
        $sourceId = $this->db->insert(
            "INSERT INTO knowledge_sources (webapp_id, source_type, title, source_url, raw_text, content_hash, status) VALUES (?, 'url', ?, ?, ?, ?, 'processing')",
            [$webappId, $autoTitle, $url, $combinedText, $hash]
        );
        $this->processSource($webappId, $sourceId, $combinedText);
        return $sourceId;
    }

    public function getSources(int $webappId, string $status = ''): array
    {
        $sql = "SELECT id, source_type, title, source_url, status, error_message, chunks_count, tokens_total, processing_time_ms, created_at, updated_at FROM knowledge_sources WHERE webapp_id = ?";
        $params = [$webappId];
        if ($status) { $sql .= " AND status = ?"; $params[] = $status; }
        return $this->db->query($sql . " ORDER BY created_at DESC", $params);
    }

    public function getSource(int $webappId, int $sourceId): ?object
    {
        return $this->db->queryOne("SELECT * FROM knowledge_sources WHERE webapp_id = ? AND id = ?", [$webappId, $sourceId]);
    }

    public function deleteSource(int $webappId, int $sourceId): bool
    {
        $this->deleteSourceChunks($webappId, $sourceId);
        $this->db->execute("DELETE FROM knowledge_sources WHERE webapp_id = ? AND id = ?", [$webappId, $sourceId]);
        return true;
    }

    public function reindexSource(int $webappId, int $sourceId): bool
    {
        $source = $this->getSource($webappId, $sourceId);
        if (!$source || empty($source->raw_text)) return false;
        $this->ensureCollection($webappId); // Collection neu erstellen falls nach Cluster-Update weg
        $this->deleteSourceChunks($webappId, $sourceId);
        $this->db->execute("UPDATE knowledge_sources SET status = 'processing', chunks_count = 0, error_message = NULL WHERE id = ?", [$sourceId]);
        $this->processSource($webappId, $sourceId, $source->raw_text);
        return true;
    }

    public function getStats(int $webappId): array
    {
        $totals = $this->db->queryOne("SELECT COUNT(*) as total, SUM(chunks_count) as chunks, SUM(tokens_total) as tokens FROM knowledge_sources WHERE webapp_id = ? AND status = 'active'", [$webappId]);
        $byType = $this->db->query("SELECT source_type, COUNT(*) as count FROM knowledge_sources WHERE webapp_id = ? AND status = 'active' GROUP BY source_type", [$webappId]);
        $pending = $this->db->queryOne("SELECT COUNT(*) as count FROM knowledge_sources WHERE webapp_id = ? AND status IN ('pending','processing')", [$webappId]);
        $errors = $this->db->queryOne("SELECT COUNT(*) as count FROM knowledge_sources WHERE webapp_id = ? AND status = 'error'", [$webappId]);
        $qdrantInfo = null;
        try { $qdrantInfo = $this->qdrant->getCollectionInfo($webappId); } catch (\Exception $e) {}
        return [
            'total_sources' => (int)($totals->total ?? 0), 'total_chunks' => (int)($totals->chunks ?? 0),
            'total_tokens' => (int)($totals->tokens ?? 0), 'sources_by_type' => $byType,
            'pending_count' => (int)($pending->count ?? 0), 'error_count' => (int)($errors->count ?? 0),
            'qdrant_points' => $qdrantInfo['points_count'] ?? 0, 'qdrant_status' => $qdrantInfo ? 'connected' : 'unavailable',
        ];
    }

    public function getRagSettings(int $webappId): ?object
    {
        return $this->db->queryOne("SELECT * FROM webapp_rag_settings WHERE webapp_id = ?", [$webappId]);
    }

    public function updateRagSettings(int $webappId, array $data): bool
    {
        $allowed = ['rag_enabled', 'top_k', 'similarity_threshold', 'chunk_size', 'chunk_overlap', 'max_sources'];
        $sets = []; $params = [];
        foreach ($data as $key => $value) { if (in_array($key, $allowed)) { $sets[] = "{$key} = ?"; $params[] = $value; } }
        if (empty($sets)) return false;
        $params[] = $webappId;
        $this->db->execute("UPDATE webapp_rag_settings SET " . implode(', ', $sets) . " WHERE webapp_id = ?", $params);
        return true;
    }

    private function processSource(int $webappId, int $sourceId, string $text): void
    {
        $startTime = microtime(true);
        try {
            $settings = $this->getRagSettings($webappId);
            $chunks = $this->smartChunk($text, (int)($settings->chunk_size ?? 500), (int)($settings->chunk_overlap ?? 50));
            if (empty($chunks)) { $this->db->execute("UPDATE knowledge_sources SET status = 'error', error_message = 'Kein verwertbarer Inhalt' WHERE id = ?", [$sourceId]); return; }
            $vectors = $this->embedding->embedBatch($chunks, $webappId);
            if (count(array_filter($vectors, fn($v) => !empty($v))) === 0) throw new \RuntimeException("Embedding fehlgeschlagen");
            $source = $this->db->queryOne("SELECT title, source_type FROM knowledge_sources WHERE id = ?", [$sourceId]);
            $qdrantPoints = []; $totalTokens = 0;
            foreach ($chunks as $i => $chunkText) {
                if (empty($vectors[$i])) continue;
                $pointId = $this->generateUuid(); $tokens = $this->embedding->estimateTokens($chunkText); $totalTokens += $tokens;
                $this->db->insert("INSERT INTO knowledge_chunks (webapp_id, source_id, chunk_text, chunk_index, tokens, qdrant_point_id, embedded, meta_type) VALUES (?, ?, ?, ?, ?, ?, 1, 'knowledge')", [$webappId, $sourceId, $chunkText, $i, $tokens, $pointId]);
                $qdrantPoints[] = ['id' => $pointId, 'vector' => $vectors[$i], 'payload' => ['text' => $chunkText, 'source_id' => $sourceId, 'source_title' => $source->title ?? '', 'source_type' => $source->source_type ?? 'text', 'chunk_index' => $i, 'webapp_id' => $webappId]];
            }
            foreach (array_chunk($qdrantPoints, 100) as $batch) { if (!$this->qdrant->upsertPoints($webappId, $batch)) throw new \RuntimeException("Qdrant upsert fehlgeschlagen"); }
            $this->db->execute("UPDATE knowledge_sources SET status = 'active', chunks_count = ?, tokens_total = ?, processing_time_ms = ?, error_message = NULL, updated_at = NOW() WHERE id = ?", [count($qdrantPoints), $totalTokens, (int)((microtime(true) - $startTime) * 1000), $sourceId]);
        } catch (\Exception $e) {
            $this->db->execute("UPDATE knowledge_sources SET status = 'error', error_message = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 1000), $sourceId]);
            error_log("RagService processSource Error (#{$sourceId}): " . $e->getMessage());
        }
    }

    /**
     * YouTube via GeminiYouTubeHelper (mit Model-Fallback)
     */
    private function processYouTubeWithGemini(int $webappId, int $sourceId, string $url): void
    {
        try {
            $text = GeminiYouTubeHelper::transcribe($url, $webappId);

            // Titel aus erstem Absatz ableiten
            $source = $this->db->queryOne("SELECT title FROM knowledge_sources WHERE id = ?", [$sourceId]);
            if ($source && $source->title === 'YouTube Video') {
                $this->db->execute("UPDATE knowledge_sources SET title = ? WHERE id = ?", [mb_substr(strtok($text, "\n"), 0, 200), $sourceId]);
            }

            $this->db->execute("UPDATE knowledge_sources SET raw_text = ? WHERE id = ?", [$text, $sourceId]);
            $this->processSource($webappId, $sourceId, $text);
        } catch (\Exception $e) {
            $this->db->execute("UPDATE knowledge_sources SET status = 'error', error_message = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 1000), $sourceId]);
            error_log("RagService YouTube Error (#{$sourceId}): " . $e->getMessage());
        }
    }

    private function smartChunk(string $text, int $target = 500, int $overlap = 50): array
    {
        $paragraphs = preg_split('/\n{2,}/', trim($text));
        $chunks = []; $cur = ''; $curT = 0;
        foreach ($paragraphs as $para) {
            $para = trim($para); if (empty($para)) continue;
            $pT = $this->embedding->estimateTokens($para);
            if ($pT > $target) {
                if (!empty($cur)) { $chunks[] = trim($cur); $cur = ''; $curT = 0; }
                foreach (preg_split('/(?<=[.!?])\s+/', $para) as $s) {
                    $sT = $this->embedding->estimateTokens($s);
                    if ($curT + $sT > $target && !empty($cur)) {
                        $chunks[] = trim($cur);
                        $w = explode(' ', $cur); $cur = implode(' ', array_slice($w, -min($overlap, count($w)))) . ' ' . $s;
                        $curT = $this->embedding->estimateTokens($cur);
                    } else { $cur .= ' ' . $s; $curT += $sT; }
                }
                continue;
            }
            if ($curT + $pT > $target && !empty($cur)) { $chunks[] = trim($cur); $cur = $para; $curT = $pT; }
            else { $cur .= "\n\n" . $para; $curT += $pT; }
        }
        if (!empty(trim($cur))) $chunks[] = trim($cur);
        return array_values(array_filter($chunks, fn($c) => $this->embedding->estimateTokens($c) >= 30));
    }

    private function extractTextFromPdf(string $fp): string
    {
        if (!file_exists($fp)) throw new \RuntimeException("PDF nicht gefunden");
        return shell_exec("pdftotext -enc UTF-8 " . escapeshellarg($fp) . " - 2>&1") ?: '';
    }

    private function fetchRawHtml(string $url): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        ]);
        $html = curl_exec($ch);
        curl_close($ch);
        return $html ?: '';
    }

    private function extractTextFromHtml(string $html): string
    {
        if (empty($html)) return '';
        $html = preg_replace(['/<script[^>]*>.*?<\/script>/si', '/<style[^>]*>.*?<\/style>/si', '/<nav[^>]*>.*?<\/nav>/si', '/<footer[^>]*>.*?<\/footer>/si'], '', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        return trim(preg_replace('/\n{3,}/', "\n\n", preg_replace('/[ \t]+/', ' ', $text)));
    }

    private function extractPageTitle(string $htmlOrText, string $url): string
    {
        if (preg_match('/<title[^>]*>([^<]+)<\/title>/i', $htmlOrText, $m)) {
            $title = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
            if (mb_strlen($title) >= 5 && mb_strlen($title) <= 200) return $title;
        }
        $fl = strtok(trim(strip_tags($htmlOrText)), "\n");
        return (mb_strlen($fl) > 10 && mb_strlen($fl) < 200) ? $fl : (parse_url($url, PHP_URL_HOST) ?: $url);
    }

    private function ensureCollection(int $webappId): void
    {
        $s = $this->getRagSettings($webappId);
        if (!$s) { $this->db->insert("INSERT INTO webapp_rag_settings (webapp_id, qdrant_collection) VALUES (?, ?)", [$webappId, $this->qdrant->getCollectionName($webappId)]); $this->qdrant->createCollection($webappId); return; }
        if (!$this->qdrant->collectionExists($webappId)) $this->qdrant->createCollection($webappId, (int)($s->embedding_dims ?? 1536));
    }

    private function checkDuplicate(int $webappId, string $text): void
    {
        if ($this->db->queryOne("SELECT id FROM knowledge_sources WHERE webapp_id = ? AND content_hash = ? AND status = 'active'", [$webappId, hash('sha256', $text)])) throw new \RuntimeException("Inhalt bereits importiert.");
    }

    private function deleteSourceChunks(int $webappId, int $sourceId): void
    {
        $ids = array_filter(array_map(fn($c) => $c->qdrant_point_id, $this->db->query("SELECT qdrant_point_id FROM knowledge_chunks WHERE webapp_id = ? AND source_id = ? AND qdrant_point_id IS NOT NULL", [$webappId, $sourceId])));
        if (!empty($ids)) $this->qdrant->deletePoints($webappId, $ids);
        $this->db->execute("DELETE FROM knowledge_chunks WHERE webapp_id = ? AND source_id = ?", [$webappId, $sourceId]);
    }

    private function generateUuid(): string
    {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0x0fff)|0x4000, mt_rand(0,0x3fff)|0x8000, mt_rand(0,0xffff), mt_rand(0,0xffff), mt_rand(0,0xffff));
    }
}
