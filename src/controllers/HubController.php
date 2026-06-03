<?php
/**
 * glulando — Hub Controller v2.2
 * v2.2 03.06.2026: ISOLATION — discover() liefert NUR noch Communities aus
 *       dem eigenen Owner-Cluster (Coach des Members). Die plattformweite
 *       "is_discoverable=1"-Sekundaerquelle ($publicComs) wurde entfernt:
 *       Sie zeigte JEDEM Member alle discoverable Communities FREMDER Coaches
 *       (z.B. community1/2/3). Jetzt sieht ein Member ausschliesslich weitere
 *       Communities SEINES Coaches. join() prueft zusaetzlich, dass die
 *       Ziel-Community demselben Owner-Cluster angehoert (sonst 403) — sonst
 *       koennte per ID dennoch einer fremden Community beigetreten werden.
 * v2.1 27.05.2026: FIX Doppel-Account bei Paid-Community-Join aus der
 *       "Entdecken"-Liste. discover() baute buy_url als .../join OHNE
 *       ?u={userId}. Die Member-Identitaet wurde erst im Frontend
 *       (member-wa-discover-paid-patch withUid) aus localStorage.gl_user
 *       angehaengt — fehlte das (frischer Tab, Token-Auth, geleerter
 *       Storage), ging /join ohne ?u= -> DS24-Checkout ohne
 *       custom=cjoin_{uid} -> IPN legt tenant-lokale Dublette an statt den
 *       bestehenden Account zu verknuepfen. Fix: ?u={userId} jetzt
 *       serverseitig an buy_url (userId hier garantiert > 0). Frontend
 *       withUid bleibt als Fallback (dedupliziert ?u= selbst).
 * v2.0 21.05.2026: SECURITY — join() blockiert jetzt kostenpflichtige
 *       Communities (visibility='paid' o. webapp_access_settings). Vorher
 *       konnten Member ueber den "Entdecken"-Tab (POST /api/v1/hub/join/{id})
 *       gratis einer paid-Community beitreten — selbe Luecke wie zuvor im
 *       Cross-Community-Funnel. Jetzt: 402 Payment Required + buy_url (zur
 *       /join Sales-Seite). discover() liefert pro Community is_paid +
 *       price_eur + buy_url, damit das Frontend einen "Kaufen"-Button
 *       statt "Beitreten" rendern kann. Nutzt PaidCommunityCheckService
 *       (Single-Source-of-Truth, wie register() + JoinController).
 * v1.9: discover() — Tenant-Cluster-Geschwister werden bevorzugt angezeigt.
 * v1.8: FIX unread_count — Fake-Member-Posts zaehlen als "von anderen"
 * v1.7: secret community isolation
 * v1.6: member_count includes active fake members
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\PaidCommunityCheckService;

class HubController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function getUserId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) return 0;
        if (is_object($u)) return (int)($u->id ?? $u->sub ?? 0);
        if (is_array($u)) return (int)($u['id'] ?? $u['sub'] ?? 0);
        return 0;
    }

    private function resolveWebappId(int $userId): int
    {
        $requestedWid = isset($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if ($requestedWid && $userId) {
            $membership = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$userId, $requestedWid]);
            if ($membership) {
                $wa = $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$requestedWid]);
                if ($wa) return (int)$wa->id;
            }
        }
        return (int)($GLOBALS['webapp_id'] ?? 0);
    }

    private function isInSecretCommunity(int $userId): bool
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) return false;
        $wa = $this->db->queryOne("SELECT visibility FROM webapps WHERE id = ?", [$wid]);
        return ($wa && ($wa->visibility ?? 'public') === 'secret');
    }

    /**
     * v2.2: Ermittelt die Owner-Cluster-Roots des Users (aus seinen
     * Memberships). Eine Root ist parent_tenant_id (bei additional) bzw. die
     * eigene Tenant-id (bei primary). Damit laesst sich pruefen, ob eine
     * Community demselben Coach gehoert.
     */
    private function getClusterRootIds(int $userId): array
    {
        $rows = $this->db->query(
            "SELECT DISTINCT COALESCE(t.parent_tenant_id, t.id) AS root_id
             FROM tenants t
             JOIN webapps w ON w.tenant_id = t.id
             JOIN user_community_memberships ucm ON ucm.webapp_id = w.id
             WHERE ucm.user_id = ? AND w.status = 'active'",
            [$userId]
        );
        $rootIds = [];
        foreach ($rows ?: [] as $r) {
            $rid = (int)($r->root_id ?? 0);
            if ($rid > 0) $rootIds[] = $rid;
        }
        return $rootIds;
    }

    /** v2.2: Gehoert eine Community einem der Owner-Cluster des Users? */
    private function isInUserCluster(int $wid, array $rootIds): bool
    {
        if (empty($rootIds)) return false;
        $row = $this->db->queryOne(
            "SELECT COALESCE(t.parent_tenant_id, t.id) AS root_id
             FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ?",
            [$wid]
        );
        $root = (int)($row->root_id ?? 0);
        return $root > 0 && in_array($root, $rootIds, true);
    }

    public function channels(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht autorisiert', 401); return; }
        $wid = $this->resolveWebappId($userId);
        if (!$wid) { Response::error('Keine WebApp', 404); return; }

        $spaces = $this->db->query(
            "SELECT s.id, s.name, s.icon, s.slug, s.description,
                    'space' as channel_type,
                    (SELECT COUNT(*) FROM community_space_members WHERE space_id = s.id) as member_count,
                    (SELECT p.content FROM posts p WHERE p.space_id = s.id ORDER BY p.created_at DESC LIMIT 1) as last_message,
                    (SELECT COALESCE(u2.first_name, u2.name) FROM posts p2 JOIN users u2 ON u2.id = p2.user_id WHERE p2.space_id = s.id ORDER BY p2.created_at DESC LIMIT 1) as last_sender,
                    (SELECT p3.created_at FROM posts p3 WHERE p3.space_id = s.id ORDER BY p3.created_at DESC LIMIT 1) as last_message_at,
                    0 as unread_count
             FROM community_spaces s WHERE s.webapp_id = ? AND s.status = 'active'",
            [$wid]
        );

        $rooms = $this->db->query(
            "SELECT cr.id, cr.name, cr.type, cr.avatar_emoji as icon,
                    'chat' as channel_type,
                    (SELECT COUNT(*) FROM chat_room_members WHERE room_id = cr.id) as member_count,
                    cr.last_message_at,
                    (SELECT m2.content FROM chat_room_messages m2 WHERE m2.room_id = cr.id ORDER BY m2.created_at DESC LIMIT 1) as last_message,
                    (SELECT COALESCE(u.first_name, u.name) FROM chat_room_messages m3 JOIN users u ON u.id = m3.user_id WHERE m3.room_id = cr.id ORDER BY m3.created_at DESC LIMIT 1) as last_sender,
                    0 as unread_count
             FROM chat_rooms cr
             JOIN chat_room_members crmb ON crmb.room_id = cr.id AND crmb.user_id = ?
             WHERE cr.webapp_id = ? AND cr.is_active = 1",
            [$userId, $wid]
        );

        $fp = $this->db->queryOne("SELECT p.content, COALESCE(u.first_name, u.name) as sender, p.created_at FROM posts p JOIN users u ON u.id = p.user_id WHERE p.webapp_id = ? AND p.space_id IS NULL ORDER BY p.created_at DESC LIMIT 1", [$wid]);
        $fc = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE webapp_id = ? AND space_id IS NULL", [$wid]);
        if (($fc->cnt ?? 0) > 0) {
            $f = new \stdClass();
            $f->id = 0; $f->name = 'Community Feed'; $f->icon = null;
            $f->channel_type = 'feed'; $f->member_count = 0;
            $f->last_message = $fp->content ?? null;
            $f->last_sender = $fp->sender ?? null;
            $f->last_message_at = $fp->created_at ?? null;
            $f->unread_count = 0; $f->partner_avatar = null;
            $rooms[] = $f;
        }

        foreach ($rooms as &$r) {
            if (!isset($r->partner_avatar)) $r->partner_avatar = null;
            if (isset($r->type) && $r->type === 'dm') {
                $p = $this->db->queryOne("SELECT u.name, u.first_name, u.last_name, u.avatar_url FROM chat_room_members cm JOIN users u ON u.id = cm.user_id WHERE cm.room_id = ? AND cm.user_id != ? LIMIT 1", [$r->id, $userId]);
                if ($p) { $r->name = $p->first_name ? trim($p->first_name . ' ' . ($p->last_name ?? '')) : $p->name; $r->partner_avatar = $p->avatar_url; }
            }
        }

        $channels = array_merge($spaces ?: [], $rooms ?: []);
        usort($channels, function ($a, $b) { return strcmp($b->last_message_at ?? '2000-01-01', $a->last_message_at ?? '2000-01-01'); });
        Response::success(['channels' => $channels]);
    }

    public function spaceSeen(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht autorisiert', 401); return; }
        $this->db->execute("UPDATE community_space_members SET last_seen_at = NOW() WHERE space_id = ? AND user_id = ?", [(int)($params['spaceId'] ?? 0), $userId]);
        Response::success(null, 'ok');
    }

    public function communities(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht autorisiert', 401); return; }

        $isSecret = $this->isInSecretCommunity($userId);
        $currentWid = (int)($GLOBALS['webapp_id'] ?? 0);

        if ($isSecret && $currentWid) {
            $coms = $this->db->query(
                "SELECT w.id as webapp_id, w.name, w.emoji, w.logo_url, w.subdomain,
                        w.primary_color, w.niche, w.description, w.cover_image_url,
                        ucm.role as membership_role, ucm.pinned, ucm.muted, ucm.joined_at, ucm.last_seen_at,
                        w.members_count + COALESCE((SELECT COUNT(*) FROM fake_community_members fcm WHERE fcm.webapp_id = w.id AND fcm.is_active = 1), 0) as member_count,
                        0 as online_count
                 FROM user_community_memberships ucm
                 JOIN webapps w ON w.id = ucm.webapp_id
                 WHERE ucm.user_id = ? AND w.id = ? AND w.status = 'active'",
                [$userId, $currentWid]
            );
        } else {
            $coms = $this->db->query(
                "SELECT w.id as webapp_id, w.name, w.emoji, w.logo_url, w.subdomain,
                        w.primary_color, w.niche, w.description, w.cover_image_url,
                        ucm.role as membership_role, ucm.pinned, ucm.muted, ucm.joined_at, ucm.last_seen_at,
                        w.members_count + COALESCE((SELECT COUNT(*) FROM fake_community_members fcm WHERE fcm.webapp_id = w.id AND fcm.is_active = 1), 0) as member_count,
                        0 as online_count
                 FROM user_community_memberships ucm
                 JOIN webapps w ON w.id = ucm.webapp_id
                 WHERE ucm.user_id = ? AND w.status = 'active'
                 ORDER BY ucm.pinned DESC, ucm.joined_at DESC",
                [$userId]
            );
        }

        if (!$coms) $coms = [];

        // v1.8: Fake-Member-Posts zaehlen als "von anderen" (nicht als eigene)
        foreach ($coms as &$c) {
            $ls = $c->last_seen_at ?: '2000-01-01';
            $u = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM posts WHERE webapp_id = ? AND created_at > ? AND (user_id != ? OR fake_member_id IS NOT NULL)",
                [$c->webapp_id, $ls, $userId]
            );
            $c->unread_count = (int)($u->cnt ?? 0);
        }

        Response::success(['communities' => $coms, 'is_secret' => $isSecret]);
    }

    /**
     * v2.2: ISOLATION — nur noch Communities aus dem eigenen Owner-Cluster
     *       (Coach des Members). Keine plattformweite Public-Quelle mehr.
     * v2.1: buy_url traegt ?u={userId} (serverseitig).
     * v2.0: + is_paid/price_eur/buy_url pro Community.
     */
    public function discover(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::success(['communities' => []]); return; }

        if ($this->isInSecretCommunity($userId)) {
            Response::success(['communities' => []]);
            return;
        }

        // 1. Owner-Cluster-Roots des Users ermitteln
        $rootIds = $this->getClusterRootIds($userId);

        // v2.2: Ohne Cluster keine Empfehlungen (statt plattformweit zu streuen).
        if (empty($rootIds)) {
            Response::success(['communities' => []]);
            return;
        }

        // 2. NUR Cluster-Geschwister desselben Coaches (kein is_discoverable-Filter
        //    noetig — alle Communities desselben Owners sind erlaubt; secret bleibt
        //    ausgeschlossen). Bereits beigetretene werden ausgeblendet.
        $placeholders = implode(',', $rootIds); // alle (int), SQL-safe
        $clusterComs = $this->db->query(
            "SELECT w.id as webapp_id, w.name, w.emoji, w.logo_url, w.subdomain,
                    w.primary_color, w.description, w.niche, w.cover_image_url,
                    w.visibility, w.join_price_eur, w.digistore_product_id, w.payment_type,
                    w.members_count + COALESCE((SELECT COUNT(*) FROM fake_community_members fcm WHERE fcm.webapp_id = w.id AND fcm.is_active = 1), 0) as member_count,
                    1 as is_cluster_sibling
             FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             WHERE w.status = 'active'
               AND w.visibility != 'secret'
               AND w.id NOT IN (SELECT ucm.webapp_id FROM user_community_memberships ucm WHERE ucm.user_id = ?)
               AND COALESCE(t.parent_tenant_id, t.id) IN ({$placeholders})
             ORDER BY w.created_at DESC
             LIMIT 30",
            [$userId]
        ) ?: [];

        // 3. Paid-Flags annotieren
        $merged = [];
        $seen = [];
        $annotate = function ($c) use ($userId) {
            $isPaid = (($c->visibility ?? '') === 'paid' && !empty($c->digistore_product_id));
            $c->is_paid = $isPaid;
            $c->price_eur = ($isPaid && $c->join_price_eur !== null) ? (float)$c->join_price_eur : null;
            $c->payment_type = $c->payment_type ?? 'one_time';
            // v2.1: ?u={userId} serverseitig anhaengen -> /join reicht es als
            // DS24-custom=cjoin_{uid} weiter (kein Doppel-Account).
            $c->buy_url = $isPaid ? ('https://' . $c->subdomain . '.glulando.de/join?u=' . $userId) : null;
            return $c;
        };
        foreach ($clusterComs as $c) {
            $wid = (int)$c->webapp_id;
            if (!isset($seen[$wid])) { $seen[$wid] = true; $merged[] = $annotate($c); }
        }

        Response::success(['communities' => $merged]);
    }

    public function join(array $params = []): void
    {
        $userId = $this->getUserId();
        $wid = (int)($params['webappId'] ?? 0);
        if (!$wid) { Response::error('webapp_id erforderlich.', 422); return; }
        $wa = $this->db->queryOne("SELECT id, name, visibility FROM webapps WHERE id = ? AND status = 'active'", [$wid]);
        if (!$wa) { Response::error('Community nicht gefunden.', 404); return; }
        if (($wa->visibility ?? 'public') === 'secret') {
            Response::error('Diese Community ist nur per Einladung erreichbar.', 403);
            return;
        }

        // v2.2: ISOLATION — Beitritt nur zu Communities aus dem eigenen
        // Owner-Cluster (Coach des Members). Sonst koennte per ID dennoch einer
        // fremden Community beigetreten werden.
        $rootIds = $this->getClusterRootIds($userId);
        if (!$this->isInUserCluster($wid, $rootIds)) {
            Response::error('Diese Community ist nicht verf\u{00fc}gbar.', 403);
            return;
        }

        // v2.0 SECURITY: Paid-Community? -> kein Gratis-Join. 402 + Buy-URL.
        $paid = PaidCommunityCheckService::check($wid);
        if ($paid['paid']) {
            $payload = PaidCommunityCheckService::buildPaidErrorPayload($paid, 'de');
            Response::error($payload['message'], 402, [
                'paid_community' => true,
                'webapp_id'      => $wid,
                'name'           => $paid['name'],
                'price_eur'      => $paid['price_eur'],
                'payment_type'   => $paid['payment_type'],
                'buy_url'        => $paid['buy_url'],
            ]);
            return;
        }

        $ex = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$userId, $wid]);
        if ($ex) { Response::error('Bereits beigetreten.', 409); return; }
        $this->db->insert("INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())", [$userId, $wid]);
        $this->db->execute("UPDATE webapps SET members_count = members_count + 1 WHERE id = ?", [$wid]);
        Response::success(['webapp_id' => $wid], 'Willkommen bei ' . $wa->name . '!');
    }

    public function leave(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) { Response::error('Nicht autorisiert', 401); return; }
        $wid = (int)($params['webappId'] ?? 0);
        if (!$wid) { Response::error('webapp_id erforderlich.', 422); return; }
        $currentWid = $GLOBALS['webapp_id'] ?? null;
        if ($currentWid && (int)$currentWid === $wid) { Response::error('Du kannst deine aktuelle Community nicht verlassen.', 403); return; }
        $mem = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$userId, $wid]);
        if (!$mem) { Response::error('Kein Mitglied dieser Community.', 404); return; }
        $this->db->execute("DELETE FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$userId, $wid]);
        $this->db->execute("UPDATE webapps SET members_count = GREATEST(members_count - 1, 0) WHERE id = ?", [$wid]);
        Response::success(['webapp_id' => $wid], 'Community verlassen.');
    }

    public function seen(array $params = []): void
    {
        $userId = $this->getUserId();
        $wid = (int)($params['webappId'] ?? 0);
        $this->db->execute("UPDATE user_community_memberships SET last_seen_at = NOW() WHERE user_id = ? AND webapp_id = ?", [$userId, $wid]);
        Response::success(null, 'ok');
    }
}
