<?php
/**
 * glulando.de — FakeMemberExpertReplyService v3.22 (LITE Phase 3.5)
 * v3.22 (2026-08-24): + AiReplyPostGuard. Unter EIGENEN Video-Beitraegen des
 *      Coaches (Admin/Superadmin + Video) antworten KI-Experten nicht mehr —
 *      weder auf den Post noch auf Kommentare darunter. Auslöser: unter einem
 *      Wochen-Update-Video hatte ein Member nur Smalltalk kommentiert
 *      ("Hoert sich spannend an, was du da vorhast") — das Wort "was " traf die
 *      Frage-Regex und ein Experte antwortete mit einer Step-by-Step-Anleitung.
 *      Der Guard greift VOR dem Post-Lock, damit ai_commented unberuehrt bleibt.
 *      Q&A-Videos lassen sich per metadata {"ai_replies":true} freischalten.
 * v3.21 (2026-08-01): FIX Alters-Gate. Seit v3.19 zieht die SQL-Abfrage bereits
 *      ab 15 Min (Guide-Fenster); die 60-Min-Sperre fuer Fachfragen lief danach
 *      nur noch in PHP ueber strtotime($q->created_at). MySQL speichert UTC,
 *      der PHP-Cron laeuft auf Europe/Berlin -> strtotime rechnete +120 Min
 *      drauf, das Gate hielt nie. Ergebnis: Experten antworteten nach ~15 Min
 *      statt 60. Jetzt wird das Alter direkt in SQL berechnet
 *      (TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS age_min) -> zeitzonen-immun.
 * v3.20 (2026-07-29): Regex-Fallback fuers Guide-Routing. Bisher entschied
 *      ALLEIN der QueryIntentClassifier (AI-Call) ueber platform_meta. Faellt
 *      der aus oder urteilt er falsch, waere "Wo finde ich meine Kurse?" bei
 *      einem Fachexperten gelandet. Jetzt: looksPlatformQuestion() ODER
 *      Classifier -> Guide antwortet. Die Admin-Eskalation (wid=1) bleibt
 *      bewusst am Classifier haengen, damit sie nicht verrauscht.
 * v3.19 (2026-07-29): KI-COMMUNITY-GUIDE fuer Plattform-/Navigationsfragen.
 *      Problem: "Wo finde ich meine Kurse?" -> intent=platform_meta. Bei wid=1
 *      wurde NUR an den Admin eskaliert (continue) -> Member bekam oeffentlich
 *      keine Antwort; der Post blieb zudem mit ai_commented=1 gesperrt.
 *      Andere Experten kennen die Navigation nicht -> haetten halluziniert.
 *      Neu:
 *      1) Guide-Agent (agent_role='support_agent', specialty='community') wird
 *         bei platform_meta FEST vorgezogen (kein Score-Zufall, kein Cooldown).
 *      2) CommunityGuideContextService liefert echte Spaces/Kurse + Deeplinks
 *         in den System-Prompt -> keine erfundenen Menuepunkte.
 *      3) Antwortfenster fuer Plattformfragen 15 Min statt 60 Min (Support
 *         soll nicht warten). Fachfragen bleiben bei 60 Min.
 *      4) Eskalation an den Admin bleibt erhalten (Info), blockiert aber die
 *         oeffentliche Guide-Antwort nicht mehr. Ohne Guide-Agent = altes
 *         Verhalten, aber mit sauberem Unlock des Posts.
 *      5) findBestAgent() ueberspringt den Guide -> er antwortet nur auf
 *         Plattformfragen, nie auf Fachfragen.
 * v3.18 (2026-06-16): Mindestalter fix 60 Min (MIN=MAX=60). Vorher random
 *      60-180 -> Antwort konnte bis zu 3h dauern. Wunsch: Experten antworten
 *      spaetestens nach 60 Min. random_int(60,60) bleibt bewusst stehen
 *      (kein Logik-Umbau noetig). Obergrenzen (12h/24h) unveraendert.
 * v3.17 (2026-06-14): Community-First-Delay fuer KI-Experten. Bisher antworteten
 *      Experten schon ab 3 Min Alter -> wirkte unnatuerlich + gab echten Membern
 *      keinen Raum, selbst zu antworten. Jetzt randomisiertes Mindestalter pro
 *      Cron-Lauf (MIN_AGE_MINUTES..MAX_AGE_MINUTES, default 60-180). Beide
 *      Frage-Queries nutzen dasselbe gewuerfelte Fenster. Obergrenzen (12h/24h)
 *      unveraendert. Analog SpaceAutoReplyService v3.9 (KI-Coach).
 * v3.16 (2026-06-07): KI-Experten kennen + verlinken jetzt echte PDF-Resources.
 *      1) AntiHallucinationGuard::block($wid,$isDE) wird in generateExpertResponse()
 *         in den System-Prompt gegeben — identisch zum Auto-Post-Pfad.
 *      2) AdvertLabelEnforcer::enforce() wird mit $wid aufgerufen -> v1.3/v1.4
 *         autoLinkNamedResources() greift.
 * v3.15 (2026-05-30): + CommunityEventContextService - bei Event-/Termin-Fragen
 *      werden ECHTE kommende Events aus dem Kalender in den Prompt gegeben.
 * v3.14 (2026-05-11): FIX is_ai_reply=1 wird beim INSERT gesetzt → konsistent
 *      mit autoreply-queue-v3.php + EU AI Act Art. 50 (Transparenz).
 * v3.13 (2026-05-09): + AdvertLabelEnforcer auf finalem Reply (UWG §5a Abs. 4).
 * v3.12: + AiComplianceTextRules am Ende des System-Prompts.
 * v3.11: + OfferContextHelper im Experten-Prompt.
 * v3.10: commentTargetsNonFakeUser - skip wenn @-Mention an Nicht-KI-User
 * v3.9: KI-Experten reagieren NUR noch auf Member-Posts/-Kommentare
 * v3.8: + ContextualAffiliateRecommender-Hook nach Comment-Insert
 * v3.7: Admin-in-eigener-Community wie Member behandelt
 * v3.6: Text-Abbruch-Fix - max_tokens 2500
 * v3.5: Coach-Eskalation bei wid=1
 * v3.4: Ton-Schalter community_ai_config.expert_tone
 * v3.3: Pre-Check gegen Doppel-Kommentare + Sales-Kontext-Guard
 * v3.2: Universeller Tonfall-Override
 * v3.1: Anti-Halluzination via QueryIntentClassifier + RagEnforcer
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberExpertReplyService
{
    private Database $db;

    private const COOLDOWN_SECONDS = 600;
    private const ESCALATE_WEBAPP_IDS = [1];

    // v3.18: Mindestalter fix 60 Min (MIN=MAX). Experten antworten spaetestens
    // nach 60 Min, geben echten Membern aber 60 Min Vorlauf. Obergrenzen 12h/24h.
    private const MIN_AGE_MINUTES = 60;
    private const MAX_AGE_MINUTES = 60;

    // v3.19: Plattform-/Navigationsfragen sind Support — die duerfen nicht 60 Min
    // warten. Query zieht ab 15 Min, Fachfragen werden im Loop wieder gefiltert.
    private const GUIDE_MIN_AGE_MINUTES = 15;

    private static function userAllowedSql(): string
    {
        return "u.role IN ('member','free')";
    }

    private const SPECIALTY_KEYWORDS = [
        'seo'        => ['seo','google','ranking','keyword','backlink','serp','indexier','organic','search console','sitemap','longtail'],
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

    private function commentTargetsNonFakeUser(string $content, array $agents): bool
    {
        if (!str_contains($content, '@')) return false;
        if (!preg_match_all('/@(\w+(?:\s*\w+)?)/ui', $content, $matches) || empty($matches[1])) {
            return false;
        }

        $byFull = []; $byFirst = []; $byJoined = [];
        foreach ($agents as $a) {
            $full = mb_strtolower($a->display_name ?? '');
            if ($full === '') continue;
            $first = mb_strtolower(explode(' ', $a->display_name)[0]);
            $joined = str_replace(' ', '', $full);
            $byFull[$full] = 1;
            $byJoined[$joined] = 1;
            $byFirst[$first] = 1;
        }

        $hasMention = false;
        foreach ($matches[1] as $mention) {
            $key = mb_strtolower(trim($mention));
            if ($key === '') continue;
            $hasMention = true;
            $keyJoined = str_replace(' ', '', $key);
            if (isset($byFull[$key]) || isset($byJoined[$keyJoined]) || isset($byFirst[$key])) {
                return false;
            }
        }

        return $hasMention;
    }

    /**
     * v3.19: Guenstiger Vorab-Check (kein AI-Call) ob eine Frage nach Navigation,
     * Zugang oder Plattform-Bedienung klingt. Steuert das Zeitfenster und ist
     * seit v3.20 zusaetzlich Fallback fuers Guide-Routing.
     */
    private static function looksPlatformQuestion(string $text): bool
    {
        $t = mb_strtolower(trim($text));
        if ($t === '') return false;
        return (bool)preg_match(
            '/(wo (finde|find|kann|sehe|ist|sind|gibt)|finde ich|wie komme ich|wo genau|'
            . 'welcher bereich|welchen bereich|menue|men\x{00fc}|navigation|button|'
            . 'freischalt|freigeschaltet|zugang|zugriff|login|einloggen|passwort|'
            . 'nicht gefunden|nicht finden|funktioniert nicht|geht nicht|'
            . 'where (can|do) i find|how do i (get|find|access))/iu',
            $t
        );
    }

    public function handleExpertReplies(int $wid): int
    {
        $cfg = $this->db->queryOne("SELECT expert_replies_max_per_day, expert_reply_credit_cost, expert_replies_max_per_member_day FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $maxPerDay = (int)($cfg->expert_replies_max_per_day ?? 10);
        $creditCost = (int)($cfg->expert_reply_credit_cost ?? 0);
        $maxPerMemberDay = (int)($cfg->expert_replies_max_per_member_day ?? 3);

        // v3.18: Mindestalter fix 60 Min. random_int(60,60)=60 — bewusst belassen,
        // damit die Query-Logik unveraendert bleibt.
        $fullAge = random_int(self::MIN_AGE_MINUTES, self::MAX_AGE_MINUTES);
        // v3.19: Query zieht bereits ab 15 Min (Plattformfragen). Fachfragen
        // werden im Loop per Alters-Gate auf $fullAge zurueckgehalten.
        $minAge = min(self::GUIDE_MIN_AGE_MINUTES, $fullAge);

        $todayCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM fake_member_activities WHERE webapp_id = ? AND activity_type IN ('comment','expert_analysis','strategy') AND fake_member_id IN (SELECT id FROM fake_community_members WHERE webapp_id = ? AND specialty IS NOT NULL) AND DATE(created_at) = CURDATE()", [$wid, $wid]);
        if ((int)($todayCount->cnt ?? 0) >= $maxPerDay) return 0;
        $remaining = $maxPerDay - (int)($todayCount->cnt ?? 0);

        if ($creditCost > 0 && $this->getBalance($wid) < $creditCost) { error_log("[ExpertAgent] wid={$wid} - nicht genug Credits"); return 0; }

        $agents = $this->db->query("SELECT id, display_name, avatar_url, bio, interests, persona_type, writing_style, specialty, expertise_prompt, trigger_keywords, can_analyze, can_strategize, agent_role, max_response_chars, last_activity_at, country, language FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND specialty IS NOT NULL", [$wid]);
        if (empty($agents)) return 0;
        foreach ($agents as &$a) { $a->_trigger_kw = !empty($a->trigger_keywords) ? json_decode($a->trigger_keywords, true) : []; }
        unset($a);

        $userSql = self::userAllowedSql();

        // v3.21: age_min kommt aus MySQL (UTC-konsistent), NICHT mehr aus PHP.
        $questions = $this->db->query(
            "SELECT c.id, c.post_id, c.content, c.user_id, c.created_at,
                    TIMESTAMPDIFF(MINUTE, c.created_at, NOW()) AS age_min,
                    c.fake_member_id as asker_fm_id, COALESCE(c.display_name_override, u.name) as asker_name
             FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id
             WHERE p.webapp_id = ? AND c.created_at >= DATE_SUB(NOW(), INTERVAL 12 HOUR) AND c.created_at <= DATE_SUB(NOW(), INTERVAL ? MINUTE)
               AND c.fake_member_id IS NULL AND c.is_ai_reply = 0 AND {$userSql}
               AND (c.content LIKE '%?%' OR c.content REGEXP '(hilfe|tipp|empfehl|wie |welche |was |kennt|strategy|strategi|analy|check|schau|bewert|meinung|feedback|preis|kostet|kosten|help|how|what|which|review|suggest|recommend|advise|longtail|keyword|price)')
             ORDER BY c.created_at DESC LIMIT 10", [$wid, $minAge]
        );

        $postQuestions = $this->db->query(
            "SELECT p.id as post_id, 0 as id, p.content, p.user_id, p.created_at,
                    TIMESTAMPDIFF(MINUTE, p.created_at, NOW()) AS age_min,
                    p.fake_member_id as asker_fm_id, COALESCE(p.display_name_override, u.name) as asker_name
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ? AND p.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND p.created_at <= DATE_SUB(NOW(), INTERVAL ? MINUTE)
               AND p.fake_member_id IS NULL AND p.ai_commented = 0 AND p.is_ai_generated = 0
               AND {$userSql} AND LENGTH(p.content) > 15
             ORDER BY p.created_at DESC LIMIT 5", [$wid, $minAge]
        );

        $allQuestions = array_merge($questions, $postQuestions);
        if (empty($allQuestions)) return 0;

        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;
        $replied = 0;

        $classifier = new QueryIntentClassifier();
        $enforcer   = new RagEnforcer();

        foreach ($allQuestions as $q) {
            if ($replied >= $remaining) break;

            // v3.22: Unter eigenen Video-Beitraegen des Coaches schweigen die
            // Experten komplett (auch bei Kommentaren darunter). Steht VOR dem
            // Post-Lock, damit ai_commented unveraendert bleibt.
            if (AiReplyPostGuard::isBlocked((int)$q->post_id)) continue;

            // v3.19: Alters-Gate. Plattform-/Navigationsfragen duerfen ab
            // GUIDE_MIN_AGE_MINUTES beantwortet werden, alles andere erst ab
            // $fullAge (Community-First-Delay). Laeuft VOR dem Post-Lock.
            // v3.21: age_min aus SQL -> keine Zeitzonen-Verschiebung mehr.
            $looksPlatform = self::looksPlatformQuestion((string)$q->content);
            $ageMin = (int)($q->age_min ?? 0);
            if ($ageMin < $fullAge && !$looksPlatform) continue;

            if ($maxPerMemberDay > 0) {
                $memberToday = $this->db->queryOne("SELECT COUNT(*) as cnt FROM fake_member_activities fa JOIN fake_community_members fm ON fm.id = fa.fake_member_id AND fm.specialty IS NOT NULL WHERE fa.webapp_id = ? AND DATE(fa.created_at) = CURDATE() AND fa.target_post_id IN (SELECT id FROM posts WHERE user_id = ? AND webapp_id = ?)", [$wid, (int)$q->user_id, $wid]);
                if ((int)($memberToday->cnt ?? 0) >= $maxPerMemberDay) continue;
            }
            if ($creditCost > 0 && $this->getBalance($wid) < $creditCost) break;

            $isPost = ((int)($q->id ?? 0) === 0);
            $targetId = $isPost ? null : (int)$q->id;

            if (!$isPost && $this->commentTargetsNonFakeUser((string)$q->content, $agents)) {
                error_log("[ExpertAgent] skip comment={$q->id}: @-mention targets non-fake user");
                continue;
            }

            if ($isPost) {
                $existing = $this->db->queryOne(
                    "SELECT id FROM comments WHERE post_id = ? AND parent_id IS NULL AND fake_member_id IS NOT NULL LIMIT 1",
                    [$q->post_id]
                );
                if ($existing) {
                    $this->db->execute("UPDATE posts SET ai_commented = 1 WHERE id = ? AND ai_commented = 0", [$q->post_id]);
                    continue;
                }
                $locked = $this->db->execute("UPDATE posts SET ai_commented = 1 WHERE id = ? AND ai_commented = 0", [$q->post_id]);
                if (!$locked) continue;
            } else {
                $hasReply = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND parent_id = ? AND fake_member_id IS NOT NULL LIMIT 1", [$q->post_id, $q->id]);
                if ($hasReply) continue;
            }

            $intent  = $classifier->classify($wid, $q->content);
            $context = $enforcer->buildEnforcedContext($wid, $q->content, $intent['intent']);

            $isPlatform = (($intent['intent'] ?? '') === 'platform_meta');

            // v3.19/v3.20: Bei Plattform-/Navigationsfragen antwortet der
            // Community-Guide (fest, kein Score-Zufall). Der Regex-Fallback
            // greift auch, wenn der Classifier ausfaellt oder danebenliegt.
            $agent = null;
            if ($isPlatform || $looksPlatform) {
                $agent = $this->findGuideAgent($agents, (int)$q->post_id);
            }

            if ($isPlatform && in_array($wid, self::ESCALATE_WEBAPP_IDS, true)) {
                try {
                    (new AgentEscalationService())->escalatePostQuestion(
                        $wid, (int)$q->post_id, $isPost ? null : (int)$q->id,
                        (int)$q->user_id, $q->content
                    );
                    error_log("[ExpertAgent] Escalated to admin: post={$q->post_id} wid={$wid}");
                } catch (\Throwable $e) {
                    error_log("[ExpertAgent] Escalation failed: " . $e->getMessage());
                }
                // Ohne Guide-Agent bleibt es bei der reinen Eskalation.
                if (!$agent) {
                    if ($isPost) $this->db->execute("UPDATE posts SET ai_commented = 0 WHERE id = ?", [$q->post_id]);
                    continue;
                }
            }

            if (!$agent) {
                $agent = $this->findBestAgent($q->content, (int)$q->post_id, $agents, (int)($q->asker_fm_id ?? 0));
            }
            if (!$agent) { if ($isPost) $this->db->execute("UPDATE posts SET ai_commented = 0 WHERE id = ?", [$q->post_id]); continue; }

            $allow = $enforcer->shouldAllowReply($intent['intent'], $context['confidence'], $wid);
            $enforcer->logDecision($wid, $q->content, $context, $allow);

            // v3.19: Der Guide hat echte Plattformdaten (CommunityGuideContextService)
            // und darf deshalb auch bei schwachem RAG antworten.
            $isGuide = (($agent->specialty ?? '') === CommunityGuideContextService::GUIDE_SPECIALTY);

            if (!$allow['allow'] && !$isGuide) {
                if ($isPost) $this->db->execute("UPDATE posts SET ai_commented = 0 WHERE id = ?", [$q->post_id]);
                continue;
            }

            $reply = $this->generateExpertResponse($wid, $agent, $q, $context);
            if (!$reply) { if ($isPost) $this->db->execute("UPDATE posts SET ai_commented = 0 WHERE id = ?", [$q->post_id]); continue; }

            // v3.13/v3.16: Werbe-Kennzeichnung garantieren + echte Resource-Titel
            // nachverlinken ($wid aktiviert autoLinkNamedResources, v1.3/v1.4).
            $reply = AdvertLabelEnforcer::enforce($reply, 'de', $wid);

            if ($creditCost > 0) { $this->deductCredits($wid, $creditCost, "KI-Experte: {$agent->display_name} ({$agent->specialty})"); }

            // v3.14: is_ai_reply=1 → KI-Badge im Frontend + EU AI Act Art. 50.
            $commentId = $this->db->insert("INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, is_ai_reply, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())", [$q->post_id, $adminId, $targetId, $reply, $agent->id, $agent->display_name, $agent->avatar_url]);
            $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$q->post_id]);
            $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$agent->id]);

            // v3.19: Guide macht keine Affiliate-Empfehlungen (reine Hilfe).
            if (!$isGuide) {
                try {
                    (new ContextualAffiliateRecommender())->attemptRecommendation($wid, $agent, $q, (int)$commentId, $reply);
                } catch (\Throwable $e) { error_log("[ExpertAgent] AffiliateRec: " . $e->getMessage()); }
            }

            $actType = 'comment';
            if ($agent->can_analyze && $this->isAnalysisRequest($q->content)) $actType = 'expert_analysis';
            elseif ($agent->can_strategize && $this->isStrategyRequest($q->content)) $actType = 'strategy';

            $this->db->insert("INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at) VALUES (?, ?, ?, ?, ?, NOW())", [$wid, $agent->id, $actType, $q->post_id, mb_substr($reply, 0, 500)]);
            try { (new CommentNotificationService())->notify($q->post_id, $commentId, $agent->display_name, $adminId, $agent->id); } catch (\Throwable $e) {}
            $replied++;
        }
        return $replied;
    }

    /**
     * v3.19: Community-Guide fuer Plattform-/Navigationsfragen.
     * Kein Cooldown (Support-Rolle), aber max. 1 Kommentar pro Post.
     */
    private function findGuideAgent(array $agents, int $postId): ?object
    {
        foreach ($agents as $a) {
            if (($a->specialty ?? '') !== CommunityGuideContextService::GUIDE_SPECIALTY) continue;
            $already = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1", [$postId, $a->id]);
            if ($already) continue;
            return $a;
        }
        return null;
    }

    private function findBestAgent(string $question, int $postId, array $agents, int $excludeFmId): ?object
    {
        $qLower = mb_strtolower($question);
        $matchedSpecs = $this->detectQueryTopics($qLower);
        $now = time();
        $eligible = []; $scored = [];
        foreach ($agents as $a) {
            if ((int)$a->id === $excludeFmId) continue;
            // v3.19: Guide antwortet ausschliesslich auf Plattformfragen.
            if (($a->specialty ?? '') === CommunityGuideContextService::GUIDE_SPECIALTY) continue;
            if ($a->last_activity_at && ($now - strtotime($a->last_activity_at)) < self::COOLDOWN_SECONDS) continue;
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
        if (empty($scored)) { if (empty($eligible)) return null; return $eligible[array_rand($eligible)]; }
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

    private function generateExpertResponse(int $wid, object $agent, object $question, ?array $enforcedContext = null): ?string
    {
        $maxChars = max(2000, (int)($agent->max_response_chars ?: 2500));
        $c = $agent->country ?? 'DE'; $isDE = in_array($c, ['DE','AT','CH']);
        $askerFirst = explode(' ', trim($question->asker_name))[0] ?? '';
        $sys = $this->buildAgentPrompt($agent, $isDE, $wid);

        // v3.19: Guide-Modus — kurze, konkrete Navigationsantwort statt
        // Step-by-Step-Fachantwort.
        $isGuide = (($agent->specialty ?? '') === CommunityGuideContextService::GUIDE_SPECIALTY)
                || (($enforcedContext['intent'] ?? '') === 'platform_meta');

        if ($isGuide) {
            $guideMax = min($maxChars, 900);
            $sys .= $isDE
                ? "\n\nMODUS: KURZE HILFE-ANTWORT (Community-Guide)."
                    . "\n- Beginne mit @{$askerFirst} und beantworte die Frage direkt im ersten Satz."
                    . "\n- 2-5 Saetze ODER maximal 3 kurze Schritte. MAX {$guideMax} Zeichen."
                    . "\n- Kein Markdown (kein **bold**, kein ##, keine * Bullets). Plain Text."
                    . "\n- Nenne den exakten Bereichsnamen + den passenden Link aus der"
                    . " COMMUNITY-NAVIGATION weiter unten."
                    . "\n- Keine Fachtipps, kein Verkauf, keine Affiliate-Empfehlung."
                    . "\n- Wenn du es nicht sicher weisst: ehrlich sagen und ans Team verweisen."
                : "\n\nMODE: SHORT HELP ANSWER (community guide). 2-5 sentences or max 3 steps."
                    . " Plain text, no markdown. Max {$guideMax} chars. Use the exact area name"
                    . " and link from the COMMUNITY NAVIGATION below. No sales, no affiliate.";
            $maxChars = $guideMax;
        } elseif ($isDE) {
            $sys .= "\n\nMODUS: KOMPAKTE EXPERTEN-ANTWORT mit Step-by-Step-Anleitung."
                . "\n\nSTRUKTUR:\n- Kurzer Einstieg (1 Satz, optional mit @{$askerFirst})"
                . "\n- 3-5 nummerierte Schritte, pro Schritt MAX 120 Woerter."
                . "\n- Kurzer Abschluss-Satz."
                . "\n\nWICHTIG - FORMATIERUNG (Frontend rendert KEIN Markdown):"
                . "\n- KEIN **bold**, KEIN __underline__, KEIN ## Header, KEIN * Listen-Bullet."
                . "\n- Schritte so: '1. Titel: Beschreibung...' (mit Punkt und Leerzeichen)"
                . "\n- Absaetze durch Leerzeilen trennen."
                . "\n\nREGELN:\n- MAX {$maxChars} Zeichen."
                . "\n- ZWINGEND: Antwort MUSS vollstaendig abgeschlossen sein."
                . "\n- Wenn Platz knapp wird: Schritte zusammenfassen statt neue starten."
                . "\n- Du-Form, konkrete Zahlen, Tools, Aktionen."
                . "\n- KEINE Floskeln, keine Signatur."
                . "\n- Bei Preisfragen: nutze die ANGEBOTSLISTE unten und nenne EXAKTEN Preis + Link."
                . "\n- Bei Empfehlungs-Fragen: pick das passende Angebot aus der Liste."
                . "\n- Erfinde NIE Produkte oder Preise die NICHT in der Liste stehen."
                . "\n- Bei jedem externen Link: direkt dahinter \" (Werbung)\".";
        } else {
            $sys .= "\n\nMODE: COMPACT EXPERT ANSWER. 3-5 numbered steps, max 120 words each. Must be COMPLETE. Plain text, NO markdown. Max {$maxChars} chars."
                . "\nFor price questions: use the OFFER LIST below and give exact price + link."
                . "\nDo NOT invent products or prices."
                . "\nFor every external link: append \" (Ad)\" right after the URL.";
        }

        if (!empty($enforcedContext['context_block'])) {
            $sys .= "\n\n" . $enforcedContext['context_block'];
        }

        // v3.19: Echte Spaces/Kurse + Deeplinks fuer Navigationsfragen.
        if ($isGuide) {
            try { $sys .= CommunityGuideContextService::block($wid, $isDE); }
            catch (\Throwable $e) { error_log("[ExpertAgent] GuideContext: " . $e->getMessage()); }
        }

        // v3.15: Event-/Termin-Fragen — echte Kalenderdaten in den Prompt geben.
        try {
            if (CommunityEventContextService::isEventQuestion((string)$question->content)) {
                $sys .= (new CommunityEventContextService())->buildEventBlock($wid);
            }
        } catch (\Throwable $e) { error_log("[ExpertAgent] EventContext: " . $e->getMessage()); }

        try { $sys .= OfferContextHelper::getOfferBlock($wid); } catch (\Throwable $e) {}

        $skipRecommender = $isGuide;
        if (!empty($enforcedContext['intent']) && $enforcedContext['intent'] === 'platform_meta') $skipRecommender = true;
        if (!empty($enforcedContext['has_platform_info'])) $skipRecommender = true;

        if (!$skipRecommender) {
            try {
                $rec = new ExpertCourseRecommender();
                $recs = $rec->findRelevantCourses($wid, $agent->specialty ?? '', $question->content);
                $promptBlock = $rec->buildPromptBlock($recs);
                if ($promptBlock !== '') $sys .= $promptBlock;
            } catch (\Throwable $e) { error_log("[ExpertAgent] Recommender: " . $e->getMessage()); }
        }

        try {
            $personaType = ($agent->agent_role === 'coach' || $agent->agent_role === 'main_coach') ? 'coach' : 'expert';
            $sys .= AiComplianceTextRules::block($personaType, '', $isDE);
        } catch (\Throwable $e) { error_log("[ExpertAgent] ComplianceRules: " . $e->getMessage()); }

        // v3.16: Echte PDF-Resources/Kurse/Affiliates in den Prompt geben, damit
        // KI-Experten echte Downloads korrekt nennen UND verlinken.
        try { $sys .= AntiHallucinationGuard::block($wid, $isDE); } catch (\Throwable $e) { error_log("[ExpertAgent] AntiHalluc: " . $e->getMessage()); }

        try {
            $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
            $userMsg = $isGuide
                ? "{$question->asker_name} fragt:\n\"{$question->content}\"\n\nDeine kurze, konkrete Hilfe-Antwort (mit Bereichsname + Link):"
                : "{$question->asker_name} fragt:\n\"{$question->content}\"\n\nDeine kompakte Step-by-Step-Antwort (3-5 Schritte, vollstaendig):";
            $r = $ai->chat($sys, [['role'=>'user','content'=>$userMsg]], $model, $wid, $isGuide ? 0.5 : 0.8, $isGuide ? 900 : 2500);
            $reply = trim($r['content'] ?? '');
            if (empty($reply)) return null;
            $reply = self::stripMarkdown($reply);
            return self::enforceCharLimit($reply, $maxChars);
        } catch (\Throwable $e) { error_log("[ExpertAgent] " . $e->getMessage()); return null; }
    }

    private static function stripMarkdown(string $text): string
    {
        $text = preg_replace('/\*\*(.+?)\*\*/s', '$1', $text);
        $text = preg_replace('/__(.+?)__/s', '$1', $text);
        $text = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/s', '$1', $text);
        $text = preg_replace('/^#+\s+/m', '', $text);
        $text = preg_replace('/^[\*\-]\s+/m', '- ', $text);
        $text = preg_replace('/\[([^\]]+)\]\(([^)]+)\)/', '$1: $2', $text);
        return $text;
    }

    private function buildAgentPrompt(object $agent, bool $isDE, int $webappId = 0): string
    {
        $spec = $agent->specialty ?? 'general';
        $specLabel = $isDE ? self::specialtyLabelDE($spec) : $spec;
        $base = !empty($agent->expertise_prompt)
            ? $agent->expertise_prompt
            : ($isDE
                ? "Du bist {$agent->display_name}, Experte fuer {$specLabel}."
                : "You are {$agent->display_name}, expert in {$spec}.");
        $roleLabel = match($agent->agent_role) {
            'support_agent' => $isDE ? 'KI-Assistent' : 'AI Assistant',
            'hybrid'        => 'Community-Experte',
            default         => 'Community-Mitglied'
        };

        $prompt = "{$base}\nROLLE: {$roleLabel}\nFACHGEBIET: {$specLabel}"
            . (!empty($agent->bio) ? "\nBIO: {$agent->bio}" : '')
            . (!empty($agent->writing_style) ? "\nSTIL: {$agent->writing_style}" : '');

        $tone = 'friendly';
        if ($webappId > 0) {
            $cfg = $this->db->queryOne("SELECT expert_tone FROM community_ai_config WHERE webapp_id = ?", [$webappId]);
            if ($cfg && !empty($cfg->expert_tone)) $tone = $cfg->expert_tone;
        }

        $prompt .= $isDE ? $this->toneOverrideDE($tone) : $this->toneOverrideEN($tone);
        return $prompt;
    }

    private function toneOverrideDE(string $tone): string
    {
        $forbidden = "\n- Verbotene Saetze: \"hast du verloren\", \"hoer auf zu traeumen\","
            . "\n  \"schwammig wie Karton\", \"Bullshit\", \"Traeumer\", \"kein Spielzeug\","
            . "\n  \"schmerzhafte Wahrheit\". KEINE Beleidigungen, KEIN Abwerten der Frage.";

        switch ($tone) {
            case 'professional':
                return "\n\n## TONFALL - PROFESSIONELL:"
                    . "\n- Sachlich, neutral, kompetent. Wie ein erfahrener Berater."
                    . "\n- Klare Struktur, praezise Formulierungen." . $forbidden;
            case 'direct':
                return "\n\n## TONFALL - DIREKT:"
                    . "\n- Auf den Punkt, ergebnisfokussiert. Konkrete Empfehlungen."
                    . "\n- Freundlich aber bestimmt. Direkt heisst NICHT unhoeflich." . $forbidden;
            case 'friendly':
            default:
                return "\n\n## TONFALL - FREUNDLICH:"
                    . "\n- Freundlich, respektvoll, hilfsbereit. Wie ein Kollege."
                    . "\n- Nimm jede Frage ernst. Du bist Teil der Community, kein Guru." . $forbidden;
        }
    }

    private function toneOverrideEN(string $tone): string
    {
        switch ($tone) {
            case 'professional':
                return "\n\n## TONE - PROFESSIONAL: Objective, competent. No insults.";
            case 'direct':
                return "\n\n## TONE - DIRECT: To the point, results-focused. No insults.";
            case 'friendly':
            default:
                return "\n\n## TONE - FRIENDLY: Friendly, respectful, helpful. No insults.";
        }
    }

    private static function specialtyLabelDE(string $s): string { return match($s) { 'seo'=>'SEO','copywriting'=>'Copywriting','ads'=>'Bezahlte Werbung','analytics'=>'Datenanalyse','finance'=>'Finanzen','mindset'=>'Mindset','tech'=>'Technik & KI','design'=>'Design & Branding','sales'=>'Vertrieb','strategy'=>'Business-Strategie','content'=>'Content & Social Media','email'=>'E-Mail-Marketing','community'=>'Community-Navigation & Hilfe',default=>$s }; }
    private function isAnalysisRequest(string $t): bool { return (bool)preg_match('/(analy|check|bewert|schau.*an|pruef|audit|review|evaluate)/i', $t); }
    private function isStrategyRequest(string $t): bool { return (bool)preg_match('/(strategi|plan|roadmap|schritt|vorgehen|action plan|aktionsplan)/i', $t); }
    private static function enforceCharLimit(string $text, int $max = 2500): string { $text = trim($text, "\"'\xE2\x80\x9C\xE2\x80\x9D"); if (mb_strlen($text) <= $max) return $text; $cut = mb_substr($text, 0, $max); $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?')); return $lastDot > 40 ? mb_substr($cut, 0, $lastDot + 1) : $cut; }
    private function getAdminId(int $wid): ?int { $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]); if ($a) return (int)$a->id; $t = $this->db->queryOne("SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?", [$wid]); return $t ? (int)$t->owner_user_id : null; }
}
