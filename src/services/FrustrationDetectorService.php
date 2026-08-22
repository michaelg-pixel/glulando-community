<?php
/**
 * FrustrationDetectorService v1.1
 *
 * v1.1: Leitsignal ist jetzt "silent_active" - Mitglied loggt sich ein, tut aber
 *       nichts (kein Post, Kommentar, Like, Kursfortschritt). Das ist in einer
 *       jungen Community der Normalfall, nicht der Kursabbruch.
 *       MAX_PER_RUN 25 -> 5 (gestaffelte Ansprache statt Massen-Push).
 *       Ziel: Vertrauen aufbauen, kein Verkauf. Erst Frage, dann Hilfe.
 *
 * Additiv: greift NICHT in ProactiveAgentService ein, schreibt selbst in die Queue.
 * Delivery: Agent-Bubble pollt /api/v1/agent/proactive/pending
 *
 * Cron (1x taeglich):
 *   \Glulando\Services\FrustrationDetectorService::run(1);
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FrustrationDetectorService
{
    public const EVENT = 'member_frustrated';

    private const THRESHOLD     = 50;
    private const HIGH_RISK     = 80;
    private const COOLDOWN_DAYS = 7;
    private const MAX_PER_RUN   = 5;

    /**
     * Hauptlauf. $dryRun = true -> nur analysieren, nichts schreiben.
     */
    public static function run(int $webappId, bool $dryRun = false): array
    {
        $db  = Database::getInstance();
        $out = ['checked' => 0, 'detected' => 0, 'queued' => 0, 'high_risk' => 0, 'items' => []];

        // Neueste Mitglieder zuerst - die sind am ehesten zurueckzuholen
        $members = $db->query(
            "SELECT u.id, u.name, u.first_name, u.last_login_at
             FROM user_community_memberships m
             JOIN users u ON u.id = m.user_id
             WHERE m.webapp_id = ?
               AND u.status = 'active'
               AND u.role IN ('member','free')
               AND m.joined_at < DATE_SUB(NOW(), INTERVAL 3 DAY)
             ORDER BY m.joined_at DESC
             LIMIT 500",
            [$webappId]
        );
        if (!$members) return $out;

        foreach ($members as $m) {
            if (!$dryRun && $out['queued'] >= self::MAX_PER_RUN) break;

            $userId = (int)($m->id ?? 0);
            if ($userId <= 0) continue;
            $out['checked']++;

            if (!$dryRun && self::isSuppressed($userId)) continue;

            $sig = self::analyze($userId, $webappId, $m->last_login_at ?? null);
            if ($sig['score'] < self::THRESHOLD) continue;

            $out['detected']++;
            if ($sig['score'] >= self::HIGH_RISK) $out['high_risk']++;

            $msg = self::buildMessage($sig, self::firstName($m));
            if (!$msg) continue;

            $out['items'][] = [
                'user_id' => $userId,
                'score'   => $sig['score'],
                'reasons' => $sig['reasons'],
            ];

            if ($dryRun) continue;

            $ctx = $sig['ctx'];
            $ctx['score']   = $sig['score'];
            $ctx['reasons'] = $sig['reasons'];

            $db->insert(
                "INSERT INTO agent_proactive_queue
                    (webapp_id, user_id, trigger_event, message, context_json, priority)
                 VALUES (?, ?, ?, ?, ?, ?)",
                [$webappId, $userId, self::EVENT, $msg['text'], json_encode($ctx), $msg['priority']]
            );
            $out['queued']++;

            self::sendPush($userId, $webappId, $msg['push']);
        }

        return $out;
    }

    /**
     * Zaehlt echte Eigenaktivitaet des Mitglieds (keine KI-/Fake-Inhalte).
     */
    private static function countActions(int $userId, int $webappId): int
    {
        $db  = Database::getInstance();
        $row = $db->queryOne(
            "SELECT
               (SELECT COUNT(*) FROM comments c
                 WHERE c.user_id = ? AND c.fake_member_id IS NULL AND c.is_ai_reply = 0)
             + (SELECT COUNT(*) FROM posts p
                 WHERE p.user_id = ? AND p.webapp_id = ?)
             + (SELECT COUNT(*) FROM likes l WHERE l.user_id = ?)
             + (SELECT COUNT(*) FROM course_progress cp WHERE cp.user_id = ?) AS actions",
            [$userId, $userId, $webappId, $userId, $userId]
        );
        return (int)($row->actions ?? 0);
    }

    /**
     * Signale sammeln und gewichten.
     */
    private static function analyze(int $userId, int $webappId, ?string $lastLogin): array
    {
        $db      = Database::getInstance();
        $score   = 0;
        $reasons = [];
        $ctx     = [];

        $actions = self::countActions($userId, $webappId);
        $ctx['actions'] = $actions;

        if ($actions === 0) {
            // Leitsignal: da, aber voellig still
            $score += 60;
            $reasons[] = 'silent_active';
        } else {
            // Lektion eingefroren: angefangen, seit 10+ Tagen kein Fortschritt
            $stuck = $db->queryOne(
                "SELECT course_id, video_id, progress_percent
                 FROM course_progress
                 WHERE user_id = ?
                   AND completed = 0
                   AND progress_percent BETWEEN 5 AND 90
                   AND updated_at < DATE_SUB(NOW(), INTERVAL 10 DAY)
                 ORDER BY updated_at DESC
                 LIMIT 1",
                [$userId]
            );
            if ($stuck) {
                $score += 30;
                $reasons[]        = 'stuck_lesson';
                $ctx['course_id'] = (int)($stuck->course_id ?? 0);
                $ctx['progress']  = (int)round((float)($stuck->progress_percent ?? 0));
                $ctx['course']    = self::courseTitle($ctx['course_id']);
            }

            // Dieselbe Lektion an 3+ Tagen ohne Abschluss
            $rep = $db->queryOne(
                "SELECT w.video_id, COUNT(DISTINCT w.watch_date) AS days
                 FROM video_watch_log w
                 WHERE w.user_id = ?
                   AND w.webapp_id = ?
                   AND w.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
                   AND NOT EXISTS (
                       SELECT 1 FROM course_progress p
                       WHERE p.user_id = w.user_id
                         AND p.completed = 1
                         AND p.video_id = w.video_id COLLATE utf8mb4_general_ci
                   )
                 GROUP BY w.video_id
                 HAVING days >= 3
                 ORDER BY days DESC
                 LIMIT 1",
                [$userId, $webappId]
            );
            if ($rep) {
                $score += 25;
                $reasons[]       = 'repeat_abandon';
                $ctx['attempts'] = (int)($rep->days ?? 0);
            }
        }

        // Inaktiv 7-45 Tage
        if ($lastLogin) {
            $ts = strtotime($lastLogin);
            if ($ts && $ts < strtotime('-7 days') && $ts > strtotime('-45 days')) {
                $score += 25;
                $reasons[]        = 'inactive';
                $ctx['days_away'] = (int)floor((time() - $ts) / 86400);
            }
        }

        // Support-Ticket liegt seit 48h+ offen
        $ticket = $db->queryOne(
            "SELECT id FROM support_tickets
             WHERE user_id = ?
               AND webapp_id = ?
               AND status IN ('open','waiting')
               AND COALESCE(last_message_at, created_at) < DATE_SUB(NOW(), INTERVAL 48 HOUR)
             ORDER BY id DESC
             LIMIT 1",
            [$userId, $webappId]
        );
        if ($ticket) {
            $score += 30;
            $reasons[]        = 'open_ticket';
            $ctx['ticket_id'] = (int)($ticket->id ?? 0);
        }

        return ['score' => $score, 'reasons' => $reasons, 'ctx' => $ctx];
    }

    /**
     * Empathischer Text. Regel: erst Frage, kein Ratschlag, KEIN Verkauf.
     */
    private static function buildMessage(array $sig, string $name): ?array
    {
        $hi  = $name !== '' ? "Hey {$name}," : 'Hey,';
        $ctx = $sig['ctx'];
        $r   = $sig['reasons'];

        if (in_array('open_ticket', $r, true)) {
            return [
                'text' => "{$hi} deine Support-Anfrage liegt noch offen - sorry, das ist aergerlich. "
                        . "Erzaehl mir kurz, worum es geht. Vielleicht kann ich dir sofort weiterhelfen.",
                'push' => 'Deine Anfrage liegt noch offen - ich kuemmere mich.',
                'priority' => 9,
            ];
        }

        if (in_array('stuck_lesson', $r, true)) {
            $course = $ctx['course'] ?? '';
            $where  = $course !== '' ? "bei \"{$course}\"" : 'in deinem Kurs';
            $pct    = isset($ctx['progress']) ? " (bei {$ctx['progress']}%)" : '';
            return [
                'text' => "{$hi} ich hab gesehen, du bist {$where} mittendrin steckengeblieben{$pct}. "
                        . "Das passiert an der Stelle oft und liegt nicht an dir. Was hakt gerade?",
                'push' => 'Du bist mittendrin steckengeblieben - was hakt?',
                'priority' => 7,
            ];
        }

        if (in_array('repeat_abandon', $r, true)) {
            return [
                'text' => "{$hi} du warst jetzt mehrfach an derselben Lektion dran, ohne sie zu Ende zu bringen. "
                        . "Sag mir kurz, woran es liegt: zu schnell, zu abstrakt, oder fehlt das konkrete Beispiel?",
                'push' => 'Haengst du an einer Lektion fest?',
                'priority' => 7,
            ];
        }

        if (in_array('silent_active', $r, true)) {
            $away = in_array('inactive', $r, true);
            $text = $away
                ? "{$hi} du warst eine Weile nicht da - kein Vorwurf, das Leben kommt dazwischen. "
                  . "Bevor du wieder reinschaust: Sag mir in einem Satz, woran du gerade arbeitest. "
                  . "Dann zeig ich dir gezielt die ein, zwei Sachen hier, die dir wirklich helfen - "
                  . "und wenn nichts dabei ist, sag ich dir das ehrlich."
                : "{$hi} du schaust regelmaessig rein, aber ich hab den Eindruck, du hast noch nicht gefunden, "
                  . "wonach du suchst. Sag mir in einem Satz, woran du gerade arbeitest. "
                  . "Dann zeig ich dir gezielt die ein, zwei Sachen hier, die dir wirklich weiterhelfen - "
                  . "und wenn nichts dabei ist, sag ich dir das auch ehrlich.";
            return [
                'text'     => $text,
                'push'     => 'Woran arbeitest du gerade? Ich zeig dir den passenden Einstieg.',
                'priority' => 8,
            ];
        }

        if (in_array('inactive', $r, true)) {
            return [
                'text' => "{$hi} du warst laenger nicht da - kein Vorwurf. "
                        . "Falls dich etwas ausgebremst hat, wuerde ich es gern wissen. Was war der Grund?",
                'push' => 'Lange nicht gesehen - alles ok bei dir?',
                'priority' => 5,
            ];
        }

        return null;
    }

    /**
     * Cooldown + Spam-Schutz, gleiche Logik wie ProactiveAgentService.
     */
    private static function isSuppressed(int $userId): bool
    {
        $db = Database::getInstance();

        $recent = $db->queryOne(
            "SELECT id FROM agent_proactive_queue
             WHERE user_id = ? AND trigger_event = ?
               AND created_at > DATE_SUB(NOW(), INTERVAL " . self::COOLDOWN_DAYS . " DAY)
             LIMIT 1",
            [$userId, self::EVENT]
        );
        if ($recent) return true;

        $pending = $db->queryOne(
            "SELECT COUNT(*) AS cnt FROM agent_proactive_queue
             WHERE user_id = ? AND delivered = 0",
            [$userId]
        );
        return (int)($pending->cnt ?? 0) >= 3;
    }

    /**
     * Admin-Uebersicht: wer wurde zuletzt angesprochen.
     */
    public static function getRecent(int $webappId, int $limit = 30): array
    {
        $db = Database::getInstance();
        $limit = max(1, min(100, $limit));
        return $db->query(
            "SELECT q.id, q.user_id, u.name, u.email, q.message, q.context_json,
                    q.delivered, q.created_at
             FROM agent_proactive_queue q
             JOIN users u ON u.id = q.user_id
             WHERE q.webapp_id = ? AND q.trigger_event = ?
             ORDER BY q.created_at DESC
             LIMIT {$limit}",
            [$webappId, self::EVENT]
        );
    }

    private static function courseTitle(int $courseId): string
    {
        if ($courseId <= 0) return '';
        try {
            $db  = Database::getInstance();
            $row = $db->queryOne("SELECT title FROM courses WHERE id = ? LIMIT 1", [$courseId]);
            return trim((string)($row->title ?? ''));
        } catch (\Throwable $e) {
            return '';
        }
    }

    private static function firstName(object $m): string
    {
        $fn = trim((string)($m->first_name ?? ''));
        if ($fn !== '') return $fn;
        $full = trim((string)($m->name ?? ''));
        if ($full === '') return '';
        $parts = preg_split('/\s+/', $full);
        return trim((string)($parts[0] ?? ''));
    }

    private static function sendPush(int $userId, int $webappId, string $body): void
    {
        try {
            $push = new PushService();
            $push->sendToUser($userId, $webappId, [
                'title' => 'Dein KI-Coach',
                'body'  => $body,
                'url'   => '/dashboard',
                'tag'   => 'gl-frustration-' . $webappId,
            ]);
        } catch (\Throwable $e) { /* silent */ }
    }
}
