<?php
/**
 * glulando.de — Weekly Report Service v1.1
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
        $existing = $this->db->queryOne("SELECT id FROM admin_weekly_reports WHERE webapp_id = ? AND report_week = ?", [$webappId, $weekStart]);
        if ($existing) return null;
        $admin = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.id = ? WHERE u.id = w.user_id", [$webappId]);
        if (!$admin) return null;
        $data = $this->aggregateData($webappId, $weekStart);
        $summary = $this->generateSummary($webappId, $data);
        return $this->db->insert("INSERT INTO admin_weekly_reports (webapp_id, admin_user_id, report_week, report_data, summary_text, created_at) VALUES (?, ?, ?, ?, ?, NOW())", [$webappId, $admin->id, $weekStart, json_encode($data, JSON_UNESCAPED_UNICODE), $summary]);
    }

    private function aggregateData(int $wid, string $weekStart): array
    {
        $weekEnd = date('Y-m-d', strtotime($weekStart . ' +7 days'));
        $prevWeekStart = date('Y-m-d', strtotime($weekStart . ' -7 days'));

        $data = [
            'period'    => "{$weekStart} bis {$weekEnd}",
            'members'   => $this->getMemberStats($wid, $weekStart, $weekEnd),
            'engagement' => $this->getEngagementStats($wid, $weekStart, $weekEnd, $prevWeekStart),
            'courses'   => $this->getCourseStats($wid, $weekStart, $weekEnd),
            'community' => $this->getCommunityStats($wid, $weekStart, $weekEnd),
            'credits'   => $this->getCreditStats($wid, $weekStart, $weekEnd),
        ];

        // v1.1: AutoPost Engagement-Analyse
        try {
            $data['autopost_analytics'] = CommunityAutoPostController::analyzeEngagement($wid);
        } catch (\Throwable $e) {
            $data['autopost_analytics'] = null;
        }

        return $data;
    }

    private function getMemberStats(int $wid, string $start, string $end): array
    {
        $new = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users WHERE webapp_id = ? AND created_at BETWEEN ? AND ?", [$wid, $start, $end]);
        $active = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users WHERE webapp_id = ? AND last_login_at BETWEEN ? AND ?", [$wid, $start, $end]);
        $inactive = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users WHERE webapp_id = ? AND (last_login_at IS NULL OR last_login_at < DATE_SUB(?, INTERVAL 7 DAY)) AND role = 'member'", [$wid, $start]);
        $total = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users WHERE webapp_id = ? AND role = 'member'", [$wid]);
        return ['new'=>(int)$new->cnt, 'active'=>(int)$active->cnt, 'inactive_7d'=>(int)$inactive->cnt, 'total'=>(int)$total->cnt];
    }

    private function getEngagementStats(int $wid, string $start, string $end, string $prevStart): array
    {
        $sessions = $this->db->queryOne("SELECT COUNT(*) as cnt FROM sessions WHERE webapp_id = ? AND created_at BETWEEN ? AND ?", [$wid, $start, $end]);
        $prevSessions = $this->db->queryOne("SELECT COUNT(*) as cnt FROM sessions WHERE webapp_id = ? AND created_at BETWEEN ? AND ?", [$wid, $prevStart, $start]);
        $prev = max(1, (int)$prevSessions->cnt); $curr = (int)$sessions->cnt;
        $change = round(($curr - $prev) / $prev * 100);
        return ['total_sessions'=>$curr, 'vs_last_week'=>($change>=0?'+':'').$change.'%'];
    }

    private function getCourseStats(int $wid, string $start, string $end): array
    {
        $completions = $this->db->queryOne("SELECT COUNT(*) as cnt FROM course_progress WHERE webapp_id = ? AND status = 'completed' AND updated_at BETWEEN ? AND ?", [$wid, $start, $end]);
        return ['completions'=>(int)($completions->cnt ?? 0)];
    }

    private function getCommunityStats(int $wid, string $start, string $end): array
    {
        $posts = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE webapp_id = ? AND created_at BETWEEN ? AND ?", [$wid, $start, $end]);
        $comments = $this->db->queryOne("SELECT COUNT(*) as cnt FROM comments WHERE webapp_id = ? AND created_at BETWEEN ? AND ?", [$wid, $start, $end]);
        return ['new_posts'=>(int)$posts->cnt, 'comments'=>(int)$comments->cnt];
    }

    private function getCreditStats(int $wid, string $start, string $end): array
    {
        $used = $this->db->queryOne("SELECT COALESCE(SUM(ABS(amount)), 0) as total FROM credit_transactions WHERE webapp_id = ? AND type = 'usage' AND created_at BETWEEN ? AND ?", [$wid, $start, $end]);
        $balance = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        return ['credits_used'=>(int)$used->total, 'credits_remaining'=>(int)($balance->balance ?? 0)];
    }

    private function generateSummary(int $wid, array $data): string
    {
        $m = $data['members']; $e = $data['engagement']; $c = $data['community'];
        $lines = [];
        $lines[] = "Wochenueberblick ({$data['period']}):";
        $lines[] = "{$m['new']} neue Members, {$m['active']} aktiv, {$m['inactive_7d']} inaktiv (7+ Tage).";
        $lines[] = "Engagement: {$e['total_sessions']} Sessions ({$e['vs_last_week']} vs. Vorwoche).";
        $lines[] = "Community: {$c['new_posts']} Posts, {$c['comments']} Kommentare.";
        $lines[] = "Credits: {$data['credits']['credits_used']} verbraucht, {$data['credits']['credits_remaining']} verbleibend.";
        if ($m['inactive_7d'] > 0) $lines[] = "Empfehlung: {$m['inactive_7d']} inaktive Members reaktivieren.";

        // v1.1: AutoPost-Analyse im Bericht
        $ap = $data['autopost_analytics'] ?? null;
        if ($ap && $ap['total'] > 0) {
            $lines[] = "";
            $lines[] = "--- Community AutoPost Analyse ---";
            $lines[] = "Analysierte Posts: {$ap['total']}";
            $lines[] = "Durchschnitt: {$ap['avg_reactions']} Reaktionen, {$ap['avg_comments']} Kommentare/Post";
            $lines[] = "Trend: {$ap['trend']}";
            if (!empty($ap['top_posts'])) {
                $lines[] = "Top-Post: \"{$ap['top_posts'][0]['content']}\" ({$ap['top_posts'][0]['reactions']}R, {$ap['top_posts'][0]['comments']}K)";
            }
            if (!empty($ap['recommendations'])) {
                foreach ($ap['recommendations'] as $rec) $lines[] = "* {$rec}";
            }
        }

        return implode("\n", $lines);
    }

    public function getReports(int $webappId, int $limit = 12): array
    {
        return $this->db->query("SELECT * FROM admin_weekly_reports WHERE webapp_id = ? ORDER BY report_week DESC LIMIT ?", [$webappId, $limit]);
    }

    public function getByWeek(int $webappId, string $week): ?object
    {
        return $this->db->queryOne("SELECT * FROM admin_weekly_reports WHERE webapp_id = ? AND report_week = ?", [$webappId, $week]);
    }

    public function markRead(int $id, int $webappId): void
    {
        $this->db->execute("UPDATE admin_weekly_reports SET is_read = 1 WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
    }

    public static function getWebAppsForReport(): array
    {
        return Database::getInstance()->query("SELECT id FROM webapps WHERE status = 'active'");
    }
}
