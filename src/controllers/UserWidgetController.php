<?php
/**
 * UserWidgetController v1.4
 * v1.4: wReferral mit Lazy-Create - jeder Member bekommt automatisch einen
 *       Werbelink pro Community (analog ReferralController::memberDashboard).
 * v1.3: + my_scheduled_posts Widget (eigene geplante Posts, Edit/Delete via /community/schedule-post)
 * v1.2: Fix wBookmarks - korrekte Tabelle ist post_bookmarks (nicht bookmarks)
 * v1.1: Fix wReferral - nutzt affiliates.promo_code (Spalte users.referral_token existiert nicht)
 * Persoenliche Widgets, die der einzelne Member fuer sich selbst aktiviert.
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
        'my_referral'        => ['label' => 'Mein Werbelink',        'icon' => "\xF0\x9F\x8E\x81", 'desc' => 'Freunde einladen'],
        'quick_links'        => ['label' => 'Schnell-Links',         'icon' => "\xE2\x9A\xA1",     'desc' => 'Eigene Links als Buttons'],
        'my_scheduled_posts' => ['label' => 'Geplante Beitr' . "\xC3\xA4" . 'ge', 'icon' => "\xF0\x9F\x95\x90", 'desc' => 'Eigene geplante Posts verwalten'],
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

    public function list(array $params): void
    {
        [$user, $wid] = $this->ctx();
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
                'config' => $cfg,
                'data' => $data,
            ];
        }
        Response::success(['widgets' => $out]);
    }

    public function create(array $params): void
    {
        [$user, $wid] = $this->ctx();
        $d = $this->json();
        $type = $d['widget_type'] ?? '';
        if (!isset(self::CATALOG[$type])) { Response::error('Unbekannter Widget-Typ.', 422); return; }
        $exists = $this->db->queryOne(
            "SELECT id FROM user_widgets WHERE user_id = ? AND webapp_id = ? AND widget_type = ?",
            [(int)$user->sub, $wid, $type]
        );
        if ($exists) { Response::error('Widget bereits vorhanden.', 409); return; }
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
        $w = $this->db->queryOne("SELECT id FROM user_widgets WHERE id = ? AND user_id = ?", [$id, (int)$user->sub]);
        if (!$w) { Response::error('Widget nicht gefunden.', 404); return; }
        $d = $this->json();
        $fields = []; $vals = [];
        if (array_key_exists('position', $d))   { $fields[] = 'position = ?';   $vals[] = (int)$d['position']; }
        if (array_key_exists('is_active', $d))  { $fields[] = 'is_active = ?';  $vals[] = (int)$d['is_active']; }
        if (array_key_exists('config', $d))     { $fields[] = 'config = ?';     $vals[] = json_encode($d['config']); }
        if (empty($fields)) { Response::error('Keine Aenderungen.', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE user_widgets SET " . implode(', ', $fields) . " WHERE id = ?", $vals);
        Response::success(null, 'Widget aktualisiert.');
    }

    public function delete(array $params): void
    {
        [$user] = $this->ctx();
        $id = (int)($params['id'] ?? 0);
        $this->db->execute("DELETE FROM user_widgets WHERE id = ? AND user_id = ?", [$id, (int)$user->sub]);
        Response::success(null, 'Widget entfernt.');
    }

    // ═══ Render-Funktionen ═══════════════════════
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
     * v1.4: Lazy-Create. Jeder Member bekommt automatisch einen Werbelink fuer
     * jede Community, in der er Mitglied ist - kein manueller Setup-Schritt
     * mehr noetig. Logik identisch zu ReferralController::memberDashboard().
     */
    private function wReferral(int $uid, int $wid): array
    {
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
                // Race-Condition: parallel angelegt - nochmal lesen
                $aff = $this->db->queryOne(
                    "SELECT promo_code FROM affiliates WHERE user_id = ? AND webapp_id = ? LIMIT 1",
                    [$uid, $wid]
                );
                $code = $aff->promo_code ?? null;
            }
        }

        $w = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$wid]);
        $sub = $w->subdomain ?? null;
        $host = $sub ? ($sub . '.glulando.de') : ($_SERVER['HTTP_HOST'] ?? 'glulando.de');
        $url = $code ? ('https://' . $host . '/ref/' . $code) : null;
        return ['token' => $code, 'url' => $url];
    }

    /**
     * v1.3: Eigene geplante Posts. Liefert Liste der naechsten geplanten Posts
     * inkl. Bild/Video-Metadaten fuer Preview im Widget. Edit/Delete laeuft
     * via /community/schedule-post/{id} (PATCH/DELETE) im Frontend.
     */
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
