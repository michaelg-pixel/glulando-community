<?php
/**
 * glulando.de — SeoAdminController v2.5
 *
 * SuperAdmin-Steuerzentrale für das SEO-Leadgen-System:
 *   - Ratgeber-Seiten: Keywords/YouTube einwerfen → generieren → Liste
 *   - DataForSEO: Suchvolumen/Konkurrenz pro Silo ziehen (enrich)
 *   - DataForSEO: aus EINEM Seed automatisch Longtails finden (discover)
 *   - Freebie-Kurse: ECHTE Kurse der eigenen Community (webapp_id=1)
 *   - YouTube-Pool: eigene Video-Links sammeln → Auto-Match bei Generierung
 *   - AutoPilot: Voll-Auto-Steuerung (Not-Aus, Fokus-Silos, Tageslimit)
 *
 * v2.5 26.05.2026: + discover() — exponiert SeoKeywordDiscoveryService in der UI.
 *                    Michael gibt EIN Seed-Keyword an, DataForSEO liefert bis zu
 *                    30 verwandte Longtails (gefiltert + dedupliziert), die als
 *                    keyword_ready angelegt werden. Bisher konnte das nur der Cron.
 * v2.4 24.05.2026: pingGoogle pingt jetzt auch Pillar-Seiten (page_type=pillar,
 *                    slug leer) über die Silo-Root-URL /ratgeber/{silo}/.
 * v2.3 23.05.2026: + YouTube-Pool (youtubePool* — Liste/Bulk-Add/Delete).
 *                    Michael wirft eigene Video-Links in den Pool, der Generator
 *                    matcht pro Seite automatisch (SeoYoutubeMatchService).
 * v2.2 23.05.2026: publishPage pingt Google Indexing-API (best-effort).
 * v2.1 23.05.2026: + autopilotGet/autopilotSave (Voll-Auto-Schalter).
 * v2.0 23.05.2026: courses() liest aus `courses` (webapp 1) statt Bibliothek.
 *
 * Alle Endpoints unter /api/v1/superadmin/seo (Auth + Superadmin-Rolle).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SeoGeneratorService;
use Glulando\Services\KeywordDataService;
use Glulando\Services\SeoKeywordDiscoveryService;
use Glulando\Services\SeoIndexingService;
use Glulando\Services\SeoYoutubeMatchService;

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
        // Ging die Seite direkt live? → Google anpingen (best-effort).
        if (($res['status'] ?? '') === 'live') $this->pingGoogle($id);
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
        $this->pingGoogle($id);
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

    /**
     * POST /discover — aus EINEM Seed automatisch verwandte Longtails finden
     * (DataForSEO keywords_for_keywords) und als keyword_ready im Silo anlegen.
     * Body: { silo, seed?, max? }. Ohne seed → aus Silo abgeleitet (Bindestriche
     * zu Leerzeichen). Filtert Volumen/Konkurrenz + Permutations-Dedup im Service.
     */
    public function discover(): void
    {
        @set_time_limit(120);
        @ignore_user_abort(true);
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $silo = $this->slugify(trim($in['silo'] ?? ''));
        if ($silo === '') { Response::error('Silo nötig.', 400); return; }
        $seed = trim((string)($in['seed'] ?? ''));
        if ($seed === '') $seed = str_replace('-', ' ', $silo);
        $max = (int)($in['max'] ?? 30);
        $max = max(5, min(50, $max));

        $svc = new SeoKeywordDiscoveryService();
        if (!$svc->isConfigured()) {
            Response::error('DataForSEO nicht konfiguriert (DATAFORSEO_LOGIN/PASSWORD in .env).', 400);
            return;
        }
        $r = $svc->discoverForSilo($silo, $seed, $max);
        Response::success(
            $r,
            "{$r['created']} neue Longtails angelegt ({$r['found']} gefunden, {$r['skipped']} verworfen)"
        );
    }

    // ───────────────────── Freebie-Kurse (echte Community-Kurse) ─────────────────────

    /**
     * GET /courses — Freebie-Kurse = echte Kurse der EIGENEN Community.
     * Quelle: courses WHERE webapp_id = 1. Read-only (Pflege im Kurse-Bereich).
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

    // ───────────────────── YouTube-Pool (eigene Videos) ─────────────────────

    /** GET /youtube-pool — Pool-Liste. */
    public function youtubePoolList(): void
    {
        $rows = (new SeoYoutubeMatchService())->listAll();
        Response::success(['videos' => $rows]);
    }

    /**
     * POST /youtube-pool — Liste roher Links aufnehmen (Bulk).
     * Body: { links: "url1\nurl2…" | [..], silo?: string, tags?: string }
     * Titel werden via YouTube-oEmbed geholt (kein API-Key).
     */
    public function youtubePoolAdd(): void
    {
        @set_time_limit(120);
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $links = $in['links'] ?? '';
        if ((is_string($links) && trim($links) === '') || (is_array($links) && !$links)) {
            Response::error('Mindestens ein YouTube-Link nötig.', 400);
            return;
        }
        $silo = isset($in['silo']) ? $this->slugify(trim((string)$in['silo'])) : null;
        $tags = isset($in['tags']) ? trim((string)$in['tags']) : null;
        $res = (new SeoYoutubeMatchService())->addBulk($links, $silo ?: null, $tags ?: null);
        Response::success($res, "{$res['added']} hinzugefügt, {$res['skipped']} doppelt, {$res['failed']} ungültig");
    }

    /** DELETE /youtube-pool/{id} */
    public function youtubePoolDelete(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }
        (new SeoYoutubeMatchService())->delete($id);
        Response::success(['id' => $id], 'Video entfernt');
    }

    // ───────────────────── AutoPilot (Voll-Auto) ─────────────────────

    private const AP_KEYS = [
        'seo_autopilot_enabled', 'seo_autopilot_silos',
        'seo_autopilot_pages_per_day', 'seo_autopilot_publish', 'seo_autopilot_seeds',
    ];

    /** GET /autopilot — aktuelle AutoPilot-Einstellungen + DataForSEO-Status. */
    public function autopilotGet(): void
    {
        $cfg = [];
        foreach (self::AP_KEYS as $k) {
            $r = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key`=?", [$k]);
            $cfg[$k] = $r->value ?? null;
        }
        $login = getenv('DATAFORSEO_LOGIN'); $pass = getenv('DATAFORSEO_PASSWORD');
        $cfg['dataforseo_configured'] = $login !== false && $login !== '' && $pass !== false && $pass !== '';
        Response::success(['config' => $cfg]);
    }

    /** PATCH /autopilot — AutoPilot-Einstellungen speichern (Not-Aus etc.). */
    public function autopilotSave(): void
    {
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $map = [
            'seo_autopilot_enabled'       => fn($v) => $v ? 'true' : 'false',
            'seo_autopilot_publish'       => fn($v) => $v ? 'true' : 'false',
            'seo_autopilot_silos'         => fn($v) => mb_substr(trim((string)$v), 0, 500),
            'seo_autopilot_pages_per_day' => fn($v) => (string)max(1, min(100, (int)$v)),
        ];
        foreach ($map as $key => $norm) {
            if (!array_key_exists($key, $in)) continue;
            $val = $norm($in[$key]);
            $this->db->execute(
                "INSERT INTO platform_settings (`key`,`value`) VALUES (?,?)
                 ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)",
                [$key, $val]
            );
        }
        $this->autopilotGet();
    }

    // ─────────────────────────── Helper ───────────────────────────

    /**
     * Best-effort Google-Ping für eine live Seite (no-op ohne Service-Account).
     * Pillar (page_type='pillar', leerer slug) → Silo-Root-URL /ratgeber/{silo}/.
     * Longtail → /ratgeber/{silo}/{slug}.
     */
    private function pingGoogle(int $pageId): void
    {
        try {
            $p = $this->db->queryOne("SELECT silo, slug, page_type FROM seo_pages WHERE id=?", [$pageId]);
            if (!$p || empty($p->silo)) return;
            $isPillar = (($p->page_type ?? 'standard') === 'pillar');
            $url = 'https://glulando.de/ratgeber/' . rawurlencode($p->silo) . '/';
            if (!$isPillar) {
                if (empty($p->slug)) return;
                $url .= rawurlencode($p->slug);
            }
            SeoIndexingService::pingUrl($url);
        } catch (\Throwable $e) {
            error_log('[SeoAdmin] pingGoogle p#' . $pageId . ': ' . $e->getMessage());
        }
    }

    private function slugify(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        return trim($text, '-');
    }
}
