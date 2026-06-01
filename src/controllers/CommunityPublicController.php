<?php
/**
 * glulando.de — CommunityPublicController v1.4
 *
 * SSR öffentliches Community-Schaufenster unter glulando.de/c/{tenant}/...
 * Eigenständig — wird aus public/index.php via preg_match dispatcht (Marketing-
 * Host-Block, VOR Tenant-Resolution, host-fest auf glulando.de). Analog zu
 * RatgeberController.
 *
 * Routen (host = glulando.de):
 *   /c/{tenant}              → Community-Hub (Beschreibung + öffentliche Posts)
 *   /c/{tenant}/{id}-{slug}  → einzelner Post (read-only) + Soft-Wall
 *
 * Sichtbarkeit:
 *   1. Tenant: status='active' + visibility='public' (kein Opt-in-Toggle —
 *      öffentliche Communities sollen gefunden werden). secret/paid bleiben außen.
 *   2. Google-Index Community-Ebene: webapps.public_indexable (Schwellen-Cron).
 *      public_indexable=0 → komplette Community noindex,follow.
 *   3. Google-Index Post-Ebene (NEU v1.4): Auch wenn die Community indexierbar
 *      ist, wird ein EINZELNER Post nur auf index gesetzt, wenn er Substanz hat
 *      — Wortzahl >= POST_MIN_WORDS ODER mindestens ein ECHTER (menschlicher)
 *      Kommentar. Sonst noindex,follow. Schützt die Hauptdomain vor Masse an
 *      dünnem, kommentarlosem KI-Auto-Post-Content (Thin/Near-Duplicate). Der
 *      Hub bleibt von dieser Post-Regel unberührt.
 *
 * webapp_id=1 (Michaels eigene Community) ist komplett ausgenommen.
 *
 * v1.4 01.06.2026: Per-Post Index-Gate (postRobots()). Echter Kommentar =
 *      is_ai_reply=0 AND fake_member_id IS NULL. Wort-Schwelle 150.
 * v1.3 01.06.2026: Rechtslinks (Impressum/Datenschutz/AGB/Widerrufsbelehrung)
 *      für die jeweilige Community ermittelt und an beide Views durchgereicht
 *      ($legal). Nur tatsächlich veröffentlichte Seiten werden verlinkt
 *      (tenant-eigen ODER Plattform-Fallback) → keine toten Links.
 * v1.2 26.05.2026: is_discoverable als Voraussetzung entfernt — öffentliche
 *      Communities (visibility='public') sind automatisch Schaufenster.
 * v1.1 26.05.2026: slugify() — sinnlose No-Op-Zeile entfernt (Bug-Check).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;

class CommunityPublicController
{
    /** Michaels eigene Community — nie öffentliches Schaufenster. */
    private const EXCLUDED_WEBAPP_ID = 1;

    /** Mindest-Wortzahl, ab der ein Post auch ohne Kommentar indexiert wird. */
    private const POST_MIN_WORDS = 150;

    private const ROBOTS_INDEX  = 'index,follow,max-snippet:-1,max-image-preview:large';
    private const ROBOTS_NOINDEX = 'noindex,follow';

    /** Rechtslinks: page_type => Anzeigelabel. Reihenfolge = Footer-Reihenfolge. */
    private const LEGAL_TYPES = [
        'impressum'          => 'Impressum',
        'datenschutz'        => 'Datenschutz',
        'agb'                => 'AGB',
        'widerrufsbelehrung' => 'Widerruf',
    ];

    private const POST_COLS =
        "id, content, image_url, media_url, media_type, is_ai_generated,
         display_name_override, avatar_url_override, public_slug, created_at,
         likes_count, comments_count, is_pinned";

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Community-Hub: /c/{tenant} */
    public function hub(string $tenant): void
    {
        $wa = $this->loadPublicWebapp($tenant);
        if (!$wa) { $this->notFound(); return; }

        $posts = $this->db->query(
            "SELECT " . self::POST_COLS . " FROM posts
             WHERE webapp_id = ? AND is_public = 1 AND archived_at IS NULL
               AND moderation_status = 'approved'
             ORDER BY is_pinned DESC, created_at DESC LIMIT 50",
            [$wa->id]
        ) ?: [];

        $legal  = $this->loadLegalLinks((int)$wa->id, $wa->subdomain);
        $robots = ((int)$wa->public_indexable === 1)
            ? self::ROBOTS_INDEX
            : self::ROBOTS_NOINDEX;

        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: public, max-age=300, s-maxage=600');
        header('Vary: Accept-Encoding');
        require __DIR__ . '/../../public/views/community-public-hub.php';
    }

    /** Einzelner Post: /c/{tenant}/{id}-{slug} */
    public function post(string $tenant, int $id): void
    {
        $wa = $this->loadPublicWebapp($tenant);
        if (!$wa) { $this->notFound(); return; }

        $post = $this->db->queryOne(
            "SELECT " . self::POST_COLS . " FROM posts
             WHERE id = ? AND webapp_id = ? AND is_public = 1 AND archived_at IS NULL
               AND moderation_status = 'approved' LIMIT 1",
            [$id, $wa->id]
        );
        if (!$post) { $this->notFound(); return; }

        $related = $this->db->query(
            "SELECT id, content, public_slug, created_at FROM posts
             WHERE webapp_id = ? AND is_public = 1 AND archived_at IS NULL
               AND moderation_status = 'approved' AND id <> ?
             ORDER BY created_at DESC LIMIT 6",
            [$wa->id, $id]
        ) ?: [];

        $legal  = $this->loadLegalLinks((int)$wa->id, $wa->subdomain);
        $robots = $this->postRobots($wa, $post);

        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: public, max-age=300, s-maxage=600');
        header('Vary: Accept-Encoding');
        require __DIR__ . '/../../public/views/community-public-post.php';
    }

    /**
     * Robots-Direktive für einen EINZELNEN Post.
     *
     * Voraussetzung: Community ist indexierbar (public_indexable=1). Ist sie es
     * nicht, bleibt der gesamte Tenant noindex.
     *
     * Zusätzlich (Thin-Content-Schutz): index nur wenn der Post Substanz hat —
     *   - Wortzahl des reinen Textes >= POST_MIN_WORDS, ODER
     *   - mindestens ein echter menschlicher Kommentar (kein KI-Reply,
     *     kein Fake-Member).
     * Andernfalls noindex,follow (Link-Equity bleibt, Index-Müll nicht).
     */
    private function postRobots(object $wa, object $post): string
    {
        if ((int)$wa->public_indexable !== 1) {
            return self::ROBOTS_NOINDEX;
        }

        $words = str_word_count(trim(strip_tags((string)$post->content)));
        if ($words >= self::POST_MIN_WORDS) {
            return self::ROBOTS_INDEX;
        }

        $real = $this->db->queryOne(
            "SELECT 1 FROM comments
             WHERE post_id = ? AND is_ai_reply = 0 AND fake_member_id IS NULL
             LIMIT 1",
            [(int)$post->id]
        );

        return $real ? self::ROBOTS_INDEX : self::ROBOTS_NOINDEX;
    }

    /**
     * Lädt eine öffentliche Community per Subdomain.
     * Liefert null wenn: nicht gefunden / nicht active / nicht visibility=public /
     * webapp_id=1 (ausgenommen).
     */
    private function loadPublicWebapp(string $tenant): ?object
    {
        $wa = $this->db->queryOne(
            "SELECT id, name, subdomain, description, niche, logo_url, cover_image_url,
                    primary_color, accent_color, coach_display_name, coach_avatar_url,
                    coach_headline, coach_bio, coach_social_links, coach_profile_visible,
                    public_indexable, members_count
             FROM webapps
             WHERE subdomain = ? AND status = 'active' AND visibility = 'public'
               AND id <> ? LIMIT 1",
            [$tenant, self::EXCLUDED_WEBAPP_ID]
        );
        return $wa ?: null;
    }

    /**
     * Ermittelt die verfügbaren Rechtslinks für eine Community.
     *
     * Eine Seite gilt als verfügbar, wenn sie für die webapp_id veröffentlicht
     * ist ODER ein veröffentlichter Plattform-Fallback (webapp_id IS NULL)
     * existiert — exakt das Lookup-Verhalten von LegalPageController. Dadurch
     * entstehen keine toten Footer-Links.
     *
     * @return list<array{label:string,url:string}>
     */
    private function loadLegalLinks(int $webappId, string $subdomain): array
    {
        $rows = $this->db->query(
            "SELECT DISTINCT page_type FROM legal_pages
             WHERE published = TRUE AND page_type IN (?,?,?,?)
               AND (webapp_id = ? OR webapp_id IS NULL)",
            array_merge(array_keys(self::LEGAL_TYPES), [$webappId])
        ) ?: [];

        $available = [];
        foreach ($rows as $r) { $available[$r->page_type] = true; }

        $base  = 'https://' . rawurlencode($subdomain) . '.glulando.de/legal/';
        $links = [];
        foreach (self::LEGAL_TYPES as $type => $label) {
            if (!empty($available[$type])) {
                $links[] = ['label' => $label, 'url' => $base . $type];
            }
        }
        return $links;
    }

    /** Sprechender URL-Slug aus Post-Inhalt (Fallback wenn public_slug leer). */
    public static function slugify(string $text): string
    {
        $s = mb_strtolower(strip_tags($text));
        $s = strtr($s, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
        return substr($s, 0, 60) ?: 'beitrag';
    }

    private function notFound(): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=UTF-8');
        echo "<!DOCTYPE html><html lang='de'><head><meta charset='UTF-8'>"
           . "<meta name='viewport' content='width=device-width,initial-scale=1'>"
           . "<meta name='robots' content='noindex'>"
           . "<title>Community nicht gefunden</title>"
           . "<style>body{margin:0;font-family:-apple-system,sans-serif;background:#fafaf7;color:#0f0f0f;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:16px}.b{text-align:center;max-width:420px}h1{font-size:22px;margin:0 0 8px}p{color:#666;margin:0 0 18px}a{color:#a48530;font-weight:700;text-decoration:none}</style>"
           . "</head><body><div class='b'><h1>Community nicht gefunden</h1>"
           . "<p>Diese Community ist nicht öffentlich oder existiert nicht.</p>"
           . "<a href='/'>← Zur Startseite</a></div></body></html>";
    }
}
