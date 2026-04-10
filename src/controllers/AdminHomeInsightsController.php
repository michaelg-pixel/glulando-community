<?php
/**
 * AdminHomeInsightsController v1.0
 * Liefert Live-Daten für Admin-Home Chat:
 * - Sparkline-Daten (Member-Wachstum, Credits, Posts 7 Tage)
 * - Online-User mit Avatar
 * - Credit Burn-Rate Warnung
 * - Proaktive Insights (Kurs-Abschlüsse, Top-Posts, Churn, Funnel-Anomalien)
 * 
 * Push-Notifications werden AUTOMATISCH von der KI gesendet (kein Admin-Approval).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\PushService;

class AdminHomeInsightsController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /admin/home-insights
     * Alle Live-Daten für das Chat-Fenster in einem Call
     */
    public function index(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        $tid = $GLOBALS['tenant_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $sparklines   = $this->getSparklines($wid, $tid);
        $onlineUsers  = $this->getOnlineUsers($tid, $wid);
        $burnRate     = $this->getCreditBurnRate($wid);
        $insights     = $this->getProactiveInsights($wid, $tid);

        // Push-Notifications automatisch senden wenn nötig
        $autoPushCount = $this->autoSendPushNotifications($wid, $tid);

        Response::success([
            'sparklines'      => $sparklines,
            'online_users'    => $onlineUsers,
            'burn_rate'       => $burnRate,
            'insights'        => $insights,
            'auto_push_sent'  => $autoPushCount,
        ]);
    }

    /**
     * GET /admin/home-insights/sparklines
     */
    public function sparklines(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        $tid = $GLOBALS['tenant_id'] ?? null;
        Response::success($this->getSparklines($wid, $tid));
    }

    /**
     * GET /admin/home-insights/online
     */
    public function online(array $params = []): void
    {
        $tid = $GLOBALS['tenant_id'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        Response::success($this->getOnlineUsers($tid, $wid));
    }

    /* ═══════════════════════════════════════════════════════════
     * SPARKLINES — 7-Tage-Daten für Mini-Charts
     * ═══════════════════════════════════════════════════════════ */

    private function getSparklines(int $wid, ?int $tid): array
    {
        // Member-Wachstum (7 Tage)
        $memberGrowth = $this->db->query(
            "SELECT DATE(created_at) as day, COUNT(*) as cnt
             FROM users WHERE tenant_id = ? AND role IN ('member','free')
               AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
             GROUP BY DATE(created_at) ORDER BY day ASC",
            [$tid]
        ) ?: [];

        // Credit-Verbrauch (7 Tage)
        $creditUsage = $this->db->query(
            "SELECT DATE(created_at) as day, COALESCE(SUM(ABS(amount)), 0) as cnt
             FROM credit_transactions WHERE webapp_id = ? AND type = 'usage'
               AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
             GROUP BY DATE(created_at) ORDER BY day ASC",
            [$wid]
        ) ?: [];

        // Posts (7 Tage)
        $posts = $this->db->query(
            "SELECT DATE(created_at) as day, COUNT(*) as cnt
             FROM posts WHERE webapp_id = ?
               AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
             GROUP BY DATE(created_at) ORDER BY day ASC",
            [$wid]
        ) ?: [];

        // Chat-Messages (7 Tage)
        $chats = $this->db->query(
            "SELECT DATE(created_at) as day, COUNT(*) as cnt
             FROM chat_messages WHERE webapp_id = ?
               AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
             GROUP BY DATE(created_at) ORDER BY day ASC",
            [$wid]
        ) ?: [];

        // Aktive User (7 Tage)
        $activeUsers = $this->db->query(
            "SELECT DATE(last_login_at) as day, COUNT(DISTINCT id) as cnt
             FROM users WHERE tenant_id = ? AND role IN ('member','free')
               AND last_login_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
             GROUP BY DATE(last_login_at) ORDER BY day ASC",
            [$tid]
        ) ?: [];

        return [
            'member_growth' => $this->fillDays($memberGrowth, 7),
            'credit_usage'  => $this->fillDays($creditUsage, 7),
            'posts'         => $this->fillDays($posts, 7),
            'chats'         => $this->fillDays($chats, 7),
            'active_users'  => $this->fillDays($activeUsers, 7),
        ];
    }

    /**
     * Füllt fehlende Tage mit 0 auf (für lückenlose Sparklines)
     */
    private function fillDays(array $rows, int $days): array
    {
        $map = [];
        foreach ($rows as $r) {
            $map[$r->day] = (int)$r->cnt;
        }

        $result = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $result[] = ['day' => $d, 'value' => $map[$d] ?? 0];
        }
        return $result;
    }

    /* ═══════════════════════════════════════════════════════════
     * ONLINE USERS — Gerade aktive Member mit Avatar
     * ═══════════════════════════════════════════════════════════ */

    private function getOnlineUsers(?int $tid, int $wid): array
    {
        // Aktiv in den letzten 15 Minuten
        $users = $this->db->query(
            "SELECT id, name, first_name, avatar_url, last_login_at
             FROM users
             WHERE tenant_id = ? AND role IN ('member','free') AND status = 'active'
               AND last_login_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
             ORDER BY last_login_at DESC
             LIMIT 20",
            [$tid]
        ) ?: [];

        $total = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM users
             WHERE tenant_id = ? AND role IN ('member','free') AND status = 'active'
               AND last_login_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)",
            [$tid]
        );

        return [
            'users' => array_map(fn($u) => [
                'id'         => (int)$u->id,
                'name'       => $u->first_name ?: ($u->name ?: 'Member'),
                'avatar_url' => $u->avatar_url,
                'initials'   => mb_strtoupper(mb_substr($u->first_name ?: ($u->name ?: '?'), 0, 1)),
            ], $users),
            'total_online' => (int)($total->cnt ?? 0),
        ];
    }

    /* ═══════════════════════════════════════════════════════════
     * CREDIT BURN-RATE — Warnung bei hohem Verbrauch
     * ═══════════════════════════════════════════════════════════ */

    private function getCreditBurnRate(int $wid): array
    {
        $balance = $this->db->queryOne(
            "SELECT COALESCE(balance, 0) as balance FROM webapp_credits WHERE webapp_id = ?", [$wid]
        );
        $bal = (int)($balance->balance ?? 0);

        $usage7d = $this->db->queryOne(
            "SELECT COALESCE(SUM(ABS(amount)), 0) as used
             FROM credit_transactions WHERE webapp_id = ? AND type = 'usage'
               AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]
        );
        $used7d = (int)($usage7d->used ?? 0);

        $usage24h = $this->db->queryOne(
            "SELECT COALESCE(SUM(ABS(amount)), 0) as used
             FROM credit_transactions WHERE webapp_id = ? AND type = 'usage'
               AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$wid]
        );
        $used24h = (int)($usage24h->used ?? 0);

        $dailyAvg = $used7d > 0 ? round($used7d / 7, 1) : 0;
        $daysLeft = $dailyAvg > 0 ? (int)floor($bal / $dailyAvg) : 999;

        // Warnstufe
        $level = 'ok';
        if ($bal === 0) $level = 'critical';
        elseif ($daysLeft <= 3) $level = 'critical';
        elseif ($daysLeft <= 7) $level = 'warning';
        elseif ($used24h > $dailyAvg * 2 && $dailyAvg > 0) $level = 'spike';

        return [
            'balance'    => $bal,
            'used_7d'    => $used7d,
            'used_24h'   => $used24h,
            'daily_avg'  => $dailyAvg,
            'days_left'  => $daysLeft,
            'level'      => $level,
        ];
    }

    /* ═══════════════════════════════════════════════════════════
     * PROAKTIVE INSIGHTS — Automatische Erkenntnisse
     * ═══════════════════════════════════════════════════════════ */

    private function getProactiveInsights(int $wid, ?int $tid): array
    {
        $insights = [];

        // 1) Kurs-Abschlüsse gestern
        $completions = $this->db->query(
            "SELECT u.first_name, u.name, c.title as course_title
             FROM course_progress cp
             JOIN users u ON u.id = cp.user_id
             JOIN courses c ON c.id = cp.course_id
             WHERE c.webapp_id = ? AND cp.completed = 1
               AND DATE(cp.updated_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)
             LIMIT 10", [$wid]
        ) ?: [];

        if (!empty($completions)) {
            $names = array_map(fn($c) => $c->first_name ?: $c->name, $completions);
            $courses = array_unique(array_map(fn($c) => $c->course_title, $completions));
            $insights[] = [
                'type'    => 'course_completions',
                'icon'    => '🎓',
                'title'   => count($completions) . ' Member haben gestern einen Kurs abgeschlossen',
                'detail'  => implode(', ', array_slice($names, 0, 5)) . (count($names) > 5 ? ' +' . (count($names) - 5) . ' weitere' : ''),
                'courses' => array_values($courses),
                'action'  => ['label' => 'Glückwunsch-Post', 'type' => 'create_congratulation_post'],
                'count'   => count($completions),
            ];
        }

        // 2) Top-Post der Woche (höchstes Engagement)
        $topPost = $this->db->queryOne(
            "SELECT p.id, p.content, p.created_at, u.name as author,
                    (SELECT COUNT(*) FROM comments WHERE post_id = p.id) as comment_count,
                    (SELECT COUNT(*) FROM post_likes WHERE post_id = p.id) as like_count
             FROM posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ? AND p.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY (SELECT COUNT(*) FROM comments WHERE post_id = p.id) + 
                      (SELECT COUNT(*) FROM post_likes WHERE post_id = p.id) DESC
             LIMIT 1", [$wid]
        );

        $avgEngagement = $this->db->queryOne(
            "SELECT AVG(sub.eng) as avg_eng FROM (
                SELECT (SELECT COUNT(*) FROM comments WHERE post_id = p.id) + 
                       (SELECT COUNT(*) FROM post_likes WHERE post_id = p.id) as eng
                FROM posts p WHERE p.webapp_id = ? AND p.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             ) sub", [$wid]
        );

        if ($topPost && ((int)$topPost->comment_count + (int)$topPost->like_count) > 0) {
            $engagement = (int)$topPost->comment_count + (int)$topPost->like_count;
            $avg = max(1, (float)($avgEngagement->avg_eng ?? 1));
            $multiplier = round($engagement / $avg, 1);

            if ($multiplier >= 1.5) {
                $insights[] = [
                    'type'       => 'top_post',
                    'icon'       => '🔥',
                    'title'      => 'Top-Post: ' . $multiplier . 'x mehr Engagement als Durchschnitt',
                    'detail'     => mb_substr(strip_tags($topPost->content ?? ''), 0, 100) . '...',
                    'author'     => $topPost->author,
                    'likes'      => (int)$topPost->like_count,
                    'comments'   => (int)$topPost->comment_count,
                    'multiplier' => $multiplier,
                ];
            }
        }

        // 3) Churn-Warnung — Normalerweise aktive Member plötzlich inaktiv
        $churnRisk = $this->db->query(
            "SELECT id, first_name, name, email, last_login_at,
                    DATEDIFF(NOW(), last_login_at) as days_inactive
             FROM users
             WHERE tenant_id = ? AND role IN ('member','free') AND status = 'active'
               AND last_login_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 5 DAY)
               AND (SELECT COUNT(*) FROM chat_messages WHERE user_id = users.id 
                    AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) >= 3
             ORDER BY days_inactive DESC
             LIMIT 5", [$tid]
        ) ?: [];

        if (!empty($churnRisk)) {
            $insights[] = [
                'type'    => 'churn_warning',
                'icon'    => '⚠️',
                'title'   => count($churnRisk) . ' aktive Member drohen abzuspringen',
                'members' => array_map(fn($m) => [
                    'id'            => (int)$m->id,
                    'name'          => $m->first_name ?: $m->name,
                    'days_inactive' => (int)$m->days_inactive,
                ], $churnRisk),
                'action'  => ['label' => 'Reaktivieren', 'type' => 'auto_reengage'],
            ];
        }

        // 4) Funnel-Anomalien — Hohe Drop-off-Rate
        $funnelStats = $this->db->query(
            "SELECT f.id, f.name, 
                    (SELECT COUNT(*) FROM funnel_visits WHERE funnel_id = f.id AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) as visits,
                    (SELECT COUNT(*) FROM funnel_conversions WHERE funnel_id = f.id AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) as conversions
             FROM funnels f
             WHERE f.webapp_id = ? AND f.status = 'active'
             HAVING visits >= 10", [$wid]
        ) ?: [];

        foreach ($funnelStats as $fs) {
            $visits = (int)$fs->visits;
            $conversions = (int)$fs->conversions;
            if ($visits > 0) {
                $rate = round(($conversions / $visits) * 100, 1);
                $dropoff = 100 - $rate;
                if ($dropoff >= 70) {
                    $insights[] = [
                        'type'        => 'funnel_anomaly',
                        'icon'        => '📉',
                        'title'       => 'Funnel "' . mb_substr($fs->name, 0, 30) . '" hat ' . $dropoff . '% Drop-off',
                        'funnel_id'   => (int)$fs->id,
                        'funnel_name' => $fs->name,
                        'visits'      => $visits,
                        'conversions' => $conversions,
                        'rate'        => $rate,
                        'dropoff'     => $dropoff,
                        'action'      => ['label' => 'Funnel optimieren', 'type' => 'navigate', 'to' => '/admin/funnels'],
                    ];
                    break; // Nur den schlimmsten
                }
            }
        }

        // 5) Neue Members ohne Aktivität (Onboarding-Problem)
        $ghostMembers = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM users
             WHERE tenant_id = ? AND role IN ('member','free') AND status = 'active'
               AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
               AND (last_login_at IS NULL OR last_login_at <= created_at)",
            [$tid]
        );
        $ghostCount = (int)($ghostMembers->cnt ?? 0);
        if ($ghostCount >= 2) {
            $insights[] = [
                'type'   => 'ghost_members',
                'icon'   => '👻',
                'title'  => $ghostCount . ' neue Members waren noch nie aktiv',
                'detail' => 'Diese Members haben sich registriert, aber nie eingeloggt.',
                'count'  => $ghostCount,
                'action' => ['label' => 'Welcome-Push senden', 'type' => 'auto_welcome_push'],
            ];
        }

        return $insights;
    }

    /* ═══════════════════════════════════════════════════════════
     * AUTO PUSH — KI sendet eigenständig Push-Notifications
     * ═══════════════════════════════════════════════════════════ */

    private function autoSendPushNotifications(int $wid, ?int $tid): int
    {
        $sent = 0;

        // Churn-Mitglieder: Push nur wenn noch nicht in letzten 48h gesendet
        $churnMembers = $this->db->query(
            "SELECT u.id, u.first_name, u.name
             FROM users u
             WHERE u.tenant_id = ? AND u.role IN ('member','free') AND u.status = 'active'
               AND u.last_login_at BETWEEN DATE_SUB(NOW(), INTERVAL 10 DAY) AND DATE_SUB(NOW(), INTERVAL 5 DAY)
               AND u.id NOT IN (
                   SELECT target_user_id FROM ki_auto_tasks
                   WHERE webapp_id = ? AND task_type = 'push_inactive'
                     AND created_at >= DATE_SUB(NOW(), INTERVAL 48 HOUR)
               )
             LIMIT 5", [$tid, $wid]
        ) ?: [];

        $push = null;
        if (!empty($churnMembers)) {
            $push = new PushService();
        }

        foreach ($churnMembers as $m) {
            $firstName = $m->first_name ?: $m->name;
            $body = "Hey {$firstName}, wir vermissen dich! Schau vorbei — es gibt Neues für dich.";

            try {
                $result = $push->sendToUser((int)$m->id, $wid, 'Wir vermissen dich! 💜', $body, '/dashboard');
                
                // Task protokollieren (als done, nicht pending)
                $this->db->insert(
                    "INSERT INTO ki_auto_tasks (webapp_id, task_type, target_user_id, title, description, payload, status, priority, approved_at, executed_at, result_text, created_at)
                     VALUES (?, 'push_inactive', ?, ?, ?, ?, 'done', 5, NOW(), NOW(), ?, NOW())",
                    [
                        $wid, (int)$m->id,
                        "Re-Engagement Push: {$firstName}",
                        "Automatische Push-Benachrichtigung an inaktiven Member",
                        json_encode(['push_title' => 'Wir vermissen dich! 💜', 'push_body' => $body, 'push_url' => '/dashboard']),
                        $result ? 'Gesendet' : 'Keine Push-Subscription'
                    ]
                );
                if ($result) $sent++;
            } catch (\Throwable $e) {
                error_log("[AutoPush] Error for user {$m->id}: " . $e->getMessage());
            }
        }

        return $sent;
    }
}
