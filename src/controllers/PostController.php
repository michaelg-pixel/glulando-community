<?php
/**
 * glulando.de — Post Controller v4.23
 * v4.23 (2026-08-06): + SICHTBARKEITSFILTER (posts.visible_user_id).
 *      Grundlage fuer den Workshop-Funnel (wsf_*): ein Post kann jetzt
 *      ausschliesslich fuer EINEN User sichtbar sein (visible_user_id gesetzt),
 *      alle anderen Member sehen ihn nicht. NULL = Verhalten wie bisher.
 *      Betroffene Lesepfade hier: feed(), show(), bookmarks(), toggleBookmark().
 *      Der Filter kommt zentral aus Glulando\Services\PostVisibility — bewusst
 *      NICHT inline dupliziert, weil eine vergessene Stelle einen Leak bedeutet
 *      (fremder Funnel-/Pitch-Post wird oeffentlich sichtbar).
 *      show() prueft zusaetzlich serverseitig per canSee(), damit auch der
 *      Direktlink (/dashboard?openPost={id}) nicht umgangen werden kann.
 * v4.22 (2026-07-24): + CTA-ABLAUF. resolveCta() liefert jetzt zusaetzlich
 *      `expires_at` (aus metadata.countdown_cta_expires) und das serverseitig
 *      berechnete Flag `expired`. Hintergrund: Kampagnen-Posts
 *      (CommunityCampaignController) setzen countdown_cta_expires, damit der
 *      CTA-Button nach Ablauf der Aktion deaktiviert wird. Das Countdown-
 *      Widget (community-countdown-post.js v1.3+) wertete das bereits aus —
 *      der separat gerenderte CTA-Button (community-cta-render.js) bekam das
 *      Feld aber nie, blieb daher aktiv und verlinkte weiter auf den Checkout,
 *      waehrend direkt darueber "Angebot nicht mehr verfuegbar" stand.
 *      `expired` wird BEWUSST serverseitig bestimmt (nicht im Browser), damit
 *      eine falsch gestellte oder manipulierte Client-Uhr den Button nicht
 *      reaktivieren kann. Zeitbasis ist UTC (DB speichert UTC, vgl.
 *      CommunityCampaignController v1.5). Rein additiv: Posts ohne
 *      countdown_cta_expires verhalten sich exakt wie bisher.
 * v4.21 (2026-07-18): + Admin-Anzeigename. Manuelle Admin-Posts nutzen jetzt
 *      den frei gewaehlten Namen (webapp_settings.community_admin_name) als
 *      display_name_override. Leer -> u.name (Verhalten wie bisher). Nur Admins;
 *      Member-Posts unveraendert. Zentral via CommunityDisplayNameHelper.
 * v4.20 (2026-06-27): FIX notify_members Deep-Link. Fallback-Link fuer den
 *      Broadcast war '/community/post/{id}' (SPA-Route existiert nicht ->
 *      Benachrichtigung oeffnete den Post nie). Jetzt '/dashboard?openPost={id}'
 *      (Handler: community-wa-open-post-from-url.js). Verknuepfte Posts
 *      (Kurs/Webinar) nutzen weiter ihre echte Salespage-URL.
 * v4.19 (2026-06-26): + notify_members (opt-in Member-Benachrichtigung). Admin
 *      kann beim Posten festlegen, dass aktive Member eine Benachrichtigung
 *      erhalten (In-App-Notification + Web-Push via PostBroadcastService).
 *      Gedacht v.a. fuer Kurs-Posts ("neuer Kurs in der Community"). Nur
 *      Admins koennen das Flag setzen (Member: immer ignoriert). Fail-silent:
 *      Broadcast-Fehler brechen das Posten nie ab. Frontend:
 *      member-wa-notify-members-toggle.js v1.0.
 * v4.18 (2026-06-17): MULTI-COMMUNITY-FEED-FIX. resolveWebApp() liess die v4.16
 *      webapp_id=1-Sperre auch fuer ECHTE Mitglieder von webapp 1 greifen
 *      (role!=admin) -> ein Member, der per Switcher die KI-Glulando-Community
 *      (webapp 1) waehlte, bekam weiterhin den Feed seiner Ursprungs-Community
 *      (Fallback auf $ownWebapp). Fix: Membership-Check zuerst; die Insider-Sperre
 *      greift nur noch, wenn der User KEIN Mitglied von webapp 1 ist (verhindert
 *      weiterhin versehentliches Posten/Lesen bei requestedWid=1 ohne Mitgliedschaft).
 * v4.17 (2026-06-12): show_in_feed — Admin kann beim Posten in einen Space
 *      festlegen, dass der Beitrag zusaetzlich im Hauptfeed erscheint (Post
 *      bleibt im Space sichtbar). Gespeichert als metadata.show_in_feed=true.
 *      feed()-WHERE nimmt solche Posts zusaetzlich auf (JSON_EXTRACT). Nur
 *      Admins koennen das Flag setzen (Member: immer ignoriert). Kein
 *      Schema-Change (metadata-JSON existiert bereits). Frontend:
 *      member-wa-space-feed-toggle.js v1.0.
 * v4.16 (2026-06-07): resolveWebApp() — webapp_id=1 (SuperAdmin-Insider) ist
 *      kein gueltiges Post-Ziel fuer normale Member, auch wenn das Frontend
 *      faelschlich requestedWid=1 sendet (z.B. bei Doppel-Mitgliedschaft).
 *      Sonst landeten Post + Gamification-Punkte in der falschen Community und
 *      waren im eigenen Dashboard unsichtbar. Nur admin/superadmin duerfen
 *      dorthin posten. Member fallen auf die eigene Webapp zurueck.
 * v4.15 (2026-05-28): buildCtaMetadata() akzeptiert cta_primary_style (Whitelist:
 *      classic/sunset/purple/gold/dark/outline/fire/neon). Wird als metadata.cta.style
 *      gespeichert und von resolveCta() (v4.3) ans Frontend gereicht. Zweiter
 *      (Founder-)Button bleibt server-seitig unterstuetzt, wird aber von der neuen
 *      Composer-UI (v5.11) nicht mehr gesendet.
 * v4.14 (2026-05-25): create() akzeptiert is_ai_generated (nur Admins). Ermoeglicht
 *      Ein-Klick-Posten aus der Verkaufs-Analyse mit Pflicht-Label "KI-generiert"
 *      (EU AI Act Art. 50). Member koennen das Flag nicht setzen (immer 0).
 * v4.13 (2026-05-18): feed() — Events aus Event-Spaces werden jetzt auch im
 *      Hauptfeed angezeigt (zusaetzlich zum Event-Space). Vorher: harter Filter
 *      p.space_id IS NULL hat alle Event-Posts (z.B. space_id=34) versteckt.
 *      Neu: p.space_id IS NULL OR space_type='event'. bookmarks() unveraendert
 *      (keine space_id-Filter dort).
 * v4.12 (2026-05-17): resolveSalespageUrls() — Course-Fallback nutzt jetzt c.slug
 *      statt (int)id. Vorher wurde "/courses/47" generiert → SPA-Route /courses/:slug
 *      erwartet aber String-Slug, API.get('/courses/47') liefert 404.
 *      Neue Logik: 1) landing_page.slug (/p/{lp_slug}) wenn vorhanden,
 *      2) course.slug (/courses/{slug}), 3) Fallback /courses/{id}.
 * v4.11 (2026-05-11): Event-Spaces nur fuer Admins postbar. Members bekommen 403
 *      beim POST in einen space_type='event'. Zusaetzlich: buildEventMetadata()
 *      wird nur fuer Admins ausgewertet (verhindert event-Daten von Members
 *      ueber andere Spaces / Curl-Bypass).
 * v4.10 (2026-05-11): create() — postId wird jetzt an MemberActivityHooks::onPostCreated
 *      durchgereicht (4. Argument). Vorher: reference_id in gamification_points
 *      blieb NULL fuer Posts, Tracking pro Post nicht moeglich.
 * v4.9 (2026-05-10): getWebApp() nutzt active_webapp_id zuerst → Cross-Tenant-Fix
 * v4.8 (2026-05-10): + is_ai_generated IMMER im API-Response (feed/bookmarks/show/create).
 * v4.7: + Event-Metadata Handling (metadata.event) + RSVP-Counts in feed/show/bookmarks
 * v4.6: + is_ai_reply im show() Comment-Output (fuer KI-Badge in Frontend)
 * v4.5: + WHERE p.archived_at IS NULL in feed() & bookmarks()
 * v4.4: Auto-Reply auch fuer Community-Posts (ohne space_id) triggern
 * v4.3: resolveCta() reicht metadata.cta.style an Frontend (8 Design-Varianten)
 * v4.2: + Scarcity aus metadata.scarcity
 * v4.1.1: Hotfix resolveCta() return
 * v4.1: Fallback salespage_url
 * v4.0: + metadata.cta Handling (Founder-Gating)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MemberActivityHooks;
use Glulando\Services\SpaceAutoReplyService;
use Glulando\Services\CreditService;
use Glulando\Services\PremiumContentGuard;
use Glulando\Services\PostBroadcastService;
use Glulando\Services\CommunityDisplayNameHelper;
use Glulando\Services\PostVisibility;

class PostController
{
    private Database $db;
    private const FEED_LIMIT = 20;
    private const MAX_CONTENT_LENGTH = 5000;
    private const CTA_STYLES = ['classic','sunset','purple','gold','dark','outline','fire','neon'];
    private const LINKED_FALLBACK_URL = [
        'course'   => '/courses/',
        'webinar'  => '/webinars/',
        'vsl'      => '/vsl/',
        'coaching' => '/coaching/',
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    private function resolveWebApp(object $user, ?int $requestedWid = null): object
    {
        $ownWebapp = $this->getWebApp($user);
        if (!$requestedWid || $requestedWid === (int)$ownWebapp->id) return $ownWebapp;

        // Ziel-Webapp muss existieren + aktiv sein.
        $wa = $this->db->queryOne("SELECT id, tenant_id, founder_cutoff_date FROM webapps WHERE id = ? AND status = 'active'", [$requestedWid]);
        if (!$wa) return $ownWebapp;

        // Mitgliedschaft ist die zentrale Bedingung: Wer Mitglied ist, darf
        // die Community sehen/bespielen (Multi-Community via Switcher).
        $mem = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$user->sub, $requestedWid]);

        // v4.16/v4.18: webapp_id=1 (SuperAdmin-Insider) bleibt fuer NICHT-Mitglieder
        // gesperrt — auch wenn das Frontend faelschlich requestedWid=1 sendet.
        // ECHTE Mitglieder (z.B. Doppel-Mitgliedschaft KI-Glulando + eigene
        // Community) duerfen jedoch rein, sonst sehen sie dort nie den Feed.
        if ($requestedWid === 1 && !$mem) {
            $ur = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
            if (!in_array($ur->role ?? '', ['admin','superadmin'], true)) return $ownWebapp;
        }

        if (!$mem) return $ownWebapp;
        return $wa;
    }

    private function isFounder(int $userId, object $webapp): bool
    {
        if (empty($webapp->founder_cutoff_date)) return false;
        $u = $this->db->queryOne("SELECT role, created_at, tenant_id FROM users WHERE id = ?", [$userId]);
        if (!$u) return false;
        if (in_array($u->role, ['admin','superadmin']) && (int)$u->tenant_id === (int)$webapp->tenant_id) return true;
        return strtotime($u->created_at) <= strtotime($webapp->founder_cutoff_date);
    }

    /**
     * v4.22: + expires_at / expired.
     *
     * Kampagnen-Posts setzen metadata.countdown_cta_expires (UTC-String
     * 'Y-m-d H:i:s'). Nach diesem Zeitpunkt soll der CTA-Button nicht mehr
     * anklickbar sein — die Aktion ist vorbei, der Checkout-Link darf nicht
     * weiter beworben werden.
     *
     * `expired` wird hier SERVERSEITIG berechnet und nicht dem Browser
     * ueberlassen: eine falsch gestellte Client-Uhr wuerde einen abgelaufenen
     * Button sonst wieder aktivieren. `expires_at` wird zusaetzlich
     * mitgeliefert, damit das Frontend waehrend einer offenen Sitzung selbst
     * nachziehen kann (Post laeuft ab, ohne dass neu geladen wird).
     *
     * Fail-safe: fehlt/ungueltig -> keine Felder, Verhalten wie vor v4.22.
     */
    private function resolveCta($metadataRaw, bool $isFounder): ?array
    {
        if (!$metadataRaw) return null;
        $m = is_array($metadataRaw) ? $metadataRaw : json_decode($metadataRaw, true);
        if (!is_array($m) || empty($m['cta'])) return null;
        $cta = $m['cta']; $out = [];
        if (!empty($cta['style'])) $out['style'] = (string)$cta['style'];
        if (!empty($cta['primary']['url'])) {
            $out['primary'] = ['url' => (string)$cta['primary']['url'], 'text' => (string)($cta['primary']['text'] ?? 'Jetzt sichern')];
        }
        if ($isFounder && !empty($cta['founder']['url'])) {
            $out['founder'] = ['url' => (string)$cta['founder']['url'], 'text' => (string)($cta['founder']['text'] ?? 'Bestandskunden')];
        }
        if (!$out) return null;

        // v4.22: Ablauf des Angebots (CTA-Deaktivierung).
        $expRaw = trim((string)($m['countdown_cta_expires'] ?? ''));
        if ($expRaw !== '') {
            // DB speichert UTC ohne Zonen-Suffix -> explizit als UTC parsen.
            $ts = strtotime($expRaw . ' UTC');
            if ($ts === false) $ts = strtotime($expRaw);
            if ($ts !== false) {
                $out['expires_at'] = gmdate('Y-m-d H:i:s', $ts);
                $out['expired']    = $ts <= time();
            }
        }
        return $out;
    }

    private function resolveScarcity($metadataRaw): ?array
    {
        if (!$metadataRaw) return null;
        $m = is_array($metadataRaw) ? $metadataRaw : json_decode($metadataRaw, true);
        if (!is_array($m) || empty($m['scarcity']['text']) || empty($m['scarcity']['expires_at'])) return null;
        $exp = $m['scarcity']['expires_at'];
        return ['text' => (string)$m['scarcity']['text'], 'expires_at' => (string)$exp, 'expired' => strtotime($exp) < time()];
    }

    private function resolveEvent($metadataRaw): ?array
    {
        if (!$metadataRaw) return null;
        $m = is_array($metadataRaw) ? $metadataRaw : json_decode($metadataRaw, true);
        if (!is_array($m) || empty($m['event']) || empty($m['event']['starts_at'])) return null;
        $e = $m['event'];
        return [
            'starts_at'     => (string)$e['starts_at'],
            'duration_min'  => isset($e['duration_min']) ? (int)$e['duration_min'] : null,
            'location'      => isset($e['location']) ? (string)$e['location'] : null,
            'location_type' => in_array($e['location_type'] ?? '', ['online','offline','hybrid']) ? $e['location_type'] : 'online',
            'rsvp_enabled'  => !empty($e['rsvp_enabled']),
        ];
    }

    private function buildCtaMetadata(array $input): ?array
    {
        $cta = [];
        $pu = trim((string)($input['cta_primary_url'] ?? '')); $pt = trim((string)($input['cta_primary_text'] ?? ''));
        $fu = trim((string)($input['cta_founder_url'] ?? '')); $ft = trim((string)($input['cta_founder_text'] ?? ''));
        if ($pu && filter_var($pu, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $pu)) {
            $cta['primary'] = ['url' => mb_substr($pu, 0, 500), 'text' => mb_substr($pt ?: 'Jetzt sichern', 0, 80)];
        }
        if ($fu && filter_var($fu, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $fu)) {
            $cta['founder'] = ['url' => mb_substr($fu, 0, 500), 'text' => mb_substr($ft ?: 'Bestandskunden', 0, 80)];
        }
        // v4.15: Button-Design (Whitelist gegen Injection; nur wenn primaerer Button gesetzt)
        if (!empty($cta['primary'])) {
            $st = trim((string)($input['cta_primary_style'] ?? ''));
            if (in_array($st, self::CTA_STYLES, true)) $cta['style'] = $st;
        }
        return $cta ? ['cta' => $cta] : null;
    }

    private function buildEventMetadata(array $input): ?array
    {
        if (empty($input['event']) || !is_array($input['event'])) return null;
        $e = $input['event'];
        $startsAt = trim((string)($e['starts_at'] ?? ''));
        if ($startsAt === '' || strtotime($startsAt) === false) return null;
        $event = ['starts_at' => date('c', strtotime($startsAt))];
        if (!empty($e['duration_min'])) {
            $d = (int)$e['duration_min'];
            if ($d > 0 && $d <= 60 * 24 * 14) $event['duration_min'] = $d;
        }
        if (!empty($e['location'])) $event['location'] = mb_substr((string)$e['location'], 0, 500);
        $lt = $e['location_type'] ?? 'online';
        $event['location_type'] = in_array($lt, ['online','offline','hybrid']) ? $lt : 'online';
        $event['rsvp_enabled'] = !empty($e['rsvp_enabled']);
        return ['event' => $event];
    }

    private function fetchRsvpData(array $postIds, int $userId): array
    {
        if (empty($postIds)) return ['counts' => [], 'mine' => []];
        $ph = implode(',', array_fill(0, count($postIds), '?'));
        $counts = []; $mine = [];
        $rows = $this->db->query("SELECT post_id, status, COUNT(*) as cnt FROM post_rsvps WHERE post_id IN ({$ph}) GROUP BY post_id, status", $postIds);
        foreach ($rows as $r) { $counts[$r->post_id][$r->status] = (int)$r->cnt; }
        $rows = $this->db->query("SELECT post_id, status FROM post_rsvps WHERE user_id = ? AND post_id IN ({$ph})", array_merge([$userId], $postIds));
        foreach ($rows as $r) { $mine[$r->post_id] = $r->status; }
        return ['counts' => $counts, 'mine' => $mine];
    }

    public function feed(array $params): void
    {
        $user = $this->getAuthUser();
        $requestedWid = isset($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        $webapp = $this->resolveWebApp($user, $requestedWid ?: null);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min((int) ($_GET['limit'] ?? self::FEED_LIMIT), 50);
        $offset = ($page - 1) * $limit;
        $search = trim($_GET['search'] ?? '');

        // v4.13: Hauptfeed zeigt Posts ohne Space + Event-Space-Posts.
        // v4.17: + Space-Posts mit metadata.show_in_feed=true (Admin-Opt-in).
        //   JSON_EXTRACT auf den metadata-JSON; greift nur fuer aktiv markierte
        //   Beitraege. Post bleibt zusaetzlich im Space sichtbar (kein Move).
        $where = "p.webapp_id = ? AND (p.space_id IS NULL OR p.space_id IN (SELECT id FROM community_spaces WHERE webapp_id = ? AND space_type = 'event' AND status = 'active') OR JSON_EXTRACT(p.metadata, '$.show_in_feed') = true) AND p.chat_room_id IS NULL AND p.archived_at IS NULL";
        $binds = [$webapp->id, $webapp->id];

        // v4.23: Userbezogene Funnel-Posts nur beim jeweiligen Teilnehmer.
        // Reihenfolge ist wichtig — Bind direkt nach den webapp_id-Binds und
        // VOR dem optionalen Such-Bind, passend zur Platzhalter-Position.
        $where .= " AND " . PostVisibility::sql('p');
        $binds = array_merge($binds, PostVisibility::bind((int)$user->sub));

        if ($search !== '') { $where .= ' AND p.content LIKE ?'; $binds[] = '%' . $search . '%'; }

        $total = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts p WHERE {$where}", $binds);

        $posts = $this->db->query(
            "SELECT p.id, p.user_id, p.content, p.media_url, p.media_type, p.image_url, p.likes_count, p.comments_count, p.is_pinned, p.is_ai_generated, p.created_at, p.last_activity_at, p.linked_type, p.linked_id, p.fake_member_id, p.metadata, COALESCE(p.display_name_override, u.name) as author_name, COALESCE(p.avatar_url_override, u.avatar_url) as author_avatar, CASE WHEN p.fake_member_id IS NOT NULL THEN 'member' ELSE u.role END as author_role FROM posts p JOIN users u ON u.id = p.user_id WHERE {$where} ORDER BY p.is_pinned DESC, COALESCE(p.last_activity_at, p.created_at) DESC LIMIT ? OFFSET ?",
            array_merge($binds, [$limit, $offset])
        );

        $postIds = array_column($posts, 'id');
        $myReactions = []; $reactionCounts = []; $myBookmarks = [];
        if (!empty($postIds)) {
            $ph = implode(',', array_fill(0, count($postIds), '?'));
            $rows = $this->db->query("SELECT post_id, reaction_type FROM likes WHERE user_id = ? AND post_id IN ({$ph})", array_merge([$user->sub], $postIds));
            foreach ($rows as $r) $myReactions[$r->post_id] = $r->reaction_type;
            $rows = $this->db->query("SELECT post_id, reaction_type, COUNT(*) as cnt FROM likes WHERE post_id IN ({$ph}) GROUP BY post_id, reaction_type", $postIds);
            foreach ($rows as $r) { $reactionCounts[$r->post_id][$r->reaction_type] = (int) $r->cnt; }
            $rows = $this->db->query("SELECT post_id FROM post_bookmarks WHERE user_id = ? AND post_id IN ({$ph})", array_merge([$user->sub], $postIds));
            foreach ($rows as $r) $myBookmarks[$r->post_id] = true;
        }
        $rsvpData = $this->fetchRsvpData($postIds, (int)$user->sub);

        $salespageUrls = $this->resolveSalespageUrls($posts, $webapp->id);
        $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin']);
        $isFounder = $this->isFounder((int)$user->sub, $webapp);

        $items = array_map(function($p) use ($user, $myReactions, $reactionCounts, $isAdmin, $salespageUrls, $myBookmarks, $isFounder, $rsvpData) {
            $item = $this->formatPost($p, $user->sub, $myReactions[$p->id] ?? null, $reactionCounts[$p->id] ?? [], $isAdmin);
            $item['is_admin'] = $isAdmin;
            $item['bookmarked_by_me'] = isset($myBookmarks[$p->id]);
            $cta = $this->resolveCta($p->metadata ?? null, $isFounder);
            if ($cta) $item['cta'] = $cta;
            $scarcity = $this->resolveScarcity($p->metadata ?? null);
            if ($scarcity) $item['scarcity'] = $scarcity;
            $event = $this->resolveEvent($p->metadata ?? null);
            if ($event) {
                $event['rsvp_counts'] = $rsvpData['counts'][$p->id] ?? [];
                $event['my_rsvp']     = $rsvpData['mine'][$p->id] ?? null;
                $item['event'] = $event;
            }
            if ($p->linked_type && $p->linked_id) {
                $item['linked_type'] = $p->linked_type; $item['linked_id'] = (int)$p->linked_id;
                $item['salespage_url'] = $salespageUrls[$p->linked_type . ':' . $p->linked_id] ?? null;
            }
            return $item;
        }, $posts);

        Response::success(['posts' => $items, 'is_admin' => $isAdmin, 'is_founder' => $isFounder, 'search' => $search, 'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) $total->cnt, 'total_pages' => ceil((int) $total->cnt / $limit)]]);
    }

    /**
     * v4.12: Course-Fallback nutzt jetzt course.slug statt numerischer ID.
     * Prioritaet: 1) landing_page.slug (alte Salespages /p/{slug}),
     *             2) course.slug (/courses/{slug}, matched SPA-Route),
     *             3) Fallback /courses/{id} (nur falls Kurs geloescht).
     */
    private function resolveSalespageUrls(array $posts, int $webappId): array
    {
        $urls = []; $courseIds = []; $webinarIds = [];
        foreach ($posts as $p) {
            $lt = $p->linked_type ?? null; $li = $p->linked_id ?? null;
            if (!$lt || !$li) continue;
            if (isset(self::LINKED_FALLBACK_URL[$lt])) {
                $urls[$lt . ':' . $li] = self::LINKED_FALLBACK_URL[$lt] . (int)$li;
            }
            if ($lt === 'course')  $courseIds[]  = (int)$li;
            if ($lt === 'webinar') $webinarIds[] = (int)$li;
        }
        if (!empty($courseIds)) {
            $ph = implode(',', array_fill(0, count($courseIds), '?'));
            $rows = $this->db->query("SELECT c.id, c.slug AS course_slug, lp.slug AS lp_slug FROM courses c LEFT JOIN landing_pages lp ON lp.id = c.salespage_id WHERE c.id IN ({$ph}) AND c.webapp_id = ?", array_merge($courseIds, [$webappId]));
            foreach ($rows as $r) {
                if (!empty($r->lp_slug)) {
                    $urls['course:' . $r->id] = '/p/' . $r->lp_slug;
                } elseif (!empty($r->course_slug)) {
                    $urls['course:' . $r->id] = '/courses/' . $r->course_slug;
                }
            }
        }
        if (!empty($webinarIds)) { $ph = implode(',', array_fill(0, count($webinarIds), '?')); $rows = $this->db->query("SELECT id, slug FROM webinars WHERE id IN ({$ph}) AND webapp_id = ?", array_merge($webinarIds, [$webappId])); foreach ($rows as $r) { if ($r->slug) $urls['webinar:' . $r->id] = '/webinar/' . $r->slug; } }
        return $urls;
    }

    /** v4.23: + Sichtbarkeits-Guard (visible_user_id) beim Bookmark-Toggle. */
    public function toggleBookmark(array $params): void
    { $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $postId = (int) ($params['id'] ?? 0); $post = $this->db->queryOne("SELECT id, webapp_id, visible_user_id FROM posts WHERE id = ?", [$postId]); if (!$post) Response::error('Post nicht gefunden.', 404); if (!PostVisibility::canSee($post, (int)$user->sub)) Response::error('Post nicht gefunden.', 404); if ((int)$post->webapp_id !== (int)$webapp->id) { $mem = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$user->sub, $post->webapp_id]); if (!$mem) Response::error('Kein Zugang.', 403); } $existing = $this->db->queryOne("SELECT id FROM post_bookmarks WHERE post_id = ? AND user_id = ?", [$postId, $user->sub]); if ($existing) { $this->db->execute("DELETE FROM post_bookmarks WHERE post_id = ? AND user_id = ?", [$postId, $user->sub]); Response::success(['bookmarked' => false]); } else { $this->db->insert("INSERT INTO post_bookmarks (post_id, user_id) VALUES (?, ?)", [$postId, $user->sub]); Response::success(['bookmarked' => true]); } }

    /** v4.23: + Sichtbarkeitsfilter (ein Post kann nachtraeglich userbezogen werden). */
    public function bookmarks(): void
    { $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $page = max(1, (int) ($_GET['page'] ?? 1)); $limit = 20; $offset = ($page - 1) * $limit; $isFounder = $this->isFounder((int)$user->sub, $webapp);
    $visSql = PostVisibility::sql('p'); $visBind = PostVisibility::bind((int)$user->sub);
    $total = $this->db->queryOne("SELECT COUNT(*) as cnt FROM post_bookmarks pb JOIN posts p ON p.id = pb.post_id WHERE pb.user_id = ? AND p.webapp_id = ? AND p.archived_at IS NULL AND {$visSql}", array_merge([$user->sub, $webapp->id], $visBind));
    $posts = $this->db->query("SELECT p.id, p.user_id, p.content, p.media_url, p.media_type, p.image_url, p.likes_count, p.comments_count, p.is_pinned, p.is_ai_generated, p.created_at, p.linked_type, p.linked_id, p.fake_member_id, p.metadata, COALESCE(p.display_name_override, u.name) as author_name, COALESCE(p.avatar_url_override, u.avatar_url) as author_avatar, CASE WHEN p.fake_member_id IS NOT NULL THEN 'member' ELSE u.role END as author_role FROM post_bookmarks pb JOIN posts p ON p.id = pb.post_id JOIN users u ON u.id = p.user_id WHERE pb.user_id = ? AND p.webapp_id = ? AND p.archived_at IS NULL AND {$visSql} ORDER BY pb.created_at DESC LIMIT ? OFFSET ?", array_merge([$user->sub, $webapp->id], $visBind, [$limit, $offset]));
    $salespageUrls = $this->resolveSalespageUrls($posts, $webapp->id);
    $rsvpData = $this->fetchRsvpData(array_column($posts, 'id'), (int)$user->sub);
    $items = array_map(function($p) use ($user, $isFounder, $salespageUrls, $rsvpData) {
        $it = array_merge($this->formatPost($p, $user->sub, null, [], false), ['bookmarked_by_me' => true]);
        $cta = $this->resolveCta($p->metadata ?? null, $isFounder); if ($cta) $it['cta'] = $cta;
        $sc = $this->resolveScarcity($p->metadata ?? null); if ($sc) $it['scarcity'] = $sc;
        $ev = $this->resolveEvent($p->metadata ?? null);
        if ($ev) { $ev['rsvp_counts'] = $rsvpData['counts'][$p->id] ?? []; $ev['my_rsvp'] = $rsvpData['mine'][$p->id] ?? null; $it['event'] = $ev; }
        if ($p->linked_type && $p->linked_id) { $it['linked_type'] = $p->linked_type; $it['linked_id'] = (int)$p->linked_id; $it['salespage_url'] = $salespageUrls[$p->linked_type . ':' . $p->linked_id] ?? null; }
        return $it;
    }, $posts);
    Response::success(['posts' => $items, 'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) $total->cnt, 'total_pages' => ceil((int) $total->cnt / $limit)]]); }

    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $input = $this->getJsonInput();
        $targetWid = isset($input['webapp_id']) ? (int)$input['webapp_id'] : 0;
        $webapp = $this->resolveWebApp($user, $targetWid ?: null);
        $content = trim($input['content'] ?? '');
        $mediaUrl = $input['media_url'] ?? null;
        $mediaType = $input['media_type'] ?? 'none';
        $imageUrl = $input['image_url'] ?? null;
        $spaceId = isset($input['space_id']) ? (int)$input['space_id'] : null;

        if (empty($content) && empty($mediaUrl) && empty($imageUrl)) { Response::error('Post braucht Text, Bild oder Video.', 422); return; }
        if (mb_strlen($content) > self::MAX_CONTENT_LENGTH) { Response::error('Max ' . self::MAX_CONTENT_LENGTH . ' Zeichen.', 422); return; }
        if (!in_array($mediaType, ['image', 'video', 'bunny_video', 'none'])) $mediaType = 'none';
        if ($mediaType !== 'none' && empty($mediaUrl)) $mediaType = 'none';

        // v4.11: Admin-Check frueh laden (wird mehrfach gebraucht)
        $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRecord->role ?? '', ['admin','superadmin']);

        if ($spaceId) {
            $space = $this->db->queryOne("SELECT id, space_type FROM community_spaces WHERE id = ? AND webapp_id = ? AND status = 'active'", [$spaceId, $webapp->id]);
            if (!$space) {
                $spaceId = null;
            } elseif ($space->space_type === 'event' && !$isAdmin) {
                // v4.11: Event-Spaces sind read-only fuer Members
                Response::error('Nur Admins koennen Termine im Event-Space anlegen.', 403);
                return;
            }
        }

        if ($spaceId) { $guard = new PremiumContentGuard(); $q = $guard->check($webapp->id, $spaceId, $content, $mediaUrl); if (!$q['pass']) { Response::error($q['feedback'], 422); return; } }
        $linkedType = in_array($input['linked_type'] ?? '', ['course','webinar','vsl','coaching']) ? $input['linked_type'] : null; $linkedId = $linkedType ? ((int)($input['linked_id'] ?? 0) ?: null) : null;
        // v4.14: is_ai_generated nur fuer Admins setzbar (EU AI Act Art. 50 Pflicht-Label)
        $isAiGenerated = ($isAdmin && !empty($input['is_ai_generated'])) ? 1 : 0;
        // v4.21: Admin-Anzeigename (webapp_settings.community_admin_name) als
        // display_name_override. Nur fuer Admins; leer -> NULL (u.name via COALESCE).
        $displayNameOverride = null;
        if ($isAdmin) {
            try { $displayNameOverride = CommunityDisplayNameHelper::adminName((int)$webapp->id); }
            catch (\Throwable $e) { error_log('[PostController] adminName: ' . $e->getMessage()); }
        }
        $metadataJson = null;
        $metaArr = [];
        if ($isAdmin) {
            $cta = $this->buildCtaMetadata($input);
            if ($cta) $metaArr = array_merge($metaArr, $cta);
            // v4.11: Event-Metadata nur fuer Admins (verhindert Bypass via Curl)
            $eventMeta = $this->buildEventMetadata($input);
            if ($eventMeta) $metaArr = array_merge($metaArr, $eventMeta);
            // v4.17: show_in_feed — nur fuer Admins, nur sinnvoll wenn in einen
            // Space gepostet wird (Post ohne space_id ist ohnehin im Feed).
            if ($spaceId && !empty($input['show_in_feed'])) {
                $metaArr['show_in_feed'] = true;
            }
        }
        if (!empty($metaArr)) $metadataJson = json_encode($metaArr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $postId = $this->db->insert("INSERT INTO posts (webapp_id, user_id, space_id, content, media_url, media_type, image_url, likes_count, comments_count, is_pinned, linked_type, linked_id, metadata, is_ai_generated, display_name_override, created_at, last_activity_at) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, ?, ?, ?, ?, ?, NOW(), NOW())", [$webapp->id, $user->sub, $spaceId, $content ?: null, $mediaUrl, $mediaType, $imageUrl, $linkedType, $linkedId, $metadataJson, $isAiGenerated, $displayNameOverride]); $creditsUsed = 0; try { $credits = new CreditService(); if (!empty($imageUrl)) { $cost = $credits->getCost('post_image_upload', $webapp->id); if ($credits->webappHasCredits($webapp->id, $cost)) { $credits->deductWebapp($webapp->id, 'post_image_upload', "Post #{$postId}"); $creditsUsed += $cost; } } if ($mediaType === 'video' && !empty($mediaUrl)) { $cost = $credits->getCost('post_video_upload', $webapp->id); if ($credits->webappHasCredits($webapp->id, $cost)) { $credits->deductWebapp($webapp->id, 'post_video_upload', "Post #{$postId}"); $creditsUsed += $cost; } } } catch (\Throwable $e) {} try { if (!empty($content)) MemberActivityHooks::onPostCreated($user->sub, $webapp->id, $content, (int)$postId); } catch (\Throwable $e) {}
        try { if (!empty($content)) (new SpaceAutoReplyService())->handleNewPost($postId, $webapp->id, $user->sub); } catch (\Throwable $e) {}

        // v4.19: notify_members (opt-in) — nur Admins. Benachrichtigt aktive
        // Member (In-App + Push). Gedacht v.a. fuer Kurs-Posts. Fail-silent.
        $broadcast = null;
        if ($isAdmin && !empty($input['notify_members'])) {
            try {
                $urls = ($linkedType && $linkedId) ? $this->resolveSalespageUrls([(object)['linked_type' => $linkedType, 'linked_id' => $linkedId]], $webapp->id) : [];
                // v4.20: Fallback /dashboard?openPost={id} (existierende SPA-Route).
                $link = ($linkedType && $linkedId) ? ($urls[$linkedType . ':' . $linkedId] ?? ('/dashboard?openPost=' . $postId)) : ('/dashboard?openPost=' . $postId);
                $broadcast = (new PostBroadcastService())->broadcastNewPost((int)$webapp->id, (int)$postId, (int)$user->sub, $content, $link);
            } catch (\Throwable $e) { error_log('[PostController] notify_members: ' . $e->getMessage()); }
        }

        $post = $this->db->queryOne("SELECT p.*, COALESCE(p.display_name_override, u.name) as author_name, COALESCE(p.avatar_url_override, u.avatar_url) as author_avatar, u.role as author_role FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ?", [$postId]);
        $isFounder = $this->isFounder((int)$user->sub, $webapp);
        $item = $this->formatPost($post, $user->sub, null, [], true);
        $cta = $this->resolveCta($post->metadata ?? null, $isFounder);
        if ($cta) $item['cta'] = $cta;
        $sc = $this->resolveScarcity($post->metadata ?? null); if ($sc) $item['scarcity'] = $sc;
        $ev = $this->resolveEvent($post->metadata ?? null);
        if ($ev) { $ev['rsvp_counts'] = []; $ev['my_rsvp'] = null; $item['event'] = $ev; }
        if ($post->linked_type && $post->linked_id) { $item['linked_type'] = $post->linked_type; $item['linked_id'] = (int)$post->linked_id; $urls = $this->resolveSalespageUrls([$post], $webapp->id); $item['salespage_url'] = $urls[$post->linked_type . ':' . $post->linked_id] ?? null; }
        $responseData = ['post' => $item, 'credits_used' => $creditsUsed];
        if ($broadcast !== null) $responseData['broadcast'] = $broadcast;
        Response::success($responseData, 'Post erstellt', 201);
    }

    /**
     * v4.23: + Sichtbarkeits-Guard. Der Direktlink (/dashboard?openPost={id})
     * umgeht den Feed-Filter, deshalb muss show() eigenstaendig pruefen.
     * Bewusst 404 statt 403 — ein 403 wuerde die Existenz des Posts
     * bestaetigen und damit verraten, dass ein anderer Teilnehmer im Funnel
     * ist. SELECT nutzt p.* -> visible_user_id ist enthalten.
     */
    public function show(array $params): void
    { $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $postId = (int) ($params['id'] ?? 0); $post = $this->db->queryOne("SELECT p.*, p.fake_member_id, COALESCE(p.display_name_override, u.name) as author_name, COALESCE(p.avatar_url_override, u.avatar_url) as author_avatar, CASE WHEN p.fake_member_id IS NOT NULL THEN 'member' ELSE u.role END as author_role FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ?", [$postId]); if (!$post) Response::error('Post nicht gefunden.', 404); if (!PostVisibility::canSee($post, (int)$user->sub)) Response::error('Post nicht gefunden.', 404); if ((int)$post->webapp_id !== (int)$webapp->id) { $mem = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$user->sub, $post->webapp_id]); if (!$mem) Response::error('Kein Zugang.', 403); } $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]); $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin']); $myLike = $this->db->queryOne("SELECT reaction_type FROM likes WHERE post_id = ? AND user_id = ?", [$postId, $user->sub]); $counts = []; $rows = $this->db->query("SELECT reaction_type, COUNT(*) as cnt FROM likes WHERE post_id = ? GROUP BY reaction_type", [$postId]); foreach ($rows as $r) $counts[$r->reaction_type] = (int) $r->cnt; $comments = $this->db->query("SELECT c.id, c.user_id, c.parent_id, c.content, c.media_url, c.media_type, c.is_ai_reply, c.created_at, c.fake_member_id, COALESCE(c.display_name_override, u.name) as author_name, COALESCE(c.avatar_url_override, u.avatar_url) as author_avatar, CASE WHEN c.fake_member_id IS NOT NULL THEN 'member' ELSE u.role END as author_role FROM comments c JOIN users u ON u.id = c.user_id WHERE c.post_id = ? ORDER BY c.created_at ASC", [$postId]); $commentItems = array_map(function($c) use ($user, $isAdmin) { $isFake = !empty($c->fake_member_id); return ['id' => $c->id, 'parent_id' => $c->parent_id, 'content' => $c->content, 'media_url' => $c->media_url ?? null, 'media_type' => $c->media_type ?? 'none', 'is_ai_reply' => (int)($c->is_ai_reply ?? 0), 'is_mine' => !$isFake && (int)$c->user_id === (int)$user->sub, 'author' => ['id' => $isFake ? (900000 + (int)$c->fake_member_id) : $c->user_id, 'name' => $c->author_name, 'avatar' => $c->author_avatar, 'role' => $c->author_role], 'created_at' => $c->created_at]; }, $comments);
    $postData = $this->formatPost($post, $user->sub, $myLike->reaction_type ?? null, $counts, $isAdmin);
    $wa = $this->db->queryOne("SELECT id, tenant_id, founder_cutoff_date FROM webapps WHERE id = ?", [$post->webapp_id]);
    $isFounder = $wa ? $this->isFounder((int)$user->sub, $wa) : false;
    $cta = $this->resolveCta($post->metadata ?? null, $isFounder);
    if ($cta) $postData['cta'] = $cta;
    $sc = $this->resolveScarcity($post->metadata ?? null); if ($sc) $postData['scarcity'] = $sc;
    $ev = $this->resolveEvent($post->metadata ?? null);
    if ($ev) { $rsvpData = $this->fetchRsvpData([$postId], (int)$user->sub); $ev['rsvp_counts'] = $rsvpData['counts'][$postId] ?? []; $ev['my_rsvp'] = $rsvpData['mine'][$postId] ?? null; $postData['event'] = $ev; }
    if ($post->linked_type && $post->linked_id) {
        $postData['linked_type'] = $post->linked_type;
        $postData['linked_id'] = (int)$post->linked_id;
        $urls = $this->resolveSalespageUrls([$post], (int)$post->webapp_id);
        $postData['salespage_url'] = $urls[$post->linked_type . ':' . $post->linked_id] ?? null;
    }
    $bm = $this->db->queryOne("SELECT id FROM post_bookmarks WHERE post_id = ? AND user_id = ?", [$postId, $user->sub]); $postData['bookmarked_by_me'] = !!$bm; Response::success(['post' => $postData, 'comments' => $commentItems]); }

    public function update(array $params): void
    { $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $input = $this->getJsonInput(); $postId = (int) ($params['id'] ?? 0); $post = $this->db->queryOne("SELECT id, user_id, webapp_id, metadata FROM posts WHERE id = ?", [$postId]); if (!$post) Response::error('Nicht gefunden.', 404); if ((int) $post->user_id !== (int) $user->sub) Response::error('Nur eigene.', 403); $content = trim($input['content'] ?? ''); if (empty($content)) Response::error('Leer.', 422);
    $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
    $isAdmin = in_array($userRecord->role ?? '', ['admin','superadmin']);
    $existing = $post->metadata ? (json_decode($post->metadata, true) ?: []) : [];
    $newMeta = $existing;
    $changed = false;
    if ($isAdmin && (isset($input['cta_primary_url']) || isset($input['cta_founder_url']))) {
        $cta = $this->buildCtaMetadata($input);
        if ($cta) { $newMeta = array_merge($newMeta, $cta); $changed = true; } elseif (isset($newMeta['cta'])) { unset($newMeta['cta']); $changed = true; }
    }
    // v4.11: Event-Metadata-Edit nur fuer Admins
    if ($isAdmin && array_key_exists('event', $input)) {
        $eventMeta = $this->buildEventMetadata($input);
        if ($eventMeta) { $newMeta = array_merge($newMeta, $eventMeta); $changed = true; } elseif (isset($newMeta['event'])) { unset($newMeta['event']); $changed = true; }
    }
    // v4.17: show_in_feed via Edit umschaltbar (nur Admins)
    if ($isAdmin && array_key_exists('show_in_feed', $input)) {
        if (!empty($input['show_in_feed'])) { $newMeta['show_in_feed'] = true; $changed = true; }
        elseif (isset($newMeta['show_in_feed'])) { unset($newMeta['show_in_feed']); $changed = true; }
    }
    if ($changed) {
        $metadataJson = !empty($newMeta) ? json_encode($newMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $this->db->execute("UPDATE posts SET content = ?, metadata = ? WHERE id = ?", [$content, $metadataJson, $postId]);
    } else {
        $this->db->execute("UPDATE posts SET content = ? WHERE id = ?", [$content, $postId]);
    }
    Response::success(null, 'OK.'); }

    public function delete(array $params): void
    { $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $postId = (int) ($params['id'] ?? 0); $post = $this->db->queryOne("SELECT id, user_id, webapp_id FROM posts WHERE id = ?", [$postId]); if (!$post) Response::error('Nicht gefunden.', 404); $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]); $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin']); if ((int) $post->user_id !== (int) $user->sub && !$isAdmin) Response::error('Keine Berechtigung.', 403); $this->db->execute("DELETE FROM post_bookmarks WHERE post_id = ?", [$postId]); $this->db->execute("DELETE FROM comments WHERE post_id = ?", [$postId]); $this->db->execute("DELETE FROM likes WHERE post_id = ?", [$postId]); $this->db->execute("DELETE FROM posts WHERE id = ?", [$postId]); Response::success(null, 'OK.'); }

    public function pin(array $params): void
    { $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]); if (!in_array($userRecord->role ?? '', ['admin', 'superadmin'])) Response::error('Nur Admins.', 403); $postId = (int) ($params['id'] ?? 0); $post = $this->db->queryOne("SELECT id, is_pinned FROM posts WHERE id = ? AND webapp_id = ?", [$postId, $webapp->id]); if (!$post) Response::error('Nicht gefunden.', 404); $new = $post->is_pinned ? 0 : 1; $this->db->execute("UPDATE posts SET is_pinned = ? WHERE id = ?", [$new, $postId]); Response::success(['is_pinned' => (bool) $new]); }

    /** v4.8: + is_ai_generated im Output (EU AI Act Art. 50 Compliance) */
    private function formatPost(object $post, int $currentUserId, ?string $myReaction, array $reactionCounts, bool $isAdmin = false): array
    {
        $isFake = !empty($post->fake_member_id ?? null);
        $aiGenerated = (int)($post->is_ai_generated ?? 0);
        $item = [
            'id' => $post->id, 'content' => $post->content,
            'media_url' => $post->media_url, 'media_type' => $post->media_type,
            'image_url' => $post->image_url ?? null,
            'likes_count' => (int) $post->likes_count,
            'comments_count' => (int) $post->comments_count,
            'is_pinned' => (bool) ($post->is_pinned ?? 0),
            'is_ai_generated' => $aiGenerated,
            'liked_by_me' => $myReaction !== null,
            'my_reaction' => $myReaction,
            'reaction_counts' => $reactionCounts,
            'is_mine' => !$isFake && (int) $post->user_id === $currentUserId,
            'author' => [
                'id' => $isFake ? (900000 + (int)$post->fake_member_id) : $post->user_id,
                'name' => $post->author_name, 'avatar' => $post->author_avatar ?? null, 'role' => $post->author_role
            ],
            'created_at' => $post->created_at
        ];
        if ($isAdmin && $isFake) $item['fake_member_id'] = (int)$post->fake_member_id;
        return $item;
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }

    /**
     * v4.9: Nutzt active_webapp_id zuerst → Cross-Tenant-Fix (SuperAdmin in fremder Community)
     */
    private function getWebApp(object $user): object
    {
        $u = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$user->sub]);
        if ($u && $u->active_webapp_id) {
            $w = $this->db->queryOne("SELECT id, tenant_id, founder_cutoff_date FROM webapps WHERE id = ? AND status = 'active'", [$u->active_webapp_id]);
            if ($w) return $w;
        }
        // Fallback: ueber tenant_id (normaler Member)
        $w = $this->db->queryOne("SELECT w.id, w.tenant_id, w.founder_cutoff_date FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $w;
    }

    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
