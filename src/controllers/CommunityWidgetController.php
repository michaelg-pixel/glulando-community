<?php
/**
 * CommunityWidgetController v1.2
 * v1.2: Fix wOnlineNow - DISTINCT entfernt + last_login_at in SELECT (MySQL ONLY_FULL_GROUP_BY)
 * v1.1: + ?webapp_id=X Query-Param-Override fuer Member (cross-community auf /dashboard)
 *       Validierung: User muss Mitglied dieser Webapp sein
 * v1.0: Widgets fuer rechte Sidebar im Feed.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CommunityWidgetController
{
    private Database $db;

    /** Widget-Katalog (single source of truth) */
    private const CATALOG = [
        'about_admin'    => ['label' => 'Ueber den Coach',    'icon' => "\xF0\x9F\xA7\x91", 'desc' => 'Foto, Bio, Social-Links'],
        'leaderboard'    => ['label' => 'Top 5 des Monats',   'icon' => "\xF0\x9F\x8F\x86", 'desc' => 'Punkte-Ranking'],
        'my_points'      => ['label' => 'Meine Punkte',       'icon' => "\xE2\xAD\x90",     'desc' => 'Eigener Stand + Level'],
        'online_now'     => ['label' => 'Online jetzt',       'icon' => "\xF0\x9F\x91\xA5", 'desc' => 'Aktive Member'],
        'recommendation' => ['label' => 'Empfehlung des Tages','icon' => "\xF0\x9F\x92\xB0", 'desc' => 'Affiliate-Produkt'],
        'next_events'    => ['label' => 'Naechste Events',    'icon' => "\xF0\x9F\x93\x85", 'desc' => 'Kommende Termine'],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function catalog(array $params): void
    {
        $items = [];
        foreach (self::CATALOG as $type => $info) {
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
        foreach ($rows as &$r) {
            $r->config = $r->config ? json_decode($r->config, true) : new \stdClass();
            $r->meta = self::CATALOG[$r->widget_type] ?? ['label' => $r->widget_type, 'icon' => '?', 'desc' => ''];
        }
        Response::success(['widgets' => $rows]);
    }

    public function adminCreate(array $params): void
    {
        [, $webapp] = $this->auth(false);
        $d = $this->json();
        $type = $d['widget_type'] ?? '';
        if (!isset(self::CATALOG[$type])) { Response::error('Unbekannter Widget-Typ.', 422); return; }
        $exists = $this->db->queryOne("SELECT id FROM community_widgets WHERE webapp_id = ? AND widget_type = ?", [$webapp->id, $type]);
        if ($exists) { Response::error('Widget bereits vorhanden.', 409); return; }
        $maxPos = $this->db->queryOne("SELECT MAX(position) as p FROM community_widgets WHERE webapp_id = ?", [$webapp->id]);
        $pos = (int)($maxPos->p ?? 0) + 1;
        $id = $this->db->insert(
            "INSERT INTO community_widgets (webapp_id, widget_type, config, position, is_active, visibility) VALUES (?, ?, ?, ?, 1, ?)",
            [$webapp->id, $type, isset($d['config']) ? json_encode($d['config']) : null, $pos, $d['visibility'] ?? 'all']
        );
        Response::success(['id' => $id], 'Widget hinzugefuegt.', 201);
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
        if (array_key_exists('config', $d))     { $fields[] = 'config = ?';     $vals[] = json_encode($d['config']); }
        if (empty($fields)) { Response::error('Keine Aenderungen.', 422); return; }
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
        $out = [];
        foreach ($rows as $r) {
            $cfg = $r->config ? json_decode($r->config, true) : [];
            $data = $this->renderWidget($r->widget_type, $webapp->id, (int)$user->sub, $cfg);
            if ($data === null) continue;
            $meta = self::CATALOG[$r->widget_type] ?? null;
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

    private function renderWidget(string $type, int $wid, int $uid, array $cfg): ?array
    {
        switch ($type) {
            case 'about_admin':    return $this->wAboutAdmin($wid);
            case 'leaderboard':    return $this->wLeaderboard($wid, (int)($cfg['limit'] ?? 5));
            case 'my_points':      return $this->wMyPoints($wid, $uid);
            case 'online_now':     return $this->wOnlineNow($wid, (int)($cfg['limit'] ?? 8));
            case 'recommendation': return $this->wRecommendation($wid);
            case 'next_events':    return ['events' => []];
        }
        return null;
    }

    private function wAboutAdmin(int $wid): array
    {
        $admin = $this->db->queryOne(
            "SELECT u.id, u.first_name, u.last_name, u.name, u.avatar_url, u.bio FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' ORDER BY u.id ASC LIMIT 1",
            [$wid]
        );
        if (!$admin) return ['name' => 'Coach', 'avatar' => null, 'bio' => null];
        $name = trim(($admin->first_name ?? '') . ' ' . ($admin->last_name ?? '')) ?: ($admin->name ?? 'Coach');
        return ['name' => $name, 'avatar' => $admin->avatar_url, 'bio' => $admin->bio, 'user_id' => (int)$admin->id];
    }

    private function wLeaderboard(int $wid, int $limit): array
    {
        $limit = max(3, min(10, $limit));
        $rows = $this->db->query(
            "SELECT u.id, u.first_name, u.name, u.avatar_url, g.xp_total, g.level FROM user_gamification g JOIN users u ON u.id = g.user_id WHERE g.webapp_id = ? AND u.role = 'member' AND g.xp_total > 0 ORDER BY g.xp_total DESC LIMIT ?",
            [$wid, $limit]
        );
        return ['top' => array_map(function($r) {
            return ['id' => (int)$r->id, 'name' => $r->first_name ?: ($r->name ?? '?'), 'avatar' => $r->avatar_url, 'xp' => (int)$r->xp_total, 'level' => (int)($r->level ?? 1)];
        }, $rows)];
    }

    private function wMyPoints(int $wid, int $uid): array
    {
        $g = $this->db->queryOne("SELECT xp_total, xp_this_week, level, level_name, streak_days FROM user_gamification WHERE user_id = ? AND webapp_id = ?", [$uid, $wid]);
        if (!$g) return ['xp_total' => 0, 'xp_this_week' => 0, 'level' => 1, 'level_name' => 'Einsteiger', 'streak_days' => 0, 'next_level_xp' => 100];
        $level = (int)($g->level ?? 1);
        return ['xp_total' => (int)$g->xp_total, 'xp_this_week' => (int)$g->xp_this_week, 'level' => $level, 'level_name' => $g->level_name ?: 'Einsteiger', 'streak_days' => (int)$g->streak_days, 'next_level_xp' => $level * 100];
    }

    private function wOnlineNow(int $wid, int $limit): array
    {
        $limit = max(3, min(20, $limit));
        $threshold = time() - 300;
        // u.id ist UNIQUE → DISTINCT ist unnoetig. last_login_at in SELECT damit ORDER BY mit ONLY_FULL_GROUP_BY laeuft
        $rows = $this->db->query(
            "SELECT u.id, u.first_name, u.name, u.avatar_url, u.last_login_at
             FROM users u
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
               AND (u.last_login_at >= FROM_UNIXTIME(?)
                    OR EXISTS (SELECT 1 FROM sessions s WHERE s.user_id = u.id AND s.last_activity >= ?))
             ORDER BY u.last_login_at DESC
             LIMIT ?",
            [$wid, $threshold, $threshold, $limit]
        );
        $count = $this->db->queryOne(
            "SELECT COUNT(*) as c FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND (u.last_login_at >= FROM_UNIXTIME(?) OR EXISTS (SELECT 1 FROM sessions s WHERE s.user_id = u.id AND s.last_activity >= ?))",
            [$wid, $threshold, $threshold]
        );
        $list = array_map(fn($r) => ['id' => (int)$r->id, 'name' => $r->first_name ?: ($r->name ?? '?'), 'avatar' => $r->avatar_url], $rows);
        return ['online' => $list, 'total' => (int)($count->c ?? count($list))];
    }

    private function wRecommendation(int $wid): ?array
    {
        $p = $this->db->queryOne(
            "SELECT id, name, description, image_url, price_eur, currency, COALESCE(affiliate_promo_url, purchase_url) as url FROM product_catalog WHERE webapp_id = ? AND active = 1 AND (category = 'affiliate' OR source = 'digistore24') ORDER BY (featured_until IS NULL OR featured_until > NOW()) DESC, RAND() LIMIT 1",
            [$wid]
        );
        if (!$p) return null;
        return ['id' => (int)$p->id, 'name' => $p->name, 'description' => $p->description, 'image' => $p->image_url, 'price' => (float)$p->price_eur, 'currency' => $p->currency ?: 'eur', 'url' => $p->url];
    }

    /**
     * @param bool $allowQueryOverride Wenn true: ?webapp_id=X aus GET wird beruecksichtigt
     *                                 (mit Membership-Validierung)
     */
    private function auth(bool $allowQueryOverride): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $userId = (int)$user->sub;

        // Query-Override (nur Member mit Cross-Community-Zugriff)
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
