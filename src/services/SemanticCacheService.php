<?php
/**
 * glulando.de — Semantic Cache Service v1.0
 * Cached KI-Antworten basierend auf Frage-Aehnlichkeit.
 * Gleiche Frage verschiedener Members = 0 API-Kosten.
 * Nutzt MD5-Hash des normalisierten Texts + optionales Embedding.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SemanticCacheService
{
    private Database $db;

    private const DEFAULT_TTL_HOURS = 48;
    private const MIN_QUESTION_LENGTH = 15;
    private const MAX_CACHE_PER_WEBAPP = 500;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Cache-Lookup: Gibt gecachte Antwort zurueck wenn vorhanden.
     * @return array|null {answer, model, tokens_saved, cache_id}
     */
    public function lookup(int $webappId, string $question): ?array
    {
        $normalized = $this->normalize($question);
        if (mb_strlen($normalized) < self::MIN_QUESTION_LENGTH) return null;

        $hash = $this->hash($normalized, $webappId);

        $row = $this->db->queryOne(
            "SELECT id, answer_text, model_used, tokens_saved
             FROM bubble_semantic_cache
             WHERE webapp_id = ? AND embedding_hash = ? AND expires_at > NOW()
             ORDER BY hit_count DESC LIMIT 1",
            [$webappId, $hash]
        );

        if (!$row) return null;

        // Hit-Count erhoehen
        $this->db->execute(
            "UPDATE bubble_semantic_cache SET hit_count = hit_count + 1 WHERE id = ?",
            [$row->id]
        );

        return [
            'answer'       => $row->answer_text,
            'model'        => $row->model_used,
            'tokens_saved' => (int) $row->tokens_saved,
            'cache_id'     => (int) $row->id,
            'cached'       => true,
        ];
    }

    /**
     * Antwort in Cache speichern.
     */
    public function store(int $webappId, string $question, string $answer, string $model, int $tokensUsed, ?array $ragSources = null): void
    {
        $normalized = $this->normalize($question);
        if (mb_strlen($normalized) < self::MIN_QUESTION_LENGTH) return;
        if (mb_strlen($answer) < 20) return; // Zu kurze Antworten nicht cachen

        $hash = $this->hash($normalized, $webappId);

        // Duplikat-Check
        $existing = $this->db->queryOne(
            "SELECT id FROM bubble_semantic_cache WHERE webapp_id = ? AND embedding_hash = ?",
            [$webappId, $hash]
        );

        if ($existing) {
            // Update bestehenden Cache-Eintrag
            $this->db->execute(
                "UPDATE bubble_semantic_cache SET answer_text = ?, model_used = ?, tokens_saved = ?,
                 expires_at = DATE_ADD(NOW(), INTERVAL ? HOUR), hit_count = hit_count + 1
                 WHERE id = ?",
                [$answer, $model, $tokensUsed, self::DEFAULT_TTL_HOURS, $existing->id]
            );
            return;
        }

        // Limit pruefen
        $this->enforceLimit($webappId);

        $this->db->insert(
            "INSERT INTO bubble_semantic_cache (webapp_id, embedding_hash, question_text, answer_text, model_used, tokens_saved, rag_sources, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? HOUR), NOW())",
            [$webappId, $hash, mb_substr($question, 0, 500), $answer, $model, $tokensUsed,
             $ragSources ? json_encode($ragSources) : null, self::DEFAULT_TTL_HOURS]
        );
    }

    /**
     * Cache invalidieren wenn RAG-Quellen sich aendern.
     */
    public function invalidateByRag(int $webappId): int
    {
        return $this->db->execute(
            "DELETE FROM bubble_semantic_cache WHERE webapp_id = ?",
            [$webappId]
        );
    }

    /**
     * Einzelnen Eintrag invalidieren (z.B. nach negativem Feedback).
     */
    public function invalidateById(int $cacheId): void
    {
        $this->db->execute("DELETE FROM bubble_semantic_cache WHERE id = ?", [$cacheId]);
    }

    /**
     * Stats fuer Admin-Dashboard.
     */
    public function getStats(int $webappId): array
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) as entries, COALESCE(SUM(hit_count), 0) as total_hits,
                    COALESCE(SUM(tokens_saved * hit_count), 0) as total_tokens_saved
             FROM bubble_semantic_cache WHERE webapp_id = ? AND expires_at > NOW()",
            [$webappId]
        );
        return [
            'cached_entries'    => (int) $row->entries,
            'total_hits'        => (int) $row->total_hits,
            'tokens_saved'      => (int) $row->total_tokens_saved,
            'estimated_savings' => round((int) $row->total_tokens_saved / 1000 * 0.006, 2),
        ];
    }

    /**
     * Text normalisieren fuer Hash.
     */
    private function normalize(string $text): string
    {
        $t = mb_strtolower(trim($text));
        $t = preg_replace('/[^\p{L}\p{N}\s]/u', '', $t);
        $t = preg_replace('/\s+/', ' ', $t);
        // Stoppwoerter entfernen
        $stops = ['der','die','das','ein','eine','ist','und','oder','aber','wie','was','ich','du','wir','mein','dein','mir','mich','dir','dich','es','auf','in','an','von','zu','mit','fuer','bei','nach','ueber','durch'];
        $words = explode(' ', $t);
        $words = array_filter($words, fn($w) => !in_array($w, $stops) && mb_strlen($w) > 1);
        sort($words); // Sortieren fuer reihenfolge-unabhaengigen Hash
        return implode(' ', $words);
    }

    /**
     * Hash generieren (webapp-spezifisch).
     */
    private function hash(string $normalized, int $webappId): string
    {
        return md5("w{$webappId}:" . $normalized);
    }

    /**
     * Cache-Limit pro WebApp enforced.
     */
    private function enforceLimit(int $webappId): void
    {
        $count = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM bubble_semantic_cache WHERE webapp_id = ?",
            [$webappId]
        );
        if ((int) $count->cnt >= self::MAX_CACHE_PER_WEBAPP) {
            // Aelteste/am wenigsten genutzte loeschen
            $this->db->execute(
                "DELETE FROM bubble_semantic_cache WHERE webapp_id = ?
                 ORDER BY hit_count ASC, created_at ASC LIMIT 50",
                [$webappId]
            );
        }
    }

    /**
     * Abgelaufene Eintraege bereinigen (Cron).
     */
    public static function cleanup(): int
    {
        $db = Database::getInstance();
        return $db->execute("DELETE FROM bubble_semantic_cache WHERE expires_at < NOW()");
    }
}
