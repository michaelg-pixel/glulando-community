<?php
/**
 * UserWidgetController v1.9
 * v1.9: LOCKED_WIDGETS - "Mein Werbelink" (my_referral) ist fest verankert.
 *       - delete() verweigert das Entfernen gesperrter Widgets (403).
 *       - update() ignoriert is_active=0 fuer gesperrte Widgets (Bypass-Schutz).
 *       - ensureAutoWidgets() reaktiviert ein frueher soft-geloeschtes
 *         gesperrtes Widget wieder (is_active = 1), damit es bei allen
 *         Bestands-Membern zurueckkommt.
 *       - list() liefert 'locked' => true, damit das Frontend das X ausblendet.
 * v1.8: Auto-Provisioning fuer Standard-Widgets (AUTO_WIDGETS).
 *       - list() legt fehlende Standard-Widgets einmalig an (my_referral),
 *         damit Member den Werbelink sofort sehen ohne ihn selbst
 *         hinzuzufuegen.
 *       - delete() ist Soft-Delete (is_active = 0).
 *       - create() reaktiviert ein soft-geloeschtes Widget statt 409 zu
 *         werfen (sonst koennte der Member es nie wieder hinzufuegen).
 * v1.7: wReferral liefert ds24_affiliate_id (affiliates.digistore_vendor_id)
 *       fuer die DS24-Provisions-Verknuepfung im Werbelink-Widget.
 * v1.6: wReferral berechnet effective_points jetzt mit Campaign-Multiplier
 *       (points_multiplier aus earn_rule) UND User-Perk additiv kombiniert -
 *       identisch zu GamificationService::award() (v1.5 Stacking).
 *       Bugfix: vorher wurde Campaign ignoriert, Widget zeigte falsche Punkte
 *       wenn beide aktiv waren.
 * v1.5: wReferral liefert points_per_referral + boost-Daten fuer Countdown
 * v1.4: wReferral mit Lazy-Create
 * v1.3: + my_scheduled_posts Widget
 * v1.2: Fix wBookmarks - korrekte Tabelle ist post_bookmarks
 * v1.1: Fix wReferral - nutzt affiliates.promo_code
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class UserWidgetController
{
    private Database $db;

    private const CATALOG = [
        'my_notes'           => ['label' => 'Meine Notizen',         'icon' => "\xF0\x9F\x93\x9D", 'desc' => 'Persoenlicher Notizblock'],
        'my_bookmarks'       => ['label' => 'Meine Bookmarks',       'icon' => "\xF0\x9F\x94\x96", 'desc' => 'Gespeicherte Posts'],
        'my_profile'         => ['label' => 'Mein Profil',           'icon' => "\xF0\x9F\x91\xA4", 'desc' => 'Avatar, Name, Bio'],
        'my_streak'          => ['label' => 'Mein Streak',           'icon' => "\xF0\x9F\x94\xA5", 'desc' => 'Tagesserie'],
        'my_referral'        => ['label' => 'Mein Werbelink',        'icon' => "\xF0\x9F\x8E\x81", 'desc' => 'Freundinnen einladen'],
        'quick_links'        => ['label' => 'Schnell-Links',         'icon' => "\xE2\x9A\xA1",     'desc' => 'Eigene Links als Buttons'],
        'my_scheduled_posts' => ['label' => 'Geplante Beitr' . "\xC3\xA4" . 'ge', 'icon' => "\xF0\x9F\x95\x90", 'desc' => 'Eigene geplante Posts verwalten'],
    ];

    /**
     * v1.8: Widget-Typen die jedem Member automatisch angelegt werden.
     * Nur Typen aus CATALOG sind erlaubt.
     */
    private const AUTO_WIDGETS = ['my_referral'];

    /**
     * v1.9: Widget-Typen die der Member nicht entfernen darf.
     * Werden von ensureAutoWidgets() aktiv gehalten.
     */
    private const LOCKED_WIDGETS = ['my_referral'];

    public function __construct() { $this->db = Database::getInstance(); }

    public function catalog(array $params): void
    {
        $items = [];
        foreach (self::CATALOG as $type => $info) {
            $items[] = ['type' => $type, 'locked' => in_array($type, self::LOCKED_WIDGETS, true)] + $info;
        }
        Response::success(['catalog' => $items]);
    }

    public function list(array $params): void
    {
        [$user, $wid] = $this->ctx();

        // v1.8: Standard-Widgets sicherstellen (idempotent, fail-silent)
        $this->ensureAutoWidgets((int)$user->sub, $wid);

        $rows = $this->db->query(
            "SELECT id, widget_type, config, position FROM user_widgets WHERE user_id = ? AND webapp_id = ? AND is_active = 1 ORDER BY position ASC, id ASC",
            [(int)$user->sub, $wid]
        );
        $out = [];
        foreach ($rows as $r) {
            $cfg = $r->config ? json_decode($r->config, true) : [];
            $data = $this->renderWidget($r->widget_type, (int)$user->sub, $wid, $cfg);
            if ($data === null) continue;
            $meta = self::CATALOG[$r->widget_type] ?? null;
            $out[] = [
                'id' => $r->id,
                'type' => $r->widget_type,
                'label' => $meta['label'] ?? $r->widget_type,
                'icon' => $meta['icon'] ?? '?',
                'locked' => in_array($r->widget_type, self::LOCKED_WIDGETS, true),
                'config' => $cfg,
                'data' => $data,
            ];
        }
        Response::success(['widgets' => $out]);
    }

    /**
     * v1.8/v1.9: Legt Standard-Widgets einmalig pro User+WebApp an.
     * Gesperrte Typen (LOCKED_WIDGETS) werden zusaetzlich reaktiviert,
     * falls sie frueher soft-geloescht wurden. Fail-silent: ein Fehler
     * hier darf das Laden der Widget-Liste niemals verhindern.
     */
    private function ensureAutoWidgets(int $uid, int $wid): void
    {
        foreach (self::AUTO_WIDGETS as $type) {
            if (!isset(self::CATALOG[$type])) continue;
            try {
                $ex = $this->db->queryOne(
                    "SELECT id, is_active FROM user_widgets WHERE user_id = ? AND webapp_id = ? AND widget_type = ? LIMIT 1",
                    [$uid, $wid, $type]
                );
                if ($ex) {
                    if ((int)$ex->is_active === 0 && in_array($type, self::LOCKED_WIDGETS, true)) {
                        $this->db->execute("UPDATE user_widgets SET is_active = 1 WHERE id = ?", [(int)$ex->id]);
                    }
                    continue;
                }
                $this->db->execute(
                    "INSERT INTO user_widgets (user_id, webapp_id, widget_type, position, is_active) VALUES (?, ?, ?, 1, 1)",
                    [$uid, $wid, $type]
                );
            } catch (\Throwable $e) {
                // Race-Condition (paralleler Request) oder DB-Fehler -> ignorieren
            }
        }
    }

    public function create(array $params): void
    {
        [$user, $wid] = $this->ctx();
        $d = $this->json();
        $type = $d['widget_type'] ?? '';
        if (!isset(self::CATALOG[$type])) { Response::error('Unbekannter Widget-Typ.', 422); return; }
        $exists = $this->db->queryOne(
            "SELECT id, is_active FROM user_widgets WHERE user_id = ? AND webapp_id = ? AND widget_type = ?",
            [(int)$user->sub, $wid, $type]
        );
        if ($exists) {
            // v1.8: soft-geloeschtes Widget reaktivieren statt 409
            if ((int)$exists->is_active === 0) {
                $this->db->execute("UPDATE user_widgets SET is_active = 1 WHERE id = ?", [(int)$exists->id]);
                Response::success(['id' => (int)$exists->id], 'Widget hinzugefuegt.', 201);
                return;
            }
            Response::error('Widget bereits vorhanden.', 409);
            return;
        }
        $maxPos = $this->db->queryOne(
            "SELECT MAX(position) as p FROM user_widgets WHERE user_id = ? AND webapp_id = ?",
            [(int)$user->sub, $wid]
        );
        $pos = (int)($maxPos->p ?? 0) + 1;
        $id = $this->db->insert(
            "INSERT INTO user_widgets (user_id, webapp_id, widget_type, config, position, is_active) VALUES (?, ?, ?, ?, ?, 1)",
            [(int)$user->sub, $wid, $type, isset($d['config']) ? json_encode($d['config']) : null, $pos]
        );
        Response::success(['id' => $id], 'Widget hinzugefuegt.', 201);
    }

    public function update(array $params): void
    {
        [$user, $wid] = $this->ctx();
        $id = (int)($params['id'] ?? 0);
        $w = $this->db->queryOne("SELECT id, widget_type FROM user_widgets WHERE id = ? AND user_id = ?", [$id, (int)$user->sub]);
        if (!$w) { Response::error('Widget nicht gefunden.', 404); return; }
        $locked = in_array($w->widget_type, self::LOCKED_WIDGETS, true);
        $d = $this->json();
        $fields = []; $vals = [];
        if (array_key_exists('position', $d))   { $fields[] = 'position = ?';   $vals[] = (int)$d['position']; }
        // v1.9: gesperrte Widgets duerfen nicht per is_active=0 deaktiviert werden
        if (array_key_exists('is_active', $d) && !($locked && (int)$d['is_active'] === 0)) {
            $fields[] = 'is_active = ?';  $vals[] = (int)$d['is_active'];
        }
        if (array_key_exists('config', $d))     { $fields[] = 'config = ?';     $vals[] = json_encode($d['config']); }
        if (empty($fields)) { Response::error('Keine Aenderungen.', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE user_widgets SET " . implode(', ', $fields) . " WHERE id = ?", $vals);
        Response::success(null, 'Widget aktualisiert.');
    }

    /**
     * v1.8: Soft-Delete. Die Zeile bleibt als Marker erhalten, damit
     * ensureAutoWidgets() ein bewusst entferntes Standard-Widget nicht
     * beim naechsten Reload wieder anlegt.
     * v1.9: Gesperrte Widgets (LOCKED_WIDGETS) koennen nicht entfernt werden.
     */
    public function delete(array $params): void
    {
        [$user] = $this->ctx();
        $id = (int)($params['id'] ?? 0);
        $w = $this->db->queryOne(
            "SELECT id, widget_type FROM user_widgets WHERE id = ? AND user_id = ?",
            [$id, (int)$user->sub]
        );
        if (!$w) { Response::error('Widget nicht gefunden.', 404); return; }
        if (in_array($w->widget_type, self::LOCKED_WIDGETS, true)) {
            Response::error('Dieses Widget ist fest verankert und kann nicht entfernt werden.', 403);
            return;
        }
        $this->db->execute(
            "UPDATE user_widgets SET is_active = 0 WHERE id = ? AND user_id = ?",
            [$id, (int)$user->sub]
        );
        Response::success(null, 'Widget entfernt.');
    }

    private function renderWidget(string $type, int $uid, int $wid, array $cfg): ?array
    {
        switch ($type) {
            case 'my_notes':           return ['text' => (string)($cfg['text'] ?? '')];
            case 'my_bookmarks':       return $this->wBookmarks($uid, $wid);
            case 'my_profile':         return $this->wProfile($uid);
            case 'my_streak':          return $this->wStreak($uid, $wid);
            case 'my_referral':        return $this->wReferral($uid, $wid);
            case 'quick_links':        return ['links' => $cfg['links'] ?? []];
            case 'my_scheduled_posts': return $this->wScheduledPosts($uid, $wid);
        }
        return null;
    }

    private function wBookmarks(int $uid, int $wid): array
    {
        $rows = $this->db->query(
            "SELECT p.id, LEFT(p.content, 60) as snippet, p.created_at FROM post_bookmarks b JOIN posts p ON p.id = b.post_id WHERE b.user_id = ? AND p.webapp_id = ? ORDER BY b.created_at DESC LIMIT 5",
            [$uid, $wid]
        );
        return ['posts' => array_map(fn($r) => ['id' => (int)$r->id, 'snippet' => $r->snippet, 'created_at' => $r->created_at], $rows)];
    }

    private function wProfile(int $uid): array
    {
        $u = $this->db->queryOne("SELECT first_name, last_name, name, avatar_url, bio FROM users WHERE id = ?", [$uid]);
        if (!$u) return ['name' => '?'];
        $name = trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) ?: ($u->name ?? '?');
        return ['name' => $name, 'avatar' => $u->avatar_url, 'bio' => $u->bio];
    }

    private function wStreak(int $uid, int $wid): array
    {
        $g = $this->db->queryOne("SELECT streak_days, xp_total FROM user_gamification WHERE user_id = ? AND webapp_id = ?", [$uid, $wid]);
        return ['streak_days' => (int)($g->streak_days ?? 0), 'xp_total' => (int)($g->xp_total ?? 0)];
    }

    /**
     * v1.6: effective_points berechnet sich identisch zu GamificationService::award():
     *   effectiveMultiplier = campaignFactor + (userPerkFactor - 1.0)   [additiv]
     *   effectivePoints     = basePoints * effectiveMultiplier
     *
     * Damit zeigt das Widget die echte Belohnung, die der User beim naechsten
     * Referral-Beitritt bekommt - inkl. einer ggf. aktiven Community-Campaign.
     *
     * v1.7: + ds24_affiliate_id (affiliates.digistore_vendor_id) fuer die
     *       optionale DS24-Provisions-Verknuepfung im Widget.
     */
    private function wReferral(int $uid, int $wid): array
    {
        // ── Affiliate-Code lazy create ──
        $aff = $this->db->queryOne(
            "SELECT promo_code FROM affiliates WHERE user_id = ? AND webapp_id = ? LIMIT 1",
            [$uid, $wid]
        );
        $code = $aff->promo_code ?? null;

        if (!$code) {
            $u = $this->db->queryOne("SELECT first_name, last_name FROM users WHERE id = ?", [$uid]);
            $baseName = strtolower(preg_replace('/[^a-z0-9]/', '', (($u->first_name ?? '') . ($u->last_name ?? ''))));
            $code = ($baseName ?: 'ref') . rand(100, 999);
            for ($i = 0; $i < 10; $i++) {
                $ex = $this->db->queryOne("SELECT id FROM affiliates WHERE promo_code = ?", [$code]);
                if (!$ex) break;
                $code = ($baseName ?: 'ref') . rand(1000, 9999);
            }
            try {
                $this->db->execute(
                    "INSERT INTO affiliates (user_id, webapp_id, promo_code, status) VALUES (?, ?, ?, 'active')",
                    [$uid, $wid, $code]
                );
            } catch (\Throwable $e) {
                $aff = $this->db->queryOne(
                    "SELECT promo_code FROM affiliates WHERE user_id = ? AND webapp_id = ? LIMIT 1",
                    [$uid, $wid]
                );
                $code = $aff->promo_code ?? null;
            }
        }

        // v1.7: DS24-Affiliate-ID separat holen (robust, unabhaengig vom Lazy-Create).
        $ds24Row = $this->db->queryOne(
            "SELECT digistore_vendor_id FROM affiliates WHERE user_id = ? AND webapp_id = ? LIMIT 1",
            [$uid, $wid]
        );
        $ds24AffiliateId = ($ds24Row && !empty($ds24Row->digistore_vendor_id))
            ? $ds24Row->digistore_vendor_id : null;

        $w = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$wid]);
        $sub = $w->subdomain ?? null;
        $host = $sub ? ($sub . '.glulando.de') : ($_SERVER['HTTP_HOST'] ?? 'glulando.de');
        $url = $code ? ('https://' . $host . '/ref/' . $code) : null;

        // ── Basis-Punkte + ggf. Campaign-Faktor aus earn_rule ──
        $basePoints = 0;
        $campaignFactor = 1.0;
        $rule = $this->db->queryOne(
            "SELECT points, points_multiplier, multiplier_expires_at
             FROM gamification_earn_rules
             WHERE action_key = 'member_referral' AND (webapp_id = ? OR webapp_id = 0) AND status = 'active'
             ORDER BY webapp_id DESC LIMIT 1",
            [$wid]
        );
        if ($rule && (int)$rule->points > 0) {
            $basePoints = (int)$rule->points;
            $mult = isset($rule->points_multiplier) ? (float)$rule->points_multiplier : 1.0;
            $expAt = $rule->multiplier_expires_at ?? null;
            if ($mult > 1.0 && ($expAt === null || strtotime($expAt) > time())) {
                $campaignFactor = $mult;
            }
        } else {
            $rs = $this->db->queryOne("SELECT reward_xp FROM referral_settings WHERE webapp_id = ?", [$wid]);
            $basePoints = (int)($rs->reward_xp ?? 0);
        }

        // ── Aktiver User-Perk Referral-Boost ──
        $boost = $this->db->queryOne(
            "SELECT meta, expires_at FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'referral_boost'
               AND consumed_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at DESC LIMIT 1",
            [$uid, $wid]
        );
        $boostActive = false;
        $boostFactor = 1.0;
        $boostExpiresAt = null;
        if ($boost) {
            $meta = is_string($boost->meta) ? (json_decode($boost->meta, true) ?: []) : ($boost->meta ?: []);
            $f = (float)($meta['factor'] ?? 2.0);
            if ($f > 1.0) {
                $boostActive = true;
                $boostFactor = $f;
                $boostExpiresAt = $boost->expires_at;
            }
        }

        // v1.6: Additives Stacking identisch zu GamificationService::award
        $userBonus = $boostActive ? ($boostFactor - 1.0) : 0.0;
        $effectiveMultiplier = $campaignFactor + $userBonus;
        $effectivePoints = (int)round($basePoints * $effectiveMultiplier);

        return [
            'token'               => $code,
            'url'                 => $url,
            'points_per_referral' => $basePoints,
            'effective_points'    => $effectivePoints,
            'campaign_factor'     => $campaignFactor,
            'boost_active'        => $boostActive,
            'boost_factor'        => $boostFactor,
            'boost_expires_at'    => $boostExpiresAt,
            'effective_multiplier'=> $effectiveMultiplier,
            'ds24_affiliate_id'   => $ds24AffiliateId,
        ];
    }

    private function wScheduledPosts(int $uid, int $wid): array
    {
        $rows = $this->db->query(
            "SELECT id, content, media_url, media_type, image_url, scheduled_at, status
             FROM scheduled_posts
             WHERE user_id = ? AND webapp_id = ? AND status IN ('scheduled','draft')
             ORDER BY scheduled_at ASC
             LIMIT 20",
            [$uid, $wid]
        );
        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'id'           => (int)$r->id,
                'content'      => (string)$r->content,
                'snippet'      => mb_substr((string)$r->content, 0, 80),
                'media_url'    => $r->media_url,
                'media_type'   => $r->media_type,
                'image_url'    => $r->image_url,
                'scheduled_at' => $r->scheduled_at,
                'status'       => $r->status,
            ];
        }
        return ['posts' => $list, 'count' => count($list)];
    }

    private function ctx(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $userId = (int)$user->sub;

        $reqWid = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if ($reqWid > 0) {
            $ok = $this->db->queryOne(
                "SELECT w.id FROM webapps w WHERE w.id = ? AND w.status = 'active' AND (
                    EXISTS (SELECT 1 FROM users u WHERE u.id = ? AND u.tenant_id = w.tenant_id) OR
                    EXISTS (SELECT 1 FROM user_community_memberships m WHERE m.user_id = ? AND m.webapp_id = w.id)
                ) LIMIT 1",
                [$reqWid, $userId, $userId]
            );
            if ($ok) return [$user, (int)$ok->id];
        }

        $wid = $GLOBALS['webapp_id'] ?? null;
        $w = $wid
            ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$wid])
            : $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$userId]);
        if (!$w) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, (int)$w->id];
    }

    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
