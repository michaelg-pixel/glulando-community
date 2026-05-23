<?php
/**
 * glulando.de — SitemapController v1.1
 *
 * Dynamische XML-Sitemap + robots.txt für die SEO-Ratgeber-Seiten.
 * Kein statisches File — wird live aus seo_pages (status=live) gerendert,
 * Cloudflare cached das Ergebnis. Wird aus public/index.php dispatcht
 * (nur Marketing-Host glulando.de).
 *
 *   GET /sitemap.xml   → alle live Ratgeber-Seiten + Silo-Hubs + Kern-Seiten + Tools
 *   GET /robots.txt    → erlaubt alles, verweist auf Sitemap
 *
 * v1.1 23.05.2026: + Gratis-Tools (public/tools/*.html) per glob automatisch
 *       in die Sitemap. Neue Tool-Dateien erscheinen ohne Code-Änderung.
 *       Macht die Tools zu auffindbaren, eigenständigen Linkmagnet-Seiten.
 *
 * Bei jedem Publish einer Seite ist sie sofort in der Sitemap (kein Rebuild).
 * Google Indexing-API-Ping läuft separat (SeoIndexingService, optional).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class SitemapController
{
    private const BASE = 'https://glulando.de';
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /sitemap.xml */
    public function xml(): void
    {
        header('Content-Type: application/xml; charset=UTF-8');
        header('Cache-Control: public, max-age=3600, s-maxage=21600');

        $urls = [];

        // Kern-Marketing-Seiten
        $urls[] = ['loc' => self::BASE . '/', 'pri' => '1.0', 'freq' => 'weekly'];
        $urls[] = ['loc' => self::BASE . '/ratgeber/', 'pri' => '0.8', 'freq' => 'daily'];

        // Silo-Hubs (jedes Silo mit min. 1 live Seite)
        $silos = $this->db->query(
            "SELECT silo, MAX(updated_at) AS lastmod FROM seo_pages
             WHERE status = 'live' GROUP BY silo ORDER BY silo"
        );
        foreach (($silos ?: []) as $s) {
            $urls[] = [
                'loc'  => self::BASE . '/ratgeber/' . rawurlencode($s->silo) . '/',
                'pri'  => '0.7',
                'freq' => 'weekly',
                'mod'  => $s->lastmod,
            ];
        }

        // Alle live Ratgeber-Seiten
        $pages = $this->db->query(
            "SELECT silo, slug, updated_at FROM seo_pages
             WHERE status = 'live' AND slug IS NOT NULL AND slug != ''
             ORDER BY updated_at DESC LIMIT 50000"
        );
        foreach (($pages ?: []) as $p) {
            $urls[] = [
                'loc'  => self::BASE . '/ratgeber/' . rawurlencode($p->silo) . '/' . rawurlencode($p->slug),
                'pri'  => '0.6',
                'freq' => 'monthly',
                'mod'  => $p->updated_at,
            ];
        }

        // Gratis-Tools (statische Linkmagnet-Seiten unter public/tools/)
        // Automatisch per glob — neue Tool-Dateien sind ohne Code-Änderung drin.
        $toolDir = __DIR__ . '/../../public/tools';
        if (is_dir($toolDir)) {
            $toolFiles = glob($toolDir . '/*.html') ?: [];
            sort($toolFiles);
            foreach ($toolFiles as $tf) {
                $urls[] = [
                    'loc'  => self::BASE . '/tools/' . rawurlencode(basename($tf)),
                    'pri'  => '0.5',
                    'freq' => 'monthly',
                    'mod'  => date('Y-m-d', (int)@filemtime($tf)),
                ];
            }
        }

        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $out .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $out .= '  <url><loc>' . htmlspecialchars($u['loc'], ENT_XML1) . '</loc>';
            if (!empty($u['mod'])) {
                $out .= '<lastmod>' . date('Y-m-d', strtotime($u['mod'])) . '</lastmod>';
            }
            $out .= '<changefreq>' . $u['freq'] . '</changefreq>';
            $out .= '<priority>' . $u['pri'] . '</priority></url>' . "\n";
        }
        $out .= '</urlset>';

        echo $out;
    }

    /** GET /robots.txt */
    public function robots(): void
    {
        header('Content-Type: text/plain; charset=UTF-8');
        header('Cache-Control: public, max-age=86400');
        echo "User-agent: *\n";
        echo "Allow: /\n\n";
        echo "Sitemap: " . self::BASE . "/sitemap.xml\n";
    }
}
