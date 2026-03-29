<?php
/**
 * NightOptimizationService v1.0
 * KI-Optimierungen die ueber Nacht laufen:
 * - A/B Test Auswertung + automatisches Winner-Picking
 * - SEO-Optimizer fuer alle Landing Pages
 * - E-Mail-Betreffzeilen Optimierung
 * - Funnel Repair (fehlende CTAs, leere Seiten, broken Steps)
 * - Umsatz-Prognose
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class NightOptimizationService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * A/B Test Auswertung — deaktiviert Verlierer, skaliert Gewinner
     */
    public function evaluateAbTests(int $wid): array
    {
        $tests = $this->db->query(
            "SELECT st.id as split_id, st.step_id, st.status,
                    fs1.title as title_a, fs2.title as title_b,
                    COALESCE(s1.views,0) as views_a, COALESCE(s1.conversions,0) as conv_a,
                    COALESCE(s2.views,0) as views_b, COALESCE(s2.conversions,0) as conv_b
             FROM funnel_split_tests st
             JOIN funnel_steps fs ON fs.id = st.step_id
             JOIN funnels f ON f.id = fs.funnel_id
             LEFT JOIN funnel_step_stats s1 ON s1.step_id = st.step_id AND s1.variant = 'a'
             LEFT JOIN funnel_step_stats s2 ON s2.step_id = st.step_id AND s2.variant = 'b'
             WHERE f.webapp_id = ? AND st.status = 'running'
             AND COALESCE(s1.views,0) + COALESCE(s2.views,0) >= 50", [$wid]
        ) ?: [];

        $evaluated = 0;
        foreach ($tests as $t) {
            $rateA = $t->views_a > 0 ? $t->conv_a / $t->views_a : 0;
            $rateB = $t->views_b > 0 ? $t->conv_b / $t->views_b : 0;
            $totalViews = $t->views_a + $t->views_b;

            // Mindestens 100 Views + klarer Gewinner (>20% Differenz)
            if ($totalViews < 100) continue;
            $diff = abs($rateA - $rateB);
            $avg = ($rateA + $rateB) / 2;
            if ($avg > 0 && ($diff / $avg) < 0.2) continue; // Zu knapp

            $winner = $rateA >= $rateB ? 'a' : 'b';
            $this->db->execute("UPDATE funnel_split_tests SET winner = ?, status = 'decided' WHERE id = ?", [$winner, $t->split_id]);
            $evaluated++;
        }
        return ['evaluated' => $evaluated, 'total_tests' => count($tests)];
    }

    /**
     * SEO-Optimizer — Meta-Titel + Beschreibungen fuer alle LPs generieren
     */
    public function optimizeSeo(int $wid): array
    {
        $pages = $this->db->query(
            "SELECT id, title, headline FROM landing_pages
             WHERE webapp_id = ? AND (meta_title IS NULL OR meta_title = '' OR meta_description IS NULL OR meta_description = '')
             AND status = 'published' LIMIT 10", [$wid]
        ) ?: [];

        if (empty($pages)) return ['optimized' => 0];

        $optimized = 0;
        foreach ($pages as $p) {
            try {
                $r = $this->ai->chat(
                    "Erstelle SEO meta_title (max 60 Zeichen) und meta_description (max 155 Zeichen) fuer diese Landing Page. Antworte NUR als JSON: {\"meta_title\":\"...\",\"meta_description\":\"...\"}",
                    [['role' => 'user', 'content' => "Titel: {$p->title}\nHeadline: {$p->headline}"]],
                    '', $wid, 0.4, 200
                );
                $json = json_decode(preg_replace('/^```json?\s*|```$/m', '', trim($r['content'])), true);
                if ($json && !empty($json['meta_title'])) {
                    $this->db->execute("UPDATE landing_pages SET meta_title = ?, meta_description = ? WHERE id = ?",
                        [$json['meta_title'], $json['meta_description'] ?? '', $p->id]);
                    $optimized++;
                }
            } catch (\Throwable $e) {}
        }
        return ['optimized' => $optimized, '_credits' => $optimized];
    }

    /**
     * E-Mail-Betreffzeilen optimieren basierend auf Open-Rates
     */
    public function optimizeEmails(int $wid): array
    {
        $emails = $this->db->query(
            "SELECT es.id, es.subject, es.funnel_id,
                    COUNT(eq.id) as sent, SUM(IF(eq.opened_at IS NOT NULL,1,0)) as opened
             FROM funnel_email_sequences es
             LEFT JOIN funnel_email_queue eq ON eq.email_sequence_id = es.id
             JOIN funnels f ON f.id = es.funnel_id
             WHERE f.webapp_id = ? AND es.status = 'active'
             GROUP BY es.id HAVING sent >= 20 AND (opened/sent) < 0.15
             LIMIT 5", [$wid]
        ) ?: [];

        if (empty($emails)) return ['optimized' => 0];

        $optimized = 0;
        foreach ($emails as $em) {
            $openRate = $em->sent > 0 ? round(($em->opened / $em->sent) * 100) : 0;
            try {
                $r = $this->ai->chat(
                    "Diese E-Mail-Betreffzeile hat nur {$openRate}% Open-Rate. Schreibe 1 bessere Betreffzeile. Deutsch, max 50 Zeichen. NUR die Betreffzeile, kein anderer Text.",
                    [['role' => 'user', 'content' => "Aktuelle Betreffzeile: \"{$em->subject}\""]],
                    '', $wid, 0.8, 100
                );
                $newSubject = trim($r['content'], " \t\n\r\"'");
                if (mb_strlen($newSubject) > 5 && mb_strlen($newSubject) < 80) {
                    $this->db->execute("UPDATE funnel_email_sequences SET subject = ? WHERE id = ?", [$newSubject, $em->id]);
                    $optimized++;
                }
            } catch (\Throwable $e) {}
        }
        return ['optimized' => $optimized, '_credits' => $optimized];
    }

    /**
     * Funnel Repair — findet und fixt Probleme automatisch
     */
    public function repairFunnels(int $wid): array
    {
        $fixed = 0;

        // 1. Steps ohne Landing Page die eine brauchen
        $orphanSteps = $this->db->query(
            "SELECT fs.id, fs.title, fs.step_type, fs.funnel_id FROM funnel_steps fs
             JOIN funnels f ON f.id = fs.funnel_id
             WHERE f.webapp_id = ? AND fs.linked_page_id IS NULL
             AND fs.step_type IN ('optin','salespage','vsl','thankyou','upsell','downsell')
             AND fs.status = 'active' LIMIT 10", [$wid]
        ) ?: [];

        foreach ($orphanSteps as $s) {
            // Leere Platzhalter-Seite erstellen
            $pageId = $this->db->insert(
                "INSERT INTO landing_pages (webapp_id, title, headline, status, funnel_id, funnel_step_id, created_at) VALUES (?, ?, ?, 'draft', ?, ?, NOW())",
                [$wid, $s->title, $s->title, $s->funnel_id, $s->id]
            );
            $this->db->execute("UPDATE funnel_steps SET linked_page_id = ? WHERE id = ?", [$pageId, $s->id]);
            $fixed++;
        }

        // 2. Leere Push-Texte auf Steps die Push haben sollten
        $emptyPush = $this->db->query(
            "SELECT fs.id, fs.title FROM funnel_steps fs
             JOIN funnels f ON f.id = fs.funnel_id
             WHERE f.webapp_id = ? AND fs.step_type IN ('push','optin')
             AND (fs.push_title IS NULL OR fs.push_title = '')
             AND fs.status = 'active' LIMIT 5", [$wid]
        ) ?: [];

        foreach ($emptyPush as $s) {
            $this->db->execute(
                "UPDATE funnel_steps SET push_title = ?, push_body = ? WHERE id = ?",
                ["Nicht verpassen!", "Hey! Schau dir jetzt \"{$s->title}\" an.", $s->id]
            );
            $fixed++;
        }

        // 3. Funnels ohne Connections (broken)
        $disconnected = $this->db->query(
            "SELECT fs.id, fs.funnel_id, fs.step_order FROM funnel_steps fs
             JOIN funnels f ON f.id = fs.funnel_id
             LEFT JOIN funnel_connections fc ON fc.from_step_id = fs.id OR fc.to_step_id = fs.id
             WHERE f.webapp_id = ? AND fc.id IS NULL
             AND fs.step_type NOT IN ('split_test')
             AND fs.status = 'active'
             AND (SELECT COUNT(*) FROM funnel_steps fs2 WHERE fs2.funnel_id = fs.funnel_id) > 1
             LIMIT 10", [$wid]
        ) ?: [];

        // Auto-connect nach step_order
        foreach ($disconnected as $s) {
            $prev = $this->db->queryOne(
                "SELECT id FROM funnel_steps WHERE funnel_id = ? AND step_order < ? AND status = 'active' ORDER BY step_order DESC LIMIT 1",
                [$s->funnel_id, $s->step_order]
            );
            if ($prev) {
                $exists = $this->db->queryOne("SELECT id FROM funnel_connections WHERE funnel_id = ? AND from_step_id = ? AND to_step_id = ?", [$s->funnel_id, $prev->id, $s->id]);
                if (!$exists) {
                    $this->db->insert("INSERT INTO funnel_connections (funnel_id, from_step_id, to_step_id, condition_type) VALUES (?, ?, ?, 'default')", [$s->funnel_id, $prev->id, $s->id]);
                    $fixed++;
                }
            }
        }

        return ['fixed' => $fixed, '_credits' => 0];
    }

    /**
     * Umsatz-Prognose (30 Tage)
     */
    public function revenueForecast(int $wid): array
    {
        $weekly = $this->db->queryOne("SELECT COALESCE(SUM(ABS(amount)),0) as t FROM credit_transactions WHERE webapp_id = ? AND type IN ('usage','debit') AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        $bal = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        $members = $this->db->queryOne("SELECT COUNT(*) as c FROM users WHERE webapp_id = ? AND role = 'member' AND active = 1", [$wid]);
        $newMembers = $this->db->queryOne("SELECT COUNT(*) as c FROM users WHERE webapp_id = ? AND role = 'member' AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);

        $ws = max(1, (int)($weekly->t ?? 1));
        $b = (int)($bal->balance ?? 0);
        $daysLeft = $ws > 0 ? round(($b / $ws) * 7) : 999;
        $rev30d = round($ws * 4.3 * 0.09, 2); // Credits × 4.3 Wochen × €0.09

        return [
            'summary' => "Prognose: {$rev30d} EUR Umsatz/30d, Credits reichen ~{$daysLeft} Tage",
            'balance' => $b, 'weekly_spend' => $ws, 'days_remaining' => $daysLeft,
            'revenue_30d' => $rev30d, 'members' => (int)($members->c ?? 0),
            'new_members_7d' => (int)($newMembers->c ?? 0), '_credits' => 0
        ];
    }
}
