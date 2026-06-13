<?php
/**
 * TutorialVideoController v2.6
 * v2.6: + welcome_member-Eintrag in $ADMIN_PAGES (page_key='welcome_member').
 *       Damit kann der SuperAdmin im Dropdown ein eigenes Begruessungsvideo
 *       NUR fuer Member hinterlegen. Ausgespielt vom MemberWelcomePopupController
 *       + member-welcome-popup.js (nicht ueber getForPage). Diese Datei stellt
 *       nur die Pflege via UI bereit. Nur 1 Array-Zeile ergaenzt.
 * v2.5: + /admin/community-calendar in $ADMIN_PAGES (Auto-Post-Kalender).
 * v2.4: + /admin/affiliate-products in $ADMIN_PAGES (Affiliate-Produkte-Pflege).
 * v2.3: + $MEMBER_PAGES Whitelist (aktuell: /dashboard) — Member duerfen
 *       NUR Tutorial-Videos fuer explizit freigegebene Member-Seiten abrufen,
 *       Admin-Tutorials bleiben Admin/SuperAdmin vorbehalten.
 *       upsert() + index() akzeptieren jetzt auch Member-Pages, sodass der
 *       SuperAdmin im Dropdown ein Video pro /dashboard hinterlegen kann.
 * v2.2: + Welcome-Popup-Eintrag in $ADMIN_PAGES (page_key='welcome_popup'),
 *       damit der SuperAdmin im Dropdown ein Video fuer das einmalige
 *       Welcome-Modal beim ersten Admin-Login hinterlegen kann.
 *       Das Modal wird vom WelcomePopupController + admin-welcome-popup.js
 *       ausgespielt — diese Datei stellt nur die Pflege via UI bereit.
 * v2.1: Fix /admin -> /admin/home (reale Admin-Dashboard-Route); Alias-Fallback in getForPage
 * v2.0: + uploadToBunny() - direkter Datei-Upload zu Platform-Bunny (webapp_id=1)
 *       + erweiterte $ADMIN_PAGES Liste (~45 Seiten)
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

    // Alias-Mapping: Redirect-Route -> echter Ziel-Pfad.
    // Falls Video unter Alias gespeichert wurde (Legacy), wird es bei
    // Abfrage der Ziel-Route trotzdem gefunden und umgekehrt.
    private static array $PATH_ALIASES = [
        '/admin'      => '/admin/home',
        '/admin/home' => '/admin',
    ];

    // v2.3: Member-Pages-Whitelist. Member duerfen NUR diese Pages abrufen.
    // Hier bewusst klein gehalten — nur Pages mit echtem Tutorial-Bedarf.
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

    // --- SuperAdmin: alle Videos + Seiten-Katalog ----------------------------
    public function index(): void
    {
        $db = Database::getInstance();
        $rows = $db->query(
            "SELECT * FROM superadmin_tutorial_videos ORDER BY page_key ASC"
        );

        $byPage = [];
        foreach ($rows as $r) $byPage[$r->page_key] = $r;

        $pages = [];
        foreach (self::allPages() as $key => $label) {
            $v = $byPage[$key] ?? null;
            $pages[] = [
                'page_key'   => $key,
                'page_label' => $label,
                'has_video'  => $v !== null,
                'video'      => $v ? [
                    'id'          => (int)$v->id,
                    'video_type'  => $v->video_type,
                    'video_url'   => $v->video_url,
                    'video_id'    => $v->video_id,
                    'title'       => $v->title,
                    'description' => $v->description,
                    'is_active'   => (bool)$v->is_active,
                    'updated_at'  => $v->updated_at,
                ] : null,
            ];
        }

        Response::success(['pages' => $pages]);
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

        // v2.3: Akzeptiere sowohl ADMIN_PAGES als auch MEMBER_PAGES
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

        $videoId = $this->extractVideoId($videoType, $videoUrl);
        if (!$videoId) {
            Response::error('Konnte keine Video-ID aus der URL extrahieren', 400); return;
        }

        $db = Database::getInstance();
        $existing = $db->queryOne(
            "SELECT id FROM superadmin_tutorial_videos WHERE page_key = ?",
            [$pageKey]
        );

        if ($existing) {
            $db->execute(
                "UPDATE superadmin_tutorial_videos
                 SET video_type=?, video_url=?, video_id=?, title=?, description=?, is_active=?, updated_at=NOW()
                 WHERE page_key=?",
                [$videoType, $videoUrl, $videoId, $title ?: null, $description ?: null, $isActive, $pageKey]
            );
            $id = (int)$existing->id;
        } else {
            $db->execute(
                "INSERT INTO superadmin_tutorial_videos
                 (page_key, page_label, video_type, video_url, video_id, title, description, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$pageKey, $allPages[$pageKey], $videoType, $videoUrl, $videoId,
                 $title ?: null, $description ?: null, $isActive]
            );
            $id = (int)$db->lastInsertId();
        }

        Response::success(['id' => $id, 'video_id' => $videoId, 'message' => 'Tutorial-Video gespeichert']);
    }

    // --- SuperAdmin: Video loeschen ------------------------------------------
    public function delete(array $params): void
    {
        $pageKey = urldecode($params['page_key'] ?? '');
        if (!$pageKey) { Response::error('page_key fehlt', 400); return; }

        $db = Database::getInstance();
        $db->execute("DELETE FROM superadmin_tutorial_videos WHERE page_key = ?", [$pageKey]);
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
    // v2.3: Member duerfen jetzt ebenfalls — aber NUR fuer Pages aus
    //       $MEMBER_PAGES (aktuell /dashboard). Admin-Tutorials bleiben
    //       Admins/SuperAdmins vorbehalten (z.B. /admin/legal).
    // v2.1: Alias-Fallback. Wenn /admin angefragt aber nur /admin/home
    //       konfiguriert ist (oder umgekehrt), wird das Video trotzdem zurueckgegeben.
    public function getForPage(): void
    {
        $pageKey = trim($_GET['page'] ?? '');
        if (!$pageKey) { Response::success(['video' => null]); return; }

        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::success(['video' => null]); return; }

        $role = $authUser->role ?? null;
        $isAdmin  = in_array($role, ['admin', 'superadmin'], true);
        $isMember = $role === 'member';

        // Member duerfen ausschliesslich Member-Whitelist-Pages abrufen
        if ($isMember && !isset(self::$MEMBER_PAGES[$pageKey])) {
            Response::success(['video' => null]); return;
        }
        if (!$isAdmin && !$isMember) {
            Response::success(['video' => null]); return;
        }

        // Lookup-Kandidaten: Original + Alias falls vorhanden
        $candidates = [$pageKey];
        if (isset(self::$PATH_ALIASES[$pageKey])) {
            $candidates[] = self::$PATH_ALIASES[$pageKey];
        }

        $db = Database::getInstance();
        $placeholders = implode(',', array_fill(0, count($candidates), '?'));
        $v = $db->queryOne(
            "SELECT * FROM superadmin_tutorial_videos
             WHERE page_key IN ({$placeholders}) AND is_active = 1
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
