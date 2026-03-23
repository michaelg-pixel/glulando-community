<?php
/**
 * MemberInsightController v1.0
 * GET /api/v1/admin/members/{id}/insight
 * Liefert Verhaltens-Snapshot + KI-Analyse fuer einen Member.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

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

    // ─── Verhaltensdaten sammeln ──────────────────────────────

    private function collectBehavior(int $uid, int $wid): array
    {
        // Kurs-Fortschritt
        $courses = $this->db->query(
            "SELECT c.title, cp.progress_percent, cp.completed, cp.updated_at
             FROM course_progress cp
             JOIN courses c ON c.id = cp.course_id
             WHERE cp.user_id=? AND c.webapp_id=?
             ORDER BY cp.updated_at DESC",
            [$uid, $wid]
        );

        // Aktivitaet letzte 30 Tage (pro Woche aggregiert)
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

        // Video-Watch (letzte 14 Tage)
        $videoWatched = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM video_watch_log WHERE user_id=? AND webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY)",
            [$uid, $wid]
        );

        // Gesamtzahlen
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

        // Credits
        $credits = $this->db->queryOne(
            "SELECT balance, total_purchased, total_used FROM user_credits WHERE user_id=? AND webapp_id=?",
            [$uid, $wid]
        );

        // Letzten 5 Aktionen (Chat-Nachrichten als Stimmungsindikator)
        $lastChats = $this->db->query(
            "SELECT content, created_at FROM chat_messages WHERE webapp_id=? AND user_id=? AND role='user' ORDER BY created_at DESC LIMIT 5",
            [$wid, $uid]
        );

        return [
            'courses'       => $courses ?: [],
            'act_weekly'    => $actWeekly ?: [],
            'totals'        => $totals,
            'credits'       => $credits,
            'videos_14d'    => (int)($videoWatched->cnt ?? 0),
            'last_chats'    => $lastChats ?: [],
        ];
    }

    // ─── KI-Analyse generieren ────────────────────────────────

    private function generateAnalysis(object $member, array $data, int $wid): array
    {
        $t   = $data['totals'];
        $cr  = $data['courses'];
        $name = $member->first_name ?? $member->name ?? $member->email;

        $daysSince = $member->last_login_at
            ? (int)((time() - strtotime($member->last_login_at)) / 86400)
            : 999;

        $courseLines = array_map(fn($c) =>
            $c->title.': '.(int)$c->progress_percent.'%'.($c->completed ? ' ✓' : ''), $cr);

        $dataText = implode("\n", array_filter([
            "Member: {$name} ({$member->email}), Level: {$member->access_level}",
            "Zuletzt online: ".($member->last_login_at ? date('d.m.Y', strtotime($member->last_login_at))." ({$daysSince}d ago)" : "nie"),
            "Posts: ".($t->total_posts??0)." | KI-Chats: ".($t->total_chats??0)." | Kommentare: ".($t->total_comments??0)." | Likes: ".($t->total_likes??0),
            "Webinare: ".($t->webinars??0)." | Gamification-Punkte: ".($t->points??0),
            "Videos (14d): ".($data['videos_14d']),
            !empty($courseLines) ? "Kurse:\n- ".implode("\n- ", $courseLines) : "Keine Kurs-Einschreibungen.",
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
            $res = $this->ai->chat($prompt, [['role'=>'user','content'=>'Analyse starten.']], 'gemini-2.0-flash', $wid, 0.6, 500);
            $json = json_decode(trim(preg_replace('/```json|```/', '', $res['content'])), true);
            if ($json && isset($json['profile'])) return $json;
        } catch (\Throwable $e) {
            error_log('MemberInsight AI error: ' . $e->getMessage());
        }

        // Fallback-Analyse ohne KI
        $profile = $daysSince > 14 ? 'Inaktiv seit '.$daysSince.' Tagen — Churn-Risiko.' : 'Aktiv — letzter Login vor '.$daysSince.' Tag(en).';
        return [
            'profile'   => $profile,
            'strengths' => [(int)($t->total_chats??0) > 5 ? 'Nutzt KI-Chat aktiv' : 'Registriert'],
            'risks'     => [$daysSince > 7 ? 'Laengere Inaktivitaet' : 'Keine akuten Risiken'],
            'actions'   => ['Engagement-Mail senden', 'Zu Kurs einladen'],
        ];
    }
}
