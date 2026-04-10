<?php
/**
 * glulando.de — FakeMemberExpertReplyService v2.2
 * v2.2: Credit-Check + Daily-Limit + Member-Throttle. Jede Antwort kostet Credits.
 * v2.1: DB trigger_keywords support
 * v2.0: Specialty-based expert routing, analysis/strategy modes
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberExpertReplyService
{
    private Database $db;

    private const SPECIALTY_KEYWORDS = [
        'seo'        => ['seo','google','ranking','keyword','backlink','serp','indexier','organic','search console','sitemap'],
        'copywriting'=> ['text','headline','hook','copy','landing page','cta','conversion text','ueberschrift','verkaufstext','werbetexte'],
        'ads'        => ['facebook ads','meta ads','google ads','tiktok ads','werbung','anzeige','ad spend','roas','cpc','cpm','kampagne','targeting'],
        'analytics'  => ['analytics','tracking','daten','metrik','kpi','conversion rate','bounce','dashboard','report','auswertung','statistik','pixel'],
        'finance'    => ['budget','umsatz','gewinn','marge','kosten','roi','cashflow','steuer','buchhaltung','pricing','preis','revenue','profit'],
        'mindset'    => ['motivation','mindset','angst','zweifel','blockade','prokrastin','burnout','fokus','disziplin','selbstzweifel','imposter'],
        'tech'       => ['code','api','server','hosting','website','wordpress','html','css','javascript','plugin','integration','automat','tool','software'],
        'design'     => ['design','logo','farbe','brand','canva','figma','layout','visuell','grafik','thumbnail','aesthetic','ui','ux'],
        'sales'      => ['verkauf','sales','closing','einwand','kunde','akquise','kaltakquise','pitch','angebot','funnel','lead','prospect'],
        'strategy'   => ['strategie','plan','roadmap','skalier','wachstum','positionier','nische','markt','wettbewerb','business model','zielgruppe'],
        'content'    => ['content','video','youtube','instagram','tiktok','reel','post','social media','reichweite','algorithmus','viral','podcast'],
        'email'      => ['email','newsletter','betreffzeile','oeffnungsrate','autoresponder','sequenz','liste','subscriber','opt-in','lead magnet'],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function handleExpertReplies(int $wid): int
    {
        // v2.2: Load config with cost limits
        $cfg = $this->db->queryOne(
            "SELECT expert_replies_max_per_day, expert_reply_credit_cost, expert_replies_max_per_member_day
             FROM community_ai_config WHERE webapp_id = ?", [$wid]
        );
        $maxPerDay = (int)($cfg->expert_replies_max_per_day ?? 10);
        $creditCost = (int)($cfg->expert_reply_credit_cost ?? 1);
        $maxPerMemberDay = (int)($cfg->expert_replies_max_per_member_day ?? 3);

        // v2.2: Check daily webapp limit
        $todayCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM fake_member_activities
             WHERE webapp_id = ? AND activity_type IN ('comment','expert_analysis','strategy')
             AND fake_member_id IN (SELECT id FROM fake_community_members WHERE webapp_id = ? AND specialty IS NOT NULL)
             AND DATE(created_at) = CURDATE()", [$wid, $wid]
        );
        if ((int)($todayCount->cnt ?? 0) >= $maxPerDay) return 0;
        $remaining = $maxPerDay - (int)($todayCount->cnt ?? 0);

        // v2.2: Check credit balance
        if ($creditCost > 0) {
            $balance = $this->db->queryOne(
                "SELECT credit_balance FROM webapps WHERE id = ?", [$wid]
            );
            if ((int)($balance->credit_balance ?? 0) < $creditCost) {
                error_log("[ExpertAgent] wid={$wid} — nicht genug Credits ({$balance->credit_balance ?? 0})");
                return 0;
            }
        }

        $agents = $this->db->query(
            "SELECT id, display_name, avatar_url, bio, interests, persona_type, writing_style,
                    specialty, expertise_prompt, trigger_keywords, can_analyze, can_strategize,
                    agent_role, max_response_chars, last_activity_at, country, language
             FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1 AND specialty IS NOT NULL", [$wid]
        );
        if (empty($agents)) return 0;

        foreach ($agents as &$a) {
            $a->_trigger_kw = !empty($a->trigger_keywords) ? json_decode($a->trigger_keywords, true) : [];
        }
        unset($a);

        $questions = $this->db->query(
            "SELECT c.id, c.post_id, c.content, c.user_id, c.fake_member_id as asker_fm_id,
                    COALESCE(c.display_name_override, u.name) as asker_name
             FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id
             WHERE p.webapp_id = ? AND c.created_at >= DATE_SUB(NOW(), INTERVAL 12 HOUR)
               AND c.created_at <= DATE_SUB(NOW(), INTERVAL 3 MINUTE)
               AND c.fake_member_id IS NULL AND c.is_ai_reply = 0
               AND (c.content LIKE '%?%'
                    OR c.content REGEXP '(hilfe|tipp|empfehl|wie |welche |was |kennt|strategy|strategi|analy|check|schau|bewert|meinung|feedback|help|how|what|which|review|suggest|recommend|advise)')
             ORDER BY c.created_at DESC LIMIT 10", [$wid]
        );

        $postQuestions = $this->db->query(
            "SELECT p.id as post_id, 0 as id, p.content, p.user_id, p.fake_member_id as asker_fm_id,
                    COALESCE(p.display_name_override, u.name) as asker_name
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ? AND p.created_at >= DATE_SUB(NOW(), INTERVAL 12 HOUR)
               AND p.created_at <= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
               AND p.fake_member_id IS NULL AND p.comments_count = 0
               AND (p.content LIKE '%?%'
                    OR p.content REGEXP '(hilfe|tipp|empfehl|wie |strategi|analy|feedback|help|how|strategy|suggest|review)')
             ORDER BY p.created_at DESC LIMIT 5", [$wid]
        );

        $allQuestions = array_merge($questions, $postQuestions);
        if (empty($allQuestions)) return 0;

        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;
        $replied = 0;

        foreach ($allQuestions as $q) {
            if ($replied >= $remaining) break;

            // v2.2: Per-member daily throttle
            $memberUserId = (int)$q->user_id;
            if ($maxPerMemberDay > 0) {
                $memberToday = $this->db->queryOne(
                    "SELECT COUNT(*) as cnt FROM comments c
                     WHERE c.fake_member_id IS NOT NULL AND DATE(c.created_at) = CURDATE()
                     AND c.post_id IN (SELECT id FROM posts WHERE user_id = ? AND webapp_id = ?
                       UNION SELECT post_id FROM comments WHERE user_id = ? AND webapp_id = (SELECT w.id FROM webapps w JOIN posts p2 ON p2.webapp_id = w.id LIMIT 1))",
                    [$memberUserId, $wid, $memberUserId]
                );
                // Simpler check: count expert replies to this member's posts/comments today
                $memberToday = $this->db->queryOne(
                    "SELECT COUNT(*) as cnt FROM fake_member_activities fa
                     JOIN fake_community_members fm ON fm.id = fa.fake_member_id AND fm.specialty IS NOT NULL
                     WHERE fa.webapp_id = ? AND DATE(fa.created_at) = CURDATE()
                     AND fa.target_post_id IN (
                       SELECT id FROM posts WHERE user_id = ? AND webapp_id = ?
                     )", [$wid, $memberUserId, $wid]
                );
                if ((int)($memberToday->cnt ?? 0) >= $maxPerMemberDay) continue;
            }

            // v2.2: Credit check before each reply
            if ($creditCost > 0) {
                $bal = $this->db->queryOne("SELECT credit_balance FROM webapps WHERE id = ?", [$wid]);
                if ((int)($bal->credit_balance ?? 0) < $creditCost) break;
            }

            $isPost = ((int)($q->id ?? 0) === 0);
            $targetId = $isPost ? null : (int)$q->id;

            if ($isPost) {
                $hasReply = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id IS NOT NULL LIMIT 1", [$q->post_id]);
            } else {
                $hasReply = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND parent_id = ? AND fake_member_id IS NOT NULL LIMIT 1", [$q->post_id, $q->id]);
            }
            if ($hasReply) continue;

            $agent = $this->findBestAgent($q->content, (int)$q->post_id, $agents, (int)($q->asker_fm_id ?? 0));
            if (!$agent) continue;
            if ($agent->last_activity_at && (time() - strtotime($agent->last_activity_at)) < 600) continue;

            $reply = $this->generateExpertResponse($wid, $agent, $q);
            if (!$reply) continue;

            $dup = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1", [$q->post_id, $agent->id]);
            if ($dup) continue;

            // v2.2: Deduct credits BEFORE posting
            if ($creditCost > 0) {
                $this->db->execute("UPDATE webapps SET credit_balance = credit_balance - ? WHERE id = ? AND credit_balance >= ?", [$creditCost, $wid, $creditCost]);
                $this->db->insert(
                    "INSERT INTO credit_transactions (webapp_id, amount, type, description, created_at) VALUES (?, ?, 'debit', ?, NOW())",
                    [$wid, -$creditCost, "KI-Experte: {$agent->display_name} ({$agent->specialty})"]
                );
            }

            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                [$q->post_id, $adminId, $targetId, $reply, $agent->id, $agent->display_name, $agent->avatar_url]
            );
            $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$q->post_id]);
            $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$agent->id]);

            $actType = 'comment';
            if ($agent->can_analyze && $this->isAnalysisRequest($q->content)) $actType = 'expert_analysis';
            elseif ($agent->can_strategize && $this->isStrategyRequest($q->content)) $actType = 'strategy';

            $this->db->insert("INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at) VALUES (?, ?, ?, ?, ?, NOW())", [$wid, $agent->id, $actType, $q->post_id, mb_substr($reply, 0, 500)]);
            try { (new CommentNotificationService())->notify($q->post_id, $commentId, $agent->display_name, $adminId, $agent->id); } catch (\Throwable $e) {}
            $replied++;
            if ($replied >= 3) break;
        }
        return $replied;
    }

    private function findBestAgent(string $question, int $postId, array $agents, int $excludeFmId): ?object
    {
        $qLower = mb_strtolower($question);
        $scored = [];

        foreach ($agents as $a) {
            if ((int)$a->id === $excludeFmId) continue;
            $already = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1", [$postId, $a->id]);
            if ($already) continue;

            $score = 0;
            $spec = $a->specialty ?? '';

            $dbKeywords = $a->_trigger_kw ?? [];
            if (!empty($dbKeywords)) {
                foreach ($dbKeywords as $kw) {
                    if (str_contains($qLower, mb_strtolower($kw))) $score += 5;
                }
            }

            if ($score === 0 && isset(self::SPECIALTY_KEYWORDS[$spec])) {
                foreach (self::SPECIALTY_KEYWORDS[$spec] as $kw) {
                    if (str_contains($qLower, $kw)) $score += 4;
                }
            }

            $pool = mb_strtolower(($a->bio ?? '') . ' ' . ($a->interests ?? ''));
            $words = preg_split('/[\s,;.!?]+/', $qLower);
            foreach ($words as $w) {
                if (mb_strlen($w) < 4) continue;
                if (str_contains($pool, $w)) $score += 1;
            }

            if ($a->agent_role === 'support_agent') $score += 2;
            if ($score >= 5) $scored[] = ['agent' => $a, 'score' => $score];
        }

        if (empty($scored)) return null;
        usort($scored, fn($a, $b) => $b['score'] - $a['score']);
        $top = array_slice($scored, 0, min(2, count($scored)));
        return $top[array_rand($top)]['agent'];
    }

    private function generateExpertResponse(int $wid, object $agent, object $question): ?string
    {
        $isAnalysis = $agent->can_analyze && $this->isAnalysisRequest($question->content);
        $isStrategy = $agent->can_strategize && $this->isStrategyRequest($question->content);
        $maxChars = (int)($agent->max_response_chars ?: 500);
        $c = $agent->country ?? 'DE';
        $isDE = in_array($c, ['DE','AT','CH']);
        $askerFirst = explode(' ', trim($question->asker_name))[0] ?? '';

        $sys = $this->buildAgentPrompt($agent, $isDE);

        if ($isAnalysis) {
            $sys .= $isDE ? "\n\nMODUS: ANALYSE. Strukturierte Einsch\u{00e4}tzung. St\u{00e4}rken, Schw\u{00e4}chen, 2-3 Verbesserungen." : "\n\nMODE: ANALYSIS.";
        } elseif ($isStrategy) {
            $sys .= $isDE ? "\n\nMODUS: STRATEGIE. Aktionsplan mit 3-5 konkreten Schritten." : "\n\nMODE: STRATEGY.";
        } else {
            $sys .= $isDE ? "\n\nMODUS: EXPERTENTIPP. Fundierter, konkreter Rat aus deinem Fachgebiet." : "\n\nMODE: EXPERT TIP.";
        }

        $sys .= "\n\nREGELN:\n- MAX {$maxChars} Zeichen.\n- Du-Form. Direkt ansprechen.\n- KONKRET. Tools, Zahlen, Beispiele.\n- NUR Antwort-Text.\n- Signiere NICHT mit deinem Namen.";
        if ($askerFirst) $sys .= "\n- Beginne optional mit @{$askerFirst}.";

        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => "{$question->asker_name}: \"{$question->content}\"\n\nDeine fachliche Antwort:"]], $model, $wid, 0.85, $isAnalysis || $isStrategy ? 300 : 200);
            $reply = trim($r['content'] ?? '');
            return empty($reply) ? null : self::enforceCharLimit($reply, $maxChars);
        } catch (\Throwable $e) {
            error_log("[ExpertAgent] generate: " . $e->getMessage());
            return null;
        }
    }

    private function buildAgentPrompt(object $agent, bool $isDE): string
    {
        $spec = $agent->specialty ?? 'general';
        $specLabel = $isDE ? self::specialtyLabelDE($spec) : $spec;
        $base = !empty($agent->expertise_prompt) ? $agent->expertise_prompt : ($isDE ? "Du bist {$agent->display_name}, Experte f\u{00fc}r {$specLabel}." : "You are {$agent->display_name}, expert in {$spec}.");
        $roleLabel = match ($agent->agent_role) { 'support_agent' => $isDE ? 'KI-Assistent' : 'AI Assistant', 'hybrid' => 'Community-Experte', default => 'Community-Mitglied' };
        return "{$base}\nROLLE: {$roleLabel}\nFACHGEBIET: {$specLabel}" . (!empty($agent->bio) ? "\nBIO: {$agent->bio}" : '') . (!empty($agent->writing_style) ? "\nSTIL: {$agent->writing_style}" : '');
    }

    private static function specialtyLabelDE(string $s): string
    { return match($s) { 'seo'=>'SEO','copywriting'=>'Copywriting','ads'=>'Bezahlte Werbung','analytics'=>'Datenanalyse','finance'=>'Finanzen','mindset'=>'Mindset','tech'=>'Technik & KI','design'=>'Design & Branding','sales'=>'Vertrieb','strategy'=>'Business-Strategie','content'=>'Content & Social Media','email'=>'E-Mail-Marketing',default=>$s }; }

    private function isAnalysisRequest(string $t): bool { return (bool)preg_match('/(analy|check|bewert|schau.*an|pr\u{00fc}f|audit|review|evaluate)/i', $t); }
    private function isStrategyRequest(string $t): bool { return (bool)preg_match('/(strategi|plan|roadmap|schritt|vorgehen|action plan|aktionsplan)/i', $t); }

    private static function enforceCharLimit(string $text, int $max = 500): string
    { $text = trim($text, "\"'\xE2\x80\x9C\xE2\x80\x9D"); if (mb_strlen($text) <= $max) return $text; $cut = mb_substr($text, 0, $max); $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?')); return $lastDot > 40 ? mb_substr($cut, 0, $lastDot + 1) : $cut; }

    private function getAdminId(int $wid): ?int
    { $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]); if ($a) return (int)$a->id; $t = $this->db->queryOne("SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?", [$wid]); return $t ? (int)$t->owner_user_id : null; }
}
