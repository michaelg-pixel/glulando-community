<?php
/**
 * glulando.de — SitemapController v1.2
 *
 * Dynamische XML-Sitemap + robots.txt für die SEO-Ratgeber-Seiten und das
 * öffentliche Community-Schaufenster. Kein statisches File — live gerendert,
 * Cloudflare cached. Wird aus public/index.php dispatcht (nur glulando.de).
 *
 *   GET /sitemap.xml   → Ratgeber-Seiten + Silo-Hubs + Kern + Tools +
 *                        öffentliche Community-Hubs/Posts (nur indexierbare)
 *   GET /robots.txt    → erlaubt alles, verweist auf Sitemap
 *
 * v1.2 26.05.2026: + Öffentliche Community-Schaufenster. Nur Communities mit
 *       public_indexable=1 (Aktivitäts-Schwelle erreicht) — sonst stünden
 *       noindex-Seiten in der Sitemap. Hub /c/{tenant} + einzelne öffentliche
 *       Posts /c/{tenant}/{id}-{slug}. visibility='public', id<>1.
 * v1.1 23.05.2026: + Gratis-Tools (public/tools/*.html) per glob automatisch.
 *
 * Bei jedem Publish einer Seite ist sie sofort in der Sitemap (kein Rebuild).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class SitemapController
{
    private const BASE = 'https://glulando.de';
    private const EXCLUDED_WEBAPP_ID = 1;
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

        // ── Öffentliches Community-Schaufenster (NUR indexierbare Communities) ──
        // public_indexable=1 = Aktivitäts-Schwelle erreicht. noindex-Communities
        // bleiben bewusst draußen, sonst Widerspruch zur robots-Direktive.
        $pubCommunities = $this->db->query(
            "SELECT id, subdomain, public_indexable_at FROM webapps
             WHERE status = 'active' AND visibility = 'public'
               AND public_indexable = 1 AND id <> ?
             ORDER BY id",
            [self::EXCLUDED_WEBAPP_ID]
        );
        foreach (($pubCommunities ?: []) as $c) {
            $urls[] = [
                'loc'  => self::BASE . '/c/' . rawurlencode($c->subdomain),
                'pri'  => '0.6',
                'freq' => 'daily',
                'mod'  => $c->public_indexable_at,
            ];
        }

        // Einzelne öffentliche Posts dieser Communities
        $cPosts = $this->db->query(
            "SELECT p.id, p.public_slug, p.content, p.created_at, w.subdomain
             FROM posts p
             JOIN webapps w ON w.id = p.webapp_id
             WHERE p.is_public = 1 AND p.archived_at IS NULL
               AND p.moderation_status = 'approved'
               AND w.status = 'active' AND w.visibility = 'public'
               AND w.public_indexable = 1 AND w.id <> ?
             ORDER BY p.created_at DESC LIMIT 40000",
            [self::EXCLUDED_WEBAPP_ID]
        );
        foreach (($cPosts ?: []) as $p) {
            $slug = $p->public_slug ?: CommunityPublicController::slugify((string)$p->content);
            $urls[] = [
                'loc'  => self::BASE . '/c/' . rawurlencode($p->subdomain) . '/' . (int)$p->id . '-' . rawurlencode($slug),
                'pri'  => '0.5',
                'freq' => 'weekly',
                'mod'  => $p->created_at,
            ];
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
