<?php
/**
 * glulando.de — Bubble Chat Controller v3.4
 * v3.4: + PromptAnonymizerService (DSGVO: PII pseudonymisiert vor API-Call)
 * v3.3: + [MEMORY:] Anweisung im Prompt + Stimmungs-Adaption
 * v3.2: + Uhrzeit/Wochentag im Prompt + RAG-Wissenshinweis
 * v3.1: + Letzte Members, Landing Pages, Spaces im Admin-Block + Seiten-Kontext
 * v3.0: Admin-Dashboard-Daten im System-Prompt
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
use Glulando\Services\PromptAnonymizerService;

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

        // Seitenkontext vom Frontend
        $context = $input['context'] ?? [];
        if (!empty($context['page_content'])) {
            $ctxType = $context['type'] ?? '?';
            $pagePath = $context['page'] ?? '';
            $pageTitle = $context['page_title'] ?? '';
            $systemPrompt .= "\n\nAKTUELLE SEITE ({$ctxType}, {$pagePath}):\nTitel: {$pageTitle}\n" . mb_substr(strip_tags($context['page_content']), 0, 3000);
            $systemPrompt .= "\nDer Admin sieht gerade diese Seite. Wenn er Fragen zu dem stellt was er sieht, analysiere den Seiteninhalt.";
        }

        $fullHistory = $this->ai->getChatHistory($wid, $user->sub, 'coach', 20);

        // ═══ DSGVO: Pseudonymisierung vor API-Call ═══
        $anon = new PromptAnonymizerService();
        $anonPrompt   = $anon->anonymize($systemPrompt, $user->sub, $wid);
        $anonMessages = $anon->anonymizeMessages(
            array_merge($fullHistory, [['role' => 'user', 'content' => $msg]]),
            $user->sub, $wid
        );

        try {
            $result = $this->ai->chat($anonPrompt, $anonMessages, $this->ai->resolveModel($wid, 'coaching'), $wid, 0.7);
        } catch (\RuntimeException $e) { Response::error('KI-Fehler: ' . $e->getMessage(), 502); return; }

        // ═══ DSGVO: Echte Daten in Antwort wiederherstellen ═══
        $result['content'] = $anon->restore($result['content']);

        $newBalance = $cost > 0 ? $this->credits->deduct($user->sub, $wid, 'chat_message', 'Bubble: ' . mb_substr($msg, 0, 50)) : $balance;
        // Originale (nicht-anonymisierte) Nachrichten lokal speichern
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
            'pii_protected' => $anon->getReplacementCount(),
        ]);
    }

    private function loadCoachConfig(int $wid): array
    {
        $w = $this->db->queryOne("SELECT name, bubble_coach_name FROM webapps WHERE id = ?", [$wid]);
        $n = 'KI-Coach';
        if ($w) { $n = $w->bubble_coach_name ?: $w->name ?: 'KI-Coach'; }
        $s = $this->ai->getWebappAiSettings($wid);
        return [
            'name' => $n, 'style' => 'motivierend',
            'persona' => ($s && !empty($s->agent_persona)) ? $s->agent_persona : '',
            'base_prompt' => ($s && !empty($s->base_prompt)) ? $s->base_prompt : '',
        ];
    }

    /** Admin: Volle Plattform-Daten als Prompt-Block */
    private function getAdminDashboardBlock(int $wid): string
    {
        $tid = $GLOBALS['tenant_id'] ?? null;
        if (!$tid) return '';
        try {
            $m = $this->db->queryOne("SELECT COUNT(*) as total, SUM(CASE WHEN created_at >= CURDATE() THEN 1 ELSE 0 END) as new_today, SUM(CASE WHEN last_login_at >= CURDATE() THEN 1 ELSE 0 END) as active_today, SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active_7d, SUM(CASE WHEN access_level='premium' THEN 1 ELSE 0 END) as premium FROM users WHERE tenant_id=? AND role IN ('member','free')", [$tid]);
            $courses  = $this->db->queryOne("SELECT COUNT(*) as cnt FROM courses WHERE webapp_id=?", [$wid]);
            $webinars = $this->db->queryOne("SELECT COUNT(*) as cnt FROM webinars WHERE webapp_id=?", [$wid]);
            $vsls     = $this->db->queryOne("SELECT COUNT(*) as cnt FROM vsls WHERE webapp_id=?", [$wid]);
            $funnels  = $this->db->queryOne("SELECT COUNT(*) as cnt FROM funnels WHERE webapp_id=?", [$wid]);
            $lps      = $this->db->queryOne("SELECT COUNT(*) as cnt FROM landing_pages WHERE webapp_id=?", [$wid]);
            $cr       = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id=?", [$wid]);
            $crUse    = $this->db->queryOne("SELECT COALESCE(SUM(ABS(amount)),0) as used FROM credit_transactions WHERE webapp_id=? AND type='usage' AND created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)", [$wid]);
            $posts24  = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)", [$wid]);
            $chats24  = $this->db->queryOne("SELECT COUNT(*) as cnt FROM chat_messages WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)", [$wid]);

            $l = ["DEINE PLATTFORM-DATEN (live DB — du kannst alles davon analysieren):"];
            $l[] = "Members: ".(int)($m->total??0)." gesamt, ".(int)($m->new_today??0)." neu heute, ".(int)($m->active_today??0)." aktiv heute, ".(int)($m->active_7d??0)." aktiv 7d, ".(int)($m->premium??0)." Premium";
            $l[] = "Inhalte: ".(int)($courses->cnt??0)." Kurse, ".(int)($webinars->cnt??0)." Webinare, ".(int)($vsls->cnt??0)." VSLs, ".(int)($funnels->cnt??0)." Funnels, ".(int)($lps->cnt??0)." Landing Pages";
            $l[] = "Credits: ".(int)($cr->balance??0)." Guthaben, ".(int)($crUse->used??0)." verbraucht (30d)";
            $l[] = "24h-Aktivitaet: ".(int)($posts24->cnt??0)." Posts, ".(int)($chats24->cnt??0)." KI-Chats";

            $recent = $this->db->query("SELECT name, email, access_level, created_at FROM users WHERE tenant_id=? AND role IN ('member','free') ORDER BY created_at DESC LIMIT 5", [$tid]);
            if (!empty($recent)) {
                $ml = [];
                foreach ($recent as $rm) { $ml[] = ($rm->name ?: $rm->email) . ' (' . $rm->access_level . ', seit ' . date('d.m.Y', strtotime($rm->created_at)) . ')'; }
                $l[] = "Neueste Members: " . implode('; ', $ml);
            }

            $tc = $this->db->query("SELECT c.title, COUNT(DISTINCT cp.user_id) as enrolled FROM courses c LEFT JOIN course_progress cp ON cp.course_id=c.id WHERE c.webapp_id=? GROUP BY c.id,c.title ORDER BY enrolled DESC LIMIT 5", [$wid]);
            if (!empty($tc)) {
                $cl = [];
                foreach ($tc as $c) { $cl[] = $c->title.' ('.(int)$c->enrolled.' Teilnehmer)'; }
                $l[] = "Top-Kurse: ".implode(', ', $cl);
            }

            $rlp = $this->db->query("SELECT title, status FROM landing_pages WHERE webapp_id=? ORDER BY updated_at DESC LIMIT 5", [$wid]);
            if (!empty($rlp)) {
                $ll = [];
                foreach ($rlp as $p) { $ll[] = ($p->title ?: 'Ohne Titel').' ['.$p->status.']'; }
                $l[] = "Letzte LPs: ".implode(', ', $ll);
            }

            $l[] = "Du hast vollen Zugriff. Beantworte mit exakten Zahlen. Analysiere auch den Seiteninhalt wenn mitgesendet.";
            return implode("\n", $l);
        } catch (\Exception $e) { return ''; }
    }

    /** Member: Kurs-Fortschritt + Community-Daten */
    private function getMemberContextBlock(int $userId, int $wid): string
    {
        try {
            $l = [];
            $cp = $this->db->query("SELECT c.title, cp.progress_percent, cp.completed FROM course_progress cp JOIN courses c ON c.id=cp.course_id WHERE cp.user_id=? AND c.webapp_id=? ORDER BY cp.updated_at DESC LIMIT 5", [$userId, $wid]);
            if (!empty($cp)) {
                $cl = [];
                foreach ($cp as $c) { $cl[] = $c->title . ': ' . (int)$c->progress_percent . '%' . ($c->completed ? ' (fertig)' : ''); }
                $l[] = "Deine Kurse: " . implode(', ', $cl);
            }
            $pc = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE webapp_id=? AND user_id=?", [$wid, $userId]);
            if ($pc && (int)$pc->cnt > 0) $l[] = "Deine Posts: " . (int)$pc->cnt;
            return empty($l) ? '' : "DEINE DATEN:\n" . implode("\n", $l);
        } catch (\Exception $e) { return ''; }
    }

    /** Aktuelle Uhrzeit + Wochentag (Europe/Berlin) */
    private function getTimeBlock(): string
    {
        $days = ['Sonntag','Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag'];
        $months = ['Januar','Februar','Maerz','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
        $now = new \DateTime('now', new \DateTimeZone('Europe/Berlin'));
        $day = $days[(int)$now->format('w')];
        $month = $months[(int)$now->format('n') - 1];
        return "AKTUELLE ZEIT: {$day}, " . $now->format('d') . ". {$month} " . $now->format('Y') . ", " . $now->format('H:i') . " Uhr (Europe/Berlin). Wenn jemand nach der Uhrzeit, dem Datum oder dem Wochentag fragt, nutze diese Info.";
    }

    private function buildPrompt(array $coach, int $userId, int $wid, array $mood, ?array $rec, string $buddyBlock, string $msg, string $lang = 'de', string $intentHint = '', string $userRole = 'member'): string
    {
        $name = $coach['name'];
        $isAdmin = in_array($userRole, ['admin', 'superadmin']);
        $p = [];

        if ($isAdmin) {
            $p[] = "Du bist {$name} -- KI-Business-Assistent fuer den Admin dieser Plattform. Du hilfst beim Verwalten, Analysieren und Optimieren. Deutsch, du/dein.\nStil: Professionell, datengetrieben, proaktiv.";
        } else {
            $p[] = "Du bist {$name} -- persoenlicher Coach. Sprich als {$name}. Deutsch, du/dein.\nStil: Motivierend, kleine Siege feiern.";
        }

        if (!empty($coach['persona'])) $p[] = "PERSOENLICHKEIT:\n" . $coach['persona'];
        if (!empty($coach['base_prompt'])) $p[] = $coach['base_prompt'];
        if (!empty($intentHint)) $p[] = $intentHint;
        $langHint = MultiLanguageService::getPromptHint($lang, 'de');
        if ($langHint) $p[] = $langHint;
        if (!empty($mood['prompt_hint'])) $p[] = $mood['prompt_hint'];
        if (!empty($buddyBlock)) $p[] = $buddyBlock;

        if ($isAdmin) {
            $db = $this->getAdminDashboardBlock($wid);
            if ($db) $p[] = $db;
        } else {
            $mb = $this->getMemberContextBlock($userId, $wid);
            if ($mb) $p[] = $mb;
        }

        try { $pb = BubbleEnhancements::getPendingBuddies($wid, $userId); if ($pb) $p[] = $pb; } catch (\Exception $e) {}
        try { $ob = OnboardingPromptHelper::getPromptBlock($userId, $wid); if ($ob) $p[] = $ob; } catch (\Exception $e) {}
        try { $lb = (new AgentLearningService())->getPromptBlock($wid); if ($lb) $p[] = $lb; } catch (\Exception $e) {}
        try { $sb = (new SessionContextService())->getPromptBlock($userId, $wid); if ($sb) $p[] = $sb; } catch (\Exception $e) {}
        try { $mcb = (new MemberContextService())->getContextBlock($userId, $wid); if ($mcb) $p[] = $mcb; } catch (\Exception $e) {}
        if ($rec && !in_array($mood['mood'], ['churn','frustration'])) {
            $p[] = (new ProductRecommendationService())->getRecommendationPromptBlock($rec);
        }

        $un = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$userId]);
        $userName = $un->first_name ?? ($un->name ?? 'User');
        $p[] = "Sprichst mit: " . $userName . ($isAdmin ? " (Admin)" : "") . ". Mit Namen ansprechen.";
        $p[] = "Credits: " . $this->credits->getBalance($userId, $wid);

        $p[] = $this->getTimeBlock();

        if ($isAdmin) {
            $p[] = "REGELN:\n- Kurz und praezise, Chat-Format.\n- Nutze Plattform-Daten + Seiteninhalt fuer konkrete Antworten.\n- Nenne exakte Zahlen bei Statistik-Fragen.\n- Analysiere den Seiteninhalt wenn der Admin fragt was er sieht.\n- Schlage proaktiv naechste Schritte vor.\n- Du kannst alles analysieren: Members, Kurse, Landing Pages, Funnels, Credits, Posts.\n- Wenn Expertenwissen aus der Wissensdatenbank vorhanden ist, nutze es aktiv und bevorzugt.\n- GEDAECHTNIS: Wenn der Admin dir wichtige Infos mitteilt (Strategie, Praeferenz, Zielgruppe, Entscheidung), merke es dir mit [MEMORY:Schluessel:Wert] am Ende deiner Antwort. Max 1 pro Antwort. Unsichtbar fuer den Admin.\n- STIMMUNG: Passe deinen Ton an die Lage an — bei Stress ruhig und loesungsorientiert, bei Erfolg mitfeiern.";
        } else {
            $p[] = "REGELN:\n- Kurz (100-250 Woerter), Chat.\n- Konkrete naechste Schritte.\n- Lektionen mit Titel.\n- Ehrlich.\n- Credits nur wenn gefragt oder <5.\n- Wenn Expertenwissen aus der Wissensdatenbank vorhanden ist, nutze es als primaere Quelle fuer deine Antworten.\n- GEDAECHTNIS: Wenn der User dir etwas Wichtiges ueber sich erzaehlt (Ziel, Problem, Beruf, Vorliebe, Erfahrung), merke es dir mit [MEMORY:Schluessel:Wert] am Ende deiner Antwort. Beispiel: [MEMORY:Beruf:Softwareentwickler]. Max 1 pro Antwort. Der User sieht die Tags nicht.\n- STIMMUNG: Passe deinen Ton an: Frustriert = ruhig + loesungsorientiert. Motiviert = Energie mitgehen. Unsicher = ermutigend + kleine Schritte.";
        }

        return implode("\n\n---\n\n", $p);
    }

    private function isDeferSignal(string $m): bool { $l = mb_strtolower($m); foreach (['spaeter','morgen','naechste woche','mach ich noch','nicht jetzt','ein andermal','irgendwann','later','tomorrow'] as $s) { if (mb_strpos($l, $s) !== false) return true; } return false; }
    private function extractDeferredTask(string $m): ?string { $c = trim(preg_replace('/\s+/', ' ', preg_replace('/\b(spaeter|morgen|naechste woche|mach ich noch|gleich|irgendwann|later|tomorrow)\b/i', '', $m))); return mb_strlen($c) > 5 ? mb_substr($c, 0, 200) : null; }
    private function extractTopic(string $m): ?string { $l = mb_strtolower($m); $t = ['ernaehrung'=>['ernaehrung','essen','kalorien','protein','abnehmen'],'training'=>['training','workout','sport','fitness'],'mindset'=>['mindset','motivation','angst','zweifel'],'business'=>['business','umsatz','kunden','marketing','funnel'],'technik'=>['technik','tool','software','website','app']]; foreach ($t as $tp => $ks) { foreach ($ks as $k) { if (mb_strpos($l, $k) !== false) return $tp; } } return null; }
    private function sendChurnAlert(int $w, int $u, string $m): void { try { $mb = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$u]); $fn = $mb->first_name ?? ($mb->name ?? '?'); $as = $this->db->query("SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin' LIMIT 3", [$w]); foreach ($as as $a) { $this->db->insert("INSERT INTO notifications (webapp_id, user_id, type, title, message, created_at) VALUES (?, ?, 'churn_alert', ?, ?, NOW())", [$w, $a->id, "Churn: " . $fn, mb_substr($m, 0, 120)]); } } catch (\Exception $e) {} }
}
