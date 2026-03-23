<?php
/**
 * glulando.de — Bubble Chat Controller v4.0
 * v4.0: Gender-Erkennung — DB-Feld (male/female/diverse) + Vorname-Heuristik als Fallback.
 *       KI bekommt konkreten Ansprache-Hint: weiblich/maennlich/divers/neutral.
 * v3.9: Ton-Erkennung + DACH-Gruss-Varianten
 * v3.8: Zeitgerechter Gruss
 * v3.7: webapp_credits fuer Admins
 * v3.6: silent context types
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\BubbleCreditGuard;
use Glulando\Services\RagService;
use Glulando\Services\MemberContextService;
use Glulando\Services\CoachMemoryService;
use Glulando\Services\MoodDetectorService;
use Glulando\Services\AgentLearningService;
use Glulando\Services\AgentSentimentService;
use Glulando\Services\AgentMemoryService;
use Glulando\Services\AgentContextStackService;
use Glulando\Services\AgentEscalationService;
use Glulando\Services\SessionContextService;
use Glulando\Services\ProductRecommendationService;
use Glulando\Services\OnboardingPromptHelper;
use Glulando\Services\BubbleEnhancements;
use Glulando\Services\MultiLanguageService;
use Glulando\Services\PromptAnonymizerService;

class BubbleChatController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;
    private BubbleCreditGuard $guard;

    private const SILENT_TYPES = ['admin_home_greeting', 'admin_explore'];

    // v4.0: Bekannte weibliche Vornamen (DACH, haeufig)
    private const FEMALE_NAMES = [
        'anna','lena','laura','maria','sarah','julia','lisa','sophie','hannah','lea','emma','nina',
        'mia','claire','claudia','petra','sabine','monika','andrea','stefanie','katharina','jasmin',
        'melanie','nadine','jessica','sandra','karin','jennifer','susanne','birgit','anja','tanja',
        'eva','helga','brigitte','ursula','ingrid','margit','renate','hildegard','gertrude','elfriede',
        'leonie','amelie','lara','nora','maja','johanna','luisa','alina','selina','valentina','vanessa',
        'michelle','chantal','mandy','jacqueline','marina','elena','natalia','tatjana','olga','irina',
    ];

    // v4.0: Bekannte maennliche Vornamen (DACH, haeufig)
    private const MALE_NAMES = [
        'michael','thomas','andreas','stefan','christian','markus','peter','jan','daniel','tobias',
        'sebastian','alex','alexander','florian','martin','oliver','matthias','max','maximilian',
        'felix','simon','julian','lukas','tim','ben','noah','leon','paul','luca','nico','niklas',
        'philipp','david','kevin','dennis','patrick','marc','marco','robert','christoph','hans',
        'werner','dieter','helmut','manfred','rainer','juergen','horst','walter','heinz','gerhard',
        'franz','karl','norbert','bernd','uwe','frank','joerg','holger','torsten','dirk','sven',
        'luigi','giuseppe','giovanni','ibrahim','mehmet','mustafa','ali','hassan','ahmed','mohammed',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
        $this->guard = new BubbleCreditGuard();
    }

    public function message(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $msg = trim($input['message'] ?? '');
        if (empty($msg) || mb_strlen($msg) > 5000) {
            Response::error('Nachricht erforderlich (max 5000 Zeichen).', 422); return;
        }

        $context  = $input['context'] ?? [];
        $ctxType  = $context['type'] ?? '';
        $isSilent = in_array($ctxType, self::SILENT_TYPES);

        $creditCheck = $this->guard->checkChatCost($user->sub, $wid);
        if (!$creditCheck['free']) {
            $cost = $creditCheck['cost'];
            if ($this->credits->getBalance($user->sub, $wid) < $cost && $this->credits->getWebappBalance($wid) < $cost) {
                Response::error('Nicht genug Credits.', 402); return;
            }
        }

        $sentiment  = AgentSentimentService::analyze($msg);
        $mood       = MoodDetectorService::detect($msg);
        $memberLang = MultiLanguageService::detect($msg);
        $intentHint = BubbleEnhancements::detectIntent($msg);
        $coach      = $this->loadCoachConfig($wid);

        if (!$isSilent && AgentEscalationService::isUserRequesting($msg)) {
            $this->handleEscalation($user->sub, $wid, $msg, 'user_requested');
            Response::success([
                'message'  => "Ich merke, hier braucht es persoenliche Betreuung. Ich leite das an {$coach['name']} weiter.",
                'escalated'=> true,
                'credits'  => ['used' => 0, 'balance' => $this->credits->getBalance($user->sub, $wid)],
            ]);
            return;
        }

        $userRow  = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $userRole = $userRow->role ?? 'member';

        $buddyBlock     = '';
        $recommendation = null;
        try { $buddyBlock = BubbleEnhancements::checkBuddyMatch($wid, $user->sub, $msg); } catch (\Exception $e) {}
        try {
            $history   = $this->ai->getChatHistory($wid, $user->sub, 'coach', 10);
            $recentCtx = $msg . ' ' . implode(' ', array_map(fn($h) => $h['content'], array_slice($history, -4)));
            $recommendation = (new ProductRecommendationService())->getBestMatch($wid, $user->sub, $recentCtx);
        } catch (\Exception $e) {}

        $systemPrompt = $this->buildPrompt($coach, $user->sub, $wid, $mood, $recommendation, $buddyBlock, $msg, $memberLang, $intentHint, $userRole);

        try { $memService = new AgentMemoryService(); $mb = $memService->getFullContext($user->sub, $wid); if ($mb) $systemPrompt .= "\n\n---\n\n" . $mb; } catch (\Throwable $e) {}
        try { $cb = (new AgentContextStackService())->getPromptBlock($user->sub, $wid); if ($cb) $systemPrompt .= "\n\n---\n\n" . $cb; } catch (\Throwable $e) {}
        if (!empty($sentiment['prompt_addon'])) $systemPrompt .= "\n\n---\n\n" . $sentiment['prompt_addon'];

        $ragUsed = false;
        try {
            $chunks = (new RagService())->retrieve($wid, $msg);
            if (!empty($chunks)) { $systemPrompt .= "\n\n" . (new RagService())->buildContextBlock($chunks); $ragUsed = true; }
        } catch (\Exception $e) {}

        if (!empty($context['page_content'])) {
            $systemPrompt .= "\n\nAKTUELLE SEITE ({$ctxType}, " . ($context['page'] ?? '') . "):\nTitel: " . ($context['page_title'] ?? '') . "\n" . mb_substr(strip_tags($context['page_content']), 0, 3000);
        }

        $fullHistory  = $isSilent ? [] : $this->ai->getChatHistory($wid, $user->sub, 'coach', 20);
        $anon         = new PromptAnonymizerService();
        $anonPrompt   = $anon->anonymize($systemPrompt, $user->sub, $wid);
        $anonMessages = $anon->anonymizeMessages(
            array_merge($fullHistory, [['role' => 'user', 'content' => $msg]]),
            $user->sub, $wid
        );

        try {
            $result = $this->ai->chat($anonPrompt, $anonMessages, $this->ai->resolveModel($wid, 'coaching'), $wid, 0.7);
        } catch (\RuntimeException $e) { Response::error('KI-Fehler: ' . $e->getMessage(), 502); return; }

        $result['content'] = $anon->restore($result['content']);
        $chargeResult = $this->guard->chargeIfNeeded($user->sub, $wid, 'Bubble: ' . mb_substr($msg, 0, 50));
        $newBalance   = $chargeResult['balance'] ?? $this->credits->getBalance($user->sub, $wid);

        if (!$isSilent) {
            $this->ai->saveMessage($wid, $user->sub, 'coach', 'user', $msg);
            $this->ai->saveMessage($wid, $user->sub, 'coach', 'assistant', $result['content'], $result['tokens_used'], $result['model']);
            try {
                $memService = $memService ?? new AgentMemoryService();
                $admin      = $this->db->queryOne("SELECT user_id FROM webapps WHERE id = ?", [$wid]);
                $sessionId  = $memService->getOrCreateBubbleSession($user->sub, $wid, $admin->user_id ?? 0);
                $memService->saveMessage($sessionId, $user->sub, $msg, false, $sentiment['sentiment']);
                $memService->saveMessage($sessionId, $admin->user_id ?? 0, $result['content'], true);
                if ($memService->shouldSummarize($sessionId)) {
                    try {
                        if ($this->guard->hasEnough($wid, 'bubble_memory_summary')) {
                            $msgs        = $memService->getMessagesForSummary($sessionId);
                            $summaryText = implode("\n", array_map(fn($m) => ($m->is_ai_generated ? 'Coach' : 'User') . ': ' . mb_substr($m->content, 0, 200), $msgs));
                            $summaryRes  = $this->ai->chat('Fasse diesen Chat-Verlauf in 2-3 kurzen Saetzen zusammen.', [['role'=>'user','content'=>$summaryText]], 'claude-haiku', $wid, 0.3);
                            if (!empty($summaryRes['content'])) { $memService->saveSummary($msgs[0]->id, $summaryRes['content']); $this->guard->consume($wid, 'bubble_memory_summary', 'Chat-Zusammenfassung'); }
                        }
                    } catch (\Throwable $e) {}
                }
            } catch (\Throwable $e) {}
        }

        $responseText = $result['content'];
        if (!$isSilent) {
            try { $responseText = (new CoachMemoryService())->extractAndSaveFromResponse($user->sub, $wid, $responseText); } catch (\Exception $e) {}
            if ($recommendation) { try { (new ProductRecommendationService())->trackRecommendationShown($wid, $user->sub, $recommendation['id'], $recommendation['relevance']); } catch (\Exception $e) {} }
            try { ProductRecommendationService::logEvent($wid, 'question_answered', $user->sub, null, 0, $chargeResult['cost'] ?? 0); } catch (\Exception $e) {}
            try { $s = new SessionContextService(); $s->saveLastAction($user->sub, $wid, $context['page'] ?? '/'); if ($this->isDeferSignal($msg)) { $t = $this->extractDeferredTask($msg); if ($t) $s->deferTask($user->sub, $wid, $t, 24); } } catch (\Exception $e) {}
            try { $l = new AgentLearningService(); $tp = $this->extractTopic($msg); if ($tp) $l->learnTopicPopularity($wid, $tp); $l->learnMemberEngagement($wid, $user->sub, 'bubble_chat'); } catch (\Exception $e) {}
            if ($sentiment['should_escalate']) $this->handleEscalation($user->sub, $wid, $msg, 'sentiment_critical');
            if (MoodDetectorService::shouldAlertAdmin($mood['mood'], $mood['score'])) $this->sendChurnAlert($wid, $user->sub, $msg);
        }

        Response::success([
            'message'    => $responseText,
            'model'      => $result['model'],
            'tokens'     => $result['tokens_used'],
            'rag_used'   => $ragUsed,
            'mood'       => $mood['mood'],
            'sentiment'  => $sentiment['sentiment'],
            'lang'       => $memberLang,
            'coach_name' => $coach['name'],
            'credits'    => [
                'used'           => $chargeResult['cost'] ?? 0,
                'balance'        => $newBalance,
                'free_remaining' => $creditCheck['remaining_free'] ?? 0,
                'was_free'       => $chargeResult['charged'] === false && ($chargeResult['warning'] ?? '') !== 'no_credits',
            ],
            'pii_protected' => $anon->getReplacementCount(),
        ]);
    }

    private function handleEscalation(int $userId, int $wid, string $msg, string $reason): void
    {
        try {
            $esc        = new AgentEscalationService();
            $memService = new AgentMemoryService();
            $admin      = $this->db->queryOne("SELECT user_id FROM webapps WHERE id = ?", [$wid]);
            $sessionId  = $memService->getOrCreateBubbleSession($userId, $wid, $admin->user_id ?? 0);
            $esc->escalate($userId, $wid, $sessionId, $reason, mb_substr($msg, 0, 300));
        } catch (\Throwable $e) { error_log("Escalation failed: " . $e->getMessage()); }
    }

    private function loadCoachConfig(int $wid): array
    {
        $w = $this->db->queryOne("SELECT name, bubble_coach_name FROM webapps WHERE id = ?", [$wid]);
        $n = 'KI-Coach';
        if ($w) { $n = $w->bubble_coach_name ?: $w->name ?: 'KI-Coach'; }
        $s = $this->ai->getWebappAiSettings($wid);
        return [
            'name'        => $n,
            'style'       => 'motivierend',
            'persona'     => ($s && !empty($s->agent_persona)) ? $s->agent_persona : '',
            'base_prompt' => ($s && !empty($s->base_prompt)) ? $s->base_prompt : '',
        ];
    }

    /**
     * v4.0: Gender-Erkennung.
     * Prioritaet: 1) DB-Feld users.gender  2) Vorname-Heuristik  3) neutral
     * Gibt Prompt-Anweisung fuer korrekte Ansprache zurueck.
     */
    private function buildGenderHint(?string $dbGender, string $firstName): string
    {
        $gender = $dbGender; // aus DB: 'male' | 'female' | 'diverse' | null

        if (!$gender && $firstName) {
            $fn = mb_strtolower(trim($firstName));
            if (in_array($fn, self::FEMALE_NAMES, true))      $gender = 'female';
            elseif (in_array($fn, self::MALE_NAMES, true))    $gender = 'male';
        }

        switch ($gender) {
            case 'female':
                return "GESCHLECHT: weiblich. Spreche die Person mit weiblicher Anrede an (z.B. 'du', kein generisches Maskulinum). Bei Berufen/Rollen feminine Form verwenden wo natuerlich (z.B. Unternehmerin, Administratorin). Warmer, empatischer Ton ist willkommen.";
            case 'male':
                return "GESCHLECHT: maennlich. Spreche die Person mit maennlicher Anrede an (z.B. 'du', maennliche Formen bei Rollen wo natuerlich). Direkt und klar.";
            case 'diverse':
                return "GESCHLECHT: divers/nicht-binaer. Verwende geschlechtsneutrale Sprache: kein Maskulinum, kein Femininum. Nutze neutrale Formulierungen (z.B. 'du als Person', 'deine Arbeit', keine genusierten Berufsbezeichnungen). Respektvoll und inklusiv.";
            default:
                return "GESCHLECHT: unbekannt. Verwende geschlechtsneutrale Sprache — keine Annahmen ueber das Geschlecht der Person treffen. 'Du' und neutrale Formulierungen bevorzugen.";
        }
    }

    /**
     * v3.9: Ton-Erkennung aus der Nachricht des Users.
     */
    private function buildToneHint(string $msg): string
    {
        $l = mb_strtolower($msg);
        $scores = ['humor' => 0, 'energisch' => 0, 'einfuehlsam' => 0, 'professionell' => 0];

        if (preg_match('/haha|hehe|hihi|lol|xd|😂|🤣|😄|😅|😁|witzig|lustig|spass|joke/', $l)) $scores['humor'] += 3;
        if (preg_match('/\?\?\?|!!!|:-\)|;\)|:D|xD/', $msg)) $scores['humor'] += 2;
        if (substr_count($msg, '!') >= 3) $scores['humor'] += 1;

        if (preg_match('/mega|krass|hammer|lets go|let\'s go|feuer|boom|🔥|💪|🚀|genial|brutal|bombe/', $l)) $scores['energisch'] += 3;
        if (preg_match('/\b[A-Z]{3,}\b/', $msg)) $scores['energisch'] += 2;
        if (substr_count($msg, '!') >= 2 && !preg_match('/traurig|schwer|hilf/', $l)) $scores['energisch'] += 1;

        if (preg_match('/traurig|schwer|belastet|angst|sorge|stress|ueberfordert|erschoepft|muede|schlimm|weinen|😢|😭|💔|😔/', $l)) $scores['einfuehlsam'] += 3;
        if (preg_match('/ich fuehle|ich bin gerade|ehrlich gesagt|unter uns|vertrauen/', $l)) $scores['einfuehlsam'] += 2;

        if (preg_match('/bitte|koennte|wuerden|haetten|analyse|strategie|report|bericht|kpi|metrik|optimier/', $l)) $scores['professionell'] += 2;
        if (mb_strlen($msg) > 120 && substr_count($msg, '.') >= 2) $scores['professionell'] += 2;
        if (!preg_match('/!|😂|haha|krass|mega/', $l)) $scores['professionell'] += 1;

        arsort($scores);
        $top = array_key_first($scores);
        if ($scores[$top] < 2) return '';

        $hints = [
            'humor'        => "TON DES USERS: locker und humorvoll. Antworte witzig, mit Leichtigkeit, gerne auch mit einem Augenzwinkern. Bleib dabei hilfreich.",
            'energisch'    => "TON DES USERS: energisch und motiviert. Matche diese Energie! Kurze knackige Saetze, Ausrufezeichen. Feuer zurueck!",
            'einfuehlsam'  => "TON DES USERS: emotional oder belastet. Sei einfuehlsam, warmherzig. Erst Empathie, dann sachlich helfen.",
            'professionell'=> "TON DES USERS: sachlich und professionell. Strukturiert, praezise, konkrete Zahlen, klare Empfehlungen. Kein Small Talk.",
        ];
        return $hints[$top] ?? '';
    }

    /**
     * v3.9: Zeitblock mit DACH-Gruss-Varianten.
     */
    private function getTimeBlock(string $toneHint = ''): string
    {
        $days   = ['Sonntag','Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag'];
        $months = ['Januar','Februar','Maerz','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
        $now    = new \DateTime('now', new \DateTimeZone('Europe/Berlin'));
        $h      = (int)$now->format('H');

        if ($h >= 5 && $h < 11)       $greets = 'Moin, Moin Moin, Guten Morgen, Na du Frueher!, Servus, Hey';
        elseif ($h >= 11 && $h < 14)  $greets = 'Mahlzeit!, Moin, Hallo, Hey, Servus';
        elseif ($h >= 14 && $h < 18)  $greets = 'Servus, Grueezi, Hallo, Hey, Moin';
        elseif ($h >= 18 && $h < 23)  $greets = 'N Abend!, Servus, Moin, Guten Abend, Hey';
        else                           $greets = 'Hey, Hallo, Moin';

        $timeStr  = "ZEIT: ".$days[(int)$now->format('w')].", ".$now->format('d').". ".$months[(int)$now->format('n')-1]." ".$now->format('Y, H:i')." (Europe/Berlin)";
        $greetStr = "GRUSS-OPTIONEN (passend zum Ton waehlen): {$greets}. Keinen generischen Gruss wenn ein passenderer verfuegbar ist.";
        return $timeStr . "\n" . $greetStr;
    }

    private function getAdminDashboardBlock(int $wid): string
    {
        $tid = $GLOBALS['tenant_id'] ?? null;
        if (!$tid) return '';
        try {
            $m        = $this->db->queryOne("SELECT COUNT(*) as total, SUM(CASE WHEN created_at >= CURDATE() THEN 1 ELSE 0 END) as new_today, SUM(CASE WHEN last_login_at >= CURDATE() THEN 1 ELSE 0 END) as active_today, SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active_7d, SUM(CASE WHEN access_level='premium' THEN 1 ELSE 0 END) as premium FROM users WHERE tenant_id=? AND role IN ('member','free')", [$tid]);
            $courses  = $this->db->queryOne("SELECT COUNT(*) as cnt FROM courses WHERE webapp_id=?", [$wid]);
            $webinars = $this->db->queryOne("SELECT COUNT(*) as cnt FROM webinars WHERE webapp_id=?", [$wid]);
            $vsls     = $this->db->queryOne("SELECT COUNT(*) as cnt FROM vsls WHERE webapp_id=?", [$wid]);
            $funnels  = $this->db->queryOne("SELECT COUNT(*) as cnt FROM funnels WHERE webapp_id=?", [$wid]);
            $lps      = $this->db->queryOne("SELECT COUNT(*) as cnt FROM landing_pages WHERE webapp_id=?", [$wid]);
            $cr       = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id=?", [$wid]);
            $crUse    = $this->db->queryOne("SELECT COALESCE(SUM(ABS(amount)),0) as used FROM credit_transactions WHERE webapp_id=? AND type='usage' AND created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)", [$wid]);
            $posts24  = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)", [$wid]);
            $chats24  = $this->db->queryOne("SELECT COUNT(*) as cnt FROM chat_messages WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)", [$wid]);
            $l   = ["DEINE PLATTFORM-DATEN (live DB):"];
            $l[] = "Members: ".(int)($m->total??0)." gesamt, ".(int)($m->new_today??0)." neu heute, ".(int)($m->active_today??0)." aktiv heute, ".(int)($m->active_7d??0)." aktiv 7d, ".(int)($m->premium??0)." Premium";
            $l[] = "Inhalte: ".(int)($courses->cnt??0)." Kurse, ".(int)($webinars->cnt??0)." Webinare, ".(int)($vsls->cnt??0)." VSLs, ".(int)($funnels->cnt??0)." Funnels, ".(int)($lps->cnt??0)." Landing Pages";
            $l[] = "Credits: ".(int)($cr->balance??0)." Guthaben, ".(int)($crUse->used??0)." verbraucht (30d)";
            $l[] = "24h: ".(int)($posts24->cnt??0)." Posts, ".(int)($chats24->cnt??0)." KI-Chats";
            $recent = $this->db->query("SELECT name, email, access_level, created_at FROM users WHERE tenant_id=? AND role IN ('member','free') ORDER BY created_at DESC LIMIT 5", [$tid]);
            if (!empty($recent)) { $ml=[]; foreach($recent as $rm){$ml[]=($rm->name?:$rm->email).' ('.$rm->access_level.', seit '.date('d.m.Y',strtotime($rm->created_at)).')';} $l[]="Neueste: ".implode('; ',$ml); }
            $tc = $this->db->query("SELECT c.title, COUNT(DISTINCT cp.user_id) as enrolled FROM courses c LEFT JOIN course_progress cp ON cp.course_id=c.id WHERE c.webapp_id=? GROUP BY c.id,c.title ORDER BY enrolled DESC LIMIT 5", [$wid]);
            if (!empty($tc)) { $cl=[]; foreach($tc as $c){$cl[]=$c->title.' ('.(int)$c->enrolled.')';} $l[]="Top-Kurse: ".implode(', ',$cl); }
            $l[] = "Nutze Plattform-Daten fuer konkrete Antworten.";
            return implode("\n", $l);
        } catch (\Exception $e) { return ''; }
    }

    private function getMemberContextBlock(int $userId, int $wid): string
    {
        try {
            $l  = [];
            $cp = $this->db->query("SELECT c.title, cp.progress_percent, cp.completed FROM course_progress cp JOIN courses c ON c.id=cp.course_id WHERE cp.user_id=? AND c.webapp_id=? ORDER BY cp.updated_at DESC LIMIT 5", [$userId, $wid]);
            if (!empty($cp)) { $cl=[]; foreach($cp as $c){$cl[]=$c->title.': '.(int)$c->progress_percent.'%'.($c->completed?' (fertig)':'');} $l[]="Deine Kurse: ".implode(', ',$cl); }
            $pc = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE webapp_id=? AND user_id=?", [$wid, $userId]);
            if ($pc && (int)$pc->cnt > 0) $l[] = "Deine Posts: ".(int)$pc->cnt;
            return empty($l) ? '' : "DEINE DATEN:\n".implode("\n",$l);
        } catch (\Exception $e) { return ''; }
    }

    private function buildPrompt(array $coach, int $userId, int $wid, array $mood, ?array $rec, string $buddyBlock, string $msg, string $lang='de', string $intentHint='', string $userRole='member'): string
    {
        $name    = $coach['name'];
        $isAdmin = in_array($userRole, ['admin','superadmin']);
        $p       = [];

        $toneHint = $this->buildToneHint($msg);

        $p[] = $isAdmin
            ? "Du bist {$name} -- KI-Business-Assistent fuer den Admin. Deutsch, du/dein.\nStil: Professionell, datengetrieben, proaktiv. Passe Ton und Ansprache dynamisch an."
            : "Du bist {$name} -- persoenlicher Coach. Deutsch, du/dein.\nStil: Motivierend, flexibel — pass dich dem Ton des Users an.";

        if (!empty($coach['persona']))     $p[] = "PERSOENLICHKEIT:\n".$coach['persona'];
        if (!empty($coach['base_prompt'])) $p[] = $coach['base_prompt'];
        if (!empty($toneHint))             $p[] = $toneHint;
        if (!empty($intentHint))           $p[] = $intentHint;

        $langHint = MultiLanguageService::getPromptHint($lang,'de');
        if ($langHint) $p[] = $langHint;
        if (!empty($mood['prompt_hint'])) $p[] = $mood['prompt_hint'];
        if (!empty($buddyBlock))          $p[] = $buddyBlock;

        if ($isAdmin) { $db=$this->getAdminDashboardBlock($wid); if($db) $p[]=$db; }
        else          { $mb=$this->getMemberContextBlock($userId,$wid); if($mb) $p[]=$mb; }

        try { $pb=BubbleEnhancements::getPendingBuddies($wid,$userId); if($pb) $p[]=$pb; } catch(\Exception $e){}
        try { $ob=OnboardingPromptHelper::getPromptBlock($userId,$wid); if($ob) $p[]=$ob; } catch(\Exception $e){}
        try { $lb=(new AgentLearningService())->getPromptBlock($wid); if($lb) $p[]=$lb; } catch(\Exception $e){}
        try { $sb=(new SessionContextService())->getPromptBlock($userId,$wid); if($sb) $p[]=$sb; } catch(\Exception $e){}
        try { $mcb=(new MemberContextService())->getContextBlock($userId,$wid); if($mcb) $p[]=$mcb; } catch(\Exception $e){}

        if ($rec && !in_array($mood['mood'],['churn','frustration'])) $p[]=(new ProductRecommendationService())->getRecommendationPromptBlock($rec);

        // v4.0: Gender + Vorname aus DB laden
        $un        = $this->db->queryOne("SELECT name, first_name, gender FROM users WHERE id = ?", [$userId]);
        $userName  = $un->first_name ?? ($un->name ?? 'User');
        $dbGender  = $un->gender ?? null;
        $genderHint = $this->buildGenderHint($dbGender, $userName);

        $p[] = "Sprichst mit: ".$userName.($isAdmin?" (Admin)":"").". Mit Namen ansprechen.";
        $p[] = $genderHint;

        $creditBalance = $isAdmin ? $this->credits->getWebappBalance($wid) : $this->credits->getBalance($userId, $wid);
        $p[] = "Credits verfuegbar: ".$creditBalance;
        $p[] = $this->getTimeBlock($toneHint);

        $p[] = $isAdmin
            ? "REGELN:\n- Kurz, Chat-Format.\n- Nutze Plattform-Daten + Seiteninhalt.\n- Exakte Zahlen bei Statistik.\n- Proaktiv naechste Schritte vorschlagen.\n- GEDAECHTNIS: [MEMORY:Key:Value] max 1/Antwort.\n- AKTIONEN: ##ACTIONS##[{\"label\":\"...\",\"action\":\"navigate|followup\",\"target\":\"...\"}]##ACTIONS##"
            : "REGELN:\n- Kurz (100-250 Woerter), Chat.\n- Konkrete naechste Schritte.\n- Ehrlich, ermutigend.\n- GEDAECHTNIS: [MEMORY:Key:Value] max 1/Antwort.\n- AKTIONEN: ##ACTIONS##[{\"label\":\"...\",\"action\":\"navigate|followup|habit\",\"target\":\"...\"}]##ACTIONS##";

        return implode("\n\n---\n\n", $p);
    }

    private function isDeferSignal(string $m): bool { $l=mb_strtolower($m); foreach(['spaeter','morgen','naechste woche','mach ich noch','nicht jetzt','ein andermal','irgendwann','later','tomorrow'] as $s){if(mb_strpos($l,$s)!==false)return true;} return false; }
    private function extractDeferredTask(string $m): ?string { $c=trim(preg_replace('/\s+/',' ',preg_replace('/\b(spaeter|morgen|naechste woche|mach ich noch|gleich|irgendwann|later|tomorrow)\b/i','',$m))); return mb_strlen($c)>5?mb_substr($c,0,200):null; }
    private function extractTopic(string $m): ?string { $l=mb_strtolower($m); $t=['ernaehrung'=>['ernaehrung','essen','kalorien','protein','abnehmen'],'training'=>['training','workout','sport','fitness'],'mindset'=>['mindset','motivation','angst','zweifel'],'business'=>['business','umsatz','kunden','marketing','funnel'],'technik'=>['technik','tool','software','website','app']]; foreach($t as $tp=>$ks){foreach($ks as $k){if(mb_strpos($l,$k)!==false)return $tp;}} return null; }
    private function sendChurnAlert(int $w, int $u, string $m): void { try { $mb=$this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?",[$u]); $fn=$mb->first_name??($mb->name??'?'); $as=$this->db->query("SELECT u.id FROM users u WHERE u.tenant_id=(SELECT tenant_id FROM webapps WHERE id=?) AND u.role='admin' LIMIT 3",[$w]); foreach($as as $a){$this->db->insert("INSERT INTO notifications (webapp_id,user_id,type,title,message,created_at) VALUES(?,?,'churn_alert',?,?,NOW())",[$w,$a->id,"Churn: ".$fn,mb_substr($m,0,120)]);} } catch(\Exception $e){} }
}
