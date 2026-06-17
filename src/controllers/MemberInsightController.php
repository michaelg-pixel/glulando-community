<?php
/**
 * MemberInsightController v4.1
 * v4.1: + push_enabled flag (zeigt ob Autopilot Mitglied via Push erreichen kann)
 * v4.0: auto_actions from behavioral_notifications_sent (unified system)
 * v3.0: auto_actions from member_engagement_log
 * v2.0: + aiPush()
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\PushService;

class MemberInsightController
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public function insight(array $params = []): void
    {
        $adminUser = $GLOBALS['auth_user'] ?? null;
        $wid       = $GLOBALS['webapp_id'] ?? null;
        $memberId  = (int)($params['id'] ?? 0);
        if (!$adminUser || !$wid || !$memberId) { Response::error('Ungueltig.', 400); return; }

        $member = $this->db->queryOne(
            "SELECT id, name, first_name, last_name, email, role, access_level, status, created_at, last_login_at FROM users WHERE id=?",
            [$memberId]
        );
        if (!$member) { Response::error('Member nicht gefunden.', 404); return; }

        $data = $this->collectBehavior($memberId, $wid);
        $ai   = $this->generateAnalysis($member, $data, $wid);
        $auto = $this->getAutoActions($memberId, $wid);

        Response::success([
            'member'       => $member,
            'behavior'     => $data,
            'analysis'     => $ai,
            'auto_actions' => $auto,
            'push_enabled' => $this->hasPushSubscription($memberId, $wid),
        ]);
    }

    public function aiPush(array $params = []): void
    {
        $adminUser = $GLOBALS['auth_user'] ?? null;
        $wid       = $GLOBALS['webapp_id'] ?? null;
        $memberId  = (int)($params['id'] ?? 0);
        if (!$adminUser || !$wid || !$memberId) { Response::error('Ungueltig.', 400); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $doSend = !empty($input['send']);

        $member = $this->db->queryOne("SELECT id, name, first_name, last_name, email, access_level, last_login_at FROM users WHERE id=?", [$memberId]);
        if (!$member) { Response::error('Member nicht gefunden.', 404); return; }

        $name = $member->first_name ?? $member->name ?? 'Mitglied';

        if ($doSend && !empty($input['title']) && !empty($input['body'])) {
            $result = (new PushService())->sendToUser($memberId, $wid, ['title' => $input['title'], 'body' => $input['body'], 'url' => $input['url'] ?? '/', 'tag' => 'ai-push-' . $memberId]);
            Response::success(['sent' => true, 'result' => $result, 'title' => $input['title'], 'body' => $input['body']]);
            return;
        }

        $data = $this->collectBehavior($memberId, $wid);
        $t = $data['totals']; $ds = $member->last_login_at ? (int)((time() - strtotime($member->last_login_at)) / 86400) : 999;
        $courseLines = array_map(fn($c) => $c->title . ': ' . (int)$c->progress_percent . '%', $data['courses']);
        $ctx = implode("\n", array_filter(["Member: {$name}, Level: {$member->access_level}", "Zuletzt online: " . ($ds < 999 ? "vor {$ds} Tagen" : "noch nie"), "Posts: " . ($t->total_posts ?? 0) . " | KI-Chats: " . ($t->total_chats ?? 0), !empty($courseLines) ? "Kurse: " . implode(", ", $courseLines) : "Keine Kurse."]));

        $prompt = "Du bist ein Engagement-Coach. Erstelle eine Push fuer: {$ctx}\nRegeln: title max 50 Zeichen mit Vorname, body max 100 Zeichen, url passend. Antworte NUR JSON: {\"title\":\"...\",\"body\":\"...\",\"url\":\"...\"}";

        try {
            $res = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Push erstellen.']], 'gemini-2.0-flash', $wid, 0.8, 200);
            $json = json_decode(trim(preg_replace('/```json|```/', '', $res['content'])), true);
            if (!$json || empty($json['title'])) throw new \RuntimeException('Kein JSON');
        } catch (\Throwable $e) {
            $json = ['title' => "Hey {$name}, wir vermissen dich!", 'body' => $ds > 7 ? 'Deine Community wartet!' : 'Mach weiter!', 'url' => '/community'];
        }

        if ($doSend) {
            $result = (new PushService())->sendToUser($memberId, $wid, array_merge($json, ['tag' => 'ai-push-' . $memberId]));
            Response::success(['sent' => true, 'result' => $result] + $json);
        } else {
            Response::success(['sent' => false] + $json);
        }
    }

    /** v4.1: Hat das Mitglied eine aktive Push-Subscription? */
    private function hasPushSubscription(int $uid, int $wid): bool
    {
        try {
            $row = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM push_subscriptions WHERE user_id=? AND webapp_id=?",
                [$uid, $wid]
            );
            return (int)($row->cnt ?? 0) > 0;
        } catch (\Throwable $e) { return false; }
    }

    /** v4.0: Liest aus behavioral_notifications_sent (einziges Engagement-System) */
    private function getAutoActions(int $uid, int $wid): array
    {
        try {
            $rows = $this->db->query(
                "SELECT b.rule_key, b.action_type, b.context_data, b.sent_at,
                        r.title as rule_title, r.category
                 FROM behavioral_notifications_sent b
                 LEFT JOIN ai_reaction_rules r ON r.rule_key = b.rule_key AND r.webapp_id = b.webapp_id
                 WHERE b.user_id = ? AND b.webapp_id = ?
                 ORDER BY b.sent_at DESC LIMIT 5",
                [$uid, $wid]
            );
            return array_map(function($r) {
                $ctx = json_decode($r->context_data ?? '{}', true) ?: [];
                return [
                    'rule_key'    => $r->rule_key,
                    'action_type' => $r->action_type,
                    'category'    => $r->category ?? $r->rule_key,
                    'title'       => $ctx['title'] ?? $r->rule_title ?? $r->rule_key,
                    'body'        => $ctx['body'] ?? '',
                    'created_at'  => $r->sent_at,
                ];
            }, $rows ?: []);
        } catch (\Throwable $e) { return []; }
    }

    private function collectBehavior(int $uid, int $wid): array
    {
        $courses = $this->db->query("SELECT c.title, cp.progress_percent, cp.completed, cp.updated_at FROM course_progress cp JOIN courses c ON c.id = cp.course_id WHERE cp.user_id=? AND c.webapp_id=? ORDER BY cp.updated_at DESC", [$uid, $wid]);
        $actWeekly = $this->db->query("SELECT FLOOR(DATEDIFF(NOW(), day_date) / 7) as week_ago, SUM(posts) as posts, SUM(chats) as chats, SUM(comments) as comments FROM (SELECT DATE(created_at) as day_date, COUNT(*) as posts, 0 as chats, 0 as comments FROM posts WHERE webapp_id=? AND user_id=? AND created_at >= DATE_SUB(NOW(),INTERVAL 28 DAY) GROUP BY DATE(created_at) UNION ALL SELECT DATE(created_at), 0, COUNT(*), 0 FROM chat_messages WHERE webapp_id=? AND user_id=? AND created_at >= DATE_SUB(NOW(),INTERVAL 28 DAY) GROUP BY DATE(created_at) UNION ALL SELECT DATE(created_at), 0, 0, COUNT(*) FROM comments WHERE user_id=? AND created_at >= DATE_SUB(NOW(),INTERVAL 28 DAY) GROUP BY DATE(created_at)) t GROUP BY week_ago ORDER BY week_ago DESC", [$wid,$uid,$wid,$uid,$uid]);
        $videoWatched = $this->db->queryOne("SELECT COUNT(*) as cnt FROM video_watch_log WHERE user_id=? AND webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY)", [$uid, $wid]);
        $totals = $this->db->queryOne("SELECT (SELECT COUNT(*) FROM posts WHERE webapp_id=? AND user_id=?) as total_posts, (SELECT COUNT(*) FROM chat_messages WHERE webapp_id=? AND user_id=?) as total_chats, (SELECT COUNT(*) FROM comments WHERE user_id=?) as total_comments, (SELECT COUNT(*) FROM likes WHERE user_id=?) as total_likes, (SELECT COUNT(*) FROM webinar_registrations WHERE user_id=?) as webinars, (SELECT COALESCE(SUM(points),0) FROM gamification_points WHERE webapp_id=? AND user_id=?) as points, (SELECT COUNT(*) FROM funnel_leads WHERE webapp_id=? AND user_id=?) as funnel_leads", [$wid,$uid,$wid,$uid,$uid,$uid,$uid,$wid,$uid,$wid,$uid]);
        $credits = $this->db->queryOne("SELECT balance, total_purchased, total_used FROM user_credits WHERE user_id=? AND webapp_id=?", [$uid, $wid]);
        $lastChats = $this->db->query("SELECT content, created_at FROM chat_messages WHERE webapp_id=? AND user_id=? AND role='user' ORDER BY created_at DESC LIMIT 5", [$wid, $uid]);
        return ['courses' => $courses ?: [], 'act_weekly' => $actWeekly ?: [], 'totals' => $totals, 'credits' => $credits, 'videos_14d' => (int)($videoWatched->cnt ?? 0), 'last_chats' => $lastChats ?: []];
    }

    private function generateAnalysis(object $member, array $data, int $wid): array
    {
        $t = $data['totals']; $cr = $data['courses']; $name = $member->first_name ?? $member->name ?? $member->email;
        $daysSince = $member->last_login_at ? (int)((time() - strtotime($member->last_login_at)) / 86400) : 999;
        $courseLines = array_map(fn($c) => $c->title . ': ' . (int)$c->progress_percent . '%' . ($c->completed ? ' ok' : ''), $cr);
        $dataText = implode("\n", array_filter(["Member: {$name} ({$member->email}), Level: {$member->access_level}", "Zuletzt: " . ($member->last_login_at ? date('d.m.Y', strtotime($member->last_login_at)) . " ({$daysSince}d)" : "nie"), "Posts: " . ($t->total_posts ?? 0) . " | Chats: " . ($t->total_chats ?? 0) . " | Komm: " . ($t->total_comments ?? 0), "Videos (14d): " . $data['videos_14d'], !empty($courseLines) ? "Kurse: " . implode(", ", $courseLines) : "Keine Kurse."]));
        $prompt = "Du bist ein CRM-Analyst. Analysiere kurz:\n{$dataText}\nJSON: {\"profile\":\"1 Satz\",\"strengths\":[],\"risks\":[],\"actions\":[]}. Nur JSON.";
        try {
            $res = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Analyse.']], 'gemini-2.0-flash', $wid, 0.6, 500);
            $json = json_decode(trim(preg_replace('/```json|```/', '', $res['content'])), true);
            if ($json && isset($json['profile'])) return $json;
        } catch (\Throwable $e) { error_log('MemberInsight AI: ' . $e->getMessage()); }
        return ['profile' => $daysSince > 14 ? "Inaktiv seit {$daysSince} Tagen." : "Letzter Login vor {$daysSince} Tag(en).", 'strengths' => [(int)($t->total_chats ?? 0) > 5 ? 'Nutzt KI-Chat' : 'Registriert'], 'risks' => [$daysSince > 7 ? 'Inaktiv' : 'Keine'], 'actions' => ['Nachricht senden', 'Zu Kurs einladen']];
    }
}
