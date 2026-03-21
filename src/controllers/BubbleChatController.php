<?php
/**
 * glulando.de — Bubble Chat Controller v2.7
 * v2.7: + Intent-Router (navigate, quiz, summarize, recommend etc.)
 * v2.6: + MultiLanguage auto-detect
 * v2.5: + BuddyMatch + pending buddies
 * v2.4: + OnboardingPromptHelper
 * v2.3: + ProductRecommendation
 * v2.0: + Mood-Detection, Churn-Alert
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\RagService;
use Glulando\Services\MemberContextService;
use Glulando\Services\CoachMemoryService;
use Glulando\Services\MoodDetectorService;
use Glulando\Services\AgentLearningService;
use Glulando\Services\SessionContextService;
use Glulando\Services\ProductRecommendationService;
use Glulando\Services\OnboardingPromptHelper;
use Glulando\Services\BubbleEnhancements;
use Glulando\Services\MultiLanguageService;

class BubbleChatController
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

        $cost = $this->credits->getCost('chat_message');
        $balance = $this->credits->getBalance($user->sub, $wid);
        if ($cost > 0 && $balance < $cost) { Response::error('Nicht genug Credits.', 402); return; }

        $mood = MoodDetectorService::detect($msg);
        $memberLang = MultiLanguageService::detect($msg);
        $intentHint = BubbleEnhancements::detectIntent($msg);
        $coach = $this->loadCoachConfig($wid);

        $buddyBlock = '';
        try { $buddyBlock = BubbleEnhancements::checkBuddyMatch($wid, $user->sub, $msg); } catch (\Exception $e) {}

        $recommendation = null;
        try {
            $history = $this->ai->getChatHistory($wid, $user->sub, 'coach', 10);
            $recentCtx = $msg . ' ' . implode(' ', array_map(fn($h) => $h['content'], array_slice($history, -4)));
            $recommendation = (new ProductRecommendationService())->getBestMatch($wid, $user->sub, $recentCtx);
        } catch (\Exception $e) {}

        $systemPrompt = $this->buildPrompt($coach, $user->sub, $wid, $mood, $recommendation, $buddyBlock, $msg, $memberLang, $intentHint);

        $ragUsed = false;
        try {
            $rag = new RagService();
            $chunks = $rag->retrieve($wid, $msg);
            if (!empty($chunks)) { $systemPrompt .= "\n\n" . $rag->buildContextBlock($chunks); $ragUsed = true; }
        } catch (\Exception $e) {}

        $context = $input['context'] ?? [];
        if (!empty($context['page_content'])) {
            $systemPrompt .= "\n\nSEITE ({$context['type'] ?? '?'}):\n" . mb_substr(strip_tags($context['page_content']), 0, 3000);
        }

        $fullHistory = $this->ai->getChatHistory($wid, $user->sub, 'coach', 20);
        try {
            $result = $this->ai->chat($systemPrompt, array_merge($fullHistory, [['role'=>'user','content'=>$msg]]), $this->ai->resolveModel($wid, 'coaching'), $wid, 0.7);
        } catch (\RuntimeException $e) { Response::error('KI-Fehler: ' . $e->getMessage(), 502); return; }

        $newBalance = $cost > 0 ? $this->credits->deduct($user->sub, $wid, 'chat_message', 'Bubble: ' . mb_substr($msg, 0, 50)) : $balance;
        $this->ai->saveMessage($wid, $user->sub, 'coach', 'user', $msg);
        $this->ai->saveMessage($wid, $user->sub, 'coach', 'assistant', $result['content'], $result['tokens_used'], $result['model']);

        $responseText = $result['content'];
        try { $responseText = (new CoachMemoryService())->extractAndSaveFromResponse($user->sub, $wid, $responseText); } catch (\Exception $e) {}
        if ($recommendation) { try { (new ProductRecommendationService())->trackRecommendationShown($wid, $user->sub, $recommendation['id'], $recommendation['relevance']); } catch (\Exception $e) {} }
        try { ProductRecommendationService::logEvent($wid, 'question_answered', $user->sub, null, 0, $cost); } catch (\Exception $e) {}
        try { $s = new SessionContextService(); $s->saveLastAction($user->sub, $wid, $context['page'] ?? '/'); if ($this->isDeferSignal($msg)) { $t = $this->extractDeferredTask($msg); if ($t) $s->deferTask($user->sub, $wid, $t, 24); } } catch (\Exception $e) {}
        try { $l = new AgentLearningService(); $tp = $this->extractTopic($msg); if ($tp) $l->learnTopicPopularity($wid, $tp); $l->learnMemberEngagement($wid, $user->sub, 'bubble_chat'); } catch (\Exception $e) {}
        if (MoodDetectorService::shouldAlertAdmin($mood['mood'], $mood['score'])) { $this->sendChurnAlert($wid, $user->sub, $msg); }

        Response::success([
            'message' => $responseText, 'model' => $result['model'], 'tokens' => $result['tokens_used'],
            'rag_used' => $ragUsed, 'mood' => $mood['mood'], 'lang' => $memberLang,
            'coach_name' => $coach['name'], 'credits' => ['used' => $cost, 'balance' => $newBalance],
        ]);
    }

    private function loadCoachConfig(int $wid): array
    {
        $w = $this->db->queryOne("SELECT name, bubble_coach_name, coaching_style FROM webapps WHERE id = ?", [$wid]);
        $n = 'KI-Coach'; $st = 'motivierend';
        if ($w) { $n = $w->bubble_coach_name ?: $w->name ?: 'KI-Coach'; $st = $w->coaching_style ?: 'motivierend'; }
        $s = $this->ai->getWebappAiSettings($wid);
        return ['name'=>$n,'style'=>$st,'persona'=>($s&&!empty($s->agent_persona))?$s->agent_persona:'','base_prompt'=>($s&&!empty($s->base_prompt))?$s->base_prompt:''];
    }

    private function buildPrompt(array $coach, int $userId, int $wid, array $mood, ?array $rec, string $buddyBlock, string $msg, string $lang = 'de', string $intentHint = ''): string
    {
        $name = $coach['name'];
        $styleI = match($coach['style']) { 'sachlich'=>'Sachlich, klar.','provokant'=>'Direkt, herausfordernd.','empathisch'=>'Zuhoeren, Verstaendnis.','direkt'=>'Zum Punkt.',default=>'Motivierend, kleine Siege feiern.' };
        $p = [];
        $p[] = "Du bist {$name} — persoenlicher Coach. Sprich als {$name}. Deutsch, du/dein.\nStil: {$styleI}";
        if (!empty($coach['persona'])) $p[] = "PERSOENLICHKEIT:\n" . $coach['persona'];
        if (!empty($coach['base_prompt'])) $p[] = $coach['base_prompt'];

        // Intent-Router (hoechste Prioritaet nach Identitaet)
        if (!empty($intentHint)) $p[] = $intentHint;

        // Multi-Language
        $langHint = MultiLanguageService::getPromptHint($lang, 'de');
        if ($langHint) $p[] = $langHint;

        if (!empty($mood['prompt_hint'])) $p[] = $mood['prompt_hint'];
        if (!empty($buddyBlock)) $p[] = $buddyBlock;
        try { $pb = BubbleEnhancements::getPendingBuddies($wid, $userId); if ($pb) $p[] = $pb; } catch (\Exception $e) {}
        try { $ob = OnboardingPromptHelper::getPromptBlock($userId, $wid); if ($ob) $p[] = $ob; } catch (\Exception $e) {}
        try { $lb = (new AgentLearningService())->getPromptBlock($wid); if ($lb) $p[] = $lb; } catch (\Exception $e) {}
        try { $sb = (new SessionContextService())->getPromptBlock($userId, $wid); if ($sb) $p[] = $sb; } catch (\Exception $e) {}
        try { $mb = (new MemberContextService())->getContextBlock($userId, $wid); if ($mb) $p[] = $mb; } catch (\Exception $e) {}

        if ($rec && !in_array($mood['mood'], ['churn','frustration'])) {
            $p[] = (new ProductRecommendationService())->getRecommendationPromptBlock($rec);
        }

        $un = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$userId]);
        $p[] = "Sprichst mit: " . ($un->first_name ?? $un->name ?? 'User') . ". Mit Namen ansprechen.";
        $p[] = "Credits: " . $this->credits->getBalance($userId, $wid);
        $p[] = "REGELN:\n- Kurz (100-250 Woerter), Chat.\n- Konkrete naechste Schritte.\n- Lektionen mit Titel.\n- Ehrlich.\n- Credits nur wenn gefragt oder <5.";
        return implode("\n\n---\n\n", $p);
    }

    private function isDeferSignal(string $m): bool { $l = mb_strtolower($m); foreach (['spaeter','morgen','naechste woche','mach ich noch','nicht jetzt','ein andermal','irgendwann','later','tomorrow'] as $s) { if (mb_strpos($l, $s) !== false) return true; } return false; }
    private function extractDeferredTask(string $m): ?string { $c = trim(preg_replace('/\s+/', ' ', preg_replace('/\b(spaeter|morgen|naechste woche|mach ich noch|gleich|irgendwann|later|tomorrow)\b/i', '', $m))); return mb_strlen($c) > 5 ? mb_substr($c, 0, 200) : null; }
    private function extractTopic(string $m): ?string { $l = mb_strtolower($m); $t = ['ernaehrung'=>['ernaehrung','essen','kalorien','protein','abnehmen','nutrition','diet','calories'],'training'=>['training','workout','sport','fitness','exercise'],'mindset'=>['mindset','motivation','angst','zweifel','fear','doubt'],'business'=>['business','umsatz','kunden','marketing','funnel','revenue','sales'],'technik'=>['technik','tool','software','website','app']]; foreach ($t as $tp => $ks) { foreach ($ks as $k) { if (mb_strpos($l, $k) !== false) return $tp; } } return null; }
    private function sendChurnAlert(int $w, int $u, string $m): void { try { $mb = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$u]); $n = $mb->first_name ?? $mb->name ?? '?'; $as = $this->db->query("SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 3", [$w]); foreach ($as as $a) { $this->db->insert("INSERT INTO notifications (webapp_id, user_id, type, title, message, created_at) VALUES (?, ?, 'churn_alert', ?, ?, NOW())", [$w, $a->id, "Churn: {$n}", mb_substr($m, 0, 120)]); } } catch (\Exception $e) {} }
}
