<?php
/**
 * CommunityWidgetController v1.18
 * v1.18: FIX Widget "Online jetzt" zeigte 0, waehrend die Admin-Kachel 4
 *        aktive Member meldete. Grund: wOnlineNow() filterte auf
 *        users.last_login_at (Zeitpunkt des LOGINS) bzw. sessions.last_activity.
 *        Wer morgens einloggt und mittags aktiv ist, faellt damit raus.
 *        Zusaetzlich verglich der Code PHP-time() (Serverzeit) gegen eine
 *        UTC-Datenbank -> Fenster war um den TZ-Offset verschoben.
 *        Neu: identische Quelle wie /presence/online (PresenceController) —
 *        users.last_seen_at, gespeist vom SPA-Heartbeat, 5-Minuten-Fenster,
 *        durchgaengig UTC_TIMESTAMP(). Filter role IN ('member','free') +
 *        status='active' spiegelt die Admin-Kachel, damit beide Zahlen
 *        immer uebereinstimmen. Response-Shape unveraendert
 *        (online[] / total) -> keine Frontend-Aenderung noetig.
 * v1.17: LABEL-FIX Leaderboard. Titel sagte "Top 5 des Monats", gerankt wird
 *        aber seit v1.16 die Content-Aktivitaet der letzten 30 Tage (rollend).
 *        Das fuehrte zu Rueckfragen ("wo sind die Member mit mehr Punkten?"),
 *        weil Onboarding-Boni (Push, Newsletter, Profilbild, Tour) bewusst
 *        NICHT zaehlen. Label + desc benennen jetzt exakt, was gemessen wird.
 *        Nur Text, keine Logikaenderung. Frontend liest label aus der API
 *        (community-widgets-sidebar.js v4.2 -> esc(w.label)), daher keine
 *        JS-Aenderung noetig.
 * v1.16: LEADERBOARD MISST JETZT ECHTE AKTIVITAET, NICHT ONBOARDING.
 *        Bisher sortierte wLeaderboard() nach user_gamification.xp_total —
 *        also nach LIFETIME-Punkten aus ALLEN Quellen. Ein frisch
 *        registriertes Mitglied sammelte damit in ~15 Minuten 240 Punkte
 *        (Tour 30 + Push 50 + Newsletter 50 + Profilbild 40 + Tagebuch 60 +
 *        Logins 10) und stand auf Platz 2 — ohne je einen Beitrag oder
 *        Kommentar geschrieben zu haben. Das Ranking zeigte also
 *        Onboarding-Vollstaendigkeit statt Engagement und war fuer die
 *        anderen Member wertlos bis demotivierend.
 *        Neu: Ranking wird live aus gamification_points berechnet und
 *        beruecksichtigt NUR Beitrags-/Beteiligungs-Aktionen
 *        (community_post, community_comment, post_got_traction, top_post,
 *        helpful_answer, success_story) der letzten 30 Tage.
 *        Punktelogik + Level bleiben UNVERAENDERT — nur die Anzeige aendert
 *        sich. Fenster = rollende 30 Tage statt Kalendermonat, damit das
 *        Widget am Monatsersten nicht leer dasteht.
 *        Response-Shape bleibt identisch (id/name/avatar/xp/level) ->
 *        keine Frontend-Aenderung noetig.
 * v1.15: FIX Video-Widget startete automatisch — Autoplay wird jetzt bei
 *        jedem Provider explizit deaktiviert (Bunny ignorierte die
 *        Library-Einstellung beim iFrame-Embed).
 * v1.14: FIX Leaderboard-Filter role = 'member' -> role NOT IN
 *        ('superadmin','admin'), da Member je nach Signup-Weg 'member'
 *        ODER 'free' sind.
 * v1.13: my_points liest Level-Schwellen aus GamificationService::getProfile()
 *        (single source of truth) statt eigener veralteter Kopie.
 * v1.12: + Widget-Typ 'diary_checkin'.
 * v1.11: + Widget-Typ 'video' (YouTube, Vimeo, Bunny.net, Wistia).
 * v1.10: wMyPoints - korrekte Level-Schwellen statt $level * 100.
 * v1.9:  wNextEvents - laufende Events bleiben sichtbar bis starts_at + duration.
 * v1.8:  next_events liefert image + post_url.
 * v1.7:  next_events liefert formatiertes 'date'-Feld.
 * v1.6:  next_events liest Events aus posts.metadata.event.
 * v1.5:  + 5 neue Widget-Typen via WidgetService + Click-Tracking.
 * v1.4:  catalog() -> catalogItems() (Methoden-Konflikt).
 * v1.3:  Umlaute + about_admin via Widget-Config editierbar.
 * v1.2:  Fix wOnlineNow.
 * v1.1:  + ?webapp_id=X Query-Param-Override fuer Member.
 * v1.0:  Widgets fuer rechte Sidebar im Feed.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WidgetService;
use Glulando\Services\GamificationService;

class CommunityWidgetController
{
    private Database $db;

    /**
     * v1.16: Aktionen, die im Leaderboard zaehlen. Bewusst NUR Beitraege und
     * Beteiligung — Onboarding-Boni (push_enabled, newsletter_optin,
     * profile_picture, onboarding_tour, diary_use) und passive Aktionen
     * (daily_login, video_complete) bleiben aussen vor, sonst rankt das
     * Widget Neuanmeldungen statt aktiver Member.
     */
    private const LEADERBOARD_ACTIONS = [
        'community_post',
        'community_comment',
        'post_got_traction',
        'top_post',
        'helpful_answer',
        'success_story',
    ];

    /** v1.16: Zeitfenster des Rankings in Tagen (rollend). */
    private const LEADERBOARD_DAYS = 30;

    /** v1.18: Presence-Fenster in Minuten — identisch zu PresenceController. */
    private const ONLINE_WINDOW_MIN = 5;

    /** Widget-Katalog (single source of truth) */
    private static function catalogItems(): array
    {
        return [
            'about_admin'            => ['label' => "\u{00DC}ber den Coach",          'icon' => "\u{1F9D1}", 'desc' => 'Foto, Bio, Social-Links'],
            'leaderboard'            => ['label' => 'Top 5 Aktivste (30 Tage)',       'icon' => "\u{1F3C6}", 'desc' => "Ranking nach Beitr\u{00E4}gen & Kommentaren"],
            'my_points'              => ['label' => 'Meine Punkte',                    'icon' => "\u{2B50}",  'desc' => 'Eigener Stand + Level'],
            'online_now'             => ['label' => 'Online jetzt',                    'icon' => "\u{1F465}", 'desc' => 'Aktive Member'],
            'recommendation'         => ['label' => 'Empfehlung des Tages',            'icon' => "\u{1F4B0}", 'desc' => '1 Affiliate-Produkt'],
            'bestsellers'            => ['label' => 'Bestseller',                      'icon' => "\u{1F525}", 'desc' => 'Top 3 Affiliate-Produkte'],
            'deal_of_the_day'        => ['label' => 'Tagesdeal',                       'icon' => "\u{23F3}",  'desc' => '1 Produkt mit Countdown'],
            'recommendation_carousel'=> ['label' => 'Produkt-Carousel',                'icon' => "\u{1F501}", 'desc' => '3 Produkte rotierend'],
            'paid_spaces_cta'        => ['label' => "Premium-Spaces",                  'icon' => "\u{1F451}", 'desc' => 'Eigene Paid-Spaces pushen'],
            'trending_posts'         => ['label' => 'Trending Posts',                  'icon' => "\u{1F4C8}", 'desc' => 'Top 3 der letzten 7 Tage'],
            'next_events'            => ['label' => "N\u{00E4}chste Events",           'icon' => "\u{1F4C5}", 'desc' => 'Kommende Termine'],
            'video'                  => ['label' => 'Video',                           'icon' => "\u{1F3AC}", 'desc' => 'YouTube, Vimeo, Bunny, Wistia'],
            'diary_checkin'          => ['label' => 'Erfolgs-Tagebuch',                'icon' => "\u{1F4D3}", 'desc' => "T\u{00E4}glicher Check-in + Streak"],
        ];
    }

    public function __construct() { $this->db = Database::getInstance(); }

    public function catalog(array $params): void
    {
        $items = [];
        foreach (self::catalogItems() as $type => $info) {
            $items[] = ['type' => $type] + $info;
        }
        Response::success(['catalog' => $items]);
    }

    public function adminList(array $params): void
    {
        [, $webapp] = $this->auth(false);
        $rows = $this->db->query(
            "SELECT id, widget_type, config, position, is_active, visibility FROM community_widgets WHERE webapp_id = ? ORDER BY position ASC, id ASC",
            [$webapp->id]
        );
        $catalog = self::catalogItems();
        foreach ($rows as &$r) {
            $r->config = $r->config ? json_decode($r->config, true) : new \stdClass();
            $r->meta = $catalog[$r->widget_type] ?? ['label' => $r->widget_type, 'icon' => '?', 'desc' => ''];
        }
        Response::success(['widgets' => $rows]);
    }

    public function adminCreate(array $params): void
    {
        [, $webapp] = $this->auth(false);
        $d = $this->json();
        $type = $d['widget_type'] ?? '';
        if (!isset(self::catalogItems()[$type])) { Response::error('Unbekannter Widget-Typ.', 422); return; }
        $exists = $this->db->queryOne("SELECT id FROM community_widgets WHERE webapp_id = ? AND widget_type = ?", [$webapp->id, $type]);
        if ($exists) { Response::error('Widget bereits vorhanden.', 409); return; }
        $maxPos = $this->db->queryOne("SELECT MAX(position) as p FROM community_widgets WHERE webapp_id = ?", [$webapp->id]);
        $pos = (int)($maxPos->p ?? 0) + 1;
        $id = $this->db->insert(
            "INSERT INTO community_widgets (webapp_id, widget_type, config, position, is_active, visibility) VALUES (?, ?, ?, ?, 1, ?)",
            [$webapp->id, $type, isset($d['config']) ? json_encode($d['config']) : null, $pos, $d['visibility'] ?? 'all']
        );
        Response::success(['id' => $id], "Widget hinzugef\u{00FC}gt.", 201);
    }

    public function adminUpdate(array $params): void
    {
        [, $webapp] = $this->auth(false);
        $id = (int)($params['id'] ?? 0);
        $w = $this->db->queryOne("SELECT id FROM community_widgets WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$w) { Response::error('Widget nicht gefunden.', 404); return; }
        $d = $this->json();
        $fields = []; $vals = [];
        if (array_key_exists('is_active', $d))  { $fields[] = 'is_active = ?';  $vals[] = (int)$d['is_active']; }
        if (array_key_exists('position', $d))   { $fields[] = 'position = ?';   $vals[] = (int)$d['position']; }
        if (array_key_exists('visibility', $d)) { $fields[] = 'visibility = ?'; $vals[] = $d['visibility']; }
        if (array_key_exists('config', $d))     { $fields[] = 'config = ?';     $vals[] = $d['config'] ? json_encode($d['config']) : null; }
        if (empty($fields)) { Response::error("Keine \u{00C4}nderungen.", 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE community_widgets SET " . implode(', ', $fields) . " WHERE id = ?", $vals);
        Response::success(null, 'Widget aktualisiert.');
    }

    public function adminDelete(array $params): void
    {
        [, $webapp] = $this->auth(false);
        $id = (int)($params['id'] ?? 0);
        $this->db->execute("DELETE FROM community_widgets WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        Response::success(null, 'Widget entfernt.');
    }

    public function memberList(array $params): void
    {
        [$user, $webapp] = $this->auth(true);
        $rows = $this->db->query(
            "SELECT id, widget_type, config, position FROM community_widgets WHERE webapp_id = ? AND is_active = 1 ORDER BY position ASC, id ASC",
            [$webapp->id]
        );
        $catalog = self::catalogItems();
        $out = [];
        foreach ($rows as $r) {
            $cfg = $r->config ? json_decode($r->config, true) : [];
            if (!is_array($cfg)) $cfg = [];
            $data = $this->renderWidget($r->widget_type, $webapp->id, (int)$user->sub, $cfg);
            if ($data === null) continue;
            $meta = $catalog[$r->widget_type] ?? null;
            $out[] = [
                'id' => $r->id,
                'type' => $r->widget_type,
                'label' => $meta['label'] ?? $r->widget_type,
                'icon' => $meta['icon'] ?? '?',
                'data' => $data,
            ];
        }
        Response::success(['widgets' => $out]);
    }

    /**
     * Click-Tracking fuer Widget-Affiliate-Klicks.
     * POST /community/widgets/click  body: {product_id: int, widget_type: string}
     */
    public function trackClick(array $params): void
    {
        [$user, $webapp] = $this->auth(true);
        $d = $this->json();
        $productId  = (int)($d['product_id'] ?? 0);
        $widgetType = (string)($d['widget_type'] ?? '');
        if ($productId <= 0 || $widgetType === '') { Response::error('Invalid payload.', 422); return; }
        $ok = WidgetService::trackClick($this->db, (int)$webapp->id, $productId, (int)$user->sub, $widgetType);
        if (!$ok) { Response::error('Track failed.', 422); return; }
        Response::success(null, 'tracked');
    }

    private function renderWidget(string $type, int $wid, int $uid, array $cfg): ?array
    {
        switch ($type) {
            case 'about_admin':              return $this->wAboutAdmin($wid, $cfg);
            case 'leaderboard':              return $this->wLeaderboard($wid, (int)($cfg['limit'] ?? 5));
            case 'my_points':                return $this->wMyPoints($wid, $uid);
            case 'online_now':               return $this->wOnlineNow($wid, (int)($cfg['limit'] ?? 8));
            case 'recommendation':           return $this->wRecommendation($wid, $cfg);
            case 'next_events':              return $this->wNextEvents($wid, (int)($cfg['limit'] ?? 5));
            case 'video':                    return $this->wVideo($cfg);
            case 'diary_checkin':            return DiaryController::widgetData($this->db, $wid, $uid); // v1.12
            case 'bestsellers':              return WidgetService::bestsellers($this->db, $wid);
            case 'deal_of_the_day':          return WidgetService::dealOfTheDay($this->db, $wid, $cfg);
            case 'recommendation_carousel':  return WidgetService::recommendationCarousel($this->db, $wid);
            case 'paid_spaces_cta':          return WidgetService::paidSpacesCta($this->db, $wid, $uid);
            case 'trending_posts':           return WidgetService::trendingPosts($this->db, $wid);
        }
        return null;
    }

    private function wAboutAdmin(int $wid, array $cfg): array
    {
        $admin = $this->db->queryOne(
            "SELECT u.id, u.first_name, u.last_name, u.name, u.avatar_url, u.bio FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' ORDER BY u.id ASC LIMIT 1",
            [$wid]
        );
        $defaultName = $admin ? (trim(($admin->first_name ?? '') . ' ' . ($admin->last_name ?? '')) ?: ($admin->name ?? 'Coach')) : 'Coach';
        return [
            'name'      => !empty($cfg['name'])   ? (string)$cfg['name']   : $defaultName,
            'avatar'    => !empty($cfg['avatar']) ? (string)$cfg['avatar'] : ($admin->avatar_url ?? null),
            'bio'       => array_key_exists('bio', $cfg) ? (string)$cfg['bio'] : ($admin->bio ?? null),
            'instagram' => !empty($cfg['instagram']) ? (string)$cfg['instagram'] : null,
            'youtube'   => !empty($cfg['youtube'])   ? (string)$cfg['youtube']   : null,
            'website'   => !empty($cfg['website'])   ? (string)$cfg['website']   : null,
            'user_id'   => $admin ? (int)$admin->id : 0,
        ];
    }

    /**
     * v1.16: Ranking nach Content-Aktivitaet der letzten 30 Tage.
     * Basis ist NICHT mehr user_gamification.xp_total (Lifetime, alle Quellen),
     * sondern die Summe der Punkte aus LEADERBOARD_ACTIONS im Zeitfenster.
     * 'spend' wird ausgeschlossen, damit Einloesungen das Ranking nicht senken.
     * Level kommt weiterhin aus user_gamification (Lifetime) — es beschreibt
     * den Gesamtfortschritt, nicht die Monatsaktivitaet.
     *
     * v1.14: role NOT IN ('superadmin','admin'), da Member 'member' ODER 'free' sind.
     */
    private function wLeaderboard(int $wid, int $limit): array
    {
        $limit = max(3, min(10, $limit));
        $ph = implode(',', array_fill(0, count(self::LEADERBOARD_ACTIONS), '?'));

        $sql = "SELECT u.id, u.first_name, u.name, u.avatar_url,
                       COALESCE(ug.level, 1) AS level,
                       SUM(p.points) AS xp
                FROM gamification_points p
                JOIN users u ON u.id = p.user_id
                LEFT JOIN user_gamification ug ON ug.user_id = u.id AND ug.webapp_id = p.webapp_id
                WHERE p.webapp_id = ?
                  AND p.type IN ('earn','admin','refund')
                  AND p.reference_type IN ($ph)
                  AND p.created_at >= DATE_SUB(NOW(), INTERVAL " . self::LEADERBOARD_DAYS . " DAY)
                  AND u.role NOT IN ('superadmin','admin')
                  AND u.status = 'active'
                GROUP BY u.id, u.first_name, u.name, u.avatar_url, ug.level
                HAVING xp > 0
                ORDER BY xp DESC, u.id ASC
                LIMIT ?";

        $args = array_merge([$wid], self::LEADERBOARD_ACTIONS, [$limit]);

        try {
            $rows = $this->db->query($sql, $args);
        } catch (\Throwable $e) {
            error_log('wLeaderboard failed: ' . $e->getMessage());
            $rows = [];
        }

        return [
            'period_days' => self::LEADERBOARD_DAYS,
            'top' => array_map(fn($r) => [
                'id'     => (int)$r->id,
                'name'   => $r->first_name ?: ($r->name ?? '?'),
                'avatar' => $r->avatar_url,
                'xp'     => (int)$r->xp,
                'level'  => (int)($r->level ?? 1),
            ], $rows),
        ];
    }

    /**
     * v1.13: Liest aus GamificationService::getProfile() — keine eigene
     * Schwellen-Kopie mehr. Damit passt sich das Widget automatisch an,
     * sobald ein Level erreicht wird, und bleibt bei kuenftigen
     * Rebalances synchron.
     *
     * Fail-silent: faellt bei Fehler auf die DB-Rohwerte zurueck, damit das
     * Widget nie die ganze Sidebar-Response killt.
     */
    private function wMyPoints(int $wid, int $uid): array
    {
        try {
            $p = (new GamificationService())->getProfile($wid, $uid);
            $g = $this->db->queryOne(
                "SELECT xp_this_week FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
            return [
                'xp_total'       => (int)$p['balance'],
                'xp_this_week'   => (int)($g->xp_this_week ?? 0),
                'level'          => (int)$p['level'],
                'level_name'     => $p['level_name'] ?: 'Einsteiger',
                'level_min_at'   => (int)$p['level_min_at'],
                'next_level_xp'  => $p['next_level_at'] !== null ? (int)$p['next_level_at'] : null,
                'next_level_name'=> $p['next_level_name'],
                'points_to_next' => (int)$p['points_to_next'],
                'level_progress' => (int)$p['level_progress'],
                'is_max_level'   => (bool)$p['is_max_level'],
                'streak_days'    => (int)$p['streak_days'],
            ];
        } catch (\Throwable $e) {
            error_log('wMyPoints fallback: ' . $e->getMessage());
            $g = $this->db->queryOne(
                "SELECT xp_total, xp_this_week, level, level_name, streak_days FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
            return [
                'xp_total'       => (int)($g->xp_total ?? 0),
                'xp_this_week'   => (int)($g->xp_this_week ?? 0),
                'level'          => (int)($g->level ?? 1),
                'level_name'     => $g->level_name ?? 'Einsteiger',
                'level_min_at'   => 0,
                'next_level_xp'  => null,
                'next_level_name'=> null,
                'points_to_next' => 0,
                'level_progress' => 0,
                'is_max_level'   => false,
                'streak_days'    => (int)($g->streak_days ?? 0),
            ];
        }
    }

    /**
     * v1.18: Echte Praesenz statt Login-Zeitpunkt.
     * Quelle = users.last_seen_at (Heartbeat aus gl-presence-ping.js, alle 60s
     * bei sichtbarem Tab) — exakt dieselbe Basis wie GET /presence/online und
     * damit wie die Admin-Kachel "Online". Fenster + Rollenfilter sind
     * bewusst identisch, sonst driften die beiden Zahlen wieder auseinander.
     * INTERVAL-Wert inline (Platzhalter in INTERVAL sind PDO-riskant),
     * Zeitbasis durchgaengig UTC_TIMESTAMP().
     * Fail-silent: leeres Widget statt 500er in der Sidebar-Response.
     */
    private function wOnlineNow(int $wid, int $limit): array
    {
        $limit = max(3, min(20, $limit));
        $win   = (int)self::ONLINE_WINDOW_MIN;

        $where = "u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
                  AND u.role IN ('member','free')
                  AND u.status = 'active'
                  AND u.last_seen_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL {$win} MINUTE)";

        try {
            $rows = $this->db->query(
                "SELECT u.id, u.first_name, u.name, u.avatar_url
                   FROM users u
                  WHERE {$where}
                  ORDER BY u.last_seen_at DESC
                  LIMIT {$limit}",
                [$wid]
            ) ?: [];

            $count = $this->db->queryOne(
                "SELECT COUNT(*) as c FROM users u WHERE {$where}",
                [$wid]
            );
        } catch (\Throwable $e) {
            error_log('wOnlineNow failed: ' . $e->getMessage());
            return ['online' => [], 'total' => 0, 'window_min' => $win];
        }

        $list = array_map(fn($r) => [
            'id'     => (int)$r->id,
            'name'   => $r->first_name ?: ($r->name ?? '?'),
            'avatar' => $r->avatar_url,
        ], $rows);

        return [
            'online'     => $list,
            'total'      => (int)($count->c ?? count($list)),
            'window_min' => $win,
        ];
    }

    private function wRecommendation(int $wid, array $cfg): ?array
    {
        if (!empty($cfg['product_id'])) {
            $p = $this->db->queryOne(
                "SELECT id, name, description, image_url, price_eur, currency, COALESCE(affiliate_promo_url, purchase_url) as url FROM product_catalog WHERE webapp_id = ? AND id = ? AND active = 1 LIMIT 1",
                [$wid, (int)$cfg['product_id']]
            );
        } else {
            $p = $this->db->queryOne(
                "SELECT id, name, description, image_url, price_eur, currency, COALESCE(affiliate_promo_url, purchase_url) as url FROM product_catalog WHERE webapp_id = ? AND active = 1 AND (category = 'affiliate' OR source = 'digistore24') ORDER BY (featured_until IS NULL OR featured_until > NOW()) DESC, RAND() LIMIT 1",
                [$wid]
            );
        }
        if (!$p) return null;
        return ['id' => (int)$p->id, 'name' => $p->name, 'description' => $p->description, 'image' => $p->image_url, 'price' => (float)$p->price_eur, 'currency' => $p->currency ?: 'eur', 'url' => $p->url];
    }

    /**
     * v1.11: Video-Widget. Admin gibt einen Link ein (YouTube, Vimeo, Bunny.net,
     * Wistia). Provider wird erkannt, embed_url fuer iframe gebaut. Liefert null
     * wenn kein gueltiger Link erkannt wird -> Widget wird ausgeblendet.
     */
    private function wVideo(array $cfg): ?array
    {
        $url = trim((string)($cfg['url'] ?? ''));
        if ($url === '') return null;
        $parsed = self::buildVideoEmbed($url);
        if ($parsed === null) return null;
        $title = trim((string)($cfg['title'] ?? ''));
        return [
            'provider'  => $parsed['provider'],
            'embed_url' => $parsed['embed_url'],
            'url'       => $url,
            'title'     => $title !== '' ? mb_substr($title, 0, 120) : null,
        ];
    }

    /**
     * Erkennt Provider + baut Embed-URL.
     * Unterstuetzt: YouTube, Vimeo, Bunny.net (iframe.mediadelivery.net), Wistia.
     *
     * v1.15: Autoplay wird bei JEDEM Provider explizit deaktiviert. Ohne
     * Parameter entscheidet der Player selbst — Bunny.net startete trotz
     * deaktiviertem Autoplay in der Library-Einstellung sofort, weil die
     * Einstellung nur fuer den Direct-Play-Link gilt, nicht fuer das iFrame.
     * preload=false verhindert zusaetzlich das Vorladen (spart Traffic mobil).
     *
     * @return array{provider:string,embed_url:string}|null
     */
    private static function buildVideoEmbed(string $url): ?array
    {
        // YouTube: youtu.be/ID, youtube.com/watch?v=ID, /embed/ID, /shorts/ID
        if (preg_match('~(?:youtube\.com/(?:watch\?[^"]*?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,})~i', $url, $m)) {
            return ['provider' => 'youtube', 'embed_url' => 'https://www.youtube.com/embed/' . $m[1] . '?autoplay=0&rel=0&playsinline=1'];
        }
        // Vimeo: vimeo.com/ID oder player.vimeo.com/video/ID
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~i', $url, $m)) {
            return ['provider' => 'vimeo', 'embed_url' => 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=0&playsinline=1'];
        }
        // Bunny.net Stream: iframe.mediadelivery.net/play/LIB/GUID oder /embed/LIB/GUID
        if (preg_match('~mediadelivery\.net/(?:play|embed)/(\d+)/([a-f0-9-]+)~i', $url, $m)) {
            return ['provider' => 'bunny', 'embed_url' => 'https://iframe.mediadelivery.net/embed/' . $m[1] . '/' . $m[2] . '?autoplay=false&preload=false&responsive=true'];
        }
        // Wistia: wistia.com/medias/ID, *.wistia.com/embed/iframe/ID, wi.st/medias/ID
        if (preg_match('~(?:wistia\.com|wi\.st)/(?:medias|embed/(?:iframe|medias))/([A-Za-z0-9]+)~i', $url, $m)) {
            return ['provider' => 'wistia', 'embed_url' => 'https://fast.wistia.net/embed/iframe/' . $m[1] . '?autoPlay=false'];
        }
        return null;
    }

    /**
     * v1.6+: Naechste Events aus posts.metadata.event filtern (zukuenftige Termine).
     * v1.7: 'date'-Feld (kompakt formatiert) fuer Frontend-Renderer.
     * v1.8: + image (aus media_url wenn media_type='image' / image_url Fallback)
     *       + post_url damit Widget-Eintrag direkt zum Post fuehrt.
     * v1.9: Cutoff = starts_at + duration_min (Default 60 Min). Vorher: Event
     *       verschwand exakt zum Startzeitpunkt - laufende Termine waren unsichtbar.
     */
    private function wNextEvents(int $wid, int $limit): array
    {
        $limit = max(3, min(10, $limit));
        $rows = $this->db->query(
            "SELECT p.id, p.content, p.metadata, p.image_url, p.media_url, p.media_type,
                    p.space_id, s.name as space_name, s.icon as space_icon, s.color as space_color
             FROM posts p
             LEFT JOIN community_spaces s ON s.id = p.space_id
             WHERE p.webapp_id = ?
               AND p.archived_at IS NULL
               AND p.moderation_status = 'approved'
               AND p.metadata IS NOT NULL
               AND JSON_EXTRACT(p.metadata, '$.event.starts_at') IS NOT NULL
               AND p.created_at > DATE_SUB(NOW(), INTERVAL 90 DAY)
             ORDER BY p.created_at DESC
             LIMIT 50",
            [$wid]
        );

        $events = [];
        $now = time();
        foreach ($rows as $r) {
            $m = $r->metadata ? json_decode($r->metadata, true) : null;
            $e = $m['event'] ?? null;
            if (!$e || empty($e['starts_at'])) continue;
            $ts = strtotime($e['starts_at']);
            if ($ts === false) continue;
            // v1.9: Event ist erst vorbei wenn starts_at + duration in der Vergangenheit liegt.
            $durMin = isset($e['duration_min']) && (int)$e['duration_min'] > 0 ? (int)$e['duration_min'] : 60;
            $endTs = $ts + ($durMin * 60);
            if ($endTs < $now) continue;
            $rawTitle = trim((string)($r->content ?? ''));
            $title = $rawTitle !== '' ? mb_substr($rawTitle, 0, 60) : (trim((string)($r->space_name ?? '')) ?: 'Termin');
            // v1.8: Bild ermitteln (media_url wenn Bild, sonst image_url Fallback)
            $img = null;
            if (!empty($r->media_url) && ($r->media_type ?? '') === 'image') $img = $r->media_url;
            elseif (!empty($r->image_url)) $img = $r->image_url;
            $events[] = [
                'post_id'       => (int)$r->id,
                'post_url'      => '/posts/' . (int)$r->id,
                'image'         => $img,
                'title'         => $title,
                'starts_at'     => (string)$e['starts_at'],
                'starts_ts'     => $ts,
                'date'          => date('d.m. H:i', $ts),
                'duration_min'  => isset($e['duration_min']) ? (int)$e['duration_min'] : null,
                'location'      => isset($e['location']) ? (string)$e['location'] : null,
                'location_type' => $e['location_type'] ?? 'online',
                'space_id'      => $r->space_id ? (int)$r->space_id : null,
                'space_name'    => $r->space_name,
                'space_icon'    => $r->space_icon,
                'space_color'   => $r->space_color,
            ];
        }
        usort($events, fn($a, $b) => $a['starts_ts'] <=> $b['starts_ts']);
        $events = array_slice($events, 0, $limit);
        foreach ($events as &$ev) unset($ev['starts_ts']);
        return ['events' => $events];
    }

    private function auth(bool $allowQueryOverride): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $userId = (int)$user->sub;

        if ($allowQueryOverride && !empty($_GET['webapp_id'])) {
            $reqWid = (int)$_GET['webapp_id'];
            if ($reqWid > 0) {
                $isMember = $this->db->queryOne(
                    "SELECT w.id, w.tenant_id FROM webapps w WHERE w.id = ? AND w.status = 'active' AND (
                        EXISTS (SELECT 1 FROM users u WHERE u.id = ? AND u.tenant_id = w.tenant_id) OR
                        EXISTS (SELECT 1 FROM user_community_memberships m WHERE m.user_id = ? AND m.webapp_id = w.id)
                    ) LIMIT 1",
                    [$reqWid, $userId, $userId]
                );
                if ($isMember) return [$user, $isMember];
            }
        }

        $wid = $GLOBALS['webapp_id'] ?? null;
        $webapp = $wid
            ? $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$wid])
            : $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$userId]);
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }

    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
