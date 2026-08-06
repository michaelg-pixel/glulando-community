<?php
/**
 * glulando.de - PostAnalyticsController v1.2
 * v1.2 (06.08.2026): + Ausschluss userbezogener Posts (posts.visible_user_id).
 *      Workshop-Funnel-Posts existieren pro Teilnehmer einzeln (500 Leads x 4
 *      Steps = 2000 Zeilen). In der Analyse haetten sie die Statistik verzerrt
 *      und die Top-Liste geflutet — sie sind Funnel-Mechanik, kein
 *      Community-Content. Zusaetzlich verhindert der Filter in repeat(), dass
 *      ein personalisierter Pitch-Post versehentlich als oeffentlicher
 *      scheduled_post geklont wird. Hier reicht sqlPublicOnly() (kein Bind),
 *      weil userbezogene Posts in der Analyse grundsaetzlich nichts zu suchen
 *      haben — auch nicht die eigenen.
 * v1.1: FIX SQL - fake_community_members.display_name (nicht .name)
 * v1.0: Analyse + KI-Wiederholung
 *
 * Endpoints (gemounted unter /api/v1/admin):
 *   GET  /post-analytics?period=7d|30d&type=auto|all
 *   POST /post-analytics/{id}/repeat   (body: { scheduled_at?, use_ai? })
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\PostVisibility;

class PostAnalyticsController
{
    private Database $db;
    private const PAST_TOLERANCE_SEC = 7200;
    private const MAX_REPEAT_DAYS_AHEAD = 90;

    public function __construct() { $this->db = Database::getInstance(); }

    public function index(): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);

        $period = ($_GET['period'] ?? '30d') === '7d' ? '7d' : '30d';
        $type   = ($_GET['type']   ?? 'auto') === 'all' ? 'all' : 'auto';

        $days = $period === '7d' ? 7 : 30;
        $where = "p.webapp_id = ? AND p.created_at > DATE_SUB(NOW(), INTERVAL {$days} DAY) AND p.moderation_status = 'approved' AND " . PostVisibility::sqlPublicOnly('p');
        $params = [$webapp->id];
        if ($type === 'auto') {
            $where .= " AND (p.is_ai_generated = 1 OR p.fake_member_id IS NOT NULL)";
        }

        $top = $this->db->query(
            "SELECT p.id, p.content, p.media_url, p.media_type, p.image_url,
                    p.likes_count, p.comments_count, p.is_ai_generated, p.fake_member_id,
                    p.created_at, p.user_id,
                    (p.comments_count * 2 + p.likes_count) AS engagement_score,
                    fm.display_name AS expert_name, fm.avatar_url AS expert_avatar, fm.specialty AS expert_specialty,
                    u.name AS user_name
               FROM posts p
               LEFT JOIN fake_community_members fm ON fm.id = p.fake_member_id
               LEFT JOIN users u ON u.id = p.user_id
              WHERE {$where}
              ORDER BY engagement_score DESC, p.comments_count DESC
              LIMIT 10",
            $params
        );

        // Aggregat-Stats
        $agg = $this->db->queryOne(
            "SELECT COUNT(*) AS total, AVG(comments_count) AS avg_comments, AVG(likes_count) AS avg_likes,
                    SUM(CASE WHEN is_ai_generated = 1 OR fake_member_id IS NOT NULL THEN 1 ELSE 0 END) AS auto_count
               FROM posts p
              WHERE p.webapp_id = ? AND p.created_at > DATE_SUB(NOW(), INTERVAL {$days} DAY) AND p.moderation_status = 'approved'
                AND " . PostVisibility::sqlPublicOnly('p'),
            [$webapp->id]
        );

        // Beste Tageszeit (Top 3 Stunden nach Engagement)
        $bestHours = $this->db->query(
            "SELECT HOUR(created_at) AS h, AVG(comments_count * 2 + likes_count) AS engagement
               FROM posts WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL {$days} DAY)
               AND " . PostVisibility::sqlPublicOnly('posts') . "
               GROUP BY h HAVING COUNT(*) >= 1 ORDER BY engagement DESC LIMIT 3",
            [$webapp->id]
        );

        $items = [];
        foreach ($top as $p) {
            $items[] = [
                'id'              => (int)$p->id,
                'content'         => mb_substr((string)$p->content, 0, 280),
                'full_content'    => (string)$p->content,
                'media_url'       => $p->media_url,
                'media_type'      => $p->media_type,
                'image_url'       => $p->image_url,
                'likes_count'     => (int)$p->likes_count,
                'comments_count'  => (int)$p->comments_count,
                'engagement'      => (int)$p->engagement_score,
                'is_ai'           => (bool)$p->is_ai_generated || $p->fake_member_id !== null,
                'author_name'     => $p->expert_name ?: ($p->user_name ?: 'Coach'),
                'author_avatar'   => $p->expert_avatar,
                'author_specialty'=> $p->expert_specialty,
                'created_at'      => $p->created_at,
            ];
        }

        $hours = [];
        foreach ($bestHours as $h) {
            $hours[] = ['hour' => str_pad((int)$h->h, 2, '0', STR_PAD_LEFT) . ':00', 'engagement' => round((float)$h->engagement, 1)];
        }

        Response::success([
            'period'         => $period,
            'type'           => $type,
            'top_posts'      => $items,
            'stats'          => [
                'total_posts'   => (int)($agg->total ?? 0),
                'auto_posts'    => (int)($agg->auto_count ?? 0),
                'avg_comments'  => round((float)($agg->avg_comments ?? 0), 1),
                'avg_likes'     => round((float)($agg->avg_likes ?? 0), 1),
            ],
            'best_hours'     => $hours,
        ]);
    }

    /**
     * Wiederholt einen Post: KI generiert Variation, neuer scheduled_posts-Eintrag.
     * Body: { scheduled_at?: 'Y-m-d H:i:s', use_ai?: bool (default true) }
     *
     * v1.2: userbezogene Posts sind hier ausgeschlossen — ein personalisierter
     * Funnel-/Pitch-Post darf nicht als oeffentlicher Post geplant werden.
     */
    public function repeat(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $id     = (int)($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, content, media_url, media_type, image_url FROM posts
              WHERE id = ? AND webapp_id = ? AND " . PostVisibility::sqlPublicOnly('posts'),
            [$id, $webapp->id]
        );
        if (!$post) Response::error('Post nicht gefunden.', 404);

        $input  = json_decode(file_get_contents('php://input'), true) ?: [];
        $useAi  = !isset($input['use_ai']) || (bool)$input['use_ai'];
        $sched  = trim((string)($input['scheduled_at'] ?? ''));

        // Default: in 7 Tagen, 09:00 Uhr
        if ($sched === '') {
            $sched = date('Y-m-d 09:00:00', strtotime('+7 days'));
        }
        $ts = strtotime($sched);
        if (!$ts) Response::error('Ungueltiges Datum.', 422);
        if ($ts < time() - self::PAST_TOLERANCE_SEC) Response::error('Datum liegt in der Vergangenheit.', 422);
        if ($ts > strtotime('+' . self::MAX_REPEAT_DAYS_AHEAD . ' days')) Response::error('Datum zu weit in der Zukunft.', 422);

        $newContent = (string)$post->content;
        $aiMeta = ['repeated_from' => (int)$post->id];

        if ($useAi) {
            try {
                $newContent = $this->aiRewrite((int)$webapp->id, (string)$post->content);
                $aiMeta['ai_rewritten'] = true;
            } catch (\Throwable $e) {
                error_log('[PostAnalytics] AI-Rewrite fehlgeschlagen: ' . $e->getMessage());
                $aiMeta['ai_rewritten'] = false;
                $aiMeta['ai_error']     = mb_substr($e->getMessage(), 0, 200);
            }
        }

        $mediaType = in_array((string)$post->media_type, ['image','video','bunny_video','none'], true)
            ? (string)$post->media_type : null;

        $newId = $this->db->insert(
            "INSERT INTO scheduled_posts (webapp_id, user_id, content, media_url, media_type, image_url, status, scheduled_at, recurrence)
             VALUES (?, ?, ?, ?, ?, ?, 'scheduled', ?, 'none')",
            [$webapp->id, $user->sub, $newContent, $post->media_url, $mediaType, $post->image_url, date('Y-m-d H:i:s', $ts)]
        );

        Response::success([
            'scheduled_post_id' => $newId,
            'scheduled_at'      => date('Y-m-d H:i:s', $ts),
            'ai_used'           => !empty($aiMeta['ai_rewritten']),
            'preview'           => mb_substr($newContent, 0, 200),
        ], 'Post fuer Wiederholung geplant.', 201);
    }

    private function aiRewrite(int $webappId, string $original): string
    {
        $original = trim($original);
        if ($original === '') throw new \RuntimeException('Originaltext leer.');

        $ai = new AiService();
        $model = $ai->resolveModel($webappId, 'coaching');

        $system = "Du bist ein Community-Manager. Schreibe einen Post-Variation auf Deutsch:\n"
                . "- gleicher Kerninhalt, gleicher Ton, gleiche Laenge (+/-20%)\n"
                . "- ABER frische Formulierung, neuer Einstieg, andere Wortwahl\n"
                . "- KEINE Hashtags hinzufuegen wenn Original keine hat\n"
                . "- KEINE Anfuehrungszeichen, keine Meta-Kommentare\n"
                . "- Antworte AUSSCHLIESSLICH mit dem fertigen Post-Text.";

        $messages = [['role' => 'user', 'content' => "Original-Post:\n\n" . $original . "\n\nSchreibe eine Variation:"]];
        $res = $ai->chat($system, $messages, $model, $webappId, 0.85, 800);
        $text = trim((string)($res['content'] ?? ''));
        // Defensive: Anfuehrungszeichen aussen entfernen falls KI sie trotzdem setzt
        $text = trim($text, "\"' \t\n\r");
        if ($text === '') throw new \RuntimeException('KI lieferte leeren Text.');
        if (mb_strlen($text) > 5000) $text = mb_substr($text, 0, 5000);
        return $text;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function webapp(object $user): object
    {
        $w = Database::getInstance()->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
              WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine WebApp.', 404); exit; }
        return $w;
    }
}
