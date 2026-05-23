<?php
/**
 * glulando.de — SeoAdminController v2.0
 *
 * SuperAdmin-Steuerzentrale für das SEO-Leadgen-System:
 *   - Ratgeber-Seiten: Keywords/YouTube einwerfen → generieren → Liste
 *   - DataForSEO: Suchvolumen/Konkurrenz pro Silo ziehen
 *   - Freebie-Kurse: ECHTE Kurse der eigenen Community (webapp_id=1) statt
 *     separater Bibliothek. Struktur wird unter community.glulando.de/admin/
 *     courses gepflegt; die KI matcht je Seite den passenden Kurs.
 *
 * v2.0 23.05.2026: courses() liest aus `courses` (webapp 1) statt
 *     seo_freebie_courses. Bibliothek-CRUD entfernt.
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
    private const PLATFORM_WEBAPP_ID = 1;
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

        // Freebie-Kurs-Titel kommt jetzt aus der echten courses-Tabelle
        $rows = $this->db->query(
            "SELECT p.id, p.silo, p.slug, p.keyword, p.status, p.quality_score,
                    p.search_volume, p.competition, p.freebie_course_id,
                    p.image_path, p.updated_at, c.title AS course_title
             FROM seo_pages p
             LEFT JOIN courses c ON c.id = p.freebie_course_id AND c.webapp_id = " . self::PLATFORM_WEBAPP_ID . "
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
        @set_time_limit(300);
        @ignore_user_abort(true);
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }
        $res = (new SeoGeneratorService(self::PLATFORM_WEBAPP_ID))->generatePage($id);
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
        @unlink(__DIR__ . '/../../public/uploads/seo/' . $id . '.jpg');
        Response::success(['id' => $id], 'Seite gelöscht');
    }

    /** POST /enrich — DataForSEO Suchvolumen/Konkurrenz für ein Silo ziehen. Body {silo}. */
    public function enrich(): void
    {
        @set_time_limit(120);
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

    // ───────────────────── Freebie-Kurse (echte Community-Kurse) ─────────────────────

    /**
     * GET /courses — Freebie-Kurse = echte Kurse der EIGENEN Community.
     * Quelle: courses WHERE webapp_id = 1 (Plattform-Community, Michaels Account
     * kontakt@michael-gluska.de). Read-only: Struktur wird unter
     * community.glulando.de/admin/courses gepflegt. Die KI matcht je
     * Ratgeber-Seite den passenden Kurs (SeoFreebieMatchService).
     */
    public function courses(): void
    {
        $rows = $this->db->query(
            "SELECT id, title, slug, description, category, status
             FROM courses
             WHERE webapp_id = ? AND status IN ('draft','published')
             ORDER BY status = 'published' DESC, id DESC LIMIT 200",
            [self::PLATFORM_WEBAPP_ID]
        );
        $courses = array_map(fn($r) => [
            'id'          => (int)$r->id,
            'title'       => $r->title ?? ('Kurs #' . $r->id),
            'access_url'  => 'https://community.glulando.de/courses/' . ($r->slug ?: $r->id),
            'silo'        => null,
            'keywords'    => trim(($r->category ?? '') . ' ' . ($r->title ?? '')),
            'description' => $r->description ? mb_substr(strip_tags($r->description), 0, 200) : null,
            'active'      => $r->status === 'published' ? 1 : 0,
            'readonly'    => true,
        ], $rows ?: []);
        Response::success(['courses' => $courses]);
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
