<?php
/**
 * TutorialVideoController v3.0
 * v3.0: welcome_member ist jetzt TENANT-SPEZIFISCH. Pro Community kann ein
 *       eigenes Begruessungsvideo hinterlegt werden (superadmin_tutorial_videos
 *       .tenant_id). Aenderungen NUR fuer page_key='welcome_member':
 *         - index() liefert je Community-Variante einen eigenen Eintrag
 *         - upsert()/delete() beruecksichtigen tenant_id
 *         - neue communities()-Methode liefert Community-Liste fuers Dropdown
 *       Alle anderen Videos bleiben global (tenant_id=NULL) und unveraendert.
 * v2.6: + welcome_member-Eintrag in $ADMIN_PAGES.
 * v2.5: + /admin/community-calendar in $ADMIN_PAGES.
 * v2.4: + /admin/affiliate-products in $ADMIN_PAGES.
 * v2.3: + $MEMBER_PAGES Whitelist (aktuell: /dashboard).
 * v2.2: + Welcome-Popup-Eintrag in $ADMIN_PAGES (page_key='welcome_popup').
 * v2.1: Fix /admin -> /admin/home; Alias-Fallback in getForPage.
 * v2.0: + uploadToBunny(); erweiterte $ADMIN_PAGES Liste.
 * SuperAdmin kann pro Admin-Seite ein Tutorial-Video (Vimeo/Bunny) hinterlegen.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\BunnyService;

class TutorialVideoController
{
    // Platform-WebApp fuer SuperAdmin-Bunny-Uploads (Glulando Insider Community)
    private const PLATFORM_WEBAPP_ID = 1;

    // v3.0: page_key, der tenant-spezifisch behandelt wird.
    private const TENANT_PAGE_KEY = 'welcome_member';

    // Alias-Mapping: Redirect-Route -> echter Ziel-Pfad.
    private static array $PATH_ALIASES = [
        '/admin'      => '/admin/home',
        '/admin/home' => '/admin',
    ];

    // v2.3: Member-Pages-Whitelist. Member duerfen NUR diese Pages abrufen.
    private static array $MEMBER_PAGES = [
        '/dashboard' => 'Mitglieder Dashboard',
    ];

    // Alle definierten Admin-Seiten (fuer Dropdown im SuperAdmin-UI)
    private static array $ADMIN_PAGES = [
        // Spezial: Einmaliges Welcome-Popup (nicht an Pfad gebunden)
        'welcome_popup'              => '🎬 Welcome-Popup (erster Login, einmalig)',
        'welcome_member'             => '🎬 Member-Begrüßung (erster Member-Login, einmalig)',

        // Dashboard & Core
        '/admin/home'                => 'Admin Dashboard',
        '/admin/settings'            => 'Einstellungen',
        '/admin/integrations'        => 'Integrationen',
        '/admin/branding'            => 'Branding',
        '/admin/plan'                => 'Abo / Plan',
        '/admin/credits'             => 'Credits',
        '/admin/analytics'           => 'Analytics',

        // Mitglieder & Community
        '/admin/members'             => 'Mitglieder',
        '/admin/community'           => 'Community',
        '/admin/community-calendar'  => 'Community-Kalender (Auto-Posts)',
        '/admin/spaces'              => 'Spaces',
        '/admin/fake-members'        => 'KI-Experten / Fake Members',
        '/admin/gamification'        => 'Gamification',
        '/admin/referral'            => 'Referral-System',
        '/admin/affiliates'          => 'Affiliates',
        '/admin/affiliate-products'  => 'Affiliate-Produkte',

        // Content & Kurse
        '/admin/courses'             => 'Kurse',
        '/admin/video-kurs'          => 'Video-Kurs Wizard',
        '/admin/quizzes'             => 'Quizzes',
        '/admin/webinars'            => 'Webinare',
        '/admin/vsls'                => 'VSLs',
        '/admin/contentflow'         => 'ContentFlow',
        '/admin/reel-generator'      => 'Reel Generator',
        '/admin/story-generator'     => 'Story Generator',
        '/admin/assets'              => 'Asset-Center',
        '/admin/rag'                 => 'Wissensdatenbank (RAG)',

        // Funnel & Landing
        '/admin/funnels'             => 'Funnel Builder',
        '/admin/landing-pages'       => 'Landing Pages',
        '/admin/product-catalog'     => 'Produkt-Katalog',

        // KI & Agents
        '/admin/bubble'              => 'Bubble / KI-Agent',
        '/admin/coaching-agent'      => 'Coaching Agent',
        '/admin/expert-team'         => 'Expert Team',
        '/admin/group-coaching'      => 'Gruppen-Coaching',
        '/admin/skills'              => 'Skills',

        // Kommunikation
        '/admin/booking'             => 'SmartBooking',
        '/admin/telephony'           => 'KI-Telefonie',
        '/admin/crm'                 => 'CRM',
        '/admin/push'                => 'Push-Benachrichtigungen',
        '/admin/email-templates'     => 'E-Mail-Templates',
        '/admin/notifications'       => 'Notifications',

        // Support & Legal
        '/admin/support'             => 'Support',
        '/admin/escalations'         => 'Eskalationen',
        '/admin/domains'             => 'Domains',
        '/admin/legal'               => 'Legal / DSGVO',
        '/admin/feature-pages'       => 'Feature-Seiten',
        '/admin/help-center'         => 'Hilfe-Center',
    ];

    // Kombinierte Liste fuer SuperAdmin-Validierung & Dropdown
    private static function allPages(): array
    {
        return self::$ADMIN_PAGES + self::$MEMBER_PAGES;
    }

    // v3.0: Community-Liste fuers Tenant-Dropdown (welcome_member).
    public function communities(): void
    {
        $db = Database::getInstance();
        $rows = $db->query(
            "SELECT tenant_id, name, subdomain
             FROM webapps
             WHERE tenant_id IS NOT NULL
             ORDER BY (tenant_id = 1) DESC, name ASC"
        );

        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'tenant_id' => (int)$r->tenant_id,
                'name'      => $r->name,
                'subdomain' => $r->subdomain,
            ];
        }
        Response::success(['communities' => $list]);
    }

    // --- SuperAdmin: alle Videos + Seiten-Katalog ----------------------------
    public function index(): void
    {
        $db = Database::getInstance();
        $rows = $db->query(
            "SELECT * FROM superadmin_tutorial_videos ORDER BY page_key ASC, tenant_id ASC"
        );

        // Globale Videos (tenant_id NULL) je page_key; welcome_member separat.
        $byPage = [];
        $welcomeMemberRows = [];
        foreach ($rows as $r) {
            if ($r->page_key === self::TENANT_PAGE_KEY) {
                $welcomeMemberRows[] = $r;
            } else {
                $byPage[$r->page_key] = $r;
            }
        }

        $pages = [];
        foreach (self::allPages() as $key => $label) {
            if ($key === self::TENANT_PAGE_KEY) continue; // v3.0: separat unten
            $v = $byPage[$key] ?? null;
            $pages[] = [
                'page_key'   => $key,
                'page_label' => $label,
                'has_video'  => $v !== null,
                'video'      => $v ? $this->videoArr($v) : null,
            ];
        }

        // v3.0: welcome_member je Community als eigenen Block ausliefern.
        $wmLabel = self::$ADMIN_PAGES[self::TENANT_PAGE_KEY] ?? 'Member-Begrüßung';
        $welcomeMember = [];
        foreach ($welcomeMemberRows as $r) {
            $welcomeMember[] = array_merge(
                ['tenant_id' => $r->tenant_id !== null ? (int)$r->tenant_id : null],
                $this->videoArr($r)
            );
        }

        Response::success([
            'pages'          => $pages,
            'welcome_member' => [
                'page_key'   => self::TENANT_PAGE_KEY,
                'page_label' => $wmLabel,
                'videos'     => $welcomeMember,
            ],
        ]);
    }

    private function videoArr(object $v): array
    {
        return [
            'id'          => (int)$v->id,
            'video_type'  => $v->video_type,
            'video_url'   => $v->video_url,
            'video_id'    => $v->video_id,
            'title'       => $v->title,
            'description' => $v->description,
            'is_active'   => (bool)$v->is_active,
            'updated_at'  => $v->updated_at,
        ];
    }

    // --- SuperAdmin: Datei zu Platform-Bunny hochladen -----------------------
    public function uploadToBunny(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }

        if (empty($_FILES['file'])) {
            Response::error('Keine Datei hochgeladen.', 400); return;
        }

        $file = $_FILES['file'];
        if (!empty($file['error']) && $file['error'] !== UPLOAD_ERR_OK) {
            Response::error('Upload-Fehler (Code ' . $file['error'] . ')', 400); return;
        }

        $maxSize = 512 * 1024 * 1024;
        if (($file['size'] ?? 0) > $maxSize) {
            Response::error('Max 500 MB.', 413); return;
        }

        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($ext, ['mp4', 'webm', 'mov', 'avi', 'mkv'], true)) {
            Response::error('Nur Video-Dateien erlaubt (mp4, webm, mov, avi, mkv).', 400); return;
        }

        $bunny = BunnyService::fromWebApp(self::PLATFORM_WEBAPP_ID);
        if (!$bunny) {
            Response::error('Platform-Bunny nicht konfiguriert. Bitte unter Integrationen einrichten (webapp_id=1).', 400);
            return;
        }

        $title = pathinfo($file['name'], PATHINFO_FILENAME);
        $title = preg_replace('/[^a-zA-Z0-9\s\-_\x{00C0}-\x{024F}]/u', '', $title) ?: 'Tutorial-Video';

        $result = $bunny->uploadFile($file['tmp_name'], $title);
        if (empty($result['success'])) {
            Response::error('Bunny-Upload fehlgeschlagen: ' . ($result['error'] ?? 'Unbekannt'), 500);
            return;
        }

        Response::success([
            'video_id'      => $result['video_id'],
            'embed_url'     => $result['embed_url'],
            'thumbnail_url' => $result['thumbnail_url'],
            'title'         => $title,
            'status'        => $result['status'],
        ], 'Video wird verarbeitet...');
    }

    // --- SuperAdmin: Video speichern/aktualisieren ---------------------------
    public function upsert(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);

        $pageKey     = trim($data['page_key'] ?? '');
        $videoType   = $data['video_type'] ?? 'vimeo';
        $videoUrl    = trim($data['video_url'] ?? '');
        $title       = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        $isActive    = isset($data['is_active']) ? (int)(bool)$data['is_active'] : 1;

        $allPages = self::allPages();
        if (!$pageKey || !isset($allPages[$pageKey])) {
            Response::error('Ungueltige Seite', 400); return;
        }
        if (!in_array($videoType, ['vimeo', 'bunny'], true)) {
            Response::error('Ungueltiger Video-Typ', 400); return;
        }
        if (!$videoUrl) {
            Response::error('Video-URL fehlt', 400); return;
        }

        // v3.0: tenant_id nur fuer welcome_member; sonst global (NULL).
        $tenantId = null;
        if ($pageKey === self::TENANT_PAGE_KEY) {
            $tenantId = isset($data['tenant_id']) ? (int)$data['tenant_id'] : 0;
            if ($tenantId <= 0) {
                Response::error('Bitte eine Community auswaehlen', 400); return;
            }
            $db0 = Database::getInstance();
            $exists = $db0->queryOne(
                "SELECT 1 FROM webapps WHERE tenant_id = ? LIMIT 1",
                [$tenantId]
            );
            if (!$exists) {
                Response::error('Unbekannte Community', 400); return;
            }
        }

        $videoId = $this->extractVideoId($videoType, $videoUrl);
        if (!$videoId) {
            Response::error('Konnte keine Video-ID aus der URL extrahieren', 400); return;
        }

        $db = Database::getInstance();

        // v3.0: tenant-bewusstes Lookup (NULL-sicher via <=> ).
        $existing = $db->queryOne(
            "SELECT id FROM superadmin_tutorial_videos WHERE page_key = ? AND tenant_id <=> ?",
            [$pageKey, $tenantId]
        );

        if ($existing) {
            $db->execute(
                "UPDATE superadmin_tutorial_videos
                 SET video_type=?, video_url=?, video_id=?, title=?, description=?, is_active=?, updated_at=NOW()
                 WHERE id=?",
                [$videoType, $videoUrl, $videoId, $title ?: null, $description ?: null, $isActive, (int)$existing->id]
            );
            $id = (int)$existing->id;
        } else {
            $db->execute(
                "INSERT INTO superadmin_tutorial_videos
                 (page_key, tenant_id, page_label, video_type, video_url, video_id, title, description, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$pageKey, $tenantId, $allPages[$pageKey], $videoType, $videoUrl, $videoId,
                 $title ?: null, $description ?: null, $isActive]
            );
            $id = (int)$db->lastInsertId();
        }

        Response::success(['id' => $id, 'video_id' => $videoId, 'message' => 'Tutorial-Video gespeichert']);
    }

    // --- SuperAdmin: Video loeschen ------------------------------------------
    // v3.0: fuer welcome_member wird tenant_id beruecksichtigt (?tenant_id=).
    public function delete(array $params): void
    {
        $pageKey = urldecode($params['page_key'] ?? '');
        if (!$pageKey) { Response::error('page_key fehlt', 400); return; }

        $db = Database::getInstance();

        if ($pageKey === self::TENANT_PAGE_KEY) {
            $tenantId = isset($_GET['tenant_id']) ? (int)$_GET['tenant_id'] : 0;
            if ($tenantId <= 0) { Response::error('tenant_id fehlt', 400); return; }
            $db->execute(
                "DELETE FROM superadmin_tutorial_videos WHERE page_key = ? AND tenant_id = ?",
                [$pageKey, $tenantId]
            );
        } else {
            $db->execute("DELETE FROM superadmin_tutorial_videos WHERE page_key = ?", [$pageKey]);
        }

        Response::success(['message' => 'Video geloescht']);
    }

    // --- SuperAdmin: Aktivierung umschalten ----------------------------------
    public function toggle(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $db = Database::getInstance();
        $db->execute("UPDATE superadmin_tutorial_videos SET is_active = 1 - is_active WHERE id = ?", [$id]);
        Response::success(['message' => 'Status geaendert']);
    }

    // --- Auth-User: Video fuer aktuelle Seite laden --------------------------
    // welcome_member wird NICHT hier ausgespielt, sondern vom
    // MemberWelcomePopupController. getForPage bleibt fuer Admin-/Member-Pages.
    public function getForPage(): void
    {
        $pageKey = trim($_GET['page'] ?? '');
        if (!$pageKey) { Response::success(['video' => null]); return; }

        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::success(['video' => null]); return; }

        $role = $authUser->role ?? null;
        $isAdmin  = in_array($role, ['admin', 'superadmin'], true);
        $isMember = $role === 'member';

        if ($isMember && !isset(self::$MEMBER_PAGES[$pageKey])) {
            Response::success(['video' => null]); return;
        }
        if (!$isAdmin && !$isMember) {
            Response::success(['video' => null]); return;
        }

        $candidates = [$pageKey];
        if (isset(self::$PATH_ALIASES[$pageKey])) {
            $candidates[] = self::$PATH_ALIASES[$pageKey];
        }

        $db = Database::getInstance();
        $placeholders = implode(',', array_fill(0, count($candidates), '?'));
        // v3.0: nur globale (tenant_id IS NULL) Videos hier — welcome_member
        // ist ausgeschlossen, da es nie ueber getForPage laeuft.
        $v = $db->queryOne(
            "SELECT * FROM superadmin_tutorial_videos
             WHERE page_key IN ({$placeholders}) AND is_active = 1 AND tenant_id IS NULL
             ORDER BY FIELD(page_key, {$placeholders})
             LIMIT 1",
            array_merge($candidates, $candidates)
        );

        if (!$v) { Response::success(['video' => null]); return; }

        Response::success([
            'video' => [
                'id'          => (int)$v->id,
                'page_key'    => $v->page_key,
                'video_type'  => $v->video_type,
                'video_url'   => $v->video_url,
                'video_id'    => $v->video_id,
                'title'       => $v->title,
                'description' => $v->description,
            ],
        ]);
    }

    // --- Hilfsfunktion: Video-ID extrahieren ---------------------------------
    private function extractVideoId(string $type, string $url): ?string
    {
        if ($type === 'vimeo') {
            if (preg_match('#(?:vimeo\.com/(?:video/)?|player\.vimeo\.com/video/)(\d+)#', $url, $m)) return $m[1];
            if (preg_match('/^\d+$/', $url)) return $url;
        } elseif ($type === 'bunny') {
            if (preg_match('#(?:embed|play)/(\d+)/([a-f0-9\-]+)#i', $url, $m)) return $m[1] . '/' . $m[2];
            if (strlen($url) < 200) return $url;
        }
        return null;
    }
}
