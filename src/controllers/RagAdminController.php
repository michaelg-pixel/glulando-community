<?php
/**
 * glulando.de — RagAdminController v1.1 (05.07.2026)
 * v1.1: + POST /admin/knowledge/youtube — YouTube-Video via
 *       GeminiYouTubeHelper transkribieren (Captions-First, Halluzinations-
 *       Schutz) und in die Wissensbasis ingestieren.
 * v1.0 (03.07.2026): Initial.
 *
 * Admin-UI-Backend fuer die KI-Wissensbasis (/admin/knowledge).
 * Nutzt den bestehenden RagService v2.0 (MySQL-Vektorsuche, kein Qdrant).
 * KI-Experten greifen ueber RagEnforcer auf diese Wissensbasis zu.
 *
 * Endpoints (Admin-Auth via routes-course-rag-sync.php):
 *   GET    /api/v1/admin/knowledge              — Quellen + Settings + Stats
 *   POST   /api/v1/admin/knowledge/text         — Text ingestieren
 *   POST   /api/v1/admin/knowledge/url          — URL laden + ingestieren
 *   POST   /api/v1/admin/knowledge/youtube      — YouTube transkribieren + ingestieren
 *   PATCH  /api/v1/admin/knowledge/settings     — rag_enabled togglen
 *   POST   /api/v1/admin/knowledge/{id}/reindex — Quelle neu embedden
 *   DELETE /api/v1/admin/knowledge/{id}         — Quelle + Chunks loeschen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\RagService;
use Glulando\Services\EmbeddingService;
use Glulando\Services\GeminiYouTubeHelper;

class RagAdminController
{
    private Database $db;

    private const MAX_TEXT_CHARS = 300000;
    private const URL_TIMEOUT    = 15;

    public function __construct() { $this->db = Database::getInstance(); }

    /* GET /admin/knowledge */
    public function list(array $params): void
    {
        $wid = $this->wid();

        $sources = $this->db->query(
            "SELECT id, source_type, title, source_url, status, error_message,
                    chunks_count, created_at
             FROM knowledge_sources
             WHERE webapp_id = ? AND status != 'deleted'
             ORDER BY created_at DESC LIMIT 100",
            [$wid]
        );

        $stats = $this->db->queryOne(
            "SELECT COUNT(*) AS chunks FROM knowledge_chunks WHERE webapp_id = ?",
            [$wid]
        );

        $settings = $this->db->queryOne(
            "SELECT rag_enabled, top_k, similarity_threshold FROM webapp_rag_settings WHERE webapp_id = ?",
            [$wid]
        );

        $embedderReady = false;
        try { $embedderReady = (new EmbeddingService($wid))->isReady(); } catch (\Throwable $e) {}

        Response::success([
            'sources'        => $sources,
            'total_chunks'   => (int)($stats->chunks ?? 0),
            'rag_enabled'    => $settings ? (bool)$settings->rag_enabled : true,
            'embedder_ready' => $embedderReady,
        ]);
    }

    /* POST /admin/knowledge/text  {title, text} */
    public function ingestText(array $params): void
    {
        $wid = $this->wid();
        $in  = $this->json();
        $title = trim((string)($in['title'] ?? ''));
        $text  = trim((string)($in['text'] ?? ''));

        if ($title === '' || mb_strlen($title) > 500) { Response::error('Titel erforderlich (max 500 Zeichen)', 422); return; }
        if (mb_strlen($text) < 50) { Response::error('Text zu kurz (min. 50 Zeichen)', 422); return; }
        if (mb_strlen($text) > self::MAX_TEXT_CHARS) $text = mb_substr($text, 0, self::MAX_TEXT_CHARS);

        try {
            $sourceId = (new RagService($wid))->ingestText($wid, $title, $text);
            Response::success(['id' => $sourceId], 'Wissen gespeichert und indexiert', 201);
        } catch (\Throwable $e) {
            Response::error('Indexierung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /* POST /admin/knowledge/url  {url} */
    public function ingestUrl(array $params): void
    {
        $wid = $this->wid();
        $in  = $this->json();
        $url = trim((string)($in['url'] ?? ''));

        if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) {
            Response::error('Ungueltige URL (http/https erforderlich)', 422); return;
        }

        $html = $this->fetchUrl($url);
        if ($html === null) { Response::error('URL konnte nicht geladen werden', 422); return; }

        $title = $this->extractTitle($html) ?: parse_url($url, PHP_URL_HOST) ?: 'Webseite';
        $text  = $this->htmlToText($html);
        if (mb_strlen($text) < 100) { Response::error('Kein verwertbarer Text auf der Seite gefunden', 422); return; }
        if (mb_strlen($text) > self::MAX_TEXT_CHARS) $text = mb_substr($text, 0, self::MAX_TEXT_CHARS);

        try {
            $sourceId = (new RagService($wid))->ingestText($wid, $title, $text);
            $this->db->execute(
                "UPDATE knowledge_sources SET source_type = 'url', source_url = ? WHERE id = ? AND webapp_id = ?",
                [mb_substr($url, 0, 2000), $sourceId, $wid]
            );
            Response::success(['id' => $sourceId, 'title' => $title], 'URL indexiert', 201);
        } catch (\Throwable $e) {
            Response::error('Indexierung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /* POST /admin/knowledge/youtube  {url} — v1.1 */
    public function ingestYoutube(array $params): void
    {
        $wid = $this->wid();
        $in  = $this->json();
        $url = trim((string)($in['url'] ?? ''));

        if (!preg_match('#^https?://(www\.)?(youtube\.com|youtu\.be)/#i', $url)) {
            Response::error('Ungueltige YouTube-URL', 422); return;
        }

        try {
            // Transkript holen (Captions-First, Gemini-Fallback, Halluzinations-Schutz)
            $transcript = GeminiYouTubeHelper::transcribe($url, $wid);
            if (mb_strlen($transcript) < 100) {
                Response::error('Transkript zu kurz — Video hat kaum verwertbaren Inhalt', 422); return;
            }
            if (mb_strlen($transcript) > self::MAX_TEXT_CHARS) {
                $transcript = mb_substr($transcript, 0, self::MAX_TEXT_CHARS);
            }

            // Titel aus erster Zeile ("Titel: ...") extrahieren
            $title = 'YouTube-Video';
            if (preg_match('/^Titel:\s*(.+)$/m', $transcript, $m)) {
                $title = mb_substr(trim($m[1]), 0, 500);
            }

            $sourceId = (new RagService($wid))->ingestText($wid, $title, $transcript);
            $this->db->execute(
                "UPDATE knowledge_sources SET source_type = 'youtube_video', source_url = ? WHERE id = ? AND webapp_id = ?",
                [mb_substr($url, 0, 2000), $sourceId, $wid]
            );
            Response::success(['id' => $sourceId, 'title' => $title], 'YouTube-Video transkribiert & indexiert', 201);
        } catch (\Throwable $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    /* POST /admin/knowledge/{id}/reindex */
    public function reindex(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        $src = $this->db->queryOne(
            "SELECT id, raw_text FROM knowledge_sources WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$src) { Response::error('Quelle nicht gefunden', 404); return; }
        if (empty(trim((string)$src->raw_text))) { Response::error('Quelle hat keinen Rohtext', 422); return; }

        $this->db->execute("UPDATE knowledge_sources SET status = 'processing', error_message = NULL WHERE id = ?", [$id]);
        try {
            $count = (new RagService($wid))->embedSource($wid, $id);
            $this->db->execute(
                "UPDATE knowledge_sources SET status = 'active', chunks_count = ?, updated_at = NOW() WHERE id = ?",
                [$count, $id]
            );
            Response::success(['chunks' => $count], 'Neu indexiert');
        } catch (\Throwable $e) {
            $this->db->execute(
                "UPDATE knowledge_sources SET status = 'error', error_message = ? WHERE id = ?",
                [mb_substr($e->getMessage(), 0, 500), $id]
            );
            Response::error('Re-Index fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /* DELETE /admin/knowledge/{id} */
    public function delete(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        $src = $this->db->queryOne(
            "SELECT id FROM knowledge_sources WHERE id = ? AND webapp_id = ?", [$id, $wid]
        );
        if (!$src) { Response::error('Quelle nicht gefunden', 404); return; }

        $this->db->execute("DELETE FROM knowledge_chunks WHERE source_id = ? AND webapp_id = ?", [$id, $wid]);
        $this->db->execute("DELETE FROM knowledge_sources WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        Response::success(null, 'Quelle geloescht');
    }

    /* PATCH /admin/knowledge/settings  {rag_enabled} */
    public function saveSettings(array $params): void
    {
        $wid = $this->wid();
        $in  = $this->json();
        if (!array_key_exists('rag_enabled', $in)) { Response::error('rag_enabled fehlt', 422); return; }
        $enabled = (int)(bool)$in['rag_enabled'];

        $row = $this->db->queryOne("SELECT webapp_id FROM webapp_rag_settings WHERE webapp_id = ?", [$wid]);
        if ($row) {
            $this->db->execute("UPDATE webapp_rag_settings SET rag_enabled = ? WHERE webapp_id = ?", [$enabled, $wid]);
        } else {
            $this->db->execute(
                "INSERT INTO webapp_rag_settings (webapp_id, rag_enabled) VALUES (?, ?)",
                [$wid, $enabled]
            );
        }
        Response::success(['rag_enabled' => (bool)$enabled], $enabled ? 'Wissensbasis aktiviert' : 'Wissensbasis deaktiviert');
    }

    /* ---------------- Helpers ---------------- */

    private function fetchUrl(string $url): ?string
    {
        $ctx = stream_context_create([
            'http' => [
                'timeout'         => self::URL_TIMEOUT,
                'follow_location' => 1,
                'max_redirects'   => 3,
                'user_agent'      => 'Mozilla/5.0 (compatible; GlulandoBot/1.0; +https://glulando.de)',
            ],
            'ssl' => ['verify_peer' => true],
        ]);
        $html = @file_get_contents($url, false, $ctx, 0, 2000000);
        return ($html === false || $html === '') ? null : $html;
    }

    private function extractTitle(string $html): string
    {
        if (preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) {
            return mb_substr(trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 500);
        }
        return '';
    }

    private function htmlToText(string $html): string
    {
        $html = preg_replace('#<(script|style|noscript|svg|nav|footer|header)[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        $html = preg_replace('#<br\s*/?>|</(p|div|li|h[1-6]|tr)>#i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;
        return trim($text);
    }

    private function wid(): int
    {
        $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $w;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
