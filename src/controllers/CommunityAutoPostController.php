<?php
/**
 * glulando.de — Community AutoPost Controller v5.4
 * v5.4: autopost_mode + comment settings fields
 * v5.3: webappId() respektiert $_GET['webapp_id'] + users.active_webapp_id + SuperAdmin
 * v5.2: Fix — Korrekte URLs fuer Kurse/Webinare/VSLs im KI-Prompt
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\RagService;
use Glulando\Services\PushService;
use Glulando\Services\ChallengeEvaluatorService;

class CommunityAutoPostController
{
    private Database $db;
    private static array $CAMPAIGNS = [
        'mixed'        => 'Abwechslungsreicher Mix: Tips, Fragen, Motivation, Erfahrungen. Jeder Post anders.',
        'value_8020'   => 'VERKAUFSKAMPAGNE 80/20: 80% reiner Mehrwert (Tipps, Anleitungen, Erfahrungen) und nur 20% sanfte Produkt-Empfehlungen. Baue zuerst Vertrauen auf, dann empfehle dezent.',
        'launch'       => 'LAUNCH-KAMPAGNE: Poste in dieser Reihenfolge: 1) Teaser/Neugier wecken 2) Problem benennen 3) Loesung andeuten 4) Reveal/Launch 5) Social Proof 6) Last-Call. Jeder Post baut auf dem vorherigen auf.',
        'storytelling'  => 'STORYTELLING-SERIE: Erzaehle eine zusammenhaengende Geschichte ueber mehrere Posts. Jeder Post endet mit einem Cliffhanger oder einer Frage. Persoenlich, emotional, authentisch.',
        'expert_series' => 'EXPERT-SERIE: Deep-Dive in ein Thema. Jeder Post ist ein Kapitel: Grundlagen \xe2\x86\x92 Fortgeschritten \xe2\x86\x92 Profi-Tipps \xe2\x86\x92 Haeufige Fehler \xe2\x86\x92 Zusammenfassung. Lehrreich und konkret.',
        'engagement'   => 'ENGAGEMENT-BOOST: Maximale Interaktion! Nutze: kontroverse Fragen, "Dies oder Das", Meinungsumfragen, Erfahrungsaustausch, Challenges, Schaetzfragen. Jeder Post MUSS eine Handlungsaufforderung haben.',
        'onboarding'   => 'WILLKOMMENS-KAMPAGNE: Posts fuer neue Mitglieder: Vorstellung, Community-Regeln, erste Schritte, Tipps fuer Anfaenger, Ermutigung. Warm und einladend.',
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    public function getConfig(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $cfg = $this->db->queryOne("SELECT autopost_enabled, autopost_mode, autopost_comment_enabled, autopost_comment_count, autopost_comment_delay_min, autopost_comment_delay_max, autopost_comment_style, autopost_frequency, autopost_days, autopost_time, autopost_time_end, autopost_tone, autopost_topics, autopost_campaign_type, autopost_use_courses, autopost_use_products, autopost_allow_polls, autopost_allow_challenges, autopost_challenge_credits, autopost_challenge_budget_weekly, autopost_challenge_max_participants, autopost_challenge_2nd_credits, autopost_challenge_participation_credits, autopost_last_run FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $defaults = ['autopost_enabled'=>0,'autopost_mode'=>'both','autopost_comment_enabled'=>1,'autopost_comment_count'=>2,'autopost_comment_delay_min'=>5,'autopost_comment_delay_max'=>30,'autopost_comment_style'=>'mixed','autopost_frequency'=>3,'autopost_days'=>'1,2,3,4,5,6,7','autopost_time'=>'08:00','autopost_time_end'=>'20:00','autopost_tone'=>'','autopost_topics'=>'','autopost_campaign_type'=>'mixed','autopost_use_courses'=>1,'autopost_use_products'=>1,'autopost_allow_polls'=>1,'autopost_allow_challenges'=>1,'autopost_challenge_credits'=>5,'autopost_challenge_budget_weekly'=>20,'autopost_challenge_max_participants'=>10,'autopost_challenge_2nd_credits'=>2,'autopost_challenge_participation_credits'=>1,'autopost_last_run'=>null];
        $data = $cfg ? (array)$cfg : $defaults;
        $active = $this->db->queryOne("SELECT id, post_id, deadline FROM community_challenges WHERE webapp_id = ? AND status = 'active' LIMIT 1", [$wid]);
        $weeklySpent = $this->db->queryOne("SELECT COALESCE(SUM(credits_spent),0) as t FROM community_challenges WHERE webapp_id = ? AND status='completed' AND evaluated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]);
        $data['challenge_active'] = $active ? true : false;
        $data['challenge_deadline'] = $active->deadline ?? null;
        $data['challenge_budget_spent'] = (int)($weeklySpent->t ?? 0);
        $data['campaign_types'] = array_keys(self::$CAMPAIGNS);
        $cs = new CreditService();
        $data['credit_cost_per_post'] = $cs->getCost('community_autopost', $wid);
        $data['credit_balance'] = $cs->getWebappBalance($wid);
        $webapp = $this->db->queryOne("SELECT name, emoji FROM webapps WHERE id = ?", [$wid]);
        $data['community_name'] = $webapp ? (($webapp->emoji ?? '') . ' ' . $webapp->name) : '';
        Response::success(['config' => $data]);
    }

    public function saveConfig(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $fields = ['autopost_enabled','autopost_mode','autopost_comment_enabled','autopost_comment_count','autopost_comment_delay_min','autopost_comment_delay_max','autopost_comment_style','autopost_frequency','autopost_days','autopost_time','autopost_time_end','autopost_tone','autopost_topics','autopost_campaign_type','autopost_use_courses','autopost_use_products','autopost_allow_polls','autopost_allow_challenges','autopost_challenge_credits','autopost_challenge_budget_weekly','autopost_challenge_max_participants','autopost_challenge_2nd_credits','autopost_challenge_participation_credits'];
        $existing = $this->db->queryOne("SELECT id FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        if ($existing) {
            $sets = []; $vals = [];
            foreach ($fields as $f) { if (array_key_exists($f, $input)) { $sets[] = "$f = ?"; $vals[] = $input[$f]; } }
            if (!empty($sets)) { $vals[] = $wid; $this->db->execute("UPDATE community_ai_config SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE webapp_id = ?", $vals); }
        } else {
            $this->db->insert("INSERT INTO community_ai_config (webapp_id, enabled, autopost_enabled, autopost_mode, autopost_comment_enabled, autopost_comment_count, autopost_comment_delay_min, autopost_comment_delay_max, autopost_comment_style, autopost_frequency, autopost_days, autopost_time, autopost_time_end, autopost_tone, autopost_topics, autopost_campaign_type, autopost_use_courses, autopost_use_products, autopost_allow_polls, autopost_allow_challenges, autopost_challenge_credits, autopost_challenge_budget_weekly, created_at) VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())", [
                $wid, $input['autopost_enabled']??0, $input['autopost_mode']??'both', $input['autopost_comment_enabled']??1, $input['autopost_comment_count']??2, $input['autopost_comment_delay_min']??5, $input['autopost_comment_delay_max']??30, $input['autopost_comment_style']??'mixed', $input['autopost_frequency']??3, $input['autopost_days']??'1,2,3,4,5,6,7', $input['autopost_time']??'08:00', $input['autopost_time_end']??'20:00', $input['autopost_tone']??'', $input['autopost_topics']??'', $input['autopost_campaign_type']??'mixed', $input['autopost_use_courses']??1, $input['autopost_use_products']??1, $input['autopost_allow_polls']??1, $input['autopost_allow_challenges']??1, $input['autopost_challenge_credits']??5, $input['autopost_challenge_budget_weekly']??20
            ]);
        }
        Response::success(null, 'Gespeichert.');
    }

    public function preview(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $post = $this->generatePost($wid, trim($input['topic'] ?? ''));
        if (!$post) { Response::error('KI konnte keinen Post generieren.', 500); return; }
        Response::success(['content' => $post]);
    }

    public function testNow(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $cs = new CreditService();
        if (!$cs->webappHasCredits($wid, $cs->getCost('community_autopost', $wid))) { Response::error('Nicht genug Credits. Bitte Credits aufladen.', 402); return; }
        $content = $this->generatePost($wid);
        if (!$content) { Response::error('KI konnte keinen Post generieren.', 500); return; }
        $adminId = (int)$user->sub;
        $postId = $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, 0, 0, 0, NOW())", [$wid, $adminId, $content]);
        $this->db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [$wid]);
        $cs->deductWebapp($wid, 'community_autopost', 'AutoPost: Jetzt testen');
        ChallengeEvaluatorService::trackIfChallenge($wid, $postId, $content);
        $pushResult = self::notifyMembers($wid, $content, $adminId, $postId);
        $balance = $cs->getWebappBalance($wid);
        Response::success(['content' => $content, 'post_id' => $postId, 'push_sent' => $pushResult, 'credits_remaining' => $balance]);
    }

    public function generate(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $count = min(7, max(1, (int)($input['count'] ?? 3)));
        $cs = new CreditService();
        $costPer = $cs->getCost('community_autopost', $wid);
        $totalCost = $costPer * $count;
        $balance = $cs->getWebappBalance($wid);
        if ($balance < $costPer) { Response::error("Nicht genug Credits. Ben\xc3\xb6tigt: {$totalCost}, Vorhanden: {$balance}", 402); return; }
        $affordable = min($count, (int)floor($balance / $costPer));
        $posts = [];
        for ($i = 0; $i < $affordable; $i++) { $c = $this->generatePost($wid, '', $posts); if ($c) $posts[] = $c; }
        if (empty($posts)) { Response::error('Fehler', 500); return; }
        $adminId = $this->getAdminId($wid);
        $cfg = $this->db->queryOne("SELECT autopost_days, autopost_time, autopost_time_end, autopost_frequency FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $scheduled = $this->scheduleDistributed($posts, explode(',', $cfg->autopost_days ?? '1,2,3,4,5,6,7'), (int)($cfg->autopost_frequency ?? 3), $cfg->autopost_time ?? '08:00', $cfg->autopost_time_end ?? '20:00');
        $ids = [];
        foreach ($scheduled as $item) {
            $id = $this->db->insert("INSERT INTO scheduled_posts (webapp_id, user_id, content, status, scheduled_at, created_at) VALUES (?, ?, ?, 'scheduled', ?, NOW())", [$wid, $adminId, $item['content'], $item['date']]);
            $cs->deductWebapp($wid, 'community_autopost', 'AutoPost geplant: ' . date('d.m.Y', strtotime($item['date'])));
            $ids[] = ['id' => $id, 'content' => mb_substr($item['content'], 0, 100), 'scheduled_at' => $item['date']];
        }
        $this->db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [$wid]);
        Response::success(['posts' => $ids, 'count' => count($ids), 'credits_used' => count($ids) * $costPer, 'credits_remaining' => $cs->getWebappBalance($wid)]);
    }

    public function getAnalytics(): void
    {
        $user = $this->auth(); $wid = $this->webappId($user);
        Response::success(self::analyzeEngagement($wid));
    }

    private static function getTimeSlots(int $startH, int $endH, int $freq): array
    { if ($freq <= 1) return [$startH]; if ($endH <= $startH) $endH = $startH + 12; $endH = min($endH, 23); $range = $endH - $startH; $slots = []; for ($i = 0; $i < $freq; $i++) { $slots[] = $startH + (int)round($i * $range / max(1, $freq - 1)); } return array_unique($slots); }

    public static function cronAutoPost(): int
    {
        $db = Database::getInstance(); $cs = new CreditService();
        $configs = $db->query("SELECT c.webapp_id, c.autopost_mode, c.autopost_frequency, c.autopost_days, c.autopost_time, c.autopost_time_end FROM community_ai_config c WHERE c.autopost_enabled = 1 AND c.autopost_frequency > 0");
        if (empty($configs)) return 0;
        $now = new \DateTime(); $today = (int)$now->format('N'); $hour = (int)$now->format('H'); $count = 0;
        foreach ($configs as $cfg) {
            $wid = (int)$cfg->webapp_id;
            $mode = $cfg->autopost_mode ?? 'both';
            if ($mode === 'comments') continue; // comments-only mode skips post creation
            if (!$cs->webappHasCredits($wid, $cs->getCost('community_autopost', $wid))) continue;
            if (!in_array($today, array_map('intval', explode(',', $cfg->autopost_days ?: '1,2,3,4,5,6,7')))) continue;
            $freq = max(1, (int)($cfg->autopost_frequency ?: 1));
            $startH = (int)substr($cfg->autopost_time ?: '08:00', 0, 2); $endH = (int)substr($cfg->autopost_time_end ?: '20:00', 0, 2);
            $slots = self::getTimeSlots($startH, $endH, $freq);
            if (!in_array($hour, $slots)) continue;
            $ctrl = new self(); $adminId = $ctrl->getAdminId($wid); if (!$adminId) continue;
            $todayCount = $db->queryOne("SELECT COUNT(*) as c FROM posts WHERE webapp_id = ? AND user_id = ? AND DATE(created_at) = CURDATE()", [$wid, $adminId]);
            $done = (int)($todayCount->c ?? 0);
            if ($done >= $freq || $done >= count($slots) || $slots[$done] !== $hour) continue;
            $content = $ctrl->generatePost($wid); if (!$content) continue;
            $postId = $db->insert("INSERT INTO posts (webapp_id, user_id, content, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, 0, 0, 0, NOW())", [$wid, $adminId, $content]);
            $db->execute("UPDATE community_ai_config SET autopost_last_run = NOW() WHERE webapp_id = ?", [$wid]);
            $cs->deductWebapp($wid, 'community_autopost', 'AutoPost Cron: ' . date('d.m.Y H:i'));
            ChallengeEvaluatorService::trackIfChallenge($wid, $postId, $content);
            self::notifyMembers($wid, $content, $adminId, $postId); $count++;
        }
        try { $eval = new ChallengeEvaluatorService(); $eval->evaluateExpired(); } catch (\Throwable $e) {}
        return $count;
    }

    public static function analyzeEngagement(int $wid): array
    {
        $db = Database::getInstance();
        $posts = $db->query("SELECT p.id, p.content, p.comments_count, p.likes_count, p.created_at FROM posts p WHERE p.webapp_id = ? ORDER BY p.created_at DESC LIMIT 50", [$wid]);
        if (empty($posts)) return ['total'=>0,'avg_reactions'=>0,'avg_comments'=>0,'top_posts'=>[],'low_posts'=>[],'trend'=>'keine Daten','recommendations'=>[]];
        $totalR = 0; $totalC = 0; $scored = [];
        foreach ($posts as $p) { $r = (int)($p->likes_count ?? 0); $c = (int)($p->comments_count ?? 0); $totalR += $r; $totalC += $c; $scored[] = ['id'=>$p->id,'content'=>mb_substr($p->content,0,100),'reactions'=>$r,'comments'=>$c,'score'=>$r*2+$c*3,'date'=>$p->created_at]; }
        $cnt = count($posts); usort($scored, fn($a,$b)=>$b['score']-$a['score']);
        $top = array_slice($scored, 0, 5); $low = array_slice(array_reverse($scored), 0, 5);
        $r10 = array_slice($scored,0,min(10,$cnt)); $p10 = array_slice($scored,10,10);
        $avgR = count($r10) ? array_sum(array_column($r10,'score'))/count($r10) : 0;
        $avgP = count($p10) ? array_sum(array_column($p10,'score'))/count($p10) : 0;
        $trend = 'stabil';
        if ($avgP > 0) { $ch = (($avgR-$avgP)/$avgP)*100; if($ch>15)$trend='steigend (+'.round($ch).'%)'; elseif($ch<-15)$trend='fallend ('.round($ch).'%)'; }
        $tc = implode(' ', array_column($top, 'content')); $rec = [];
        if (preg_match('/challenge|wettbewerb/i', $tc)) $rec[] = 'Challenges kommen gut an';
        if (preg_match('/umfrage|abstimm/i', $tc)) $rec[] = 'Umfragen erzeugen Engagement';
        if (preg_match('/\?/', $tc)) $rec[] = 'Fragen generieren Kommentare';
        if (str_contains($trend, 'fallend')) $rec[] = 'Engagement sinkt \xe2\x80\x94 mehr interaktive Formate';
        return ['total'=>$cnt,'avg_reactions'=>round($totalR/$cnt,1),'avg_comments'=>round($totalC/$cnt,1),'trend'=>$trend,'top_posts'=>$top,'low_posts'=>$low,'recommendations'=>$rec];
    }

    private static function notifyMembers(int $wid, string $content, int $adminId, int $postId = 0): int
    { try { $db = Database::getInstance(); $admin = $db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$adminId]); $name = $admin ? ($admin->first_name ?: $admin->name) : 'Coach'; $preview = mb_substr(strip_tags($content), 0, 80); if (mb_strlen($content) > 80) $preview .= '...'; $url = $postId > 0 ? "/post/{$postId}" : '/feed'; $r = (new PushService())->sendToWebApp($wid, ['title' => "{$name} hat etwas gepostet", 'body' => $preview, 'url' => $url, 'tag' => 'autopost-' . date('YmdH')]); return $r['sent'] ?? 0; } catch (\Throwable $e) { return 0; } }

    private function getWebappBaseUrl(int $wid): string
    { $webapp = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$wid]); $customDom = $this->db->queryOne("SELECT domain FROM custom_domains WHERE webapp_id = ? AND status = 'active' AND verified = 1 LIMIT 1", [$wid]); if ($customDom && !empty($customDom->domain)) { return 'https://' . $customDom->domain; } return 'https://' . ($webapp->subdomain ?? 'app') . '.glulando.de'; }

    private function generatePost(int $wid, string $topic = '', array $existing = []): ?string
    {
        $cfg = $this->db->queryOne("SELECT * FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $ctx = []; $baseUrl = $this->getWebappBaseUrl($wid);
        $an = self::analyzeEngagement($wid);
        if ($an['total'] > 5) { $e = "ENGAGEMENT (letzte {$an['total']} Posts): {$an['avg_reactions']} Reaktionen, {$an['avg_comments']} Kommentare/Post. Trend: {$an['trend']}."; if (!empty($an['top_posts'])) { $e .= "\nTOP: "; foreach(array_slice($an['top_posts'],0,3) as $t) $e .= "\"{$t['content']}\" ({$t['reactions']}R/{$t['comments']}K); "; } if (!empty($an['recommendations'])) $e .= "\nTIPPS: " . implode('; ', $an['recommendations']); $ctx[] = $e; }
        $recent = $this->db->query("SELECT content FROM posts WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 15", [$wid]);
        if (!empty($recent)) $ctx[] = "NICHT WIEDERHOLEN:\n- " . implode("\n- ", array_map(fn($p)=>mb_substr($p->content,0,80), $recent));
        if (!empty($existing)) $ctx[] = "BEREITS GENERIERT:\n- " . implode("\n- ", array_map(fn($p)=>mb_substr($p,0,80), $existing));
        if (!$cfg || $cfg->autopost_use_courses) { $c = $this->db->query("SELECT id, title FROM courses WHERE webapp_id = ? AND status = 'published' LIMIT 5", [$wid]); if (!empty($c)) $ctx[] = "KURSE (verwende EXAKT diese Links): " . implode(', ', array_map(fn($x)=>"\"{$x->title}\" ({$baseUrl}/courses/{$x->id})", $c)); }
        $w = $this->db->query("SELECT id, title FROM webinars WHERE webapp_id = ? AND status IN ('active','published','live') LIMIT 5", [$wid]);
        if (!empty($w)) $ctx[] = "WEBINARE (verwende EXAKT diese Links): " . implode(', ', array_map(fn($x)=>"\"{$x->title}\" ({$baseUrl}/webinars/{$x->id})", $w));
        $v = $this->db->query("SELECT id, title FROM vsls WHERE webapp_id = ? AND status IN ('active','published') LIMIT 5", [$wid]);
        if (!empty($v)) $ctx[] = "VIDEOS (verwende EXAKT diese Links): " . implode(', ', array_map(fn($x)=>"\"{$x->title}\" ({$baseUrl}/vsl/{$x->id})", $v));
        if (!$cfg || $cfg->autopost_use_products) { $p = $this->db->query("SELECT name FROM product_catalog WHERE webapp_id = ? AND active = 1 LIMIT 5", [$wid]); if (!empty($p)) $ctx[] = "PRODUKTE: " . implode(', ', array_map(fn($x)=>$x->name, $p)); }
        if (!$cfg || $cfg->use_rag) { try { $rag = new RagService(); $ch = $rag->retrieve($wid, $topic ?: $this->pickRagQuery($cfg)); if (!empty($ch)) $ctx[] = "WISSEN:\n" . $rag->buildContextBlock($ch); } catch (\Throwable $e) {} }
        $th = ''; if ($topic) $th = "THEMA: {$topic}"; elseif ($cfg && !empty($cfg->autopost_topics)) { $ts = json_decode($cfg->autopost_topics, true) ?: explode(',', $cfg->autopost_topics); if (!empty($ts)) $th = "THEMA (waehle eins): " . implode(', ', array_map('trim', $ts)); }
        $campType = $cfg->autopost_campaign_type ?? 'mixed'; $campInst = self::$CAMPAIGNS[$campType] ?? self::$CAMPAIGNS['mixed'];
        $admin = $this->db->queryOne("SELECT first_name, name FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'admin' LIMIT 1", [$wid]);
        $coach = $admin ? ($admin->first_name ?: $admin->name ?: 'Coach') : 'Coach';
        $tone = ($cfg && !empty($cfg->autopost_tone)) ? $cfg->autopost_tone : 'motivierend, authentisch';
        $allowP = $cfg->autopost_allow_polls ?? 1; $allowC = $cfg->autopost_allow_challenges ?? 1; $cr = (int)($cfg->autopost_challenge_credits ?? 5); $canChallenge = $allowC;
        if ($canChallenge) { $hasActive = $this->db->queryOne("SELECT id FROM community_challenges WHERE webapp_id = ? AND status = 'active'", [$wid]); if ($hasActive) $canChallenge = false; $spent = $this->db->queryOne("SELECT COALESCE(SUM(credits_spent),0) as t FROM community_challenges WHERE webapp_id = ? AND status='completed' AND evaluated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]); if ((int)($spent->t ?? 0) >= (int)($cfg->autopost_challenge_budget_weekly ?? 20)) $canChallenge = false; }
        $types = ['normaler Post (Tipp, Erfahrung, Frage, Motivation, Quick-Tip, Mini-Tutorial, Checkliste, Behind-the-Scenes, kontroverse Meinung, Zitat+Reflexion)'];
        if ($allowP) $types[] = 'UMFRAGE (2-4 Optionen, Reaktion-Voting)'; if ($canChallenge) $types[] = "CHALLENGE (Aufgabe + Deadline 5 Tage + {$cr} Credits Gewinn)";
        $typeInst = count($types) > 1 ? "WAEHLE: " . implode(' ODER ', $types) . ". Abwechslung!" : '';
        $fmt = ''; if ($allowP) $fmt .= "\nUMFRAGE-FORMAT: Frage + Optionen, Members reagieren."; if ($canChallenge) $fmt .= "\nCHALLENGE-FORMAT: Titel, Aufgabe, 'Deadline: in 5 Tagen', '{$cr} Credits fuer den Gewinner'.";
        $sys = "Du bist {$coach}, Coach.\n\nKAMPAGNE: {$campInst}\n\nTON: {$tone}\n" . ($th ? "{$th}\n" : '') . ($typeInst ? "{$typeInst}\n" : '') . implode("\n\n", $ctx) . "\n\nREGELN: 3-8 Saetze, authentisch, Duzen. Engagement-Analyse beachten. Wenn du Kurse/Webinare/Videos erwaehst, verwende EXAKT die bereitgestellten Links. Erfinde KEINE eigenen URLs. 1-3 Hashtags. NUR Post-Text." . $fmt;
        try { $ai = new AiService(); $m = $ai->resolveModel($wid, 'coaching'); $r = $ai->chat($sys, [['role'=>'user','content'=>'Neuer Community-Post.']], $m, $wid, 0.9); $t = trim($r['content'] ?? ''); return !empty($t) ? $t : null; } catch (\Throwable $e) { error_log("[AutoPost] AI: " . $e->getMessage()); return null; }
    }

    private function scheduleDistributed(array $posts, array $days, int $freq, string $start, string $end): array
    { $startH = (int)substr($start, 0, 2); $endH = (int)substr($end, 0, 2); $slots = self::getTimeSlots($startH, $endH, $freq); $r = []; $dt = new \DateTime('tomorrow'); $i = 0; for ($x = 0; $x < 60 && $i < count($posts); $x++) { if (in_array((int)$dt->format('N'), $days)) { $slotIdx = $i % count($slots); $h = str_pad($slots[$slotIdx], 2, '0', STR_PAD_LEFT); $m = str_pad(rand(0, 45), 2, '0', STR_PAD_LEFT); $r[] = ['content' => $posts[$i], 'date' => $dt->format('Y-m-d') . " {$h}:{$m}:00"]; $i++; } if ($i > 0 && $i % count($slots) === 0) $dt->modify('+1 day'); elseif (!in_array((int)$dt->format('N'), $days)) $dt->modify('+1 day'); } return $r; }

    private function pickRagQuery(?object $cfg): string { $q=['Erfolg','Motivation','Fehler vermeiden','Mindset','Produktivitaet']; if($cfg&&!empty($cfg->autopost_topics)){$t=json_decode($cfg->autopost_topics,true)?:explode(',',$cfg->autopost_topics);if(!empty($t))$q=array_map('trim',$t);}return $q[array_rand($q)]; }
    private function getAdminId(int $wid): ?int { $a=$this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id=u.tenant_id WHERE w.id=? AND u.role='admin' LIMIT 1",[$wid]);return $a?(int)$a->id:null; }
    private function auth(): object { $u=$GLOBALS['auth_user']??null;if(!$u){Response::error('Auth',401);exit;}return $u; }

    /** v5.3: $_GET['webapp_id'] → users.active_webapp_id → Tenant-Fallback. SuperAdmin darf alle. */
    private function webappId(object $u): int
    {
        $uid = (int)$u->sub;
        $sa = ($u->role ?? '') === 'superadmin';

        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;

        if (!$override && !empty($GLOBALS['webapp_id'])) {
            $override = (int)$GLOBALS['webapp_id'];
        }

        if (!$override) {
            $row = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($row && $row->active_webapp_id) $override = (int)$row->active_webapp_id;
        }

        if ($override) {
            if ($sa) {
                $w = $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$override]);
            } else {
                $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ? AND t.owner_user_id = ? AND w.status = 'active'", [$override, $uid]);
            }
            if ($w) return (int)$w->id;
        }

        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1", [$uid]);
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}
