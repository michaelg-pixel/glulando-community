<?php
/**
 * glulando.de - RagAdminCommunityController v1.0.1 (09.08.2026)
 *
 * Community-Zuordnung fuer die KI-Wissensbasis.
 *  - GET  /admin/knowledge/communities        Liste aller zugaenglichen
 *         Communities + Anzahl aktiver Wissensquellen je Community.
 *  - POST /admin/knowledge/{id}/assign        Quelle in weitere Communities
 *         kopieren. Die bereits berechneten Embeddings werden 1:1 mitkopiert
 *         -> keine erneuten OpenAI-Kosten, sofort nutzbar.
 *
 * Warum kopieren statt n:m-Mapping? Retrieval (RagService::retrieve) filtert
 * hart auf knowledge_chunks.webapp_id. Eine Kopie je Community haelt diesen
 * heissen Pfad unveraendert und tenant-sicher.
 *
 * v1.0.1: FIX - Chunk-Copy filtert nur auf source_id (global eindeutig);
 *         $src->webapp_id war nicht selektiert.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WebappContextResolver;

class RagAdminCommunityController
{
    private Database $db;

    private const MAX_TARGETS = 20;

    public function __construct() { $this->db = Database::getInstance(); }

    /* GET /admin/knowledge/communities */
    public function communities(): void
    {
        $u    = $this->auth();
        $wid  = WebappContextResolver::resolve($this->db, $u);
        $list = WebappContextResolver::accessible($this->db, $u) ?: [];

        foreach ($list as $c) {
            $row = $this->db->queryOne(
                "SELECT COUNT(*) AS c FROM knowledge_sources
                 WHERE webapp_id = ? AND status != 'deleted'",
                [(int)$c->id]
            );
            $c->kb_count = $row ? (int)$row->c : 0;
        }

        Response::success([
            'communities'      => $list,
            'active_webapp_id' => (int)($wid ?? 0),
        ]);
    }

    /* POST /admin/knowledge/{id}/assign  {webapp_ids:[...]} */
    public function assign(array $params): void
    {
        $u   = $this->auth();
        $uid = (int)($u->sub ?? 0);
        $sa  = ($u->role ?? '') === 'superadmin';
        $wid = WebappContextResolver::resolve($this->db, $u);
        if (!$wid) { Response::error('Community-Kontext fehlt', 404); return; }

        $id  = (int)($params['id'] ?? 0);
        $src = $this->db->queryOne(
            "SELECT id, webapp_id, source_type, title, source_url, raw_text, language
             FROM knowledge_sources WHERE id = ? AND webapp_id = ? AND status != 'deleted'",
            [$id, $wid]
        );
        if (!$src) { Response::error('Quelle nicht gefunden', 404); return; }

        $in      = json_decode(file_get_contents('php://input'), true) ?: [];
        $targets = $in['webapp_ids'] ?? [];
        if (!is_array($targets) || empty($targets)) {
            Response::error('Keine Ziel-Community gewaehlt', 422); return;
        }
        $targets = array_slice(array_unique(array_map('intval', $targets)), 0, self::MAX_TARGETS);

        $copied = 0; $skipped = 0; $denied = 0;
        foreach ($targets as $tid) {
            if ($tid <= 0 || $tid === $wid) { $skipped++; continue; }
            if (!WebappContextResolver::canAccess($this->db, $tid, $uid, $sa)) { $denied++; continue; }
            $res = $this->copyTo($src, $tid);
            if ($res === 'copied') $copied++; else $skipped++;
        }

        if ($copied === 0 && $denied > 0) {
            Response::error('Keine Berechtigung fuer die gewaehlten Communities', 403); return;
        }

        $msg = $copied > 0
            ? ($copied . ' Community zugeordnet')
            : 'Bereits in allen gewaehlten Communities vorhanden';

        Response::success(['copied' => $copied, 'skipped' => $skipped, 'denied' => $denied], $msg);
    }

    /* ---------------- intern ---------------- */

    /** @return string 'copied'|'exists'|'empty' */
    private function copyTo(object $src, int $targetWid): string
    {
        $raw = (string)($src->raw_text ?? '');
        if (trim($raw) === '') return 'empty';

        $hash = hash('sha256', $targetWid . '|' . $raw);
        $dup  = $this->db->queryOne(
            "SELECT id FROM knowledge_sources
             WHERE webapp_id = ? AND content_hash = ? AND status != 'deleted' LIMIT 1",
            [$targetWid, $hash]
        );
        if ($dup) return 'exists';

        $newId = (int)$this->db->insert(
            "INSERT INTO knowledge_sources
                (webapp_id, source_type, title, source_url, status, raw_text,
                 content_hash, language, created_at)
             VALUES (?, ?, ?, ?, 'active', ?, ?, ?, NOW())",
            [
                $targetWid,
                $src->source_type ?? 'text',
                mb_substr((string)($src->title ?? 'Quelle'), 0, 500),
                $src->source_url !== null ? mb_substr((string)$src->source_url, 0, 2000) : null,
                $raw,
                $hash,
                $src->language ?? 'de',
            ]
        );
        if ($newId <= 0) return 'empty';

        // Embeddings 1:1 uebernehmen - kein neuer API-Call noetig.
        // source_id ist global eindeutig, daher kein webapp_id-Filter noetig.
        $this->db->execute(
            "INSERT INTO knowledge_chunks
                (webapp_id, source_id, chunk_text, chunk_index, tokens,
                 embedding, embedding_dims, embedded, meta_topic, meta_type, created_at)
             SELECT ?, ?, chunk_text, chunk_index, tokens,
                    embedding, embedding_dims, embedded, meta_topic, meta_type, NOW()
             FROM knowledge_chunks WHERE source_id = ?",
            [$targetWid, $newId, (int)$src->id]
        );

        $cnt    = $this->db->queryOne("SELECT COUNT(*) AS c FROM knowledge_chunks WHERE source_id = ?", [$newId]);
        $chunks = $cnt ? (int)$cnt->c : 0;

        // Ohne Chunks waere die Quelle im Retrieval unsichtbar -> 'pending',
        // damit der Admin sie gezielt neu indexieren kann.
        $this->db->execute(
            "UPDATE knowledge_sources SET chunks_count = ?, status = ?, updated_at = NOW() WHERE id = ?",
            [$chunks, $chunks > 0 ? 'active' : 'pending', $newId]
        );

        // RAG in der Ziel-Community sicherstellen (Default: an).
        $this->db->execute(
            "INSERT IGNORE INTO webapp_rag_settings (webapp_id, rag_enabled) VALUES (?, 1)",
            [$targetWid]
        );

        return 'copied';
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
