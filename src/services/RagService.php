<?php
/**
 * glulando.de — RAG Service
 * Orchestriert: Quellen-Ingestion, Chunking, Embedding, Retrieval.
 * 
 * Abhängigkeiten: QdrantService, EmbeddingService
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

    // ═══════════════════════════════════════════════════════════
    // RETRIEVAL — Wissen für Agent-Antwort finden
    // ═══════════════════════════════════════════════════════════

    /**
     * Findet relevante Chunks für eine User-Frage.
     * Wird vom AiController VOR dem LLM-Call aufgerufen.
     */
    public function retrieve(int $webappId, string $query): array
    {
        $settings = $this->getRagSettings($webappId);
        if (!$settings || !$settings->rag_enabled) {
            return [];
        }

        // 1. Query embedden
        $queryVector = $this->embedding->embed($query);
        if (empty($queryVector)) return [];

        // 2. Qdrant durchsuchen
        $results = $this->qdrant->search(
            $webappId,
            $queryVector,
            (int)($settings->top_k ?? 5),
            (float)($settings->similarity_threshold ?? 0.70)
        );

        if (empty($results)) return [];

        // 3. Ergebnisse aufbereiten
        $chunks = [];
        foreach ($results as $result) {
            $chunks[] = [
                'text'   => $result['payload']['text'] ?? '',
                'source' => $result['payload']['source_title'] ?? 'Unbekannt',
                'type'   => $result['payload']['source_type'] ?? 'text',
                'score'  => round($result['score'], 3),
            ];
        }

        return $chunks;
    }

    /**
     * Baut den RAG-Kontext-Block für den System-Prompt.
     */
    public function buildContextBlock(array $chunks): string
    {
        if (empty($chunks)) return '';

        $context = "\n\n## Dein Expertenwissen (aus der Wissensdatenbank):\n";
        $context .= "Nutze die folgenden Informationen um die Frage des Users zu beantworten. ";
        $context .= "Antworte basierend auf diesem Wissen. Wenn die Informationen nicht ausreichen, sage es ehrlich.\n\n";

        foreach ($chunks as $i => $chunk) {
            $num = $i + 1;
            $context .= "---\n";
            $context .= "**Quelle {$num}** ({$chunk['source']}, Relevanz: {$chunk['score']}):\n";
            $context .= $chunk['text'] . "\n";
        }

        return $context;
    }

    // ═══════════════════════════════════════════════════════════
    // INGESTION — Neue Quellen verarbeiten
    // ═══════════════════════════════════════════════════════════

    /**
     * Text-Quelle verarbeiten (direkte Texteingabe)
     */
    public function ingestText(int $webappId, string $title, string $text): int
    {
        $this->ensureCollection($webappId);
        $this->checkDuplicate($webappId, $text);

        $hash = hash('sha256', $text);
        $sourceId = $this->db->insert(
            "INSERT INTO knowledge_sources (webapp_id, source_type, title, raw_text, content_hash, status)
             VALUES (?, 'text', ?, ?, ?, 'processing')",
            [$webappId, $title, $text, $hash]
        );

        $this->processSource($webappId, $sourceId, $text);
        return $sourceId;
    }

    /**
     * PDF verarbeiten
     */
    public function ingestPdf(int $webappId, string $title, string $filePath): int
    {
        $this->ensureCollection($webappId);

        $text = $this->extractTextFromPdf($filePath);
        if (empty(trim($text))) {
            throw new \RuntimeException("PDF enthält keinen extrahierbaren Text.");
        }

        $this->checkDuplicate($webappId, $text);

        $hash = hash('sha256', $text);
        $fileSize = filesize($filePath) ?: 0;

        $sourceId = $this->db->insert(
            "INSERT INTO knowledge_sources (webapp_id, source_type, title, file_path, file_size, raw_text, content_hash, status)
             VALUES (?, 'pdf', ?, ?, ?, ?, ?, 'processing')",
            [$webappId, $title, $filePath, $fileSize, $text, $hash]
        );

        $this->processSource($webappId, $sourceId, $text);
        return $sourceId;
    }

    /**
     * YouTube-Video via Gemini verarbeiten
     */
    public function ingestYouTube(int $webappId, string $youtubeUrl, string $title = ''): int
    {
        $this->ensureCollection($webappId);

        // URL-Hash Duplikat-Check
        $hash = hash('sha256', $youtubeUrl);
        $existing = $this->db->queryOne(
            "SELECT id FROM knowledge_sources WHERE webapp_id = ? AND content_hash = ? AND status = 'active'",
            [$webappId, $hash]
        );
        if ($existing) {
            throw new \RuntimeException("Dieses Video wurde bereits importiert.");
        }

        $sourceId = $this->db->insert(
            "INSERT INTO knowledge_sources (webapp_id, source_type, title, source_url, content_hash, status)
             VALUES (?, 'youtube_video', ?, ?, ?, 'processing')",
            [$webappId, $title ?: 'YouTube Video', $youtubeUrl, $hash]
        );

        $this->processYouTubeWithGemini($webappId, $sourceId, $youtubeUrl);
        return $sourceId;
    }

    /**
     * URL-Inhalt importieren (Website/Blog)
     */
    public function ingestUrl(int $webappId, string $url, string $title = ''): int
    {
        $this->ensureCollection($webappId);

        $hash = hash('sha256', $url);
        $existing = $this->db->queryOne(
            "SELECT id FROM knowledge_sources WHERE webapp_id = ? AND content_hash = ? AND status = 'active'",
            [$webappId, $hash]
        );
        if ($existing) {
            throw new \RuntimeException("Diese URL wurde bereits importiert.");
        }

        // Website-Text extrahieren
        $text = $this->extractTextFromUrl($url);
        if (empty(trim($text))) {
            throw new \RuntimeException("Kein verwertbarer Text auf der Seite gefunden.");
        }

        $sourceId = $this->db->insert(
            "INSERT INTO knowledge_sources (webapp_id, source_type, title, source_url, raw_text, content_hash, status)
             VALUES (?, 'url', ?, ?, ?, ?, 'processing')",
            [$webappId, $title ?: $this->extractPageTitle($text, $url), $url, $text, $hash]
        );

        $this->processSource($webappId, $sourceId, $text);
        return $sourceId;
    }

    // ═══════════════════════════════════════════════════════════
    // VERWALTUNG
    // ═══════════════════════════════════════════════════════════

    /**
     * Alle Quellen einer WebApp auflisten
     */
    public function getSources(int $webappId, string $status = ''): array
    {
        $sql = "SELECT id, source_type, title, source_url, status, error_message, 
                       chunks_count, tokens_total, processing_time_ms, created_at, updated_at
                FROM knowledge_sources WHERE webapp_id = ?";
        $params = [$webappId];

        if ($status) {
            $sql .= " AND status = ?";
            $params[] = $status;
        }

        $sql .= " ORDER BY created_at DESC";
        return $this->db->query($sql, $params);
    }

    /**
     * Einzelne Quelle laden
     */
    public function getSource(int $webappId, int $sourceId): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM knowledge_sources WHERE webapp_id = ? AND id = ?",
            [$webappId, $sourceId]
        );
    }

    /**
     * Quelle löschen (MySQL + Qdrant)
     */
    public function deleteSource(int $webappId, int $sourceId): bool
    {
        $this->deleteSourceChunks($webappId, $sourceId);
        $this->db->execute(
            "DELETE FROM knowledge_sources WHERE webapp_id = ? AND id = ?",
            [$webappId, $sourceId]
        );
        return true;
    }

    /**
     * Quelle neu indexieren
     */
    public function reindexSource(int $webappId, int $sourceId): bool
    {
        $source = $this->getSource($webappId, $sourceId);
        if (!$source || empty($source->raw_text)) return false;

        $this->deleteSourceChunks($webappId, $sourceId);
        $this->db->execute(
            "UPDATE knowledge_sources SET status = 'processing', chunks_count = 0 WHERE id = ?",
            [$sourceId]
        );

        $this->processSource($webappId, $sourceId, $source->raw_text);
        return true;
    }

    /**
     * Statistiken für Admin-Dashboard
     */
    public function getStats(int $webappId): array
    {
        $totals = $this->db->queryOne(
            "SELECT COUNT(*) as total, 
                    SUM(chunks_count) as chunks, 
                    SUM(tokens_total) as tokens
             FROM knowledge_sources WHERE webapp_id = ? AND status = 'active'",
            [$webappId]
        );

        $byType = $this->db->query(
            "SELECT source_type, COUNT(*) as count 
             FROM knowledge_sources
             WHERE webapp_id = ? AND status = 'active' 
             GROUP BY source_type",
            [$webappId]
        );

        $pending = $this->db->queryOne(
            "SELECT COUNT(*) as count FROM knowledge_sources 
             WHERE webapp_id = ? AND status IN ('pending','processing')",
            [$webappId]
        );

        $errors = $this->db->queryOne(
            "SELECT COUNT(*) as count FROM knowledge_sources 
             WHERE webapp_id = ? AND status = 'error'",
            [$webappId]
        );

        // Qdrant Cloud Status
        $qdrantInfo = null;
        try {
            $qdrantInfo = $this->qdrant->getCollectionInfo($webappId);
        } catch (\Exception $e) {
            // Qdrant nicht erreichbar
        }

        return [
            'total_sources'    => (int)($totals->total ?? 0),
            'total_chunks'     => (int)($totals->chunks ?? 0),
            'total_tokens'     => (int)($totals->tokens ?? 0),
            'sources_by_type'  => $byType,
            'pending_count'    => (int)($pending->count ?? 0),
            'error_count'      => (int)($errors->count ?? 0),
            'qdrant_points'    => $qdrantInfo['points_count'] ?? 0,
            'qdrant_status'    => $qdrantInfo ? 'connected' : 'unavailable',
        ];
    }

    /**
     * RAG-Settings lesen
     */
    public function getRagSettings(int $webappId): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM webapp_rag_settings WHERE webapp_id = ?",
            [$webappId]
        );
    }

    /**
     * RAG-Settings aktualisieren
     */
    public function updateRagSettings(int $webappId, array $data): bool
    {
        $allowed = ['rag_enabled', 'top_k', 'similarity_threshold', 'chunk_size', 'chunk_overlap', 'max_sources'];
        $sets = [];
        $params = [];

        foreach ($data as $key => $value) {
            if (in_array($key, $allowed)) {
                $sets[] = "{$key} = ?";
                $params[] = $value;
            }
        }

        if (empty($sets)) return false;

        $params[] = $webappId;
        $this->db->execute(
            "UPDATE webapp_rag_settings SET " . implode(', ', $sets) . " WHERE webapp_id = ?",
            $params
        );
        return true;
    }

    // ═══════════════════════════════════════════════════════════
    // CHUNKING + EMBEDDING PIPELINE
    // ═══════════════════════════════════════════════════════════

    private function processSource(int $webappId, int $sourceId, string $text): void
    {
        $startTime = microtime(true);

        try {
            $settings = $this->getRagSettings($webappId);
            $chunkSize = (int)($settings->chunk_size ?? 500);
            $overlap = (int)($settings->chunk_overlap ?? 50);

            // 1. Smart Chunking
            $chunks = $this->smartChunk($text, $chunkSize, $overlap);

            if (empty($chunks)) {
                $this->db->execute(
                    "UPDATE knowledge_sources SET status = 'error', error_message = 'Kein verwertbarer Inhalt nach Chunking' WHERE id = ?",
                    [$sourceId]
                );
                return;
            }

            // 2. Batch-Embedding
            $vectors = $this->embedding->embedBatch($chunks);

            $validCount = count(array_filter($vectors, fn($v) => !empty($v)));
            if ($validCount === 0) {
                throw new \RuntimeException("Embedding komplett fehlgeschlagen");
            }

            // 3. Source-Metadaten
            $source = $this->db->queryOne(
                "SELECT title, source_type FROM knowledge_sources WHERE id = ?",
                [$sourceId]
            );

            // 4. In Qdrant + MySQL speichern
            $qdrantPoints = [];
            $totalTokens = 0;

            foreach ($chunks as $i => $chunkText) {
                if (empty($vectors[$i])) continue;

                $pointId = $this->generateUuid();
                $tokens = $this->embedding->estimateTokens($chunkText);
                $totalTokens += $tokens;

                $this->db->insert(
                    "INSERT INTO knowledge_chunks (webapp_id, source_id, chunk_text, chunk_index, tokens, qdrant_point_id, embedded, meta_type)
                     VALUES (?, ?, ?, ?, ?, ?, 1, 'knowledge')",
                    [$webappId, $sourceId, $chunkText, $i, $tokens, $pointId]
                );

                $qdrantPoints[] = [
                    'id'      => $pointId,
                    'vector'  => $vectors[$i],
                    'payload' => [
                        'text'         => $chunkText,
                        'source_id'    => $sourceId,
                        'source_title' => $source->title ?? '',
                        'source_type'  => $source->source_type ?? 'text',
                        'chunk_index'  => $i,
                        'webapp_id'    => $webappId,
                    ],
                ];
            }

            // Batch-Upload zu Qdrant (max 100 pro Request)
            foreach (array_chunk($qdrantPoints, 100) as $batch) {
                $success = $this->qdrant->upsertPoints($webappId, $batch);
                if (!$success) {
                    throw new \RuntimeException("Qdrant upsert fehlgeschlagen");
                }
            }

            // 5. Source als aktiv markieren
            $processingTime = (int)((microtime(true) - $startTime) * 1000);
            $this->db->execute(
                "UPDATE knowledge_sources SET status = 'active', chunks_count = ?, tokens_total = ?, processing_time_ms = ?, updated_at = NOW() WHERE id = ?",
                [count($qdrantPoints), $totalTokens, $processingTime, $sourceId]
            );

        } catch (\Exception $e) {
            $this->db->execute(
                "UPDATE knowledge_sources SET status = 'error', error_message = ? WHERE id = ?",
                [mb_substr($e->getMessage(), 0, 1000), $sourceId]
            );
            error_log("RagService processSource Error (source #{$sourceId}): " . $e->getMessage());
        }
    }

    /**
     * YouTube via Gemini verarbeiten
     */
    private function processYouTubeWithGemini(int $webappId, int $sourceId, string $url): void
    {
        try {
            $geminiKey = getenv('GEMINI_API_KEY');
            if (!$geminiKey) throw new \RuntimeException('GEMINI_API_KEY fehlt in .env');

            $apiUrl = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$geminiKey}";

            $payload = [
                'contents' => [[
                    'parts' => [
                        ['text' => "Analysiere dieses YouTube-Video und erstelle ein vollständiges, detailliertes Transkript auf Deutsch. "
                            . "Extrahiere ALLES Gesprochene. Strukturiere es in klare Absätze mit Zwischenüberschriften. "
                            . "Keine Zusammenfassung — den KOMPLETTEN Inhalt. "
                            . "Am Ende: Liste die 5 wichtigsten Kernaussagen als Bullet Points.\n\n{$url}"],
                    ],
                ]],
                'generationConfig' => [
                    'temperature'     => 0.1,
                    'maxOutputTokens' => 8192,
                ],
            ];

            $ch = curl_init($apiUrl);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode($payload),
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 120,
            ]);

            $result = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($error) throw new \RuntimeException("Gemini cURL Error: {$error}");
            if ($httpCode >= 400) throw new \RuntimeException("Gemini HTTP {$httpCode}");

            $data = json_decode($result, true);
            $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';

            if (empty(trim($text))) {
                throw new \RuntimeException('Gemini konnte das Video nicht verarbeiten. Prüfe ob die URL korrekt ist.');
            }

            // Titel aktualisieren wenn Platzhalter
            $source = $this->db->queryOne("SELECT title FROM knowledge_sources WHERE id = ?", [$sourceId]);
            if ($source && $source->title === 'YouTube Video') {
                $autoTitle = mb_substr(strtok($text, "\n"), 0, 200);
                $this->db->execute("UPDATE knowledge_sources SET title = ? WHERE id = ?", [$autoTitle, $sourceId]);
            }

            // Raw-Text speichern
            $this->db->execute("UPDATE knowledge_sources SET raw_text = ? WHERE id = ?", [$text, $sourceId]);

            // Chunking + Embedding
            $this->processSource($webappId, $sourceId, $text);

        } catch (\Exception $e) {
            $this->db->execute(
                "UPDATE knowledge_sources SET status = 'error', error_message = ? WHERE id = ?",
                [mb_substr($e->getMessage(), 0, 1000), $sourceId]
            );
            error_log("RagService YouTube Error (source #{$sourceId}): " . $e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    // SMART CHUNKING
    // ═══════════════════════════════════════════════════════════

    private function smartChunk(string $text, int $targetTokens = 500, int $overlapTokens = 50): array
    {
        $paragraphs = preg_split('/\n{2,}/', trim($text));
        $chunks = [];
        $currentChunk = '';
        $currentTokens = 0;

        foreach ($paragraphs as $para) {
            $para = trim($para);
            if (empty($para)) continue;

            $paraTokens = $this->embedding->estimateTokens($para);

            // Einzelner Absatz zu groß → nach Sätzen splitten
            if ($paraTokens > $targetTokens) {
                if (!empty($currentChunk)) {
                    $chunks[] = trim($currentChunk);
                    $currentChunk = '';
                    $currentTokens = 0;
                }

                $sentences = preg_split('/(?<=[.!?])\s+/', $para);
                foreach ($sentences as $sentence) {
                    $sentTokens = $this->embedding->estimateTokens($sentence);
                    if ($currentTokens + $sentTokens > $targetTokens && !empty($currentChunk)) {
                        $chunks[] = trim($currentChunk);
                        $words = explode(' ', $currentChunk);
                        $overlapWords = array_slice($words, -min($overlapTokens, count($words)));
                        $currentChunk = implode(' ', $overlapWords) . ' ' . $sentence;
                        $currentTokens = $this->embedding->estimateTokens($currentChunk);
                    } else {
                        $currentChunk .= ' ' . $sentence;
                        $currentTokens += $sentTokens;
                    }
                }
                continue;
            }

            if ($currentTokens + $paraTokens > $targetTokens && !empty($currentChunk)) {
                $chunks[] = trim($currentChunk);
                $currentChunk = $para;
                $currentTokens = $paraTokens;
            } else {
                $currentChunk .= "\n\n" . $para;
                $currentTokens += $paraTokens;
            }
        }

        if (!empty(trim($currentChunk))) {
            $chunks[] = trim($currentChunk);
        }

        // Qualitäts-Filter: zu kurze Chunks raus
        return array_values(array_filter($chunks, fn($c) => $this->embedding->estimateTokens($c) >= 30));
    }

    // ═══════════════════════════════════════════════════════════
    // HELPER
    // ═══════════════════════════════════════════════════════════

    private function extractTextFromPdf(string $filePath): string
    {
        if (!file_exists($filePath)) {
            throw new \RuntimeException("PDF-Datei nicht gefunden: {$filePath}");
        }
        $output = shell_exec("pdftotext -enc UTF-8 " . escapeshellarg($filePath) . " - 2>&1");
        return $output ?: '';
    }

    private function extractTextFromUrl(string $url): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; GlulandoBot/1.0)',
        ]);
        $html = curl_exec($ch);
        curl_close($ch);

        if (!$html) return '';

        // HTML-Tags entfernen, Script/Style raus
        $html = preg_replace('/<script[^>]*>.*?<\/script>/si', '', $html);
        $html = preg_replace('/<style[^>]*>.*?<\/style>/si', '', $html);
        $html = preg_replace('/<nav[^>]*>.*?<\/nav>/si', '', $html);
        $html = preg_replace('/<footer[^>]*>.*?<\/footer>/si', '', $html);
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    private function extractPageTitle(string $text, string $fallbackUrl): string
    {
        $firstLine = strtok(trim($text), "\n");
        if (mb_strlen($firstLine) > 10 && mb_strlen($firstLine) < 200) {
            return $firstLine;
        }
        return parse_url($fallbackUrl, PHP_URL_HOST) ?: $fallbackUrl;
    }

    private function ensureCollection(int $webappId): void
    {
        $settings = $this->getRagSettings($webappId);

        if (!$settings) {
            $collectionName = $this->qdrant->getCollectionName($webappId);
            $this->db->insert(
                "INSERT INTO webapp_rag_settings (webapp_id, qdrant_collection) VALUES (?, ?)",
                [$webappId, $collectionName]
            );
            $this->qdrant->createCollection($webappId);
            return;
        }

        if (!$this->qdrant->collectionExists($webappId)) {
            $this->qdrant->createCollection($webappId, (int)($settings->embedding_dims ?? 1536));
        }
    }

    private function checkDuplicate(int $webappId, string $text): void
    {
        $hash = hash('sha256', $text);
        $existing = $this->db->queryOne(
            "SELECT id FROM knowledge_sources WHERE webapp_id = ? AND content_hash = ? AND status = 'active'",
            [$webappId, $hash]
        );
        if ($existing) {
            throw new \RuntimeException("Dieser Inhalt wurde bereits importiert.");
        }
    }

    private function deleteSourceChunks(int $webappId, int $sourceId): void
    {
        $chunks = $this->db->query(
            "SELECT qdrant_point_id FROM knowledge_chunks WHERE webapp_id = ? AND source_id = ? AND qdrant_point_id IS NOT NULL",
            [$webappId, $sourceId]
        );
        $ids = array_filter(array_map(fn($c) => $c->qdrant_point_id, $chunks));
        if (!empty($ids)) {
            $this->qdrant->deletePoints($webappId, $ids);
        }
        $this->db->execute(
            "DELETE FROM knowledge_chunks WHERE webapp_id = ? AND source_id = ?",
            [$webappId, $sourceId]
        );
    }

    private function generateUuid(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }
}
