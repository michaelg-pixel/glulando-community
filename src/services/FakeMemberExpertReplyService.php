<?php
/**
 * glulando.de — FakeMemberExpertReplyService v2.7
 * v2.7: Antwort-Limit 1500->2500 Chars, Tokens 700->1200, Prompt verbietet Markdown
 *       (** Bold, ## Header etc.) da Frontend kein Markdown rendert.
 * v2.6: Top-1 Match, Mismatch-Penalty, Post-Lock via ai_commented
 * v2.5: Specialty-Normalisierung + Fallback-Agent
 * v2.4: Nur Member-Rollen (member/free)
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberExpertReplyService
{
    private Database $db;

    private const MEMBER_ROLES = "'member','free'";

    private const SPECIALTY_KEYWORDS = [
        'seo'        => ['seo','google','ranking','keyword','backlink','serp','indexier','organic','search console','sitemap'],
        'copywriting'=> ['text','headline','hook','copy','landing page','cta','conversion text','ueberschrift','verkaufstext','werbetexte'],
        'ads'        => ['facebook ads','meta ads','google ads','tiktok ads','werbung','anzeige','ad spend','roas','cpc','cpm','kampagne','targeting','pixel','ad set','budget','retargeting'],
        'analytics'  => ['analytics','tracking','daten','metrik','kpi','conversion rate','bounce','dashboard','report','auswertung','statistik'],
        'finance'    => ['umsatz','gewinn','marge','roi','cashflow','steuer','buchhaltung','pricing','preis','revenue','profit'],
        'mindset'    => ['motivation','mindset','angst','zweifel','blockade','prokrastin','burnout','fokus','disziplin','selbstzweifel','imposter'],
        'tech'       => ['code','api','server','hosting','wordpress','html','css','javascript','plugin','integration','automat','software'],
        'design'     => ['design','logo','farbe','brand','canva','figma','layout','visuell','grafik','thumbnail','aesthetic'],
        'sales'      => ['verkauf','sales','closing','einwand','akquise','kaltakquise','pitch','angebot','lead','prospect'],
        'strategy'   => ['strategie','plan','roadmap','skalier','wachstum','positionier','nische','markt','wettbewerb','business model','zielgruppe','online business','etsy','shop','ecommerce','handel'],
        'content'    => ['content','video','youtube','instagram','tiktok','reel','social media','reichweite','algorithmus','viral','podcast'],
        'email'      => ['email','newsletter','betreffzeile','oeffnungsrate','autoresponder','sequenz','subscriber','opt-in','lead magnet'],
    ];

    private const SPECIALTY_MAP = [
        'seo' => ['seo','search'],
        'copywriting' => ['copy','text','schocktherapeut','headline'],
        'ads' => ['ads','performance','werbung','werbeanzeigen','paid'],
        'analytics' => ['analytics','daten','detektiv','metrik'],
        'finance' => ['finance','finanz','pricing'],
        'mindset' => ['mindset','motivation'],
        'tech' => ['tech','ki-','ai-','automat'],
        'design' => ['design','brand','branding','positionierung'],
        'sales' => ['sales','verkauf','conversion','hacker','funnel-architek','closer'],
        'strategy' => ['strategy','strategie','nische','business','lead magnet'],
        'content' => ['content','social','reichweit','video'],
        'email' => ['email','e-mail','newsletter','rebell'],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    private function getBalance(int $wid): int
    {
        $r = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        return (int)($r->balance ?? 0);
    }

    private function deductCredits(int $wid, int $amount, string $desc): void
    {
        $this->db->execute("UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ? WHERE webapp_id = ? AND balance >= ?", [$amount, $amount, $wid, $amount]);
        $this->db->insert("INSERT INTO credit_transactions (webapp_id, amount, type, description, created_at) VALUES (?, ?, 'debit', ?, NOW())", [$wid, -$amount, $desc]);
    }

    public function handleExpertReplies(int $wid): int
    {
        $cfg = $this->db->queryOne(
            "SELECT expert_replies_max_per_day, expert_reply_credit_cost, expert_replies_max_per_member_day
             FROM community_ai_config WHERE webapp_id = ?", [$wid]
        );
        $maxPerDay = (int)($cfg->expert_replies_max_per_day ?? 10);
        $creditCost = (int)($cfg->expert_reply_credit_cost ?? 1);
        $maxPerMemberDay = (int)($cfg->expert_replies_max_per_member_day ?? 3);

        $todayCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM fake_member_activities
             WHERE webapp_id = ? AND activity_type IN ('comment','expert_analysis','strategy')
             AND fake_member_id IN (SELECT id FROM fake_community_members WHERE webapp_id = ? AND specialty IS NOT NULL)
             AND DATE(created_at) = CURDATE()", [$wid, $wid]
        );
        if ((int)($todayCount->cnt ?? 0) >= $maxPerDay) return 0;
        $remaining = $maxPerDay - (int)($todayCount->cnt ?? 0);

        if ($creditCost > 0 && $this->getBalance($wid) < $creditCost) {
            error_log("[ExpertAgent] wid={$wid} \u{2014} nicht genug Credits");
            return 0;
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
               AND u.role IN (" . self::MEMBER_ROLES . ")
               AND (c.content LIKE '%?%'
                    OR c.content REGEXP '(hilfe|tipp|empfehl|wie |welche |was |kennt|strategy|strategi|analy|check|schau|bewert|meinung|feedback|help|how|what|which|review|suggest|recommend|advise)')
             ORDER BY c.created_at DESC LIMIT 10", [$wid]
        );

        $postQuestions = $this->db->query(
            "SELECT p.id as post_id, 0 as id, p.content, p.user_id, p.fake_member_id as asker_fm_id,
                    COALESCE(p.display_name_override, u.name) as asker_name
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ? AND p.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
               AND p.created_at <= DATE_SUB(NOW(), INTERVAL 3 MINUTE)
               AND p.fake_member_id IS NULL AND p.ai_commented = 0
               AND u.role IN (" . self::MEMBER_ROLES . ")
               AND LENGTH(p.content) > 15
             ORDER BY p.created_at DESC LIMIT 5", [$wid]
        );

        $allQuestions = array_merge($questions, $postQuestions);
        if (empty($allQuestions)) return 0;

        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;
        $replied = 0;

        foreach ($allQuestions as $q) {
            if ($replied >= $remaining) break;

            if ($maxPerMemberDay > 0) {
                $memberToday = $this->db->queryOne(
                    "SELECT COUNT(*) as cnt FROM fake_member_activities fa
                     JOIN fake_community_members fm ON fm.id = fa.fake_member_id AND fm.specialty IS NOT NULL
                     WHERE fa.webapp_id = ? AND DATE(fa.created_at) = CURDATE()
                     AND fa.target_post_id IN (SELECT id FROM posts WHERE user_id = ? AND webapp_id = ?)",
                    [$wid, (int)$q->user_id, $wid]
                );
                if ((int)($memberToday->cnt ?? 0) >= $maxPerMemberDay) continue;
            }

            if ($creditCost > 0 && $this->getBalance($wid) < $creditCost) break;

            $isPost = ((int)($q->id ?? 0) === 0);
            $targetId = $isPost ? null : (int)$q->id;

            if ($isPost) {
                $locked = $this->db->execute("UPDATE posts SET ai_commented = 1 WHERE id = ? AND ai_commented = 0", [$q->post_id]);
                if (!$locked) continue;
            } else {
                $hasReply = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND parent_id = ? AND fake_member_id IS NOT NULL LIMIT 1", [$q->post_id, $q->id]);
                if ($hasReply) continue;
            }

            $agent = $this->findBestAgent($q->content, (int)$q->post_id, $agents, (int)($q->asker_fm_id ?? 0));
            if (!$agent) { if ($isPost) $this->db->execute("UPDATE posts SET ai_commented = 0 WHERE id = ?", [$q->post_id]); continue; }
            if ($agent->last_activity_at && (time() - strtotime($agent->last_activity_at)) < 600) {
                if ($isPost) $this->db->execute("UPDATE posts SET ai_commented = 0 WHERE id = ?", [$q->post_id]);
                continue;
            }

            $reply = $this->generateExpertResponse($wid, $agent, $q);
            if (!$reply) { if ($isPost) $this->db->execute("UPDATE posts SET ai_commented = 0 WHERE id = ?", [$q->post_id]); continue; }

            if ($creditCost > 0) {
                $this->deductCredits($wid, $creditCost, "KI-Experte: {$agent->display_name} ({$agent->specialty})");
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
        }
        return $replied;
    }

    private function findBestAgent(string $question, int $postId, array $agents, int $excludeFmId): ?object
    {
        $qLower = mb_strtolower($question);
        $matchedSpecs = $this->detectQueryTopics($qLower);
        $eligible = []; $scored = [];
        foreach ($agents as $a) {
            if ((int)$a->id === $excludeFmId) continue;
            $already = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1", [$postId, $a->id]);
            if ($already) continue;
            $eligible[] = $a;
            $score = 0;
            $canonSpec = self::canonicalSpecialty($a->specialty ?? '');
            $dbKeywords = $a->_trigger_kw ?? [];
            foreach ($dbKeywords as $kw) { if (str_contains($qLower, mb_strtolower($kw))) $score += 5; }
            if ($canonSpec && isset(self::SPECIALTY_KEYWORDS[$canonSpec])) { foreach (self::SPECIALTY_KEYWORDS[$canonSpec] as $kw) { if (str_contains($qLower, $kw)) $score += 4; } }
            if ($canonSpec && !empty($matchedSpecs) && !in_array($canonSpec, $matchedSpecs)) $score -= 5;
            $pool = mb_strtolower(($a->bio ?? '') . ' ' . ($a->interests ?? ''));
            $words = preg_split('/[\s,;.!?]+/', $qLower);
            foreach ($words as $w) { if (mb_strlen($w) < 4) continue; if (str_contains($pool, $w)) $score += 1; }
            if ($a->agent_role === 'support_agent') $score += 2;
            if ($score >= 3) $scored[] = ['agent' => $a, 'score' => $score];
        }
        if (empty($scored)) {
            if (empty($eligible)) return null;
            return $eligible[array_rand($eligible)];
        }
        usort($scored, fn($a, $b) => $b['score'] - $a['score']);
        return $scored[0]['agent'];
    }

    private function detectQueryTopics(string $qLower): array
    {
        $hits = [];
        foreach (self::SPECIALTY_KEYWORDS as $spec => $keywords) {
            foreach ($keywords as $kw) { if (str_contains($qLower, $kw)) { $hits[$spec] = true; break; } }
        }
        return array_keys($hits);
    }

    private static function canonicalSpecialty(string $raw): string
    {
        if ($raw === '') return '';
        $lower = mb_strtolower($raw);
        if (isset(self::SPECIALTY_KEYWORDS[$lower])) return $lower;
        foreach (self::SPECIALTY_MAP as $canonical => $needles) {
            foreach ($needles as $n) { if (str_contains($lower, $n)) return $canonical; }
        }
        return '';
    }

    private function generateExpertResponse(int $wid, object $agent, object $question): ?string
    {
        $isAnalysis = $agent->can_analyze && $this->isAnalysisRequest($question->content);
        $isStrategy = $agent->can_strategize && $this->isStrategyRequest($question->content);
        // v2.7: Char-Limit 2500, Tokens 1200 — damit Step-by-Step komplett durchkommt
        $maxChars = max(2000, (int)($agent->max_response_chars ?: 2500));
        $c = $agent->country ?? 'DE'; $isDE = in_array($c, ['DE','AT','CH']);
        $askerFirst = explode(' ', trim($question->asker_name))[0] ?? '';
        $sys = $this->buildAgentPrompt($agent, $isDE);
        if ($isDE) {
            // v2.7: KLARE Markdown-Verbots-Regel, da Frontend reinen Text rendert
            $sys .= "\n\nMODUS: AUSFUEHRLICHE EXPERTEN-ANTWORT mit konkreter Step-by-Step-Anleitung."
                . "\n\nSTRUKTUR:\n- Kurzer Einstieg (1 Satz, optional mit @{$askerFirst})"
                . "\n- Step-by-Step Anleitung: 4-6 nummerierte Schritte mit konkreten Zahlen, Tools, Budgets."
                . "\n- Ein bis zwei praktische Tipps aus Erfahrung."
                . "\n- Kurzer Abschluss-Satz."
                . "\n\nWICHTIG — FORMATIERUNG (Frontend rendert KEIN Markdown):"
                . "\n- KEIN **bold**, KEIN __underline__, KEIN ## Header, KEIN * Listen-Bullet."
                . "\n- Schritte so: '1. Titel: Beschreibung...' (mit Punkt und Leerzeichen)"
                . "\n- Absaetze durch Leerzeilen trennen."
                . "\n- Betonung durch GROSSBUCHSTABEN wenn noetig (sparsam)."
                . "\n\nREGELN:\n- MAX {$maxChars} Zeichen, Antwort MUSS komplett sein (lieber Schritt weglassen als abschneiden)."
                . "\n- Du-Form, konkrete Zahlen, Tools, Aktionen.\n- KEINE Floskeln, keine Signatur, keine Kursempfehlung.";
        } else {
            $sys .= "\n\nMODE: DETAILED EXPERT ANSWER. 4-6 numbered steps (format: '1. Title: description'). Plain text, NO markdown, NO **bold**. Max {$maxChars} chars, answer MUST be complete.";
        }
        try {
            $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
            // v2.7: Tokens 700->1200
            $r = $ai->chat($sys, [['role'=>'user','content'=>"{$question->asker_name} fragt:\n\"{$question->content}\"\n\nDeine ausfuehrliche Antwort mit Step-by-Step:"]], $model, $wid, 0.8, 1200);
            $reply = trim($r['content'] ?? '');
            if (empty($reply)) return null;
            $reply = self::stripMarkdown($reply); // v2.7: Sicherheitsnetz
            return self::enforceCharLimit($reply, $maxChars);
        } catch (\Throwable $e) { error_log("[ExpertAgent] " . $e->getMessage()); return null; }
    }

    /** v2.7: Entfernt Markdown falls KI es trotz Prompt nutzt */
    private static function stripMarkdown(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/s', '$1', $text);       // **bold**
        $text = preg_replace('/__(.+?)__/s', '$1', $text);             // __bold__
        $text = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/s', '$1', $text); // *italic*
        $text = preg_replace('/^#+\s+/m', '', $text);                  // ## Header
        $text = preg_replace('/^[\*\-]\s+/m', '- ', $text);            // * bullet -> dash
        return $text;
    }

    private function buildAgentPrompt(object $agent, bool $isDE): string
    {
        $spec = $agent->specialty ?? 'general'; $specLabel = $isDE ? self::specialtyLabelDE($spec) : $spec;
        $base = !empty($agent->expertise_prompt) ? $agent->expertise_prompt : ($isDE ? "Du bist {$agent->display_name}, Experte f\u{00fc}r {$specLabel}." : "You are {$agent->display_name}, expert in {$spec}.");
        $roleLabel = match($agent->agent_role) { 'support_agent'=>$isDE?'KI-Assistent':'AI Assistant', 'hybrid'=>'Community-Experte', default=>'Community-Mitglied' };
        return "{$base}\nROLLE: {$roleLabel}\nFACHGEBIET: {$specLabel}" . (!empty($agent->bio) ? "\nBIO: {$agent->bio}" : '') . (!empty($agent->writing_style) ? "\nSTIL: {$agent->writing_style}" : '');
    }

    private static function specialtyLabelDE(string $s): string { return match($s) { 'seo'=>'SEO','copywriting'=>'Copywriting','ads'=>'Bezahlte Werbung','analytics'=>'Datenanalyse','finance'=>'Finanzen','mindset'=>'Mindset','tech'=>'Technik & KI','design'=>'Design & Branding','sales'=>'Vertrieb','strategy'=>'Business-Strategie','content'=>'Content & Social Media','email'=>'E-Mail-Marketing',default=>$s }; }
    private function isAnalysisRequest(string $t): bool { return (bool)preg_match('/(analy|check|bewert|schau.*an|pr\u{00fc}f|audit|review|evaluate)/i', $t); }
    private function isStrategyRequest(string $t): bool { return (bool)preg_match('/(strategi|plan|roadmap|schritt|vorgehen|action plan|aktionsplan)/i', $t); }
    private static function enforceCharLimit(string $text, int $max = 2500): string { $text = trim($text, "\"'\xE2\x80\x9C\xE2\x80\x9D"); if (mb_strlen($text) <= $max) return $text; $cut = mb_substr($text, 0, $max); $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?')); return $lastDot > 40 ? mb_substr($cut, 0, $lastDot + 1) : $cut; }
    private function getAdminId(int $wid): ?int { $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]); if ($a) return (int)$a->id; $t = $this->db->queryOne("SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?", [$wid]); return $t ? (int)$t->owner_user_id : null; }
}
