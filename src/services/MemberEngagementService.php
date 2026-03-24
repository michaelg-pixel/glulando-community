<?php
/**
 * MemberEngagementService.php v2.0
 * v2.0: Skaliert auf 1000-5000+ Member pro Webapp
 *   - Dynamisches Limit (15% der Member/Tag, max 500)
 *   - Batch-KI: 1 Template pro Segment statt 1 Call pro Member
 *   - Priorisierung: reactivation > nudge > welcome > course_reminder > appreciation
 *   - Chunked Behavior-Queries (200er Batches)
 * v1.1: Credit-Abzug
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class MemberEngagementService
{
    private Database $db;
    private AiService $ai;
    private PushService $push;
    private CreditService $credits;
    private const COOLDOWN_DAYS = 3;
    private const MAX_PER_RUN = 2000;
    private const FEATURE_KEY = 'auto_member_engagement';
    private const SEGMENT_PRIORITY = ['reactivation','nudge','welcome','course_reminder','appreciation'];

    public function __construct()
    {
        $this->db      = Database::getInstance();
        $this->ai      = new AiService();
        $this->push    = new PushService();
        $this->credits = new CreditService();
    }

    public function run(): array
    {
        $stats = ['processed' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0, 'credits_used' => 0];

        $webapps = $this->db->query(
            "SELECT w.id, w.name, wc.balance,
                    (SELECT COUNT(*) FROM users u WHERE u.webapp_id = w.id AND u.role = 'member' AND u.active = 1) as member_count
             FROM webapps w
             JOIN webapp_credits wc ON wc.webapp_id = w.id
             WHERE w.status = 'active' AND wc.balance >= 2"
        );

        foreach ($webapps as $wa) {
            if ($stats['processed'] >= self::MAX_PER_RUN) break;
            $r = $this->processWebapp((int)$wa->id, $wa->name, (int)$wa->balance, (int)$wa->member_count);
            $stats['processed']    += $r['processed'];
            $stats['sent']         += $r['sent'];
            $stats['skipped']      += $r['skipped'];
            $stats['failed']       += $r['failed'];
            $stats['credits_used'] += $r['credits_used'];
        }

        return $stats;
    }

    private function processWebapp(int $wid, string $appName, int $balance, int $memberCount): array
    {
        $r = ['processed' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0, 'credits_used' => 0];

        // Dynamisches Limit: 15% der Member, min 20, max 500
        $maxToday = max(20, min(500, (int)ceil($memberCount * 0.15)));
        $cost = $this->credits->getCost(self::FEATURE_KEY, $wid) ?: 1;

        // Max durch Credits begrenzen
        $maxByCredits = (int)floor($balance / $cost);
        $maxToday = min($maxToday, $maxByCredits);
        if ($maxToday < 1) return $r;

        $recentIds = $this->getRecentlyContacted($wid);

        // Alle Member laden und segmentieren (DB only, kein KI)
        $segmented = $this->segmentAllMembers($wid, $recentIds);
        if (empty($segmented)) return $r;

        // KI-Templates pro Segment generieren (max 5 API-Calls)
        $templates = $this->generateTemplates($wid, $segmented);

        // Priorisiert abarbeiten
        $sent = 0;
        $remainingCredits = $balance;

        foreach (self::SEGMENT_PRIORITY as $seg) {
            if (!isset($segmented[$seg]) || empty($segmented[$seg])) continue;
            $tpl = $templates[$seg] ?? $this->fallbackTemplate($seg);

            foreach ($segmented[$seg] as $m) {
                if ($sent >= $maxToday) break 2;
                if ($remainingCredits < $cost) break 2;

                $name = $m['name'];
                $push = $this->personalize($tpl, $name);

                try {
                    $ok = $this->push->sendToUser($m['id'], $wid, [
                        'title' => $push['title'],
                        'body'  => $push['body'],
                        'url'   => $push['url'],
                        'tag'   => 'auto-engage-' . $m['id'],
                    ]);

                    if ($ok) {
                        try {
                            $this->credits->deductWebapp($wid, self::FEATURE_KEY, "Auto-Push: {$seg} → {$name}");
                            $remainingCredits -= $cost;
                            $r['credits_used'] += $cost;
                        } catch (\Throwable $e) { error_log("EngagementCredits: " . $e->getMessage()); }
                    }

                    $this->log($wid, $m['id'], $seg, 'push', $push, $ok ? 'sent' : 'failed', $tpl['reasoning'] ?? '');
                    $ok ? $r['sent']++ : $r['failed']++;
                    $sent++;
                } catch (\Throwable $e) {
                    $this->log($wid, $m['id'], $seg, 'push', [], 'failed', $e->getMessage());
                    $r['failed']++;
                }

                $r['processed']++;
                usleep(100000); // 100ms zwischen Sends
            }
        }

        return $r;
    }

    /**
     * Alle Member laden, segmentieren, Cooldown filtern.
     * Gibt Array zurück: ['reactivation' => [['id'=>1,'name'=>'Sarah',...], ...], ...]
     */
    private function segmentAllMembers(int $wid, array $recentIds): array
    {
        $members = $this->db->query(
            "SELECT u.id, u.name, u.first_name, u.email, u.last_login_at, u.created_at,
                    DATEDIFF(NOW(), u.created_at) as days_since_join,
                    DATEDIFF(NOW(), u.last_login_at) as days_inactive
             FROM users u
             WHERE u.webapp_id = ? AND u.role = 'member' AND u.active = 1",
            [$wid]
        );

        if (empty($members)) return [];

        // Behavior in Chunks laden (200er Batches)
        $allIds = array_column($members, 'id');
        $behaviorMap = $this->getBatchBehaviorChunked($wid, $allIds);

        $segmented = [];
        foreach ($members as $m) {
            $mid = (int)$m->id;
            if (isset($recentIds[$mid])) continue;

            $seg = $this->classify($m, $behaviorMap[$mid] ?? []);
            if ($seg === 'skip') continue;

            $name = $m->first_name ?: $m->name ?: 'Mitglied';
            $segmented[$seg][] = ['id' => $mid, 'name' => $name];
        }

        return $segmented;
    }

    /**
     * 1 KI-Call pro Segment — generiert Template mit {NAME} Platzhalter.
     * Bei 5 Segmenten = max 5 API-Calls statt Hunderte.
     */
    private function generateTemplates(int $wid, array $segmented): array
    {
        $templates = [];
        $segmentDescriptions = [
            'welcome' => 'Neues Mitglied (1-3 Tage), noch keine Posts oder Chats',
            'reactivation' => 'Seit 14+ Tagen inaktiv, Churn-Gefahr',
            'nudge' => 'Seit 7-14 Tagen inaktiv, leichter Anstoss noetig',
            'course_reminder' => 'Kurs angefangen aber seit 7+ Tagen nicht weitergemacht',
            'appreciation' => 'Sehr aktives Mitglied, verdient Anerkennung',
        ];

        foreach (self::SEGMENT_PRIORITY as $seg) {
            if (!isset($segmented[$seg])) continue;
            $desc = $segmentDescriptions[$seg] ?? $seg;
            $count = count($segmented[$seg]);

            $prompt = <<<PROMPT
Du bist ein Engagement-Coach fuer eine Online-Community.
Erstelle eine Push-Nachricht fuer folgendes Segment:

Segment: {$seg}
Beschreibung: {$desc}
Anzahl betroffene Member: {$count}

Regeln:
- title: max 50 Zeichen, verwende {NAME} als Platzhalter fuer den Vornamen
- body: max 100 Zeichen, konkrete Handlungsaufforderung
- url: passende Route (/community, /courses, /dashboard)
- reasoning: 1 Satz warum (intern)
- Ton: warm, persoenlich, kein Spam

Antworte NUR mit JSON: {"title":"...","body":"...","url":"...","reasoning":"..."}
PROMPT;

            try {
                $res = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Template erstellen.']], 'gemini-2.0-flash', $wid, 0.8, 200);
                $json = json_decode(trim(preg_replace('/```json|```/', '', $res['content'])), true);
                if ($json && !empty($json['title'])) {
                    $templates[$seg] = $json;
                    continue;
                }
            } catch (\Throwable $e) {
                error_log("EngagementTemplate [{$seg}]: " . $e->getMessage());
            }

            $templates[$seg] = $this->fallbackTemplate($seg);
        }

        return $templates;
    }

    /** Ersetzt {NAME} im Template durch echten Namen */
    private function personalize(array $tpl, string $name): array
    {
        return [
            'title' => str_replace('{NAME}', $name, $tpl['title'] ?? ''),
            'body'  => str_replace('{NAME}', $name, $tpl['body'] ?? ''),
            'url'   => $tpl['url'] ?? '/community',
        ];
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

    private function fallbackTemplate(string $seg): array
    {
        return match ($seg) {
            'welcome' => ['title' => 'Willkommen, {NAME}!', 'body' => 'Entdecke die Community und starte deinen ersten Kurs.', 'url' => '/dashboard', 'reasoning' => 'Neues Mitglied ohne Aktivitaet.'],
            'reactivation' => ['title' => '{NAME}, wir vermissen dich!', 'body' => 'Es gibt Neues in deiner Community. Schau vorbei!', 'url' => '/community', 'reasoning' => 'Inaktiv seit 14+ Tagen.'],
            'nudge' => ['title' => 'Hey {NAME}, schon gesehen?', 'body' => 'Neue Inhalte warten auf dich. Mach weiter!', 'url' => '/community', 'reasoning' => 'Inaktiv seit 7-14 Tagen.'],
            'course_reminder' => ['title' => '{NAME}, dein Kurs wartet!', 'body' => 'Mach da weiter, wo du aufgehoert hast.', 'url' => '/courses', 'reasoning' => 'Kurs begonnen aber abgebrochen.'],
            'appreciation' => ['title' => 'Danke, {NAME}!', 'body' => 'Du bist ein Vorbild in der Community. Weiter so!', 'url' => '/dashboard', 'reasoning' => 'Sehr aktives Mitglied.'],
            default => ['title' => 'Hallo {NAME}!', 'body' => 'Schau mal in der Community vorbei.', 'url' => '/community', 'reasoning' => 'Standard.'],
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

    /** Lädt Behavior in 200er Chunks statt alles auf einmal */
    private function getBatchBehaviorChunked(int $wid, array $allIds): array
    {
        $map = [];
        foreach ($allIds as $uid) {
            $map[$uid] = ['posts' => 0, 'chats' => 0, 'courses_started' => 0,
                          'courses_completed' => 0, 'courses_dropped' => 0, 'course_names' => []];
        }

        $chunks = array_chunk($allIds, 200);
        foreach ($chunks as $ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));

            $posts = $this->db->query("SELECT user_id, COUNT(*) as cnt FROM posts WHERE webapp_id = ? AND user_id IN ({$ph}) GROUP BY user_id", array_merge([$wid], $ids));
            foreach ($posts as $p) $map[(int)$p->user_id]['posts'] = (int)$p->cnt;

            $chats = $this->db->query("SELECT user_id, COUNT(*) as cnt FROM chat_messages WHERE webapp_id = ? AND user_id IN ({$ph}) AND role = 'user' GROUP BY user_id", array_merge([$wid], $ids));
            foreach ($chats as $c) $map[(int)$c->user_id]['chats'] = (int)$c->cnt;

            $courses = $this->db->query(
                "SELECT cp.user_id, c.title, cp.completed,
                        CASE WHEN cp.completed = 0 AND cp.progress_percent > 10 AND cp.updated_at < DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END as dropped
                 FROM course_progress cp JOIN courses c ON c.id = cp.course_id
                 WHERE c.webapp_id = ? AND cp.user_id IN ({$ph})",
                array_merge([$wid], $ids)
            );
            foreach ($courses as $c) {
                $uid = (int)$c->user_id;
                $map[$uid]['courses_started']++;
                if ($c->completed) $map[$uid]['courses_completed']++;
                if ($c->dropped) $map[$uid]['courses_dropped']++;
                $map[$uid]['course_names'][] = $c->title;
            }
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
