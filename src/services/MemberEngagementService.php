<?php
/**
 * MemberEngagementService.php v3.1
 * v3.1 30.07.2026 — 3 Bugfixes, der Service war nie lauffaehig:
 *   1) users.webapp_id EXISTIERT NICHT -> SQLSTATE 42S22 bei jedem Lauf.
 *      Member-Zuordnung laeuft ueber user_community_memberships (user_id, webapp_id).
 *   2) users.active EXISTIERT NICHT -> Spalte heisst status enum('active',...).
 *      Ausserdem sind Member je nach Herkunft role 'member' ODER 'free' ->
 *      statt role='member' jetzt role NOT IN ('superadmin','admin').
 *   3) PushService::sendToUser() liefert ein ARRAY (['sent'=>..,'failed'=>..]),
 *      kein bool. Der alte Truthy-Check hat JEDEN Versuch als 'sent' geloggt,
 *      auch wenn 0 Pushes rausgingen. Jetzt wird ['sent'] ausgewertet.
 *   + Template-URL '/community' -> '/dashboard' ('/community' steht in
 *     PushService::DEAD_ROUTES und haette jeden Push in push_url_issues geloggt).
 * v3.0: Keine KI, keine Credits — reine Hardcoded-Templates, kostenloser Retention-Motor
 * Daily cron: segments members → hardcoded push → logs.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class MemberEngagementService
{
    private Database $db;
    private PushService $push;
    private const COOLDOWN_DAYS = 3;
    private const MAX_PER_RUN = 2000;
    private const SEGMENT_PRIORITY = ['reactivation','nudge','welcome','course_reminder','appreciation'];

    private const TEMPLATES = [
        'welcome' => [
            ['title' => 'Willkommen, {NAME}!', 'body' => 'Entdecke die Community und starte deinen ersten Kurs.', 'url' => '/dashboard'],
            ['title' => 'Hey {NAME}, schoen dass du da bist!', 'body' => 'Schau dich um und lerne die Community kennen.', 'url' => '/dashboard'],
            ['title' => '{NAME}, dein Abenteuer beginnt!', 'body' => 'Starte jetzt mit deinem ersten Kurs.', 'url' => '/courses'],
        ],
        'reactivation' => [
            ['title' => '{NAME}, wir vermissen dich!', 'body' => 'Es gibt Neues in deiner Community. Schau vorbei!', 'url' => '/dashboard'],
            ['title' => '{NAME}, es ist viel passiert!', 'body' => 'Neue Inhalte warten auf dich. Komm zurueck!', 'url' => '/dashboard'],
            ['title' => 'Hey {NAME}, alles klar bei dir?', 'body' => 'Deine Community wartet auf dich. Wir freuen uns!', 'url' => '/dashboard'],
        ],
        'nudge' => [
            ['title' => 'Hey {NAME}, schon gesehen?', 'body' => 'Neue Inhalte warten auf dich. Mach weiter!', 'url' => '/dashboard'],
            ['title' => '{NAME}, bleib dran!', 'body' => 'Du warst auf einem guten Weg. Weitermachen!', 'url' => '/dashboard'],
            ['title' => '{NAME}, kurz reinschauen?', 'body' => 'Es dauert nur 5 Minuten. Deine Community freut sich.', 'url' => '/dashboard'],
        ],
        'course_reminder' => [
            ['title' => '{NAME}, dein Kurs wartet!', 'body' => 'Mach da weiter, wo du aufgehoert hast.', 'url' => '/courses'],
            ['title' => '{NAME}, fast geschafft!', 'body' => 'Dein Kurs-Fortschritt ist gespeichert. Weiter gehts!', 'url' => '/courses'],
            ['title' => 'Nicht aufgeben, {NAME}!', 'body' => 'Jeder kleine Schritt zaehlt. Mach weiter!', 'url' => '/courses'],
        ],
        'appreciation' => [
            ['title' => 'Danke, {NAME}!', 'body' => 'Du bist ein Vorbild in der Community. Weiter so!', 'url' => '/dashboard'],
            ['title' => '{NAME}, du rockst das!', 'body' => 'Dein Engagement ist inspirierend. Danke dafuer!', 'url' => '/dashboard'],
            ['title' => 'Stark, {NAME}!', 'body' => 'So viel Einsatz sieht man selten. Chapeau!', 'url' => '/dashboard'],
        ],
    ];

    private const SEGMENT_REASONS = [
        'welcome' => 'Neues Mitglied, noch keine Aktivitaet.',
        'reactivation' => 'Inaktiv seit 14+ Tagen — Churn-Risiko.',
        'nudge' => 'Inaktiv seit 7-14 Tagen.',
        'course_reminder' => 'Kurs begonnen, aber abgebrochen.',
        'appreciation' => 'Sehr aktives Mitglied.',
    ];

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->push = new PushService();
    }

    public function run(): array
    {
        $stats = ['processed' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0];

        // v3.1: Member-Count ueber user_community_memberships statt users.webapp_id
        $webapps = $this->db->query(
            "SELECT w.id, w.name,
                    (SELECT COUNT(*) FROM user_community_memberships m
                     JOIN users u ON u.id = m.user_id
                     WHERE m.webapp_id = w.id AND u.status = 'active'
                       AND u.role NOT IN ('superadmin','admin')) as member_count
             FROM webapps w WHERE w.status = 'active'"
        );

        foreach ($webapps as $wa) {
            if ($stats['processed'] >= self::MAX_PER_RUN) break;
            $r = $this->processWebapp((int)$wa->id, (int)$wa->member_count);
            $stats['processed'] += $r['processed'];
            $stats['sent']      += $r['sent'];
            $stats['skipped']   += $r['skipped'];
            $stats['failed']    += $r['failed'];
        }

        return $stats;
    }

    private function processWebapp(int $wid, int $memberCount): array
    {
        $r = ['processed' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0];
        if ($memberCount < 1) return $r;

        $maxToday = max(20, min(500, (int)ceil($memberCount * 0.15)));
        $recentIds = $this->getRecentlyContacted($wid);
        $segmented = $this->segmentAllMembers($wid, $recentIds);
        if (empty($segmented)) return $r;

        $sent = 0;
        foreach (self::SEGMENT_PRIORITY as $seg) {
            if (!isset($segmented[$seg])) continue;
            $templates = self::TEMPLATES[$seg] ?? self::TEMPLATES['nudge'];
            $reason = self::SEGMENT_REASONS[$seg] ?? '';

            foreach ($segmented[$seg] as $m) {
                if ($sent >= $maxToday) break 2;

                // Zufaelliges Template fuer Abwechslung
                $tpl = $templates[array_rand($templates)];
                $push = [
                    'title' => str_replace('{NAME}', $m['name'], $tpl['title']),
                    'body'  => str_replace('{NAME}', $m['name'], $tpl['body']),
                    'url'   => $tpl['url'],
                ];

                try {
                    // v3.1: sendToUser liefert array ['sent'=>int,'failed'=>int,...]
                    $res = $this->push->sendToUser($m['id'], $wid, [
                        'title' => $push['title'],
                        'body'  => $push['body'],
                        'url'   => $push['url'],
                        'tag'   => 'auto-engage-' . $m['id'],
                    ]);
                    $ok = (int)($res['sent'] ?? 0) > 0;

                    if ($ok) {
                        $this->log($wid, $m['id'], $seg, 'push', $push, 'sent', $reason);
                        $r['sent']++;
                        $sent++;
                    } else {
                        // Kein Abo / abgelaufen -> nicht als Fehler werten, kein Cooldown-Log
                        $r['skipped']++;
                    }
                } catch (\Throwable $e) {
                    $this->log($wid, $m['id'], $seg, 'push', [], 'failed', $e->getMessage());
                    $r['failed']++;
                }

                $r['processed']++;
                usleep(50000); // 50ms — schneller weil kein API-Call
            }
        }

        return $r;
    }

    private function segmentAllMembers(int $wid, array $recentIds): array
    {
        // v3.1: JOIN ueber user_community_memberships (users hat kein webapp_id)
        $members = $this->db->query(
            "SELECT u.id, u.name, u.first_name, u.last_login_at,
                    DATEDIFF(NOW(), u.created_at) as days_since_join,
                    DATEDIFF(NOW(), u.last_login_at) as days_inactive
             FROM user_community_memberships m
             JOIN users u ON u.id = m.user_id
             WHERE m.webapp_id = ? AND u.status = 'active'
               AND u.role NOT IN ('superadmin','admin')",
            [$wid]
        );

        if (empty($members)) return [];

        $allIds = array_column($members, 'id');
        $behaviorMap = $this->getBatchBehaviorChunked($wid, $allIds);

        $segmented = [];
        foreach ($members as $m) {
            $mid = (int)$m->id;
            if (isset($recentIds[$mid])) continue;

            $seg = $this->classify($m, $behaviorMap[$mid] ?? []);
            if ($seg === 'skip') continue;

            $segmented[$seg][] = ['id' => $mid, 'name' => $m->first_name ?: $m->name ?: 'Mitglied'];
        }

        return $segmented;
    }

    private function classify(object $m, array $beh): string
    {
        $daysJoin  = (int)($m->days_since_join ?? 999);
        $daysInact = $m->last_login_at ? (int)($m->days_inactive ?? 999) : 999;
        $posts     = (int)($beh['posts'] ?? 0);
        $chats     = (int)($beh['chats'] ?? 0);
        $drop      = (int)($beh['courses_dropped'] ?? 0);

        if ($daysJoin <= 3 && $posts === 0 && $chats === 0) return 'welcome';
        if ($daysInact >= 14) return 'reactivation';
        if ($daysInact >= 7) return 'nudge';
        if ($drop > 0 && $daysInact >= 3) return 'course_reminder';
        if ($posts >= 10 && $chats >= 20 && $daysInact <= 2) return 'appreciation';
        return 'skip';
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

    private function getBatchBehaviorChunked(int $wid, array $allIds): array
    {
        $map = [];
        foreach ($allIds as $uid) {
            $map[(int)$uid] = ['posts' => 0, 'chats' => 0, 'courses_dropped' => 0];
        }

        foreach (array_chunk($allIds, 200) as $ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));

            $posts = $this->db->query("SELECT user_id, COUNT(*) as cnt FROM posts WHERE webapp_id = ? AND user_id IN ({$ph}) GROUP BY user_id", array_merge([$wid], $ids));
            foreach ($posts as $p) $map[(int)$p->user_id]['posts'] = (int)$p->cnt;

            $chats = $this->db->query("SELECT user_id, COUNT(*) as cnt FROM chat_messages WHERE webapp_id = ? AND user_id IN ({$ph}) AND role = 'user' GROUP BY user_id", array_merge([$wid], $ids));
            foreach ($chats as $c) $map[(int)$c->user_id]['chats'] = (int)$c->cnt;

            $courses = $this->db->query(
                "SELECT cp.user_id, CASE WHEN cp.completed = 0 AND cp.progress_percent > 10 AND cp.updated_at < DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END as dropped
                 FROM course_progress cp JOIN courses c ON c.id = cp.course_id
                 WHERE c.webapp_id = ? AND cp.user_id IN ({$ph})",
                array_merge([$wid], $ids)
            );
            foreach ($courses as $c) { if ($c->dropped && isset($map[(int)$c->user_id])) $map[(int)$c->user_id]['courses_dropped']++; }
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
        } catch (\Throwable $e) { error_log("EngagementLog: " . $e->getMessage()); }
    }

    public function getRecentActions(int $uid, int $wid, int $limit = 5): array
    {
        return $this->db->query(
            "SELECT action_type, channel, title, body, ai_reasoning, status, created_at
             FROM member_engagement_log WHERE user_id = ? AND webapp_id = ? AND status = 'sent'
             ORDER BY created_at DESC LIMIT ?",
            [$uid, $wid, $limit]
        ) ?: [];
    }
}
