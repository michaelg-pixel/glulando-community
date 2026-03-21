<?php
/**
 * glulando.de — Autopilot Service v1.0
 * Admin uebergibt: "Kuemmere dich um alles."
 * Bubble managed autonom mit Budget-Limit + taeglichem Report.
 *
 * Was Autopilot kann:
 *   - Feed-Posts erstellen (aus RAG, im Coach-Stil)
 *   - Member-Fragen beantworten (via Bubble)
 *   - Push senden (Nudges, Streak, Inaktivitaet)
 *   - Feed-Reactions (Kommentare als Coach)
 *   - Neue Members begrüssen
 *   - Buddy-Matching
 *   - Produkt-Empfehlungen
 *
 * Was Autopilot NIE macht:
 *   - Preise aendern
 *   - Kurse/Produkte loeschen oder veroeffentlichen
 *   - Broadcasts an alle Members
 *   - Members sperren/loeschen
 *   - Geld-Transaktionen ausloesen
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AutopilotService
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
    }

    /** Config laden */
    public function getConfig(int $wid): ?object
    {
        return $this->db->queryOne("SELECT * FROM autopilot_config WHERE webapp_id = ?", [$wid]);
    }

    /** Config erstellen/updaten */
    public function saveConfig(int $wid, array $data): void
    {
        $existing = $this->getConfig($wid);
        $allowed = ['enabled','feed_posts_enabled','feed_posts_per_week','daily_nuggets_enabled','quiz_enabled','answer_questions','feed_reactions_enabled','feed_reactions_max_day','welcome_new_members','buddy_matching','inactivity_push','churn_intervention','product_recommendations','max_credits_day','max_credits_week','daily_report_enabled','daily_report_via','weekly_report_enabled'];

        if ($existing) {
            $sets = []; $vals = [];
            foreach ($data as $k => $v) {
                if (in_array($k, $allowed)) { $sets[] = "{$k} = ?"; $vals[] = $v; }
            }
            if (!empty($sets)) {
                $vals[] = $wid;
                $this->db->execute("UPDATE autopilot_config SET " . implode(', ', $sets) . " WHERE webapp_id = ?", $vals);
            }
        } else {
            $this->db->insert("INSERT INTO autopilot_config (webapp_id) VALUES (?)", [$wid]);
            if (!empty($data)) $this->saveConfig($wid, $data); // Recurse to update
        }
    }

    /** Budget pruefen: Credits heute noch verfuegbar? */
    public function budgetAvailable(int $wid, int $needed = 1): bool
    {
        $config = $this->getConfig($wid);
        if (!$config || !$config->enabled) return false;

        $todayUsed = $this->db->queryOne(
            "SELECT COALESCE(SUM(credits_used), 0) as used FROM autopilot_log WHERE webapp_id = ? AND DATE(created_at) = CURDATE()",
            [$wid]
        );
        $weekUsed = $this->db->queryOne(
            "SELECT COALESCE(SUM(credits_used), 0) as used FROM autopilot_log WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$wid]
        );

        $dayOk = ((int)($todayUsed->used ?? 0) + $needed) <= (int)$config->max_credits_day;
        $weekOk = ((int)($weekUsed->used ?? 0) + $needed) <= (int)$config->max_credits_week;

        return $dayOk && $weekOk;
    }

    /** Aktion loggen */
    public function logAction(int $wid, string $type, ?int $userId, string $desc, int $credits = 0): void
    {
        $this->db->insert(
            "INSERT INTO autopilot_log (webapp_id, action_type, target_user_id, description, credits_used) VALUES (?, ?, ?, ?, ?)",
            [$wid, $type, $userId, mb_substr($desc, 0, 500), $credits]
        );
    }

    /**
     * Cron: Autopilot-Feed-Post erstellen (aus RAG).
     * Max X pro Woche laut Config.
     */
    public function createFeedPost(int $wid, string $coachName): ?int
    {
        $config = $this->getConfig($wid);
        if (!$config || !$config->enabled || !$config->feed_posts_enabled) return null;

        // Wochenlimit pruefen
        $weekPosts = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM autopilot_log WHERE webapp_id = ? AND action_type = 'feed_post' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$wid]
        );
        if ((int)($weekPosts->cnt ?? 0) >= (int)$config->feed_posts_per_week) return null;

        if (!$this->budgetAvailable($wid, 2)) return null;

        // RAG-Chunks fuer Inspiration
        $chunks = $this->db->query(
            "SELECT kc.chunk_text, ks.title FROM knowledge_chunks kc JOIN knowledge_sources ks ON ks.id = kc.source_id WHERE kc.webapp_id = ? AND ks.status = 'active' ORDER BY RAND() LIMIT 3",
            [$wid]
        );
        if (empty($chunks)) return null;

        $chunkText = implode("\n\n", array_map(fn($c) => $c->chunk_text, $chunks));
        $prompt = "Du bist {$coachName}. Erstelle einen kurzen, wertvollen Community-Post (max 150 Woerter) basierend auf diesem Wissen. Der Post soll einen konkreten Tipp oder eine Erkenntnis teilen. Im du/dein Stil. Kein Titel, nur den Post-Text. Am Ende eine Frage an die Community.\n\nWISSEN:\n" . mb_substr($chunkText, 0, 2000);

        try {
            $model = $this->ai->resolveModel($wid, 'coaching');
            $result = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Erstelle den Post.']], $model, $wid, 0.8, 400);
            $text = trim($result['content'] ?? '');
            if (empty($text) || mb_strlen($text) < 30) return null;

            $adminId = $this->getAdminId($wid);
            if (!$adminId) return null;

            $postId = $this->db->insert(
                "INSERT INTO posts (webapp_id, user_id, content, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, 0, 0, 0, NOW())",
                [$wid, $adminId, $text]
            );

            $this->deductCredits($wid, 2, 'Autopilot Feed-Post');
            $this->logAction($wid, 'feed_post', null, mb_substr($text, 0, 100), 2);

            return $postId;
        } catch (\Exception $e) {
            error_log("Autopilot FeedPost Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Taeaglicher Report: Was hat der Autopilot heute gemacht?
     */
    public function generateDailyReport(int $wid, string $coachName): ?array
    {
        $config = $this->getConfig($wid);
        if (!$config || !$config->enabled || !$config->daily_report_enabled) return null;

        $actions = $this->db->query(
            "SELECT action_type, COUNT(*) as cnt, SUM(credits_used) as credits FROM autopilot_log WHERE webapp_id = ? AND DATE(created_at) = CURDATE() GROUP BY action_type",
            [$wid]
        );

        if (empty($actions)) return null;

        $totalCredits = 0;
        $lines = [];
        $labels = [
            'feed_post' => 'Posts erstellt',
            'question_answered' => 'Fragen beantwortet',
            'push_sent' => 'Push gesendet',
            'product_recommendation' => 'Produkt-Empfehlungen',
            'feed_reaction' => 'Feed-Reaktionen',
            'welcome' => 'Neue Members begruesst',
            'buddy_match' => 'Buddy-Matches',
            'churn_intervention' => 'Churn-Interventionen',
            'nudge' => 'Nudges',
        ];

        foreach ($actions as $a) {
            $label = $labels[$a->action_type] ?? $a->action_type;
            $lines[] = "{$a->cnt} {$label}";
            $totalCredits += (int)$a->credits;
        }

        $title = "Autopilot-Report von {$coachName}";
        $body = "Heute: " . implode(', ', $lines) . ". {$totalCredits} Credits verbraucht.";

        return ['title' => $title, 'body' => $body, 'credits_used' => $totalCredits, 'actions' => $actions];
    }

    /** Admin-ID der WebApp */
    private function getAdminId(int $wid): ?int
    {
        $admin = $this->db->queryOne(
            "SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 1",
            [$wid]
        );
        return $admin ? (int)$admin->id : null;
    }

    private function deductCredits(int $wid, int $cost, string $reason): void
    {
        try { $this->credits->deductWebapp($wid, 'autopilot', $reason); }
        catch (\Exception $e) {}
    }
}
