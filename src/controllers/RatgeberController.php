<?php
/**
 * glulando.de — RatgeberController v1.3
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
 * v1.3 25.05.2026: fixInternalLinks() gehärtet.
 *      - Tote Longtail-Links (Ziel nicht live) → nur noch LINKTEXT (kein <a>),
 *        nicht mehr auf den Hub umgebogen. Verhindert, dass ein alter
 *        "Verwandte Artikel"-Block zu vielen identischen Hub-Links kollabiert.
 *      - SELF-Links (Seite verlinkt auf sich selbst, z.B. Permutation in der
 *        eigenen Liste) → ebenfalls nur Linktext. Dafür kennt die Methode jetzt
 *        den eigenen silo/slug ($currentKey).
 *      - Echte Silo-Hub-Links (kein slug) auf erreichbaren Hub bleiben erhalten.
 * v1.2 25.05.2026: + fixInternalLinks() (tote Links nach Dedup abfangen).
 * v1.1 24.05.2026: silo() lädt optionale Pillar-Seite separat.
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

        $page->content_md = $this->fixInternalLinks($page->content_md, $silo . '/' . $slug);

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
        if ($pillar && !empty($pillar->content_md)) {
            // Pillar hat leeren slug → eigener Key = "{silo}/" (für Self-Link-Check).
            $pillar->content_md = $this->fixInternalLinks($pillar->content_md, $silo . '/');
        }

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

    /**
     * Neutralisiert problematische interne Ratgeber-Links im content_md.
     *  - Longtail-Link auf live-Seite (nicht self) → unverändert
     *  - echter Silo-Hub-Link (kein slug) auf erreichbaren Hub → unverändert
     *  - Self-Link (zeigt auf die gerade gerenderte Seite) → nur Linktext
     *  - totes Ziel (nicht live) → nur Linktext
     * Externe Links und Anker bleiben unberührt.
     *
     * @param string $currentKey  "silo/slug" der aktuellen Seite (Pillar: "silo/")
     */
    private function fixInternalLinks(string $md, string $currentKey = ''): string
    {
        if ($md === '' || strpos($md, '/ratgeber/') === false) return $md;

        // live-Ziele einmal laden: Longtail-Set (silo/slug) + Silos mit live-Content.
        $liveSet = [];   // "silo/slug" => true
        $liveSilos = []; // "silo" => true (Hub erreichbar)
        foreach ($this->db->query("SELECT silo, slug FROM seo_pages WHERE status = 'live'") ?: [] as $r) {
            $liveSilos[$r->silo] = true;
            if ($r->slug !== null && $r->slug !== '') $liveSet[$r->silo . '/' . $r->slug] = true;
        }

        return preg_replace_callback(
            '#\[([^\]]+)\]\(/ratgeber/([a-z0-9\-]+)/([a-z0-9\-]*)\)#i',
            function ($m) use ($liveSet, $liveSilos, $currentKey) {
                $text = $m[1];
                $s    = strtolower($m[2]);
                $slug = strtolower($m[3]);
                $key  = $s . '/' . $slug;

                // Self-Link (zeigt auf die aktuelle Seite) → nur Text.
                if ($key === $currentKey) return $text;

                if ($slug !== '') {
                    // Longtail-Link: nur behalten, wenn Ziel live ist; sonst nur Text.
                    return isset($liveSet[$key]) ? $m[0] : $text;
                }
                // Silo-Hub-Link (kein slug): behalten, wenn Hub live-Content hat; sonst Text.
                return isset($liveSilos[$s]) ? $m[0] : $text;
            },
            $md
        );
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
