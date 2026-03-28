<?php
/**
 * glulando.de — Platform Summary Service v1.2
 * v1.2: + Content-Performance Block (Kurse, Webinare, VSLs, Funnels)
 * v1.1: KEINE einzelnen Member-Namen mehr — nur aggregierte Zahlen.
 * v1.0: Initial
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PlatformSummaryService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getSummary(int $wid, int $tenantId): string
    {
        $blocks = [];
        $blocks[] = "=== PLATTFORM-ANALYSE (Live-Daten) ===";
        $blocks[] = "WICHTIG: Nenne bei Member-Analysen KEINE einzelnen Namen. Nutze nur aggregierte Zahlen (z.B. '12 Members sind seit 14+ Tagen inaktiv'). Gib konkrete Handlungsempfehlungen mit Zahlen. Die Plattform kuemmert sich im Hintergrund bereits mit Push-Nachrichten um Reaktivierung.";

        $blocks[] = $this->members($wid, $tenantId);
        $blocks[] = $this->courses($wid);
        $blocks[] = $this->webinars($wid);
        $blocks[] = $this->funnels($wid);
        $blocks[] = $this->landingPages($wid);
        $blocks[] = $this->vsls($wid);
        $blocks[] = $this->community($wid);
        $blocks[] = $this->credits($wid);
        $blocks[] = $this->spaces($wid);
        $blocks[] = $this->quizzes($wid);
        $blocks[] = $this->support($wid);
        $blocks[] = $this->creditUsage($wid);
        $blocks[] = $this->contentPerformance($wid);

        $blocks[] = "Nutze diese Daten fuer konkrete, datengetriebene Empfehlungen. Nenne echte Zahlen, keine Namen.";

        return implode("\n", array_filter($blocks));
    }

    private function members(int $wid, int $tid): string
    {
        try {
            $m = $this->db->queryOne(
                "SELECT COUNT(*) as total,
                 SUM(CASE WHEN created_at >= CURDATE() THEN 1 ELSE 0 END) as today,
                 SUM(CASE WHEN created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as week,
                 SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 ELSE 0 END) as active24h,
                 SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active7,
                 SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND last_login_at < DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 ELSE 0 END) as active7_not24,
                 SUM(CASE WHEN (last_login_at < DATE_SUB(NOW(), INTERVAL 7 DAY) AND last_login_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)) THEN 1 ELSE 0 END) as cooling7_14,
                 SUM(CASE WHEN last_login_at < DATE_SUB(NOW(), INTERVAL 14 DAY) OR last_login_at IS NULL THEN 1 ELSE 0 END) as inactive14,
                 SUM(CASE WHEN last_login_at < DATE_SUB(NOW(), INTERVAL 30 DAY) OR last_login_at IS NULL THEN 1 ELSE 0 END) as inactive30
                 FROM users WHERE tenant_id = ? AND role IN ('member','free')", [$tid]
            );

            $total = (int)($m->total ?? 0);
            $active7 = (int)($m->active7 ?? 0);
            $activeRate = $total > 0 ? round($active7 / $total * 100) : 0;

            $l = "[MEMBERS] Gesamt: {$total}"
                . " | Neu heute: " . (int)($m->today ?? 0)
                . " | Neu 7d: " . (int)($m->week ?? 0)
                . "\nAktivitaet: Aktiv 24h: " . (int)($m->active24h ?? 0)
                . " | Aktiv 7d: {$active7} ({$activeRate}%)"
                . " | Abkuehlend 7-14d: " . (int)($m->cooling7_14 ?? 0)
                . " | Inaktiv 14d+: " . (int)($m->inactive14 ?? 0)
                . " | Inaktiv 30d+: " . (int)($m->inactive30 ?? 0);

            return $l;
        } catch (\Throwable $e) { return ''; }
    }

    private function courses(int $wid): string
    {
        try {
            $courses = $this->db->query(
                "SELECT c.id, c.title, c.access_level, c.price, c.created_at,
                 (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) as enrollments,
                 (SELECT ROUND(AVG(cp.progress_percent),0) FROM course_progress cp WHERE cp.course_id = c.id) as avg_progress,
                 (SELECT COUNT(*) FROM course_progress cp WHERE cp.course_id = c.id AND cp.completed = 1) as completions,
                 (SELECT COUNT(*) FROM course_modules cm WHERE cm.course_id = c.id) as modules
                 FROM courses c WHERE c.webapp_id = ? ORDER BY enrollments DESC LIMIT 10", [$wid]
            );
            if (empty($courses)) return "[KURSE] Keine Kurse vorhanden.";

            $lines = ["[KURSE] " . count($courses) . " Kurse:"];
            foreach ($courses as $c) {
                $rate = (int)$c->enrollments > 0
                    ? round((int)$c->completions / (int)$c->enrollments * 100) . '%'
                    : '-';
                $lines[] = "- " . $c->title .
                    ": " . (int)$c->enrollments . " Teilnehmer" .
                    ", " . (int)$c->modules . " Module" .
                    ", Fortschritt: " . ((int)($c->avg_progress ?? 0)) . "%" .
                    ", Abschlussrate: " . $rate .
                    ", Preis: " . ($c->price > 0 ? $c->price . ' EUR' : 'kostenlos') .
                    " (" . $c->access_level . ")";
            }
            return implode("\n", $lines);
        } catch (\Throwable $e) { return ''; }
    }

    private function webinars(int $wid): string
    {
        try {
            $w = $this->db->query(
                "SELECT title, status, created_at FROM webinars
                 WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 5", [$wid]
            );
            if (empty($w)) return "[WEBINARE] Keine Webinare.";
            $lines = ["[WEBINARE] " . count($w) . " Webinare:"];
            foreach ($w as $r) {
                $lines[] = "- " . $r->title . " (Status: " . ($r->status ?? 'draft') . ")";
            }
            return implode("\n", $lines);
        } catch (\Throwable $e) { return ''; }
    }

    private function funnels(int $wid): string
    {
        try {
            $f = $this->db->query(
                "SELECT f.id, f.title, f.status, f.created_at,
                 (SELECT COUNT(*) FROM funnel_steps fs WHERE fs.funnel_id = f.id) as steps
                 FROM funnels f WHERE f.webapp_id = ? ORDER BY f.created_at DESC LIMIT 5", [$wid]
            );
            if (empty($f)) return "[FUNNELS] Keine Funnels.";
            $lines = ["[FUNNELS] " . count($f) . " Funnels:"];
            foreach ($f as $r) {
                $lines[] = "- " . $r->title . ": " . (int)$r->steps . " Steps (" . ($r->status ?? 'draft') . ")";
            }
            return implode("\n", $lines);
        } catch (\Throwable $e) { return ''; }
    }

    private function landingPages(int $wid): string
    {
        try {
            $lp = $this->db->query(
                "SELECT title, status, created_at FROM landing_pages
                 WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 5", [$wid]
            );
            if (empty($lp)) return "[LANDING PAGES] Keine Landing Pages.";
            $lines = ["[LANDING PAGES] " . count($lp) . " Seiten:"];
            foreach ($lp as $r) {
                $lines[] = "- " . ($r->title ?: 'Ohne Titel') . " (" . ($r->status ?? 'draft') . ")";
            }
            return implode("\n", $lines);
        } catch (\Throwable $e) { return ''; }
    }

    private function vsls(int $wid): string
    {
        try {
            $v = $this->db->query(
                "SELECT title, status FROM vsls WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 5", [$wid]
            );
            if (empty($v)) return "[VSLs] Keine VSLs.";
            return "[VSLs] " . count($v) . ": " . implode(', ', array_map(fn($r) => $r->title, $v));
        } catch (\Throwable $e) { return ''; }
    }

    private function community(int $wid): string
    {
        try {
            $p = $this->db->queryOne(
                "SELECT COUNT(*) as total,
                 SUM(CASE WHEN created_at >= CURDATE() THEN 1 ELSE 0 END) as today,
                 SUM(CASE WHEN created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as week7
                 FROM posts WHERE webapp_id = ?", [$wid]
            );
            $c = $this->db->queryOne(
                "SELECT COUNT(*) as total,
                 SUM(CASE WHEN c.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as week7
                 FROM comments c JOIN posts p ON p.id = c.post_id WHERE p.webapp_id = ?", [$wid]
            );
            return "[COMMUNITY] Posts: " . (int)($p->total ?? 0) .
                " (heute: " . (int)($p->today ?? 0) . ", 7d: " . (int)($p->week7 ?? 0) . ")" .
                " | Kommentare: " . (int)($c->total ?? 0) . " (7d: " . (int)($c->week7 ?? 0) . ")";
        } catch (\Throwable $e) { return ''; }
    }

    private function credits(int $wid): string
    {
        try {
            $bal = $this->db->queryOne(
                "SELECT balance, total_used FROM webapp_credits WHERE webapp_id = ?", [$wid]
            );
            $spent7d = $this->db->queryOne(
                "SELECT COALESCE(SUM(ABS(amount)),0) as spent
                 FROM credit_transactions
                 WHERE webapp_id = ? AND type = 'usage'
                 AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]
            );
            return "[CREDITS] Guthaben: " . (int)($bal->balance ?? 0) .
                " | Gesamt verbraucht: " . (int)($bal->total_used ?? 0) .
                " | Letzten 7 Tage: " . (int)($spent7d->spent ?? 0) . " verbraucht";
        } catch (\Throwable $e) { return ''; }
    }

    private function spaces(int $wid): string
    {
        try {
            $s = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM community_spaces WHERE webapp_id = ?", [$wid]
            );
            return "[SPACES] " . (int)($s->cnt ?? 0) . " Spaces";
        } catch (\Throwable $e) { return ''; }
    }

    private function quizzes(int $wid): string
    {
        try {
            $q = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM quizzes WHERE webapp_id = ?", [$wid]
            );
            return "[QUIZZES] " . (int)($q->cnt ?? 0) . " Quizze";
        } catch (\Throwable $e) { return ''; }
    }

    private function support(int $wid): string
    {
        try {
            $t = $this->db->queryOne(
                "SELECT COUNT(*) as total,
                 SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open_cnt
                 FROM support_tickets WHERE webapp_id = ?", [$wid]
            );
            return "[SUPPORT] Tickets: " . (int)($t->total ?? 0) .
                " | Offen: " . (int)($t->open_cnt ?? 0);
        } catch (\Throwable $e) { return ''; }
    }

    private function creditUsage(int $wid): string
    {
        try {
            $top = $this->db->query(
                "SELECT feature_key, SUM(ABS(amount)) as spent, COUNT(*) as cnt
                 FROM credit_transactions
                 WHERE webapp_id = ? AND type = 'usage'
                 AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                 GROUP BY feature_key ORDER BY spent DESC LIMIT 5", [$wid]
            );
            if (empty($top)) return '';
            $lines = ["[TOP FEATURES 30d]"];
            foreach ($top as $r) {
                $lines[] = "- " . ($r->feature_key ?: 'unknown') .
                    ": " . (int)$r->spent . " Credits (" . (int)$r->cnt . "x)";
            }
            return implode("\n", $lines);
        } catch (\Throwable $e) { return ''; }
    }

    /**
     * v1.2: Content-Performance — zeigt der Bubble echte Metriken.
     */
    private function contentPerformance(int $wid): string
    {
        try {
            return ContentPerformanceAgentContext::forAgent($wid, 'coach');
        } catch (\Throwable $e) {
            return '';
        }
    }
}
