<?php
/**
 * MemberInsightController v2.0
 * v2.0: + aiPush() — KI generiert personalisierten Push-Text aus Analyse + sendet ihn
 * v1.0: GET /admin/members/{id}/insight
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

        Response::success([
            'member'   => $member,
            'behavior' => $data,
            'analysis' => $ai,
        ]);
    }

    /**
     * v2.0: POST /admin/members/{id}/ai-push
     * Body: { send: true|false, title?: string, body?: string }
     *
     * send=false (Preview) → KI generiert Vorschlag, kein Push
     * send=true            → Push wird tatsaechlich gesendet
     */
    public function aiPush(array $params = []): void
    {
        $adminUser = $GLOBALS['auth_user'] ?? null;
        $wid       = $GLOBALS['webapp_id'] ?? null;
        $memberId  = (int)($params['id'] ?? 0);
        if (!$adminUser || !$wid || !$memberId) { Response::error('Ungueltig.', 400); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $doSend = !empty($input['send']);

        $member = $this->db->queryOne(
            "SELECT id, name, first_name, last_name, email, access_level, last_login_at FROM users WHERE id=?",
            [$memberId]
        );
        if (!$member) { Response::error('Member nicht gefunden.', 404); return; }

        $name = $member->first_name ?? $member->name ?? 'Mitglied';

        // Falls Admin bereits einen genehmigten Text mitschickt → direkt senden
        if ($doSend && !empty($input['title']) && !empty($input['body'])) {
            $result = (new PushService())->sendToUser($memberId, $wid, [
                'title' => $input['title'],
                'body'  => $input['body'],
                'url'   => $input['url'] ?? '/',
                'tag'   => 'ai-push-' . $memberId,
            ]);
            Response::success([
                'sent'   => true,
                'result' => $result,
                'title'  => $input['title'],
                'body'   => $input['body'],
            ]);
            return;
        }

        // Behavior-Snapshot fuer KI-Kontext
        $data = $this->collectBehavior($memberId, $wid);
        $t    = $data['totals'];
        $ds   = $member->last_login_at
            ? (int)((time() - strtotime($member->last_login_at)) / 86400)
            : 999;

        $courseLines = array_map(fn($c) =>
            $c->title . ': ' . (int)$c->progress_percent . '%' . ($c->completed ? ' ✓' : ''),
            $data['courses']
        );

        $ctx = implode("\n", array_filter([
            "Member: {$name}, Level: {$member->access_level}",
            "Zuletzt online: " . ($ds < 999 ? "vor {$ds} Tagen" : "noch nie"),
            "Posts: " . ($t->total_posts ?? 0) . " | KI-Chats: " . ($t->total_chats ?? 0) . " | Videos (14d): " . $data['videos_14d'],
            !empty($courseLines) ? "Kurs-Fortschritt:\n- " . implode("\n- ", $courseLines) : "Keine Kurs-Einschreibungen.",
        ]));

        $prompt = <<<PROMPT
Du bist ein Engagement-Coach-Assistent.
Erstelle eine personalisierte Push-Benachrichtigung fuer den folgenden Community-Member.
Die Nachricht soll ihn/sie motivieren, die Plattform wieder aktiv zu nutzen.

{$ctx}

Regeln:
- Title: max 50 Zeichen, mitreissend, persoenlich
- Body: max 100 Zeichen, konkrete Handlungsaufforderung, kein Spam-Ton
- URL: passende interne Route (z.B. /courses, /community, /dashboard)
- Ton: warm, motivierend, authentisch — kein Robotertext

Antworte NUR mit JSON: {"title":"...","body":"...","url":"..."}
PROMPT;

        try {
            $res = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Push erstellen.']], 'gemini-2.0-flash', $wid, 0.8, 200);
            $json = json_decode(trim(preg_replace('/```json|```/', '', $res['content'])), true);
            if (!$json || empty($json['title'])) throw new \RuntimeException('Kein valides JSON');
        } catch (\Throwable $e) {
            // Fallback
            $json = [
                'title' => "Hey {$name}, wir vermissen dich!",
                'body'  => $ds > 7 ? 'Deine Community wartet auf dich. Schau mal rein!' : 'Mach da weiter, wo du aufgehoert hast.',
                'url'   => '/community',
            ];
        }

        if ($doSend) {
            $result = (new PushService())->sendToUser($memberId, $wid, array_merge($json, [
                'tag' => 'ai-push-' . $memberId,
            ]));
            Response::success(['sent' => true, 'result' => $result] + $json);
        } else {
            // Preview-Modus: nur Vorschlag zurueckgeben
            Response::success(['sent' => false] + $json);
        }
    }

    // ─── Verhaltensdaten sammeln ──────────────────────────────

    private function collectBehavior(int $uid, int $wid): array
    {
        $courses = $this->db->query(
            "SELECT c.title, cp.progress_percent, cp.completed, cp.updated_at
             FROM course_progress cp
             JOIN courses c ON c.id = cp.course_id
             WHERE cp.user_id=? AND c.webapp_id=?
             ORDER BY cp.updated_at DESC",
            [$uid, $wid]
        );

        $actWeekly = $this->db->query(
            "SELECT
                FLOOR(DATEDIFF(NOW(), day_date) / 7) as week_ago,
                SUM(posts) as posts,
                SUM(chats) as chats,
                SUM(comments) as comments
             FROM (
                SELECT DATE(created_at) as day_date, COUNT(*) as posts, 0 as chats, 0 as comments
                FROM posts WHERE webapp_id=? AND user_id=? AND created_at >= DATE_SUB(NOW(),INTERVAL 28 DAY)
                GROUP BY DATE(created_at)
                UNION ALL
                SELECT DATE(created_at), 0, COUNT(*), 0
                FROM chat_messages WHERE webapp_id=? AND user_id=? AND created_at >= DATE_SUB(NOW(),INTERVAL 28 DAY)
                GROUP BY DATE(created_at)
                UNION ALL
                SELECT DATE(created_at), 0, 0, COUNT(*)
                FROM comments WHERE user_id=? AND created_at >= DATE_SUB(NOW(),INTERVAL 28 DAY)
                GROUP BY DATE(created_at)
             ) t GROUP BY week_ago ORDER BY week_ago DESC",
            [$wid,$uid,$wid,$uid,$uid]
        );

        $videoWatched = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM video_watch_log WHERE user_id=? AND webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY)",
            [$uid, $wid]
        );

        $totals = $this->db->queryOne(
            "SELECT
                (SELECT COUNT(*) FROM posts WHERE webapp_id=? AND user_id=?) as total_posts,
                (SELECT COUNT(*) FROM chat_messages WHERE webapp_id=? AND user_id=?) as total_chats,
                (SELECT COUNT(*) FROM comments WHERE user_id=?) as total_comments,
                (SELECT COUNT(*) FROM likes WHERE user_id=?) as total_likes,
                (SELECT COUNT(*) FROM webinar_registrations WHERE user_id=?) as webinars,
                (SELECT COALESCE(SUM(points),0) FROM gamification_points WHERE webapp_id=? AND user_id=?) as points,
                (SELECT COUNT(*) FROM funnel_leads WHERE webapp_id=? AND user_id=?) as funnel_leads",
            [$wid,$uid,$wid,$uid,$uid,$uid,$uid,$wid,$uid,$wid,$uid]
        );

        $credits = $this->db->queryOne(
            "SELECT balance, total_purchased, total_used FROM user_credits WHERE user_id=? AND webapp_id=?",
            [$uid, $wid]
        );

        $lastChats = $this->db->query(
            "SELECT content, created_at FROM chat_messages WHERE webapp_id=? AND user_id=? AND role='user' ORDER BY created_at DESC LIMIT 5",
            [$wid, $uid]
        );

        return [
            'courses'    => $courses ?: [],
            'act_weekly' => $actWeekly ?: [],
            'totals'     => $totals,
            'credits'    => $credits,
            'videos_14d' => (int)($videoWatched->cnt ?? 0),
            'last_chats' => $lastChats ?: [],
        ];
    }

    // ─── KI-Analyse generieren ────────────────────────────────

    private function generateAnalysis(object $member, array $data, int $wid): array
    {
        $t    = $data['totals'];
        $cr   = $data['courses'];
        $name = $member->first_name ?? $member->name ?? $member->email;

        $daysSince = $member->last_login_at
            ? (int)((time() - strtotime($member->last_login_at)) / 86400)
            : 999;

        $courseLines = array_map(fn($c) =>
            $c->title . ': ' . (int)$c->progress_percent . '%' . ($c->completed ? ' ✓' : ''), $cr);

        $dataText = implode("\n", array_filter([
            "Member: {$name} ({$member->email}), Level: {$member->access_level}",
            "Zuletzt online: " . ($member->last_login_at ? date('d.m.Y', strtotime($member->last_login_at)) . " ({$daysSince}d ago)" : "nie"),
            "Posts: " . ($t->total_posts ?? 0) . " | KI-Chats: " . ($t->total_chats ?? 0) . " | Kommentare: " . ($t->total_comments ?? 0) . " | Likes: " . ($t->total_likes ?? 0),
            "Webinare: " . ($t->webinars ?? 0) . " | Gamification-Punkte: " . ($t->points ?? 0),
            "Videos (14d): " . ($data['videos_14d']),
            !empty($courseLines) ? "Kurse:\n- " . implode("\n- ", $courseLines) : "Keine Kurs-Einschreibungen.",
        ]));

        $prompt = <<<PROMPT
Du bist ein CRM-Analyst fuer einen Online-Coach.
Analysiere das Verhalten des folgenden Members kurz und praezise.

{$dataText}

Liefere:
1. PROFIL (1 Satz): Wer ist dieser Member? Aktiv, passiv, churn-gefaehrdet?
2. STAERKEN (1-2 Punkte): Was macht er/sie gut / zeigt gutes Engagement?
3. RISIKEN (1-2 Punkte): Was sind Warnsignale oder fehlende Aktivitaet?
4. EMPFEHLUNGEN (2-3 konkrete Aktionen fuer den Admin — was tun?):
   Formuliere als kurze Action-Items, z.B. "Persoenliche Nachricht senden", "Zu Webinar einladen", "Kurs X pushen"

Format: JSON mit keys: profile, strengths (array), risks (array), actions (array).
Nur JSON, kein Markdown, keine Erklaerung.
PROMPT;

        try {
            $res = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Analyse starten.']], 'gemini-2.0-flash', $wid, 0.6, 500);
            $json = json_decode(trim(preg_replace('/```json|```/', '', $res['content'])), true);
            if ($json && isset($json['profile'])) return $json;
        } catch (\Throwable $e) {
            error_log('MemberInsight AI error: ' . $e->getMessage());
        }

        $profile = $daysSince > 14 ? 'Inaktiv seit ' . $daysSince . ' Tagen — Churn-Risiko.' : 'Aktiv — letzter Login vor ' . $daysSince . ' Tag(en).';
        return [
            'profile'   => $profile,
            'strengths' => [(int)($t->total_chats ?? 0) > 5 ? 'Nutzt KI-Chat aktiv' : 'Registriert'],
            'risks'     => [$daysSince > 7 ? 'Laengere Inaktivitaet' : 'Keine akuten Risiken'],
            'actions'   => ['Engagement-Mail senden', 'Zu Kurs einladen'],
        ];
    }
}
