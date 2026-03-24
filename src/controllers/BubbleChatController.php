<?php
/**
 * glulando.de — Bubble Chat Controller v4.6
 * v4.6: VA-Integration — KI kann Aktionen auf Seiten ausfuehren via ##VA_ACTION##
 * v4.5: Action-Chip Prompt Fix — konkrete Beispiele statt Platzhalter, keine Endlos-Fragen
 * v4.4: PlatformSummaryService — KI kennt alle Seiten-Daten
 * v4.3: Aktionen immer als followup
 * v4.2: messageWithImage() Vision + Ad-Memory
 * v4.1: balance-Fix Admins
 * v4.0: Gender-Erkennung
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
use Glulando\Services\EncryptionService;
use Glulando\Services\PlatformSummaryService;
use Glulando\Services\VaPromptService;

class BubbleChatController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;
    private BubbleCreditGuard $guard;

    private const SILENT_TYPES = ['admin_home_greeting', 'admin_explore'];

    private const FEMALE_NAMES = [
        'anna','lena','laura','maria','sarah','julia','lisa','sophie','hannah','lea','emma','nina',
        'mia','claire','claudia','petra','sabine','monika','andrea','stefanie','katharina','jasmin',
        'melanie','nadine','jessica','sandra','karin','jennifer','susanne','birgit','anja','tanja',
        'eva','helga','brigitte','ursula','ingrid','margit','renate','hildegard','gertrude','elfriede',
        'leonie','amelie','lara','nora','maja','johanna','luisa','alina','selina','valentina','vanessa',
        'michelle','chantal','mandy','jacqueline','marina','elena','natalia','tatjana','olga','irina',
    ];
    private const MALE_NAMES = [
        'michael','thomas','andreas','stefan','christian','markus','peter','jan','daniel','tobias',
        'sebastian','alex','alexander','florian','martin','oliver','matthias','max','maximilian',
        'felix','simon','julian','lukas','tim','ben','noah','leon','paul','luca','nico','niklas',
        'philipp','david','kevin','dennis','patrick','marc','marco','robert','christoph','hans',
        'werner','dieter','helmut','manfred','rainer','juergen','horst','walter','heinz','gerhard',
        'franz','karl','norbert','bernd','uwe','frank','joerg','holger','torsten','dirk','sven',
        'luigi','giuseppe','giovanni','ibrahim','mehmet','mustafa','ali','hassan','ahmed','mohammed',
    ];
    private const AD_KEYWORDS = [
        'facebook ads','facebook werbung','instagram ads','google ads','tiktok ads',
        'werbung schalten','werbeanzeige','ad budget','werbebudget','ads schalten',
        'kampagne starten','retargeting','lookalike','cpm','cpc','roas','conversion',
        'paid traffic','paid ads','meta ads','youtube ads',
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

        $input    = json_decode(file_get_contents('php://input'), true) ?: [];
        $msg      = trim($input['message'] ?? '');
        if (empty($msg) || mb_strlen($msg) > 5000) { Response::error('Nachricht erforderlich.', 422); return; }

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
            Response::success(['message' => "Ich merke, hier braucht es persoenliche Betreuung. Ich leite das an {$coach['name']} weiter.", 'escalated' => true, 'credits' => ['used' => 0, 'balance' => $this->credits->getWebappBalance($wid)]]);
            return;
        }

        $userRow  = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $userRole = $userRow->role ?? 'member';
        $isAdmin  = in_array($userRole, ['admin', 'superadmin']);

        $buddyBlock = ''; $recommendation = null;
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
        try { $chunks = (new RagService())->retrieve($wid, $msg); if (!empty($chunks)) { $systemPrompt .= "\n\n" . (new RagService())->buildContextBlock($chunks); $ragUsed = true; } } catch (\Exception $e) {}

        if (!empty($context['page_content'])) {
            $systemPrompt .= "\n\nAKTUELLE SEITE ({$ctxType}, " . ($context['page'] ?? '') . "):\nTitel: " . ($context['page_title'] ?? '') . "\n" . mb_substr(strip_tags($context['page_content']), 0, 3000);
        }

        /* v4.6: VA-Aktionen — wenn Frontend can_do sendet, VA-Prompt hinzufuegen */
        $canDo = $context['can_do'] ?? '';
        if (!empty($canDo)) {
            try { $vaBlock = VaPromptService::getPromptBlock($canDo); if ($vaBlock) $systemPrompt .= "\n\n" . $vaBlock; } catch (\Throwable $e) {}
        }

        $fullHistory  = $isSilent ? [] : $this->ai->getChatHistory($wid, $user->sub, 'coach', 20);
        $anon         = new PromptAnonymizerService();
        $anonPrompt   = $anon->anonymize($systemPrompt, $user->sub, $wid);
        $anonMessages = $anon->anonymizeMessages(array_merge($fullHistory, [['role' => 'user', 'content' => $msg]]), $user->sub, $wid);

        try {
            $result = $this->ai->chat($anonPrompt, $anonMessages, $this->ai->resolveModel($wid, 'coaching'), $wid, 0.7);
        } catch (\RuntimeException $e) { Response::error('KI-Fehler: ' . $e->getMessage(), 502); return; }

        $result['content'] = $anon->restore($result['content']);
        $chargeResult = $this->guard->chargeIfNeeded($user->sub, $wid, 'Bubble: ' . mb_substr($msg, 0, 50));
        $newBalance   = $this->resolveBalance($chargeResult, $isAdmin, $user->sub, $wid);

        if (!$isSilent) {
            $this->ai->saveMessage($wid, $user->sub, 'coach', 'user', $msg);
            $this->ai->saveMessage($wid, $user->sub, 'coach', 'assistant', $result['content'], $result['tokens_used'], $result['model']);
            $this->runAfterSend($user->sub, $wid, $msg, $result['content'], $sentiment, $mood, $recommendation, $chargeResult, $context);
        }

        $responseText = $result['content'];
        if (!$isSilent) { try { $responseText = (new CoachMemoryService())->extractAndSaveFromResponse($user->sub, $wid, $responseText); } catch (\Exception $e) {} }

        Response::success([
            'message'       => $responseText,
            'model'         => $result['model'],
            'tokens'        => $result['tokens_used'],
            'rag_used'      => $ragUsed,
            'mood'          => $mood['mood'],
            'sentiment'     => $sentiment['sentiment'],
            'lang'          => $memberLang,
            'coach_name'    => $coach['name'],
            'credits'       => ['used' => $chargeResult['cost'] ?? 0, 'balance' => $newBalance, 'free_remaining' => $creditCheck['remaining_free'] ?? 0, 'was_free' => $chargeResult['charged'] === false && ($chargeResult['warning'] ?? '') !== 'no_credits'],
            'pii_protected' => $anon->getReplacementCount(),
        ]);
    }

    public function messageWithImage(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $input     = json_decode(file_get_contents('php://input'), true) ?: [];
        $msg       = trim($input['message'] ?? 'Analysiere dieses Bild.');
        $imageB64  = $input['image_base64'] ?? '';
        $mediaType = $input['media_type'] ?? 'image/jpeg';

        if (empty($imageB64)) { Response::error('Kein Bild vorhanden.', 422); return; }
        if (!in_array($mediaType, ['image/jpeg','image/png','image/gif','image/webp'])) { Response::error('Ungueltiger Bildtyp.', 422); return; }

        $cost = 3;
        $userBalance   = $this->credits->getBalance($user->sub, $wid);
        $webappBalance = $this->credits->getWebappBalance($wid);
        if ($userBalance < $cost && $webappBalance < $cost) { Response::error('Nicht genug Credits. Bild-Analyse kostet 3 Credits.', 402); return; }

        $userRow  = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $coach    = $this->loadCoachConfig($wid);
        $un       = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$user->sub]);
        $userName = $un->first_name ?? ($un->name ?? 'User');

        $systemPrompt  = "Du bist {$coach['name']} — KI-Business-Assistent. Analysiere das hochgeladene Bild.\n";
        $systemPrompt .= "Admin: {$userName}. Antworte auf Deutsch, klar und praxisnah.\n";
        $systemPrompt .= "Wenn es sich um eine Werbeanzeige handelt: Analysiere Zielgruppe, Hook, CTA, geschaetzten CPM/CPC und gib konkrete Optimierungsvorschlaege.\n";
        $systemPrompt .= "GEDAECHTNIS: Wenn der Admin Werbung macht, speichere: [MEMORY:marketing_channel:platform_name]";

        $apiKey = $this->resolveGeminiKey($wid);
        if (!$apiKey) { Response::error('Kein Gemini API-Key konfiguriert.', 503); return; }

        $payload = ['systemInstruction' => ['parts' => [['text' => $systemPrompt]]], 'contents' => [['role' => 'user', 'parts' => [['text' => $msg], ['inline_data' => ['mime_type' => $mediaType, 'data' => $imageB64]]]]], 'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 1500]];
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$apiKey}";
        $ch  = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
        $body     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode >= 400) { $d = json_decode($body, true); Response::error('Bild-Analyse fehlgeschlagen: ' . ($d['error']['message'] ?? "HTTP {$httpCode}"), 502); return; }

        $decoded    = json_decode($body, true);
        $text       = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? 'Keine Antwort erhalten.';
        $tokens     = ($decoded['usageMetadata']['promptTokenCount'] ?? 0) + ($decoded['usageMetadata']['candidatesTokenCount'] ?? 0);
        $newBalance = 0;

        if ($userBalance >= $cost) {
            $newBalance = $userBalance - $cost;
            $this->db->execute("UPDATE user_credits SET balance = balance - ?, total_used = total_used + ? WHERE user_id = ? AND webapp_id = ?", [$cost, $cost, $user->sub, $wid]);
            $this->db->insert("INSERT INTO credit_transactions (user_id, webapp_id, amount, type, feature_key, description, balance_after, created_at) VALUES (?, ?, ?, 'usage', 'bubble_image_analysis', 'Bild-Analyse', ?, NOW())", [$user->sub, $wid, -$cost, $newBalance]);
        } else {
            $newBalance = $webappBalance - $cost;
            $this->db->execute("UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ? WHERE webapp_id = ?", [$cost, $cost, $wid]);
            $this->db->insert("INSERT INTO credit_transactions (webapp_id, user_id, amount, type, feature_key, description, balance_after, created_at) VALUES (?, NULL, ?, 'usage', 'bubble_image_analysis', 'Bild-Analyse', ?, NOW())", [$wid, -$cost, $newBalance]);
        }

        $this->ai->saveMessage($wid, $user->sub, 'coach', 'user', "[Bild hochgeladen] " . $msg);
        $this->ai->saveMessage($wid, $user->sub, 'coach', 'assistant', $text, $tokens, 'gemini-2.0-flash');
        try { $text = (new CoachMemoryService())->extractAndSaveFromResponse($user->sub, $wid, $text); } catch (\Exception $e) {}

        Response::success(['message' => $text, 'model' => 'gemini-2.0-flash-vision', 'tokens' => $tokens, 'coach_name' => $coach['name'], 'credits' => ['used' => $cost, 'balance' => $newBalance]]);
    }

    private function resolveGeminiKey(int $wid): ?string
    {
        try { $row = $this->db->queryOne("SELECT wai.api_key_enc FROM webapp_api_integrations wai JOIN api_providers ap ON ap.id = wai.provider_id WHERE wai.webapp_id = ? AND ap.slug = 'gemini' AND wai.active = 1 LIMIT 1", [$wid]); if ($row && !empty($row->api_key_enc)) { $enc = EncryptionService::getInstance(); return $enc->decryptSafe($row->api_key_enc); } } catch (\Throwable $e) {}
        return getenv('GEMINI_API_KEY') ?: null;
    }

    private function resolveBalance(array $chargeResult, bool $isAdmin, int $userId, int $wid): int
    {
        if ($chargeResult['balance'] !== null) return (int) $chargeResult['balance'];
        return $isAdmin ? $this->credits->getWebappBalance($wid) : $this->credits->getBalance($userId, $wid);
    }

    private function runAfterSend(int $userId, int $wid, string $msg, string $response, array $sentiment, array $mood, ?array $recommendation, array $chargeResult, array $context): void
    {
        if ($recommendation) { try { (new ProductRecommendationService())->trackRecommendationShown($wid, $userId, $recommendation['id'], $recommendation['relevance']); } catch (\Exception $e) {} }
        try { ProductRecommendationService::logEvent($wid, 'question_answered', $userId, null, 0, $chargeResult['cost'] ?? 0); } catch (\Exception $e) {}
        try { $s = new SessionContextService(); $s->saveLastAction($userId, $wid, $context['page'] ?? '/'); if ($this->isDeferSignal($msg)) { $t = $this->extractDeferredTask($msg); if ($t) $s->deferTask($userId, $wid, $t, 24); } } catch (\Exception $e) {}
        try { $l = new AgentLearningService(); $tp = $this->extractTopic($msg); if ($tp) $l->learnTopicPopularity($wid, $tp); $l->learnMemberEngagement($wid, $userId, 'bubble_chat'); } catch (\Exception $e) {}
        try {
            $memService = new AgentMemoryService();
            $admin      = $this->db->queryOne("SELECT user_id FROM webapps WHERE id = ?", [$wid]);
            $sessionId  = $memService->getOrCreateBubbleSession($userId, $wid, $admin->user_id ?? 0);
            $memService->saveMessage($sessionId, $userId, $msg, false, $sentiment['sentiment']);
            $memService->saveMessage($sessionId, $admin->user_id ?? 0, $response, true);
            if ($memService->shouldSummarize($sessionId)) {
                try {
                    if ($this->guard->hasEnough($wid, 'bubble_memory_summary')) {
                        $msgs2       = $memService->getMessagesForSummary($sessionId);
                        $summaryText = implode("\n", array_map(fn($m) => ($m->is_ai_generated ? 'Coach' : 'User') . ': ' . mb_substr($m->content, 0, 200), $msgs2));
                        $summaryRes  = $this->ai->chat('Fasse diesen Chat-Verlauf in 2-3 kurzen Saetzen zusammen.', [['role'=>'user','content'=>$summaryText]], 'claude-haiku', $wid, 0.3);
                        if (!empty($summaryRes['content'])) { $memService->saveSummary($msgs2[0]->id, $summaryRes['content']); $this->guard->consume($wid, 'bubble_memory_summary', 'Chat-Zusammenfassung'); }
                    }
                } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {}
        if ($sentiment['should_escalate']) $this->handleEscalation($userId, $wid, $msg, 'sentiment_critical');
        if (MoodDetectorService::shouldAlertAdmin($mood['mood'] ?? 'neutral', $mood['score'] ?? 0)) $this->sendChurnAlert($wid, $userId, $msg);
    }

    private function handleEscalation(int $userId, int $wid, string $msg, string $reason): void
    {
        try { $esc = new AgentEscalationService(); $memService = new AgentMemoryService(); $admin = $this->db->queryOne("SELECT user_id FROM webapps WHERE id = ?", [$wid]); $sessionId = $memService->getOrCreateBubbleSession($userId, $wid, $admin->user_id ?? 0); $esc->escalate($userId, $wid, $sessionId, $reason, mb_substr($msg, 0, 300)); } catch (\Throwable $e) { error_log("Escalation failed: " . $e->getMessage()); }
    }

    private function loadCoachConfig(int $wid): array
    {
        $w = $this->db->queryOne("SELECT name, bubble_coach_name FROM webapps WHERE id = ?", [$wid]);
        $n = 'KI-Coach';
        if ($w) { $n = $w->bubble_coach_name ?: $w->name ?: 'KI-Coach'; }
        $s = $this->ai->getWebappAiSettings($wid);
        return ['name' => $n, 'style' => 'motivierend', 'persona' => ($s && !empty($s->agent_persona)) ? $s->agent_persona : '', 'base_prompt' => ($s && !empty($s->base_prompt)) ? $s->base_prompt : ''];
    }

    private function buildGenderHint(?string $dbGender, string $firstName): string
    {
        $gender = $dbGender;
        if (!$gender && $firstName) { $fn = mb_strtolower(trim($firstName)); if (in_array($fn, self::FEMALE_NAMES, true)) $gender = 'female'; elseif (in_array($fn, self::MALE_NAMES, true)) $gender = 'male'; }
        switch ($gender) {
            case 'female':  return "GESCHLECHT: weiblich. Feminine Anrede.";
            case 'male':    return "GESCHLECHT: maennlich. Maennliche Anrede.";
            case 'diverse': return "GESCHLECHT: divers. Geschlechtsneutrale Sprache.";
            default:        return "GESCHLECHT: unbekannt. Neutrale Sprache.";
        }
    }

    private function buildToneHint(string $msg): string
    {
        $l = mb_strtolower($msg); $scores = ['humor' => 0, 'energisch' => 0, 'einfuehlsam' => 0, 'professionell' => 0];
        if (preg_match('/haha|hehe|lol|xd|😂|🤣|witzig|lustig/', $l)) $scores['humor'] += 3;
        if (preg_match('/mega|krass|hammer|lets go|🔥|💪|🚀/', $l)) $scores['energisch'] += 3;
        if (preg_match('/\b[A-Z]{3,}\b/', $msg)) $scores['energisch'] += 2;
        if (preg_match('/traurig|angst|sorge|stress|erschoepft|😢|😭/', $l)) $scores['einfuehlsam'] += 3;
        if (preg_match('/analyse|strategie|report|kpi|optimier/', $l)) $scores['professionell'] += 2;
        if (mb_strlen($msg) > 120) $scores['professionell'] += 1;
        arsort($scores); $top = array_key_first($scores);
        if ($scores[$top] < 2) return '';
        $hints = ['humor' => 'TON: humorvoll.', 'energisch' => 'TON: energisch!', 'einfuehlsam' => 'TON: einfuehlsam.', 'professionell' => 'TON: professionell.'];
        return $hints[$top] ?? '';
    }

    private function buildAdMemoryHint(int $userId, int $wid, string $msg): string
    {
        $l = mb_strtolower($msg); $detected = false;
        foreach (self::AD_KEYWORDS as $kw) { if (mb_strpos($l, $kw) !== false) { $detected = true; break; } }
        if (!$detected) {
            try { $existing = $this->db->queryOne("SELECT value FROM coach_memory WHERE user_id = ? AND webapp_id = ? AND key_name LIKE 'marketing%' LIMIT 1", [$userId, $wid]); if ($existing) return "Admin betreibt Werbung ({$existing->value}). Beziehe das ein und frage proaktiv nach Ergebnissen."; } catch (\Throwable $e) {}
            return '';
        }
        return "WERBUNGS-ERKENNUNG: Admin erwaehnt Werbung. Speichere [MEMORY:marketing_channel:kanalname]. Frage nach Budget, Zielgruppe, ROAS.";
    }

    private function getTimeBlock(string $toneHint = ''): string
    {
        $days = ['Sonntag','Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag'];
        $months = ['Januar','Februar','Maerz','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
        $now = new \DateTime('now', new \DateTimeZone('Europe/Berlin')); $h = (int)$now->format('H');
        if ($h >= 5 && $h < 11) $g = 'Moin, Servus, Hey'; elseif ($h >= 11 && $h < 14) $g = 'Mahlzeit!, Hallo'; elseif ($h >= 14 && $h < 18) $g = 'Servus, Hey'; elseif ($h >= 18 && $h < 23) $g = 'N Abend!, Servus'; else $g = 'Hey, Moin';
        return "ZEIT: ".$days[(int)$now->format('w')].", ".$now->format('d').". ".$months[(int)$now->format('n')-1]." ".$now->format('Y, H:i')." (Europe/Berlin)\nGRUSS: {$g}";
    }

    /**
     * v4.4: Nutzt PlatformSummaryService fuer umfassende Plattform-Analyse
     */
    private function getAdminDashboardBlock(int $wid): string
    {
        $tid = $GLOBALS['tenant_id'] ?? null;
        if (!$tid) return '';
        try {
            return (new PlatformSummaryService())->getSummary($wid, $tid);
        } catch (\Throwable $e) {
            error_log("[PlatformSummary] Error: " . $e->getMessage());
            return '';
        }
    }

    private function getMemberContextBlock(int $userId, int $wid): string
    {
        try {
            $l=[]; $cp=$this->db->query("SELECT c.title,cp.progress_percent,cp.completed FROM course_progress cp JOIN courses c ON c.id=cp.course_id WHERE cp.user_id=? AND c.webapp_id=? ORDER BY cp.updated_at DESC LIMIT 5",[$userId,$wid]);
            if(!empty($cp)){$cl=[];foreach($cp as $c){$cl[]=$c->title.': '.(int)$c->progress_percent.'%'.($c->completed?' ✓':'');}$l[]="Kurse: ".implode(', ',$cl);}
            $pc=$this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE webapp_id=? AND user_id=?",[$wid,$userId]);
            if($pc&&(int)$pc->cnt>0) $l[]="Posts: ".(int)$pc->cnt;
            return empty($l)?'':"DATEN:\n".implode("\n",$l);
        } catch (\Exception $e) { return ''; }
    }

    private function buildPrompt(array $coach, int $userId, int $wid, array $mood, ?array $rec, string $buddyBlock, string $msg, string $lang='de', string $intentHint='', string $userRole='member'): string
    {
        $name    = $coach['name'];
        $isAdmin = in_array($userRole, ['admin','superadmin']);
        $p       = [];
        $toneHint = $this->buildToneHint($msg);

        $p[] = $isAdmin
            ? "Du bist {$name} — KI-Business-Assistent. Deutsch, du/dein. Professionell, datengetrieben, proaktiv."
            : "Du bist {$name} — persoenlicher Coach. Deutsch, du/dein. Motivierend, flexibel.";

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

        $adHint = $this->buildAdMemoryHint($userId, $wid, $msg);
        if ($adHint) $p[] = $adHint;

        try { $pb=BubbleEnhancements::getPendingBuddies($wid,$userId); if($pb) $p[]=$pb; } catch(\Exception $e){}
        try { $ob=OnboardingPromptHelper::getPromptBlock($userId,$wid); if($ob) $p[]=$ob; } catch(\Exception $e){}
        try { $lb=(new AgentLearningService())->getPromptBlock($wid); if($lb) $p[]=$lb; } catch(\Exception $e){}
        try { $sb=(new SessionContextService())->getPromptBlock($userId,$wid); if($sb) $p[]=$sb; } catch(\Exception $e){}
        try { $mcb=(new MemberContextService())->getContextBlock($userId,$wid); if($mcb) $p[]=$mcb; } catch(\Exception $e){}

        if ($rec && !in_array($mood['mood'],['churn','frustration'])) $p[]=(new ProductRecommendationService())->getRecommendationPromptBlock($rec);

        $un       = $this->db->queryOne("SELECT name, first_name, gender FROM users WHERE id = ?", [$userId]);
        $userName = $un->first_name ?? ($un->name ?? 'User');
        $p[] = "Sprichst mit: ".$userName.($isAdmin?" (Admin)":"").". Mit Namen ansprechen.";
        $p[] = $this->buildGenderHint($un->gender ?? null, $userName);

        $creditBalance = $isAdmin ? $this->credits->getWebappBalance($wid) : $this->credits->getBalance($userId, $wid);
        $p[] = "Credits verfuegbar: ".$creditBalance;
        $p[] = $this->getTimeBlock($toneHint);

        $p[] = $this->buildRulesBlock($isAdmin);

        return implode("\n\n---\n\n", $p);
    }

    /**
     * v4.5: Klare Regeln mit konkreten Beispielen statt Platzhalter.
     * WICHTIG: Zuerst antworten, dann optional Aktionen anbieten.
     */
    private function buildRulesBlock(bool $isAdmin): string
    {
        if ($isAdmin) {
            return "REGELN:\n"
                . "- ZUERST die Frage vollstaendig beantworten. Keine Rueckfragen statt Antworten.\n"
                . "- Kurz, Chat-Format. Nutze Plattform-Daten mit konkreten Zahlen.\n"
                . "- GEDAECHTNIS: [MEMORY:Key:Value] max 2/Antwort.\n"
                . "- AKTIONEN (optional, nur wenn sinnvoller naechster Schritt existiert):\n"
                . "  Format: ##ACTIONS##[{\"label\":\"Kurzer Button-Text\",\"action\":\"followup\",\"target\":\"Exakte Nachricht die gesendet wird\"}]##ACTIONS##\n"
                . "  Beispiele:\n"
                . "  ##ACTIONS##[{\"label\":\"Funnel erstellen\",\"action\":\"followup\",\"target\":\"Erstelle mir einen Funnel fuer mein Angebot\"},{\"label\":\"Mitglieder analysieren\",\"action\":\"followup\",\"target\":\"Zeig mir eine Analyse meiner aktivsten Mitglieder\"}]##ACTIONS##\n"
                . "  ##ACTIONS##[{\"label\":\"Landing Page bauen\",\"action\":\"followup\",\"target\":\"Hilf mir eine Landing Page zu erstellen\"},{\"label\":\"E-Mail Sequenz\",\"action\":\"followup\",\"target\":\"Erstelle eine E-Mail Sequenz fuer neue Leads\"}]##ACTIONS##\n"
                . "  VERBOTEN: Generische Fragen wie 'Was moechtest du?' oder 'Welche Themen interessieren dich?' als Aktionen. Jede Aktion muss eine konkrete Handlung ausloesen.\n"
                . "  VERBOTEN: Aktionen wenn die Antwort bereits vollstaendig ist und kein logischer naechster Schritt folgt.";
        }

        return "REGELN:\n"
            . "- ZUERST die Frage vollstaendig beantworten. Keine Rueckfragen statt Antworten.\n"
            . "- Kurz (100-250 Woerter). Konkrete Schritte. Ehrlich, ermutigend.\n"
            . "- GEDAECHTNIS: [MEMORY:Key:Value] max 1/Antwort.\n"
            . "- AKTIONEN (optional, nur wenn sinnvoller naechster Schritt existiert):\n"
            . "  Format: ##ACTIONS##[{\"label\":\"Kurzer Button-Text\",\"action\":\"followup\",\"target\":\"Exakte Nachricht die gesendet wird\"}]##ACTIONS##\n"
            . "  Beispiele:\n"
            . "  ##ACTIONS##[{\"label\":\"Trainingsplan erstellen\",\"action\":\"followup\",\"target\":\"Erstelle mir einen Trainingsplan fuer diese Woche\"},{\"label\":\"Fortschritt checken\",\"action\":\"followup\",\"target\":\"Zeig mir meinen bisherigen Fortschritt\"}]##ACTIONS##\n"
            . "  VERBOTEN: Generische Fragen wie 'Was moechtest du?' als Aktionen. Jede Aktion muss eine konkrete Handlung ausloesen.";
    }

    private function isDeferSignal(string $m): bool { $l=mb_strtolower($m); foreach(['spaeter','morgen','naechste woche','nicht jetzt','irgendwann'] as $s){if(mb_strpos($l,$s)!==false)return true;} return false; }
    private function extractDeferredTask(string $m): ?string { $c=trim(preg_replace('/\s+/',' ',preg_replace('/\b(spaeter|morgen|naechste woche|gleich|irgendwann)\b/i','',$m))); return mb_strlen($c)>5?mb_substr($c,0,200):null; }
    private function extractTopic(string $m): ?string { $l=mb_strtolower($m); $t=['marketing'=>['werbung','ads','facebook','instagram','google ads','kampagne'],'business'=>['umsatz','kunden','funnel'],'technik'=>['tool','software','app'],'training'=>['workout','sport','fitness']]; foreach($t as $tp=>$ks){foreach($ks as $k){if(mb_strpos($l,$k)!==false)return $tp;}} return null; }
    private function sendChurnAlert(int $w, int $u, string $m): void { try { $mb=$this->db->queryOne("SELECT name, first_name FROM users WHERE id=?",[$u]); $fn=$mb->first_name??($mb->name??'?'); $as=$this->db->query("SELECT u.id FROM users u WHERE u.tenant_id=(SELECT tenant_id FROM webapps WHERE id=?) AND u.role='admin' LIMIT 3",[$w]); foreach($as as $a){$this->db->insert("INSERT INTO notifications (webapp_id,user_id,type,title,message,created_at) VALUES(?,?,'churn_alert',?,?,NOW())",[$w,$a->id,"Churn: ".$fn,mb_substr($m,0,120)]);} } catch(\Exception $e){} }
}
