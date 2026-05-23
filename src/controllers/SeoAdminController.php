<?php
/**
 * glulando.de — SeoAdminController v1.0
 *
 * SuperAdmin-Steuerzentrale für das SEO-Leadgen-System:
 *   - Ratgeber-Seiten: Keywords/YouTube-Links einwerfen → generieren → Liste
 *   - DataForSEO: Suchvolumen/Konkurrenz pro Silo ziehen
 *   - Freebie-Kurs-Bibliothek (CRUD) → KI matcht passenden Kurs je Seite
 *
 * Alle Endpoints unter /api/v1/superadmin/seo (Auth + Superadmin-Rolle).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SeoGeneratorService;
use Glulando\Services\KeywordDataService;

class SeoAdminController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    // ─────────────────────────── Seiten ───────────────────────────

    /** GET /pages?silo=&status= — Liste + Silos + Status-Zähler. */
    public function pages(): void
    {
        $silo   = trim($_GET['silo'] ?? '');
        $status = trim($_GET['status'] ?? '');
        $where = []; $args = [];
        if ($silo !== '')   { $where[] = 'p.silo = ?';   $args[] = $silo; }
        if ($status !== '') { $where[] = 'p.status = ?'; $args[] = $status; }
        $w = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $rows = $this->db->query(
            "SELECT p.id, p.silo, p.slug, p.keyword, p.status, p.quality_score,
                    p.search_volume, p.competition, p.freebie_course_id,
                    p.image_path, p.updated_at, c.title AS course_title
             FROM seo_pages p
             LEFT JOIN seo_freebie_courses c ON c.id = p.freebie_course_id
             {$w} ORDER BY p.updated_at DESC LIMIT 300",
            $args
        );

        $silos = $this->db->query("SELECT DISTINCT silo FROM seo_pages ORDER BY silo");
        $counts = $this->db->query("SELECT status, COUNT(*) c FROM seo_pages GROUP BY status");
        $byStatus = [];
        foreach (($counts ?: []) as $r) $byStatus[$r->status] = (int)$r->c;

        Response::success([
            'pages'  => $rows ?: [],
            'silos'  => array_map(fn($s) => $s->silo, $silos ?: []),
            'counts' => $byStatus,
        ]);
    }

    /**
     * POST /pages — Keywords (+ optional YouTube-Link) als keyword_ready anlegen.
     * Body: { silo, items:[{keyword, youtube_url?}] }
     */
    public function createKeywords(): void
    {
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $silo = $this->slugify(trim($in['silo'] ?? ''));
        $items = is_array($in['items'] ?? null) ? $in['items'] : [];
        if ($silo === '' || !$items) { Response::error('Silo und mindestens ein Keyword nötig.', 400); return; }

        $created = 0; $skipped = 0;
        foreach ($items as $it) {
            $kw = trim((string)($it['keyword'] ?? ''));
            if ($kw === '') continue;
            $slug = $this->slugify($kw);
            if ($slug === '') continue;
            $yt = trim((string)($it['youtube_url'] ?? '')) ?: null;

            $exists = $this->db->queryOne("SELECT id FROM seo_pages WHERE silo=? AND slug=?", [$silo, $slug]);
            if ($exists) { $skipped++; continue; }

            $this->db->execute(
                "INSERT INTO seo_pages (silo, slug, keyword, youtube_url, status) VALUES (?,?,?,?,'keyword_ready')",
                [$silo, $slug, $kw, $yt]
            );
            $created++;
        }
        Response::success(['created' => $created, 'skipped' => $skipped]);
    }

    /** POST /pages/{id}/generate — Seite synchron generieren (Gemini + fal + Gate). */
    public function generate(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }
        $res = (new SeoGeneratorService(1))->generatePage($id);
        if (empty($res['ok'])) {
            Response::error('Generierung fehlgeschlagen: ' . implode(', ', $res['reasons'] ?? []), 422);
            return;
        }
        Response::success($res, 'Seite generiert (' . $res['status'] . ')');
    }

    /** PATCH /pages/{id}/publish — Entwurf manuell live schalten. */
    public function publishPage(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $pg = $this->db->queryOne("SELECT id, content_md FROM seo_pages WHERE id=?", [$id]);
        if (!$pg) { Response::error('Seite nicht gefunden', 404); return; }
        if (empty($pg->content_md)) { Response::error('Seite hat noch keinen Inhalt — erst generieren.', 422); return; }
        $this->db->execute("UPDATE seo_pages SET status='live' WHERE id=?", [$id]);
        Response::success(['id' => $id], 'Seite veröffentlicht');
    }

    /** DELETE /pages/{id} */
    public function deletePage(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $this->db->execute("DELETE FROM seo_pages WHERE id=?", [$id]);
        Response::success(['id' => $id], 'Seite gelöscht');
    }

    /** POST /enrich — DataForSEO Suchvolumen/Konkurrenz für ein Silo ziehen. Body {silo}. */
    public function enrich(): void
    {
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $silo = $this->slugify(trim($in['silo'] ?? ''));
        if ($silo === '') { Response::error('Silo nötig.', 400); return; }
        $svc = new KeywordDataService();
        if (!$svc->isConfigured()) {
            Response::error('DataForSEO nicht konfiguriert (DATAFORSEO_LOGIN/PASSWORD in .env).', 400);
            return;
        }
        $n = $svc->enrichSilo($silo);
        Response::success(['updated' => $n], "{$n} Keywords aktualisiert");
    }

    // ─────────────────────────── Freebie-Kurse ───────────────────────────

    /** GET /courses */
    public function courses(): void
    {
        $rows = $this->db->query(
            "SELECT id, title, description, access_url, silo, keywords, thumbnail, active, created_at
             FROM seo_freebie_courses ORDER BY id DESC"
        );
        Response::success(['courses' => $rows ?: []]);
    }

    /** POST /courses — Body {title, access_url, description?, silo?, keywords?, thumbnail?} */
    public function createCourse(): void
    {
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $title = trim($in['title'] ?? '');
        $url   = trim($in['access_url'] ?? '');
        if ($title === '' || $url === '') { Response::error('Titel und Link sind Pflicht.', 400); return; }
        if (!filter_var($url, FILTER_VALIDATE_URL)) { Response::error('Ungültiger Link.', 400); return; }

        $this->db->execute(
            "INSERT INTO seo_freebie_courses (title, description, access_url, silo, keywords, thumbnail, active)
             VALUES (?,?,?,?,?,?,1)",
            [
                mb_substr($title, 0, 200),
                mb_substr(trim($in['description'] ?? ''), 0, 500) ?: null,
                mb_substr($url, 0, 500),
                $this->slugify(trim($in['silo'] ?? '')) ?: null,
                mb_substr(trim($in['keywords'] ?? ''), 0, 500) ?: null,
                mb_substr(trim($in['thumbnail'] ?? ''), 0, 500) ?: null,
            ]
        );
        Response::success(['id' => (int)$this->db->lastInsertId()], 'Freebie-Kurs angelegt');
    }

    /** PATCH /courses/{id} */
    public function updateCourse(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $cur = $this->db->queryOne("SELECT * FROM seo_freebie_courses WHERE id=?", [$id]);
        if (!$cur) { Response::error('Kurs nicht gefunden', 404); return; }
        $in = json_decode(file_get_contents('php://input'), true) ?: [];

        $title = isset($in['title']) ? mb_substr(trim($in['title']), 0, 200) : $cur->title;
        $url   = isset($in['access_url']) ? mb_substr(trim($in['access_url']), 0, 500) : $cur->access_url;
        if ($title === '' || $url === '') { Response::error('Titel und Link sind Pflicht.', 400); return; }

        $this->db->execute(
            "UPDATE seo_freebie_courses SET title=?, description=?, access_url=?, silo=?, keywords=?, thumbnail=? WHERE id=?",
            [
                $title,
                isset($in['description']) ? (mb_substr(trim($in['description']), 0, 500) ?: null) : $cur->description,
                $url,
                isset($in['silo']) ? ($this->slugify(trim($in['silo'])) ?: null) : $cur->silo,
                isset($in['keywords']) ? (mb_substr(trim($in['keywords']), 0, 500) ?: null) : $cur->keywords,
                isset($in['thumbnail']) ? (mb_substr(trim($in['thumbnail']), 0, 500) ?: null) : $cur->thumbnail,
                $id,
            ]
        );
        Response::success(['id' => $id], 'Kurs gespeichert');
    }

    /** PATCH /courses/{id}/toggle */
    public function toggleCourse(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $this->db->execute("UPDATE seo_freebie_courses SET active = 1 - active WHERE id=?", [$id]);
        Response::success(['id' => $id], 'Status geändert');
    }

    /** DELETE /courses/{id} */
    public function deleteCourse(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        // Verknüpfung an Seiten lösen, damit kein toter Verweis bleibt
        $this->db->execute("UPDATE seo_pages SET freebie_course_id=NULL WHERE freebie_course_id=?", [$id]);
        $this->db->execute("DELETE FROM seo_freebie_courses WHERE id=?", [$id]);
        Response::success(['id' => $id], 'Kurs gelöscht');
    }

    // ─────────────────────────── Helper ───────────────────────────

    private function slugify(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        return trim($text, '-');
    }
}
