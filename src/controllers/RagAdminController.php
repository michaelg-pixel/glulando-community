<?php
/**
 * glulando.de — RagAdminController v1.4 (09.08.2026)
 * v1.4: wid() delegiert an WebappContextResolver (wie FakeMemberController v4.0).
 *       Damit wirkt der Community-Switcher / ?webapp_id= auch in der
 *       KI-Wissensbasis. Vorher haing der Kontext allein an der Subdomain,
 *       Admins mit mehreren Communities konnten Wissen nicht gezielt zuordnen.
 * v1.3: + GET /knowledge/sources — schlanke Liste aller AKTIVEN Quellen
 *       (id, title, source_type) fuer das Video-Dropdown im AutoPost.
 * v1.2.1: FIX — \u{}-Escapes in Single-Quotes durch UTF-8-Zeichen ersetzt.
 * v1.2: YouTube-Ingest ASYNC (Timeout-Fix). + POST /knowledge/file.
 * v1.1: + POST /admin/knowledge/youtube.
 * v1.0: Initial. RagService v2.0 (MySQL-Vektorsuche), RagEnforcer-Anbindung.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\RagService;
use Glulando\Services\EmbeddingService;
use Glulando\Services\GeminiYouTubeHelper;
use Glulando\Services\DocumentTextExtractor;
use Glulando\Services\WebappContextResolver;

class RagAdminController
{
    private Database $db;

    private const MAX_TEXT_CHARS = 300000;
    private const MAX_FILE_BYTES = 20971520; // 20 MB
    private const FILE_EXTS      = ['pdf', 'docx', 'pptx', 'txt', 'md'];
    private const URL_TIMEOUT    = 15;

    public function __construct() { $this->db = Database::getInstance(); }

    /* GET /admin/knowledge */
    public function list(array $params): void
    {
        $wid = $this->wid();
        $sources = $this->db->query(
            "SELECT id, source_type, title, source_url, status, error_message, chunks_count, created_at
             FROM knowledge_sources WHERE webapp_id = ? AND status != 'deleted'
             ORDER BY created_at DESC LIMIT 100", [$wid]
        );
        $stats = $this->db->queryOne("SELECT COUNT(*) AS chunks FROM knowledge_chunks WHERE webapp_id = ?", [$wid]);
        $settings = $this->db->queryOne("SELECT rag_enabled FROM webapp_rag_settings WHERE webapp_id = ?", [$wid]);
        $embedderReady = false;
        try { $embedderReady = (new EmbeddingService($wid))->isReady(); } catch (\Throwable $e) {}

        Response::success([
            'sources'        => $sources,
            'total_chunks'   => (int)($stats->chunks ?? 0),
            'rag_enabled'    => $settings ? (bool)$settings->rag_enabled : true,
            'embedder_ready' => $embedderReady,
            'webapp_id'      => $wid,
        ]);
    }

    /* GET /admin/knowledge/sources — schlanke Liste AKTIVER Quellen (Dropdown) */
    public function sources(array $params): void
    {
        $wid = $this->wid();
        $rows = $this->db->query(
            "SELECT id, title, source_type
             FROM knowledge_sources
             WHERE webapp_id = ? AND status = 'active'
             ORDER BY created_at DESC LIMIT 200", [$wid]
        );
        Response::success(['sources' => $rows]);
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
        $url = trim((string)($this->json()['url'] ?? ''));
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
            $this->db->execute("UPDATE knowledge_sources SET source_type = 'url', source_url = ? WHERE id = ? AND webapp_id = ?",
                [mb_substr($url, 0, 2000), $sourceId, $wid]);
            Response::success(['id' => $sourceId, 'title' => $title], 'URL indexiert', 201);
        } catch (\Throwable $e) {
            Response::error('Indexierung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /* POST /admin/knowledge/youtube  {url} — v1.2 ASYNC (Timeout-Fix) */
    public function ingestYoutube(array $params): void
    {
        $wid = $this->wid();
        $url = trim((string)($this->json()['url'] ?? ''));
        if (!preg_match('#^https?://(www\.)?(youtube\.com|youtu\.be)/#i', $url)) {
            Response::error('Ungueltige YouTube-URL', 422); return;
        }
        $dup = $this->db->queryOne(
            "SELECT id FROM knowledge_sources WHERE webapp_id = ? AND source_url = ? AND status != 'deleted' LIMIT 1",
            [$wid, mb_substr($url, 0, 2000)]
        );
        if ($dup) { Response::error('Dieses Video ist bereits in der Wissensbasis', 422); return; }

        $sourceId = $this->db->insert(
            "INSERT INTO knowledge_sources (webapp_id, source_type, title, source_url, status, language, created_at)
             VALUES (?, 'youtube_video', 'YouTube-Video wird verarbeitet…', ?, 'processing', 'de', NOW())",
            [$wid, mb_substr($url, 0, 2000)]
        );

        // Hintergrund-Verarbeitung: laeuft NACH fastcgi_finish_request (index.php
        // Shutdown-Hook flusht die Response zuerst) — kein Proxy/CF-Timeout mehr.
        register_shutdown_function(function () use ($wid, $sourceId, $url) {
            @set_time_limit(0);
            @ignore_user_abort(true);
            $db = Database::getInstance();
            try {
                $transcript = GeminiYouTubeHelper::transcribe($url, $wid);
                if (mb_strlen($transcript) < 100) throw new \RuntimeException('Transkript zu kurz');
                if (mb_strlen($transcript) > self::MAX_TEXT_CHARS) $transcript = mb_substr($transcript, 0, self::MAX_TEXT_CHARS);
                $title = 'YouTube-Video';
                if (preg_match('/^Titel:\s*(.+)$/m', $transcript, $m)) $title = mb_substr(trim($m[1]), 0, 500);

                $db->execute(
                    "UPDATE knowledge_sources SET title = ?, raw_text = ?, content_hash = ? WHERE id = ?",
                    [$title, $transcript, hash('sha256', $wid . '|' . $transcript), $sourceId]
                );
                $count = (new RagService($wid))->embedSource($wid, $sourceId);
                $db->execute("UPDATE knowledge_sources SET status = 'active', chunks_count = ?, updated_at = NOW() WHERE id = ?",
                    [$count, $sourceId]);
            } catch (\Throwable $e) {
                $db->execute("UPDATE knowledge_sources SET status = 'error', error_message = ? WHERE id = ?",
                    [mb_substr($e->getMessage(), 0, 500), $sourceId]);
            }
        });

        Response::success(['id' => $sourceId], 'Video wird im Hintergrund verarbeitet — Liste aktualisiert sich', 202);
    }

    /* POST /admin/knowledge/file — v1.2 Multipart-Upload (PDF/DOCX/PPTX/TXT/MD) */
    public function ingestFile(array $params): void
    {
        $wid = $this->wid();
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) { Response::error('Kein gültiger Datei-Upload', 422); return; }
        if ((int)$f['size'] > self::MAX_FILE_BYTES) { Response::error('Datei zu groß (max 20 MB)', 422); return; }
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::FILE_EXTS, true)) {
            Response::error('Nur ' . strtoupper(implode(', ', self::FILE_EXTS)) . ' erlaubt', 422); return;
        }

        $tmp = sys_get_temp_dir() . '/kb_' . uniqid() . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $tmp)) { Response::error('Upload fehlgeschlagen', 500); return; }

        try {
            $result = DocumentTextExtractor::extract($tmp, $wid);
            $text = trim((string)($result['text'] ?? ''));
            if (mb_strlen($text) < 50) { Response::error('Kein verwertbarer Text in der Datei', 422); return; }
            if (mb_strlen($text) > self::MAX_TEXT_CHARS) $text = mb_substr($text, 0, self::MAX_TEXT_CHARS);

            $title = mb_substr(pathinfo((string)$f['name'], PATHINFO_FILENAME), 0, 500) ?: 'Dokument';
            $sourceId = (new RagService($wid))->ingestText($wid, $title, $text);
            $type = ($ext === 'pdf') ? 'pdf' : 'text';
            $this->db->execute("UPDATE knowledge_sources SET source_type = ? WHERE id = ? AND webapp_id = ?",
                [$type, $sourceId, $wid]);
            Response::success(['id' => $sourceId, 'title' => $title], 'Datei indexiert', 201);
        } catch (\Throwable $e) {
            Response::error('Extraktion fehlgeschlagen: ' . $e->getMessage(), 422);
        } finally {
            @unlink($tmp);
        }
    }

    /* POST /admin/knowledge/{id}/reindex */
    public function reindex(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        $src = $this->db->queryOne("SELECT id, raw_text FROM knowledge_sources WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$src) { Response::error('Quelle nicht gefunden', 404); return; }
        if (empty(trim((string)$src->raw_text))) { Response::error('Quelle hat keinen Rohtext', 422); return; }

        $this->db->execute("UPDATE knowledge_sources SET status = 'processing', error_message = NULL WHERE id = ?", [$id]);
        try {
            $count = (new RagService($wid))->embedSource($wid, $id);
            $this->db->execute("UPDATE knowledge_sources SET status = 'active', chunks_count = ?, updated_at = NOW() WHERE id = ?", [$count, $id]);
            Response::success(['chunks' => $count], 'Neu indexiert');
        } catch (\Throwable $e) {
            $this->db->execute("UPDATE knowledge_sources SET status = 'error', error_message = ? WHERE id = ?",
                [mb_substr($e->getMessage(), 0, 500), $id]);
            Response::error('Re-Index fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /* DELETE /admin/knowledge/{id} */
    public function delete(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        $src = $this->db->queryOne("SELECT id FROM knowledge_sources WHERE id = ? AND webapp_id = ?", [$id, $wid]);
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
        if ($row) $this->db->execute("UPDATE webapp_rag_settings SET rag_enabled = ? WHERE webapp_id = ?", [$enabled, $wid]);
        else $this->db->execute("INSERT INTO webapp_rag_settings (webapp_id, rag_enabled) VALUES (?, ?)", [$wid, $enabled]);
        Response::success(['rag_enabled' => (bool)$enabled], $enabled ? 'Wissensbasis aktiviert' : 'Wissensbasis deaktiviert');
    }

    /* ---------------- Helpers ---------------- */

    private function fetchUrl(string $url): ?string
    {
        $ctx = stream_context_create([
            'http' => ['timeout' => self::URL_TIMEOUT, 'follow_location' => 1, 'max_redirects' => 3,
                       'user_agent' => 'Mozilla/5.0 (compatible; GlulandoBot/1.0; +https://glulando.de)'],
            'ssl'  => ['verify_peer' => true],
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

    /** v1.4: Community-Kontext zentral - ?webapp_id -> active_webapp_id -> Subdomain. */
    private function wid(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $w = $u ? WebappContextResolver::resolve($this->db, $u) : null;
        if (!$w) $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return (int)$w;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
