<?php
/**
 * glulando.de — Bubble Chat Controller v3.0
 * v3.0: Admin-Dashboard-Daten im System-Prompt (Members, Kurse, Credits etc.)
 * v2.9: Fix coaching_style column missing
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

        // User-Rolle laden
        $userRow = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $userRole = $userRow->role ?? 'member';

        $buddyBlock = '';
        try { $buddyBlock = BubbleEnhancements::checkBuddyMatch($wid, $user->sub, $msg); } catch (\Exception $e) {}

        $recommendation = null;
        try {
            $history = $this->ai->getChatHistory($wid, $user->sub, 'coach', 10);
            $recentCtx = $msg . ' ' . implode(' ', array_map(fn($h) => $h['content'], array_slice($history, -4)));
            $recommendation = (new ProductRecommendationService())->getBestMatch($wid, $user->sub, $recentCtx);
        } catch (\Exception $e) {}

        $systemPrompt = $this->buildPrompt($coach, $user->sub, $wid, $mood, $recommendation, $buddyBlock, $msg, $memberLang, $intentHint, $userRole);

        $ragUsed = false;
        try {
            $rag = new RagService();
            $chunks = $rag->retrieve($wid, $msg);
            if (!empty($chunks)) { $systemPrompt .= "\n\n" . $rag->buildContextBlock($chunks); $ragUsed = true; }
        } catch (\Exception $e) {}

        $context = $input['context'] ?? [];
        if (!empty($context['page_content'])) {
            $ctxType = $context['type'] ?? '?';
            $systemPrompt .= "\n\nSEITE (" . $ctxType . "):\n" . mb_substr(strip_tags($context['page_content']), 0, 3000);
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
        $w = $this->db->queryOne("SELECT name, bubble_coach_name FROM webapps WHERE id = ?", [$wid]);
        $n = 'KI-Coach';
        $st = 'motivierend';
        if ($w) { $n = $w->bubble_coach_name ?: $w->name ?: 'KI-Coach'; }
        $s = $this->ai->getWebappAiSettings($wid);
        return [
            'name' => $n, 'style' => $st,
            'persona' => ($s && !empty($s->agent_persona)) ? $s->agent_persona : '',
            'base_prompt' => ($s && !empty($s->base_prompt)) ? $s->base_prompt : '',
        ];
    }

    /** Admin-Dashboard-Daten als Prompt-Block */
    private function getAdminDashboardBlock(int $wid): string
    {
        $tenantId = $GLOBALS['tenant_id'] ?? null;
        if (!$tenantId) return '';

        try {
            $m = $this->db->queryOne(
                "SELECT COUNT(*) as total,
                    SUM(CASE WHEN created_at >= CURDATE() THEN 1 ELSE 0 END) as new_today,
                    SUM(CASE WHEN last_login_at >= CURDATE() THEN 1 ELSE 0 END) as active_today,
                    SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active_7d,
                    SUM(CASE WHEN access_level = 'premium' THEN 1 ELSE 0 END) as premium
                FROM users WHERE tenant_id = ? AND role IN ('member','free')", [$tenantId]
            );
            $courses = $this->db->queryOne("SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ?", [$wid]);
            $webinars = $this->db->queryOne("SELECT COUNT(*) as cnt FROM webinars WHERE webapp_id = ?", [$wid]);
            $vsls = $this->db->queryOne("SELECT COUNT(*) as cnt FROM vsls WHERE webapp_id = ?", [$wid]);
            $funnels = $this->db->queryOne("SELECT COUNT(*) as cnt FROM funnels WHERE webapp_id = ?", [$wid]);
            $lps = $this->db->queryOne("SELECT COUNT(*) as cnt FROM landing_pages WHERE webapp_id = ?", [$wid]);
            $cr = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
            $crUsage = $this->db->queryOne("SELECT COALESCE(SUM(ABS(amount)),0) as used FROM credit_transactions WHERE webapp_id = ? AND type='usage' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$wid]);
            $posts24 = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$wid]);
            $chats24 = $this->db->queryOne("SELECT COUNT(*) as cnt FROM chat_messages WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$wid]);

            $lines = [];
            $lines[] = "DEINE PLATTFORM-DATEN (live aus der Datenbank):";
            $lines[] = "Members: " . (int)($m->total ?? 0) . " gesamt, " . (int)($m->new_today ?? 0) . " neu heute, " . (int)($m->active_today ?? 0) . " aktiv heute, " . (int)($m->active_7d ?? 0) . " aktiv letzte 7 Tage, " . (int)($m->premium ?? 0) . " Premium";
            $lines[] = "Kurse: " . (int)($courses->cnt ?? 0) . " | Webinare: " . (int)($webinars->cnt ?? 0) . " | VSLs: " . (int)($vsls->cnt ?? 0) . " | Funnels: " . (int)($funnels->cnt ?? 0) . " | Landing Pages: " . (int)($lps->cnt ?? 0);
            $lines[] = "Credits: " . (int)($cr->balance ?? 0) . " Guthaben, " . (int)($crUsage->used ?? 0) . " verbraucht (30 Tage)";
            $lines[] = "Aktivitaet 24h: " . (int)($posts24->cnt ?? 0) . " Posts, " . (int)($chats24->cnt ?? 0) . " KI-Chats";

            // Top-Kurse mit Enrollments
            $topCourses = $this->db->query(
                "SELECT c.title, COUNT(DISTINCT cp.user_id) as enrolled
                FROM courses c LEFT JOIN course_progress cp ON cp.course_id = c.id
                WHERE c.webapp_id = ? GROUP BY c.id, c.title ORDER BY enrolled DESC LIMIT 5", [$wid]
            );
            if (!empty($topCourses)) {
                $cl = [];
                foreach ($topCourses as $tc) { $cl[] = $tc->title . ' (' . (int)$tc->enrolled . ' Teilnehmer)'; }
                $lines[] = "Top-Kurse: " . implode(', ', $cl);
            }

            $lines[] = "Du hast vollen Zugriff auf diese Daten. Beantworte Fragen dazu praezise mit konkreten Zahlen.";

            return implode("\n", $lines);
        } catch (\Exception $e) {
            return '';
        }
    }

    private function buildPrompt(array $coach, int $userId, int $wid, array $mood, ?array $rec, string $buddyBlock, string $msg, string $lang = 'de', string $intentHint = '', string $userRole = 'member'): string
    {
        $name = $coach['name'];
        $isAdmin = in_array($userRole, ['admin', 'superadmin']);

        $p = [];

        if ($isAdmin) {
            $p[] = "Du bist {$name} -- KI-Business-Assistent fuer den Admin dieser Plattform. Du hilfst beim Verwalten, Analysieren und Optimieren. Deutsch, du/dein.\nStil: Professionell, datengetrieben, proaktiv.";
        } else {
            $styleI = 'Motivierend, kleine Siege feiern.';
            $p[] = "Du bist {$name} -- persoenlicher Coach. Sprich als {$name}. Deutsch, du/dein.\nStil: {$styleI}";
        }

        if (!empty($coach['persona'])) $p[] = "PERSOENLICHKEIT:\n" . $coach['persona'];
        if (!empty($coach['base_prompt'])) $p[] = $coach['base_prompt'];
        if (!empty($intentHint)) $p[] = $intentHint;
        $langHint = MultiLanguageService::getPromptHint($lang, 'de');
        if ($langHint) $p[] = $langHint;
        if (!empty($mood['prompt_hint'])) $p[] = $mood['prompt_hint'];
        if (!empty($buddyBlock)) $p[] = $buddyBlock;

        // Admin: Dashboard-Daten injizieren
        if ($isAdmin) {
            $dashBlock = $this->getAdminDashboardBlock($wid);
            if ($dashBlock) $p[] = $dashBlock;
        }

        try { $pb = BubbleEnhancements::getPendingBuddies($wid, $userId); if ($pb) $p[] = $pb; } catch (\Exception $e) {}
        try { $ob = OnboardingPromptHelper::getPromptBlock($userId, $wid); if ($ob) $p[] = $ob; } catch (\Exception $e) {}
        try { $lb = (new AgentLearningService())->getPromptBlock($wid); if ($lb) $p[] = $lb; } catch (\Exception $e) {}
        try { $sb = (new SessionContextService())->getPromptBlock($userId, $wid); if ($sb) $p[] = $sb; } catch (\Exception $e) {}
        try { $mb = (new MemberContextService())->getContextBlock($userId, $wid); if ($mb) $p[] = $mb; } catch (\Exception $e) {}
        if ($rec && !in_array($mood['mood'], ['churn','frustration'])) {
            $p[] = (new ProductRecommendationService())->getRecommendationPromptBlock($rec);
        }

        $un = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$userId]);
        $userName = $un->first_name ?? ($un->name ?? 'User');
        $p[] = "Sprichst mit: " . $userName . ($isAdmin ? " (Admin)" : "") . ". Mit Namen ansprechen.";
        $p[] = "Credits: " . $this->credits->getBalance($userId, $wid);

        if ($isAdmin) {
            $p[] = "REGELN:\n- Kurz und praezise (100-300 Woerter).\n- Nutze die Plattform-Daten fuer konkrete Antworten mit Zahlen.\n- Schlage naechste Schritte vor.\n- Wenn nach Statistiken gefragt: nenne exakte Zahlen.\n- Du kannst Kurse, Webinare, Members, Credits, Posts analysieren.\n- Ehrlich und datenbasiert.";
        } else {
            $p[] = "REGELN:\n- Kurz (100-250 Woerter), Chat.\n- Konkrete naechste Schritte.\n- Lektionen mit Titel.\n- Ehrlich.\n- Credits nur wenn gefragt oder <5.";
        }

        return implode("\n\n---\n\n", $p);
    }

    private function isDeferSignal(string $m): bool { $l = mb_strtolower($m); foreach (['spaeter','morgen','naechste woche','mach ich noch','nicht jetzt','ein andermal','irgendwann','later','tomorrow'] as $s) { if (mb_strpos($l, $s) !== false) return true; } return false; }
    private function extractDeferredTask(string $m): ?string { $c = trim(preg_replace('/\s+/', ' ', preg_replace('/\b(spaeter|morgen|naechste woche|mach ich noch|gleich|irgendwann|later|tomorrow)\b/i', '', $m))); return mb_strlen($c) > 5 ? mb_substr($c, 0, 200) : null; }
    private function extractTopic(string $m): ?string { $l = mb_strtolower($m); $t = ['ernaehrung'=>['ernaehrung','essen','kalorien','protein','abnehmen'],'training'=>['training','workout','sport','fitness'],'mindset'=>['mindset','motivation','angst','zweifel'],'business'=>['business','umsatz','kunden','marketing','funnel'],'technik'=>['technik','tool','software','website','app']]; foreach ($t as $tp => $ks) { foreach ($ks as $k) { if (mb_strpos($l, $k) !== false) return $tp; } } return null; }
    private function sendChurnAlert(int $w, int $u, string $m): void { try { $mb = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$u]); $fn = $mb->first_name ?? ($mb->name ?? '?'); $as = $this->db->query("SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 3", [$w]); foreach ($as as $a) { $this->db->insert("INSERT INTO notifications (webapp_id, user_id, type, title, message, created_at) VALUES (?, ?, 'churn_alert', ?, ?, NOW())", [$w, $a->id, "Churn: " . $fn, mb_substr($m, 0, 120)]); } } catch (\Exception $e) {} }
}
