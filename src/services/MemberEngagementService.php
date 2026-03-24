<?php
/**
 * MemberEngagementService.php v1.0
 * Autonomous KI-driven member engagement.
 * Daily cron: segments members → KI decides action → sends push → logs.
 * Max ~50 members/webapp/day, 3-day cooldown per member.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class MemberEngagementService
{
    private Database $db;
    private AiService $ai;
    private PushService $push;
    private const COOLDOWN_DAYS = 3;
    private const MAX_PER_WEBAPP = 50;
    private const MAX_PER_RUN = 200;

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->ai   = new AiService();
        $this->push = new PushService();
    }

    /**
     * Main entry — called by daily cron.
     */
    public function run(): array
    {
        $stats = ['processed' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0];

        $webapps = $this->db->query(
            "SELECT w.id, w.name FROM webapps w
             JOIN webapp_credits wc ON wc.webapp_id = w.id
             WHERE w.status = 'active' AND wc.balance >= 2"
        );

        foreach ($webapps as $wa) {
            if ($stats['processed'] >= self::MAX_PER_RUN) break;
            $r = $this->processWebapp((int)$wa->id, $wa->name);
            $stats['processed'] += $r['processed'];
            $stats['sent']      += $r['sent'];
            $stats['skipped']   += $r['skipped'];
            $stats['failed']    += $r['failed'];
        }

        return $stats;
    }

    private function processWebapp(int $wid, string $appName): array
    {
        $r = ['processed' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0];

        // All active members
        $members = $this->db->query(
            "SELECT u.id, u.name, u.first_name, u.email, u.last_login_at, u.created_at,
                    DATEDIFF(NOW(), u.created_at) as days_since_join,
                    DATEDIFF(NOW(), u.last_login_at) as days_inactive
             FROM users u
             WHERE u.webapp_id = ? AND u.role = 'member' AND u.active = 1
             ORDER BY u.last_login_at ASC
             LIMIT ?",
            [$wid, self::MAX_PER_WEBAPP * 2]
        );

        // Recently contacted member IDs
        $recentIds = $this->getRecentlyContacted($wid);

        // Behavior data (batch)
        $behaviorMap = $this->getBatchBehavior($wid, array_column($members, 'id'));

        $count = 0;
        foreach ($members as $m) {
            if ($count >= self::MAX_PER_WEBAPP) break;

            $mid = (int)$m->id;
            if (isset($recentIds[$mid])) { $r['skipped']++; continue; }

            $segment = $this->classify($m, $behaviorMap[$mid] ?? []);
            if ($segment === 'skip') { $r['skipped']++; continue; }

            $name = $m->first_name ?: $m->name ?: 'Mitglied';
            $beh  = $behaviorMap[$mid] ?? [];

            try {
                $push = $this->generatePush($wid, $name, $segment, $beh);
                $sent = $this->push->sendToUser($mid, $wid, [
                    'title' => $push['title'],
                    'body'  => $push['body'],
                    'url'   => $push['url'],
                    'tag'   => 'auto-engage-' . $mid,
                ]);

                $this->log($wid, $mid, $segment, 'push', $push, $sent ? 'sent' : 'failed', $push['reasoning'] ?? '');
                $sent ? $r['sent']++ : $r['failed']++;
            } catch (\Throwable $e) {
                $this->log($wid, $mid, $segment, 'push', [], 'failed', $e->getMessage());
                $r['failed']++;
            }

            $r['processed']++;
            $count++;
            usleep(200000); // Rate limit
        }

        return $r;
    }

    /**
     * Segment member based on behavior — no KI needed.
     */
    private function classify(object $m, array $beh): string
    {
        $daysJoin   = (int)($m->days_since_join ?? 999);
        $daysInact  = $m->last_login_at ? (int)($m->days_inactive ?? 999) : 999;
        $posts      = (int)($beh['posts'] ?? 0);
        $chats      = (int)($beh['chats'] ?? 0);
        $courses    = (int)($beh['courses_started'] ?? 0);
        $coursesDone = (int)($beh['courses_completed'] ?? 0);
        $courseDrop = (int)($beh['courses_dropped'] ?? 0);

        // New member, no activity yet
        if ($daysJoin <= 3 && $posts === 0 && $chats === 0) return 'welcome';

        // Very inactive — churn risk
        if ($daysInact >= 14) return 'reactivation';

        // Moderately inactive
        if ($daysInact >= 7) return 'nudge';

        // Started course but stopped
        if ($courseDrop > 0 && $daysInact >= 3) return 'course_reminder';

        // Very active — appreciation (rarely)
        if ($posts >= 10 && $chats >= 20 && $daysInact <= 2) return 'appreciation';

        // Normal activity — no action needed
        return 'skip';
    }

    /**
     * KI generates personalized push per member.
     */
    private function generatePush(int $wid, string $name, string $segment, array $beh): array
    {
        $ctx = $this->buildContext($name, $segment, $beh);

        $prompt = <<<PROMPT
Du bist ein Engagement-Coach-Assistent fuer eine Online-Community.
Erstelle eine personalisierte Push-Benachrichtigung.

Segment: {$segment}
{$ctx}

Regeln:
- title: max 50 Zeichen, persoenlich mit Vorname, motivierend
- body: max 100 Zeichen, konkrete Handlungsaufforderung
- url: passende Route (/community, /courses, /dashboard)
- reasoning: 1 Satz warum diese Aktion (intern fuer Admin-Log)
- Ton: warm, authentisch, kein Spam

Antworte NUR mit JSON: {"title":"...","body":"...","url":"...","reasoning":"..."}
PROMPT;

        try {
            $res = $this->ai->chat(
                $prompt,
                [['role' => 'user', 'content' => 'Push erstellen.']],
                'gemini-2.0-flash', $wid, 0.8, 200
            );
            $json = json_decode(trim(preg_replace('/```json|```/', '', $res['content'])), true);
            if ($json && !empty($json['title'])) return $json;
        } catch (\Throwable $e) {
            error_log("EngagementService AI: " . $e->getMessage());
        }

        // Fallback per segment
        return $this->fallback($name, $segment);
    }

    private function buildContext(string $name, string $segment, array $beh): string
    {
        $lines = ["Member: {$name}"];
        if (!empty($beh['days_inactive'])) $lines[] = "Inaktiv seit: {$beh['days_inactive']} Tagen";
        if (!empty($beh['posts']))         $lines[] = "Posts: {$beh['posts']}";
        if (!empty($beh['chats']))         $lines[] = "KI-Chats: {$beh['chats']}";
        if (!empty($beh['course_names']))   $lines[] = "Kurse: " . implode(', ', $beh['course_names']);
        return implode("\n", $lines);
    }

    private function fallback(string $name, string $segment): array
    {
        return match ($segment) {
            'welcome' => [
                'title' => "Willkommen, {$name}!",
                'body'  => 'Entdecke die Community und starte deinen ersten Kurs.',
                'url'   => '/dashboard',
                'reasoning' => 'Neues Mitglied ohne Aktivitaet.',
            ],
            'reactivation' => [
                'title' => "{$name}, wir vermissen dich!",
                'body'  => 'Es gibt Neues in deiner Community. Schau vorbei!',
                'url'   => '/community',
                'reasoning' => 'Inaktiv seit 14+ Tagen.',
            ],
            'nudge' => [
                'title' => "Hey {$name}, schon gesehen?",
                'body'  => 'Neue Inhalte warten auf dich. Mach weiter!',
                'url'   => '/community',
                'reasoning' => 'Inaktiv seit 7-14 Tagen.',
            ],
            'course_reminder' => [
                'title' => "{$name}, dein Kurs wartet!",
                'body'  => 'Du warst so gut dabei. Mach da weiter, wo du aufgehoert hast.',
                'url'   => '/courses',
                'reasoning' => 'Kurs begonnen aber abgebrochen.',
            ],
            'appreciation' => [
                'title' => "Danke, {$name}!",
                'body'  => 'Du bist ein Vorbild in der Community. Weiter so!',
                'url'   => '/dashboard',
                'reasoning' => 'Sehr aktives Mitglied.',
            ],
            default => [
                'title' => "Hallo {$name}!",
                'body'  => 'Schau mal in der Community vorbei.',
                'url'   => '/community',
                'reasoning' => 'Standard-Engagement.',
            ],
        };
    }

    // ─── Helpers ─────────────────────────────────────────

    private function getRecentlyContacted(int $wid): array
    {
        $rows = $this->db->query(
            "SELECT DISTINCT user_id FROM member_engagement_log
             WHERE webapp_id = ? AND status = 'sent'
             AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)",
            [$wid, self::COOLDOWN_DAYS]
        );
        $map = [];
        foreach ($rows as $r) $map[(int)$r->user_id] = true;
        return $map;
    }

    private function getBatchBehavior(int $wid, array $userIds): array
    {
        if (empty($userIds)) return [];
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));

        $posts = $this->db->query(
            "SELECT user_id, COUNT(*) as cnt FROM posts
             WHERE webapp_id = ? AND user_id IN ({$placeholders})
             GROUP BY user_id",
            array_merge([$wid], $userIds)
        );

        $chats = $this->db->query(
            "SELECT user_id, COUNT(*) as cnt FROM chat_messages
             WHERE webapp_id = ? AND user_id IN ({$placeholders}) AND role = 'user'
             GROUP BY user_id",
            array_merge([$wid], $userIds)
        );

        $courses = $this->db->query(
            "SELECT cp.user_id, c.title,
                    cp.progress_percent, cp.completed,
                    CASE WHEN cp.completed = 0 AND cp.progress_percent > 10
                         AND cp.updated_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
                    THEN 1 ELSE 0 END as dropped
             FROM course_progress cp
             JOIN courses c ON c.id = cp.course_id
             WHERE c.webapp_id = ? AND cp.user_id IN ({$placeholders})",
            array_merge([$wid], $userIds)
        );

        // Build map
        $map = [];
        foreach ($userIds as $uid) {
            $map[$uid] = ['posts' => 0, 'chats' => 0, 'courses_started' => 0,
                          'courses_completed' => 0, 'courses_dropped' => 0, 'course_names' => []];
        }
        foreach ($posts as $p)  $map[(int)$p->user_id]['posts'] = (int)$p->cnt;
        foreach ($chats as $c)  $map[(int)$c->user_id]['chats'] = (int)$c->cnt;
        foreach ($courses as $c) {
            $uid = (int)$c->user_id;
            $map[$uid]['courses_started']++;
            if ($c->completed) $map[$uid]['courses_completed']++;
            if ($c->dropped)   $map[$uid]['courses_dropped']++;
            $map[$uid]['course_names'][] = $c->title;
        }

        return $map;
    }

    private function log(int $wid, int $uid, string $type, string $channel, array $push, string $status, string $reasoning = ''): void
    {
        try {
            $this->db->insert(
                "INSERT INTO member_engagement_log (webapp_id, user_id, action_type, channel, title, body, url, ai_reasoning, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$wid, $uid, $type, $channel, $push['title'] ?? '', $push['body'] ?? '', $push['url'] ?? '/', $reasoning, $status]
            );
        } catch (\Throwable $e) {
            error_log("EngagementLog: " . $e->getMessage());
        }
    }

    /**
     * Get recent auto-actions for a member (used by insight modal).
     */
    public function getRecentActions(int $uid, int $wid, int $limit = 5): array
    {
        return $this->db->query(
            "SELECT action_type, channel, title, body, ai_reasoning, status, created_at
             FROM member_engagement_log
             WHERE user_id = ? AND webapp_id = ? AND status = 'sent'
             ORDER BY created_at DESC LIMIT ?",
            [$uid, $wid, $limit]
        ) ?: [];
    }
}
