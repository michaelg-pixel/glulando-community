<?php
/**
 * glulando.de — Weekly Report Service v2.0
 *
 * v2.0 (12.08.2026): SCHEMA-FIX. Der Service lief seit Bau bei JEDEM Tenant
 *      auf einen SQL-Fehler, admin_weekly_reports blieb dauerhaft leer:
 *        - `webapps.user_id` existiert nicht  -> Admin ueber
 *          tenants.owner_user_id aufloesen.
 *        - `users.webapp_id` existiert nicht  -> users.tenant_id verwenden.
 *        - `sessions.webapp_id` existiert nicht -> Logins kommen aus
 *          member_login_log (join users ueber tenant_id).
 *        - `course_progress.webapp_id` existiert nicht -> ueber courses joinen,
 *          Abschluss via course_progress.completed / completed_at.
 *        - `comments.webapp_id` existiert nicht -> ueber posts joinen.
 *      Zusaetzlich: jede Teilabfrage einzeln in try/catch, damit ein fehlendes
 *      Modul (z.B. keine Credits-Tabelle) nicht den ganzen Report kippt.
 * v1.1: + AutoPost Engagement-Analyse im Wochenbericht
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Controllers\CommunityAutoPostController;

class WeeklyReportService
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function generate(int $webappId): ?int
    {
        $weekStart = date('Y-m-d', strtotime('last monday'));

        $existing = $this->db->queryOne(
            "SELECT id FROM admin_weekly_reports WHERE webapp_id = ? AND report_week = ?",
            [$webappId, $weekStart]
        );
        if ($existing) return null;

        $adminId = $this->resolveAdminUserId($webappId);
        if (!$adminId) return null;

        $tid  = $this->resolveTenantId($webappId);
        $data = $this->aggregateData($webappId, $tid, $weekStart);
        $summary = $this->generateSummary($data);

        return $this->db->insert(
            "INSERT INTO admin_weekly_reports (webapp_id, admin_user_id, report_week, report_data, summary_text, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$webappId, $adminId, $weekStart, json_encode($data, JSON_UNESCAPED_UNICODE), $summary]
        );
    }

    /** v2.0: Admin = Eigentuemer des Tenants (webapps.user_id gibt es nicht). */
    public function resolveAdminUserId(int $webappId): ?int
    {
        $row = $this->db->queryOne(
            "SELECT t.owner_user_id AS uid
               FROM webapps w JOIN tenants t ON t.id = w.tenant_id
              WHERE w.id = ? LIMIT 1", [$webappId]
        );
        return $row && !empty($row->uid) ? (int)$row->uid : null;
    }

    private function resolveTenantId(int $webappId): int
    {
        $row = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$webappId]);
        return (int)($row->tenant_id ?? 0);
    }

    private function aggregateData(int $wid, int $tid, string $weekStart): array
    {
        $weekEnd      = date('Y-m-d', strtotime($weekStart . ' +7 days'));
        $prevWeekStart = date('Y-m-d', strtotime($weekStart . ' -7 days'));

        $data = [
            'period'     => "{$weekStart} bis {$weekEnd}",
            'members'    => $this->getMemberStats($tid, $weekStart, $weekEnd),
            'engagement' => $this->getEngagementStats($tid, $weekStart, $weekEnd, $prevWeekStart),
            'courses'    => $this->getCourseStats($wid, $weekStart, $weekEnd),
            'community'  => $this->getCommunityStats($wid, $weekStart, $weekEnd),
            'credits'    => $this->getCreditStats($wid, $weekStart, $weekEnd),
        ];

        try {
            $data['autopost_analytics'] = CommunityAutoPostController::analyzeEngagement($wid);
        } catch (\Throwable $e) {
            $data['autopost_analytics'] = null;
        }

        return $data;
    }

    private function one(string $sql, array $params, string $col = 'cnt'): int
    {
        try {
            $row = $this->db->queryOne($sql, $params);
            return (int)($row->$col ?? 0);
        } catch (\Throwable $e) {
            error_log('[WeeklyReport] ' . $e->getMessage());
            return 0;
        }
    }

    /** v2.0: users haengen am tenant_id, nicht am webapp_id. */
    private function getMemberStats(int $tid, string $start, string $end): array
    {
        $base = "FROM users WHERE tenant_id = ? AND role IN ('member','free')";
        return [
            'new'         => $this->one("SELECT COUNT(*) cnt {$base} AND created_at BETWEEN ? AND ?", [$tid, $start, $end]),
            'active'      => $this->one("SELECT COUNT(*) cnt {$base} AND last_login_at BETWEEN ? AND ?", [$tid, $start, $end]),
            'inactive_7d' => $this->one("SELECT COUNT(*) cnt {$base} AND (last_login_at IS NULL OR last_login_at < DATE_SUB(?, INTERVAL 7 DAY))", [$tid, $start]),
            'total'       => $this->one("SELECT COUNT(*) cnt {$base}", [$tid]),
        ];
    }

    /** v2.0: sessions hat kein webapp_id — Logins aus member_login_log. */
    private function getEngagementStats(int $tid, string $start, string $end, string $prevStart): array
    {
        $sql = "SELECT COUNT(*) cnt FROM member_login_log l
                JOIN users u ON u.id = l.user_id
                WHERE u.tenant_id = ? AND l.logged_in_at BETWEEN ? AND ?";
        $curr = $this->one($sql, [$tid, $start, $end]);
        $prev = $this->one($sql, [$tid, $prevStart, $start]);

        $change = $prev > 0 ? (int)round(($curr - $prev) / $prev * 100) : ($curr > 0 ? 100 : 0);
        return [
            'total_logins' => $curr,
            'vs_last_week' => ($change >= 0 ? '+' : '') . $change . '%',
        ];
    }

    /** v2.0: course_progress hat kein webapp_id — ueber courses joinen. */
    private function getCourseStats(int $wid, string $start, string $end): array
    {
        return [
            'completions' => $this->one(
                "SELECT COUNT(*) cnt FROM course_progress cp
                 JOIN courses c ON c.id = cp.course_id
                 WHERE c.webapp_id = ? AND cp.completed = 1
                   AND cp.completed_at BETWEEN ? AND ?", [$wid, $start, $end]
            ),
        ];
    }

    /** v2.0: comments hat kein webapp_id — ueber posts joinen. */
    private function getCommunityStats(int $wid, string $start, string $end): array
    {
        return [
            'new_posts' => $this->one(
                "SELECT COUNT(*) cnt FROM posts WHERE webapp_id = ? AND created_at BETWEEN ? AND ?",
                [$wid, $start, $end]
            ),
            'comments' => $this->one(
                "SELECT COUNT(*) cnt FROM comments c JOIN posts p ON p.id = c.post_id
                  WHERE p.webapp_id = ? AND c.created_at BETWEEN ? AND ?",
                [$wid, $start, $end]
            ),
        ];
    }

    private function getCreditStats(int $wid, string $start, string $end): array
    {
        return [
            'credits_used' => $this->one(
                "SELECT COALESCE(SUM(ABS(amount)), 0) cnt FROM credit_transactions
                  WHERE webapp_id = ? AND type = 'usage' AND created_at BETWEEN ? AND ?",
                [$wid, $start, $end]
            ),
            'credits_remaining' => $this->one(
                "SELECT COALESCE(balance, 0) cnt FROM webapp_credits WHERE webapp_id = ?", [$wid]
            ),
        ];
    }

    private function generateSummary(array $data): string
    {
        $m = $data['members']; $e = $data['engagement']; $c = $data['community'];
        $lines = [];
        $lines[] = "Wochenueberblick ({$data['period']}):";
        $lines[] = "{$m['new']} neue Members, {$m['active']} aktiv, {$m['inactive_7d']} inaktiv (7+ Tage).";
        $lines[] = "Engagement: {$e['total_logins']} Logins ({$e['vs_last_week']} vs. Vorwoche).";
        $lines[] = "Community: {$c['new_posts']} Posts, {$c['comments']} Kommentare.";
        $lines[] = "Kurse: {$data['courses']['completions']} Abschluesse.";
        $lines[] = "Credits: {$data['credits']['credits_used']} verbraucht, {$data['credits']['credits_remaining']} verbleibend.";
        if ($m['inactive_7d'] > 0) $lines[] = "Empfehlung: {$m['inactive_7d']} inaktive Members reaktivieren.";

        $ap = $data['autopost_analytics'] ?? null;
        if ($ap && !empty($ap['total'])) {
            $lines[] = "";
            $lines[] = "--- Community AutoPost Analyse ---";
            $lines[] = "Analysierte Posts: {$ap['total']}";
            $lines[] = "Durchschnitt: {$ap['avg_reactions']} Reaktionen, {$ap['avg_comments']} Kommentare/Post";
            $lines[] = "Trend: {$ap['trend']}";
            if (!empty($ap['top_posts'][0])) {
                $lines[] = "Top-Post: \"{$ap['top_posts'][0]['content']}\" ({$ap['top_posts'][0]['reactions']}R, {$ap['top_posts'][0]['comments']}K)";
            }
            foreach (($ap['recommendations'] ?? []) as $rec) $lines[] = "* {$rec}";
        }

        return implode("\n", $lines);
    }

    public function getReports(int $webappId, int $limit = 12): array
    {
        $limit = max(1, min(52, $limit));
        return $this->db->query(
            "SELECT * FROM admin_weekly_reports WHERE webapp_id = ?
              ORDER BY report_week DESC LIMIT {$limit}", [$webappId]
        ) ?: [];
    }

    public function getByWeek(int $webappId, string $week): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM admin_weekly_reports WHERE webapp_id = ? AND report_week = ?", [$webappId, $week]
        );
    }

    public function markRead(int $id, int $webappId): void
    {
        $this->db->execute("UPDATE admin_weekly_reports SET is_read = 1 WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
    }

    public static function getWebAppsForReport(): array
    {
        return Database::getInstance()->query("SELECT id FROM webapps WHERE status = 'active'") ?: [];
    }
}
