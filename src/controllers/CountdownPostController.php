<?php
/**
 * Countdown Post Controller v1.6
 * v1.6 21.07.2026: TIMEZONE-FIX — set() speichert countdown_target und
 *                  countdown_cta_expires jetzt als UTC (gmdate). Vorher wurde
 *                  der rohe datetime-local-String (Berlin-Wallclock) in die
 *                  metadata geschrieben, waehrend Kampagnen-/Scheduled-Posts
 *                  UTC schreiben (ScheduledPostController v3.2). Frontend
 *                  (community-countdown-post.js v1.5) parst ab jetzt ALLES
 *                  als UTC -> beide Quellen konsistent.
 * v1.5 19.05.2026: getWebApp() nutzt jetzt zuerst active_webapp_id (konsistent
 *                  mit PostController v4.9). Verhindert dass bei Multi-Webapp-
 *                  Tenants die falsche WebApp geprueft wird (LIMIT 1 ohne
 *                  Priorisierung war undeterministisch).
 * v1.4 19.05.2026: HARDENING - set() + remove() pruefen jetzt zusaetzlich,
 *                  dass der Admin auch der Author des Posts ist.
 *                  Verhindert dass ein Admin den Countdown auf Member-Posts
 *                  setzt (Frontend-v1.1 hatte das nur clientseitig blockiert).
 * v1.3: + countdown_banner_color (Banner-Farbauswahl: green|blue|purple|red|orange|dark)
 * v1.2: + countdown_cta_expires, countdown_expired_text
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CountdownPostController
{
    private Database $db;
    private const ALLOWED_COLORS = ['green','blue','purple','red','orange','dark'];

    public function __construct() { $this->db = Database::getInstance(); }

    public function active(array $params = []): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $wid = isset($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : (int)$webapp->id;

        $posts = $this->db->query(
            "SELECT p.id AS post_id, p.metadata, p.is_pinned FROM posts p
             WHERE p.webapp_id = ? AND p.metadata IS NOT NULL
             AND JSON_EXTRACT(p.metadata, '$.countdown_target') IS NOT NULL
             ORDER BY p.is_pinned DESC, p.created_at DESC", [$wid]
        );

        $items = [];
        foreach ($posts as $p) {
            $meta = json_decode($p->metadata, true);
            if (empty($meta['countdown_target'])) continue;
            $items[] = [
                'post_id'                => (int)$p->post_id,
                'countdown_target'       => $meta['countdown_target'],
                'countdown_label'        => $meta['countdown_label'] ?? 'Launch Countdown',
                'countdown_emoji'        => $meta['countdown_emoji'] ?? "\xF0\x9F\x9A\x80",
                'countdown_url'          => $meta['countdown_url'] ?? null,
                'countdown_cta_expires'  => $meta['countdown_cta_expires'] ?? null,
                'countdown_expired_text' => $meta['countdown_expired_text'] ?? null,
                'countdown_banner_color' => $meta['countdown_banner_color'] ?? 'green',
                'is_pinned'              => (bool)$p->is_pinned,
            ];
        }
        Response::success(['countdowns' => $items]);
    }

    public function set(array $params = []): void
    {
        $user = $this->getAuthUser();
        $this->requireAdmin($user);
        $webapp = $this->getWebApp($user);
        $postId = (int)($params['id'] ?? 0);
        $post = $this->db->queryOne("SELECT id, webapp_id, user_id, metadata FROM posts WHERE id = ?", [$postId]);
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        if ((int)$post->webapp_id !== (int)$webapp->id) { Response::error('Kein Zugang.', 403); return; }
        /* v1.4: Admin darf Countdown NUR auf eigenen Posts setzen */
        if ((int)$post->user_id !== (int)$user->sub) {
            Response::error('Countdown nur auf eigenen Posts erlaubt.', 403); return;
        }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $target = $input['countdown_target'] ?? null;
        $tts = $target ? strtotime($target) : false;
        if (!$target || $tts === false) { Response::error('Ung\u00fcltiges Datum.', 422); return; }

        $color = trim($input['countdown_banner_color'] ?? 'green');
        if (!in_array($color, self::ALLOWED_COLORS, true)) { $color = 'green'; }

        /* v1.6: countdown_cta_expires ebenfalls nach UTC konvertieren */
        $ctaExp = trim($input['countdown_cta_expires'] ?? '');
        if ($ctaExp !== '') {
            $ets = strtotime($ctaExp);
            $ctaExp = ($ets !== false) ? gmdate('Y-m-d H:i:s', $ets) : '';
        }

        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        /* v1.6: strtotime nutzt PHP-TZ (Europe/Berlin) -> gmdate schreibt UTC */
        $meta['countdown_target']       = gmdate('Y-m-d H:i:s', $tts);
        $meta['countdown_label']        = trim($input['countdown_label'] ?? 'Launch Countdown');
        $meta['countdown_emoji']        = trim($input['countdown_emoji'] ?? "\xF0\x9F\x9A\x80");
        $meta['countdown_url']          = trim($input['countdown_url'] ?? '');
        $meta['countdown_cta_expires']  = $ctaExp;
        $meta['countdown_expired_text'] = trim($input['countdown_expired_text'] ?? '');
        $meta['countdown_banner_color'] = $color;

        $this->db->execute("UPDATE posts SET metadata = ? WHERE id = ?",
            [json_encode($meta, JSON_UNESCAPED_UNICODE), $postId]);

        Response::success($meta, 'Countdown gesetzt.');
    }

    public function remove(array $params = []): void
    {
        $user = $this->getAuthUser();
        $this->requireAdmin($user);
        $webapp = $this->getWebApp($user);
        $postId = (int)($params['id'] ?? 0);
        $post = $this->db->queryOne("SELECT id, webapp_id, user_id, metadata FROM posts WHERE id = ?", [$postId]);
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        if ((int)$post->webapp_id !== (int)$webapp->id) { Response::error('Kein Zugang.', 403); return; }
        /* v1.4: Admin darf Countdown NUR auf eigenen Posts entfernen */
        if ((int)$post->user_id !== (int)$user->sub) {
            Response::error('Countdown nur auf eigenen Posts erlaubt.', 403); return;
        }
        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        unset(
            $meta['countdown_target'],
            $meta['countdown_label'],
            $meta['countdown_emoji'],
            $meta['countdown_url'],
            $meta['countdown_cta_expires'],
            $meta['countdown_expired_text'],
            $meta['countdown_banner_color']
        );
        $metaJson = empty($meta) ? null : json_encode($meta, JSON_UNESCAPED_UNICODE);
        $this->db->execute("UPDATE posts SET metadata = ? WHERE id = ?", [$metaJson, $postId]);
        Response::success(null, 'Countdown entfernt.');
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }

    /**
     * v1.5: Konsistent mit PostController v4.9 - active_webapp_id zuerst,
     *       dann Fallback ueber tenant_id (LIMIT 1). Verhindert dass bei
     *       Multi-Webapp-Tenants die falsche WebApp geprueft wird.
     */
    private function getWebApp(object $user): object
    {
        $u = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$user->sub]);
        if ($u && $u->active_webapp_id) {
            $w = $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$u->active_webapp_id]);
            if ($w) return $w;
        }
        $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $w;
    }

    private function requireAdmin(object $user): void { $u = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]); if (!in_array($u->role ?? '', ['admin', 'superadmin'])) { Response::error('Nur Admins.', 403); exit; } }
}
