<?php
/**
 * glulando.de — RatgeberController v1.1
 *
 * SSR-Controller für SEO-Ratgeber-Seiten unter glulando.de/ratgeber/...
 * Eigenständig — wird aus public/index.php via preg_match dispatcht.
 *
 * Routen (host = glulando.de):
 *   /ratgeber/                       → Übersicht aller Silos (Hub)
 *   /ratgeber/{silo}/                → Silo-Pillar (Pillar-Langtext + Longtails)
 *   /ratgeber/{silo}/{slug}          → einzelne Longtail-Seite
 *
 * Nur status='live' wird ausgeliefert (Entwürfe bleiben unsichtbar).
 *
 * v1.1 24.05.2026: silo() lädt optionale Pillar-Seite (page_type='pillar',
 *      slug='') separat und schließt sie aus der Longtail-Liste aus.
 * v1.0: Initial.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class RatgeberController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Einzelne Ratgeber-Seite: /ratgeber/{silo}/{slug} */
    public function page(string $silo, string $slug): void
    {
        $page = $this->db->queryOne(
            "SELECT * FROM seo_pages WHERE silo = ? AND slug = ? AND status = 'live' LIMIT 1",
            [$silo, $slug]
        );
        if (!$page || empty($page->content_md)) { $this->notFound(); return; }

        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: public, max-age=300, s-maxage=600');
        header('Vary: Accept-Encoding');
        require __DIR__ . '/../../public/views/ratgeber.php';
    }

    /** Silo-Pillar / Übersicht: /ratgeber/{silo}/ */
    public function silo(string $silo): void
    {
        // Optionale Pillar-Seite (Langtext-Hub) — separat, NICHT in der Liste.
        $pillar = $this->db->queryOne(
            "SELECT * FROM seo_pages
             WHERE silo = ? AND page_type = 'pillar' AND status = 'live' LIMIT 1",
            [$silo]
        );

        // Longtails (Pillar ausgeschlossen).
        $pages = $this->db->query(
            "SELECT slug, h1, keyword, meta_desc FROM seo_pages
             WHERE silo = ? AND status = 'live' AND page_type <> 'pillar'
               AND slug IS NOT NULL AND slug != ''
             ORDER BY id ASC",
            [$silo]
        );

        // Weder Pillar noch Longtails → Seite existiert (noch) nicht.
        if (empty($pages) && !$pillar) { $this->notFound(); return; }

        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: public, max-age=300, s-maxage=600');
        $siloVar = $silo;
        $pagesVar = $pages ?: [];
        $pillarVar = $pillar ?: null;
        require __DIR__ . '/../../public/views/ratgeber-silo.php';
    }

    /** Haupt-Übersicht: /ratgeber/ */
    public function index(): void
    {
        $silos = $this->db->query(
            "SELECT silo, COUNT(*) AS cnt FROM seo_pages
             WHERE status = 'live' AND page_type <> 'pillar' GROUP BY silo ORDER BY silo ASC"
        );

        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: public, max-age=300, s-maxage=600');
        $silosVar = $silos ?: [];
        require __DIR__ . '/../../public/views/ratgeber-index.php';
    }

    private function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=UTF-8');
        echo "<!DOCTYPE html><html lang='de'><head><meta charset='UTF-8'>"
           . "<meta name='viewport' content='width=device-width,initial-scale=1'>"
           . "<meta name='robots' content='noindex'>"
           . "<title>Seite nicht gefunden</title>"
           . "<style>body{margin:0;font-family:-apple-system,sans-serif;background:#fafaf7;color:#0f0f0f;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:16px}.b{text-align:center;max-width:420px}h1{font-size:22px;margin:0 0 8px}p{color:#666;margin:0 0 18px}a{color:#a48530;font-weight:700;text-decoration:none}</style>"
           . "</head><body><div class='b'><h1>Seite nicht gefunden</h1>"
           . "<p>Diese Ratgeber-Seite existiert nicht (mehr).</p>"
           . "<a href='/ratgeber/'>← Zur Ratgeber-Übersicht</a></div></body></html>";
    }
}
