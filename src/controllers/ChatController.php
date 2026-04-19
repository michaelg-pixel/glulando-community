<?php
/**
 * glulando.de — Chat Controller v5.8
 * v5.8: ProductAgentController::getAgentContext bekommt Caller-Agent-Info.
 *       Verhindert Doppel-Pitch durch Coach wenn Sales-Agent aktiv ist.
 * v5.7: + Sales-Agent Integration:
 *         - Auto-Routing coach -> sales bei Kaufsignal (SalesChatHook::routeAgent)
 *         - SalesAgentContext + Protokoll in buildSystemPrompt bei agent='sales'
 *         - Tool-Call-Extraktion nach AI-Response (SalesChatHook::processResponse)
 *         - sales_cards im Response fuer Frontend-Rendering
 * v5.6: buildCourseContext liest course_videos (relational) + lesson_transcript_snippet vom Frontend
 * v5.5: + LangHelper i18n — KI-Coach antwortet in WebApp-Sprache (DE/EN)
 * v5.4: + remaining_messages + daily_limit in Response
 * v5.3: + Kurs-Transkript-Suche
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\CoachMemoryService;
use Glulando\Services\RagService;
use Glulando\Services\LangHelper;
use Glulando\Services\MemberVslHandler;
use Glulando\Services\ChatActionMiddleware;
use Glulando\Services\IntentService;
use Glulando\Services\BubbleIntentRouter;
use Glulando\Services\CourseTranscriptSearchService;
use Glulando\Services\SalesChatHook;
use Glulando\Services\SalesAgentContext;

class ChatController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;
    private CoachMemoryService $memory;

    private const DEFAULT_AGENT      = 'coach';
    private const ALLOWED_AGENTS     = ['coach', 'support', 'sales'];
    private const HISTORY_LIMIT      = 30;
    private const SKILL_TOKEN_BUDGET = 16000;
    private const MAX_CHAT_IMAGE_SIZE = 5 * 1024 * 1024;
    private const MAX_PAGE_CONTENT   = 4000;

    public function __construct()
    {
        $this->db      = Database::getInstance();
        $this->ai      = new AiService();
        $this->credits = new CreditService();
        $this->memory  = new CoachMemoryService();
    }

    public function message(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input  = $this->getJsonInput();
        $imageUrl = $input['image_url'] ?? null;
        $noSave = !empty($input['no_save']);

        if (empty($input['message']) && empty($imageUrl)) { Response::error('Nachricht oder Bild ist erforderlich.', 422); }
        $userMessage = trim($input['message'] ?? '');
        if (mb_strlen($userMessage) > 5000) { Response::error('Nachricht darf maximal 5.000 Zeichen lang sein.', 422); }

        $agentKey = $input['agent'] ?? self::DEFAULT_AGENT;
        if (!in_array($agentKey, self::ALLOWED_AGENTS)) { Response::error('Unbekannter Agent.', 422); }

        // v5.7: Auto-Routing coach -> sales bei Kaufsignal
        $autoRouted = false;
        $salesSignal = null;
        if ($agentKey === 'coach' && !empty($userMessage)) {
            try {
                $routing = SalesChatHook::routeAgent($userMessage, (int)$webapp->id, (int)$user->sub, $agentKey);
                if ($routing['agent_type'] !== $agentKey) {
                    $agentKey = $routing['agent_type'];
                    $autoRouted = true;
                    $salesSignal = $routing;
                }
            } catch (\Throwable $e) {
                error_log("[ChatController] SalesRouting error: " . $e->getMessage());
            }
        }

        $adminSettings = $this->ai->getWebappAiSettings($webapp->id);
        if ($adminSettings && !(bool) $adminSettings->agent_enabled) { Response::error('Der KI-Agent ist deaktiviert.', 403); }

        $dailyLimit = $adminSettings->daily_message_limit ?? 20;
        $todayCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND role = 'user' AND created_at >= CURDATE()",
            [$webapp->id, $user->sub]
        );
        $messagesUsedToday = (int) ($todayCount->cnt ?? 0);
        if (!$noSave && $messagesUsedToday >= $dailyLimit) {
            Response::error("Tageslimit erreicht ($dailyLimit).", 429, ['limit' => $dailyLimit, 'used' => $messagesUsedToday, 'reset' => 'Mitternacht']);
        }

        $usePro = !empty($input['use_pro']);
        $featureKey = $usePro ? 'chat_message_pro' : 'chat_message';
        if ($usePro) {
            $model = 'claude-sonnet-4';
        } else {
            $purpose = ($agentKey === 'support') ? 'support' : 'coaching';
            if ($purpose === 'support' && $adminSettings && !empty($adminSettings->provider_support)) {
                $sp = strtolower($adminSettings->provider_support);
                $defaults = ['gemini' => 'gemini-2.0-flash', 'anthropic' => 'claude-sonnet-4', 'claude' => 'claude-sonnet-4', 'openai' => 'gpt-4o'];
                $model = $defaults[$sp] ?? $this->ai->resolveModel($webapp->id, 'coaching');
            } else {
                $model = $this->ai->resolveModel($webapp->id, 'coaching');
            }
        }

        $cost = $noSave ? 0 : $this->credits->getCost($featureKey);
        if ($cost > 0 && !$this->credits->hasCredits($user->sub, $webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benoetigt: $cost.", 402, ['required' => $cost, 'balance' => $this->credits->getBalance($user->sub, $webapp->id)]);
        }

        $agent = $this->ai->getAgent($agentKey, $webapp->id);
        if (!$agent) { Response::error("Agent '$agentKey' nicht verfuegbar.", 404); }

        $systemPrompt = $this->buildSystemPrompt($agent, $user, $webapp, $adminSettings);

        $context = $input['context'] ?? null;
        if ($context && ($context['type'] ?? '') === 'course') {
            $courseBlock = $this->buildCourseContext($context, $webapp->id);
            if ($courseBlock) { $systemPrompt .= "\n\n---\n\n" . $courseBlock; }
        }
        if ($context && !empty($context['page_content'])) {
            $pageBlock = $this->buildPageContext($context, $webapp->id);
            if ($pageBlock) { $systemPrompt .= "\n\n---\n\n" . $pageBlock; }
        }

        $ragUsed = false;
        if (!empty($userMessage)) {
            try {
                $rag = new RagService();
                $chunks = $rag->retrieve($webapp->id, $userMessage);
                if (!empty($chunks)) { $systemPrompt .= "\n\n---\n\n" . $rag->buildContextBlock($chunks); $ragUsed = true; }
            } catch (\Exception $e) { error_log("ChatController RAG Error: " . $e->getMessage()); }
        }

        $courseSearchUsed = false;
        if (!empty($userMessage)) {
            try {
                $intentResult = BubbleIntentRouter::detect($userMessage);
                if ($intentResult['intent'] === 'course_search') {
                    $searchService = new CourseTranscriptSearchService();
                    $searchResults = $searchService->search((int) $webapp->id, $userMessage, null, 5);
                    if (!empty($searchResults)) {
                        $courseSearchUsed = true;
                        $searchBlock = "KURS-INHALTSSUCHE:\n\n";
                        foreach ($searchResults as $i => $r) {
                            $searchBlock .= ($i + 1) . ". **{$r['module_title']}, {$r['lesson_title']}** (Kurs: {$r['course_title']})\n";
                            $searchBlock .= "   Timestamp: **{$r['timestamp_display']}** | Deep-Link: {$r['deep_link']}\n";
                            $searchBlock .= "   Kontext: \"{$r['snippet']}\"\n\n";
                        }
                        $searchBlock .= "Praesentiere die Treffer uebersichtlich. Format: Modul/Lektion, Timestamp, Zitat, Link.";
                        $systemPrompt .= "\n\n---\n\n" . $searchBlock;
                    } else {
                        $systemPrompt .= "\n\n---\n\nKURS-INHALTSSUCHE: Keine Treffer. Sage freundlich dass das Thema nicht in den Kursen behandelt wird.";
                    }
                }
            } catch (\Exception $e) { error_log("ChatController CourseSearch Error: " . $e->getMessage()); }
        }

        $history = $this->ai->getChatHistory($webapp->id, $user->sub, $agentKey, self::HISTORY_LIMIT);
        $aiUserMsg = $userMessage;
        if ($imageUrl) { $aiUserMsg = ($userMessage ?: 'Bitte analysiere dieses Bild.') . "\n\n[Bild: $imageUrl]"; }
        $messagesForAi = array_merge($history, [['role' => 'user', 'content' => $aiUserMsg]]);

        try {
            $aiResponse = $this->ai->chat($systemPrompt, $messagesForAi, $model, $webapp->id, 0.7);
        } catch (\RuntimeException $e) {
            error_log("ChatController AI Error [$model]: " . $e->getMessage());
            Response::error('KI-Fehler: ' . $e->getMessage(), 502); return;
        }

        $newBalance = $cost > 0
            ? $this->credits->deduct($user->sub, $webapp->id, $featureKey, "Chat ($agentKey): " . mb_substr($userMessage ?: '[Bild]', 0, 50))
            : $this->credits->getBalance($user->sub, $webapp->id);

        $responseText = $aiResponse['content'];

        if (!$noSave) {
            $this->ai->saveMessage($webapp->id, $user->sub, $agentKey, 'user', $userMessage ?: '[Bild]');
            if ($imageUrl) { $this->db->execute("UPDATE chat_messages SET image_url = ? WHERE webapp_id = ? AND user_id = ? AND agent_key = ? AND role = 'user' ORDER BY id DESC LIMIT 1", [$imageUrl, $webapp->id, $user->sub, $agentKey]); }
        }

        if ($agentKey === 'coach') { $responseText = $this->memory->extractAndSaveFromResponse($user->sub, $webapp->id, $responseText); }

        $vslResult = null;
        $vslData = MemberVslHandler::extractTag($responseText);
        if ($vslData) { $responseText = MemberVslHandler::stripTag($responseText); $vslResult = MemberVslHandler::createFromChat($user->sub, $webapp->id, $vslData); }

        $actionResult = null;
        try { $processed = ChatActionMiddleware::processResponse($responseText, $webapp->id, $user->sub); if ($processed['action_result']) { $responseText = $processed['text']; $actionResult = $processed['action_result']; } } catch (\Exception $e) { error_log("ChatController Action Error: " . $e->getMessage()); }

        // v5.7: Sales-Tool-Calls extrahieren und ausfuehren
        $salesCards = [];
        $salesToolResults = [];
        if ($agentKey === 'sales') {
            try {
                $salesResult = SalesChatHook::processResponse($responseText, (int)$webapp->id, (int)$user->sub);
                $responseText      = $salesResult['text'];
                $salesCards        = $salesResult['cards'];
                $salesToolResults  = $salesResult['tool_results'];
            } catch (\Throwable $e) {
                error_log("[ChatController] SalesChatHook error: " . $e->getMessage());
            }
        }

        if (!$noSave) { $this->ai->saveMessage($webapp->id, $user->sub, $agentKey, 'assistant', $responseText, $aiResponse['tokens_used'], $aiResponse['model']); }

        $usedAfterThis = $noSave ? $messagesUsedToday : ($messagesUsedToday + 1);
        $result = [
            'message' => $responseText, 'agent' => $agentKey, 'model' => $aiResponse['model'],
            'tokens' => $aiResponse['tokens_used'], 'rag_used' => $ragUsed, 'course_search_used' => $courseSearchUsed,
            'credits' => ['used' => $cost, 'balance' => $newBalance],
            'daily_limit' => $dailyLimit, 'remaining_messages' => max(0, $dailyLimit - $usedAfterThis),
        ];
        if ($vslResult) { $result['vsl_created'] = $vslResult; }
        if ($actionResult) { $result['action_result'] = $actionResult; }
        if ($autoRouted) { $result['auto_routed'] = true; $result['routing_signal'] = $salesSignal; }
        if (!empty($salesCards)) { $result['sales_cards'] = $salesCards; }
        if (!empty($salesToolResults)) { $result['sales_tool_results'] = $salesToolResults; }
        Response::success($result);
    }

    public function deleteMessage(array $params = []): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $id = (int) ($params['id'] ?? 0); if (!$id) { Response::error('ID fehlt.', 422); return; }
        $msg = $this->db->queryOne("SELECT id FROM chat_messages WHERE id = ? AND webapp_id = ? AND user_id = ?", [$id, $webapp->id, $user->sub]);
        if (!$msg) { Response::error('Nicht gefunden.', 404); return; }
        $this->db->execute("DELETE FROM chat_messages WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht.');
    }

    public function uploadImage(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        if (empty($_FILES['file'])) { Response::error('Keine Datei.', 422); return; }
        $file = $_FILES['file'];
        if ($file['error'] !== UPLOAD_ERR_OK) { Response::error('Upload-Fehler.', 422); return; }
        if ($file['size'] > self::MAX_CHAT_IMAGE_SIZE) { Response::error('Max 5 MB.', 422); return; }
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file['type'], $allowed)) { Response::error('Nur JPG/PNG/GIF/WebP.', 422); return; }
        $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        $filename = 'chat_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . ($extMap[$file['type']] ?? 'jpg');
        $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
        $dir = $docRoot . "/uploads/chat/{$webapp->id}";
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        if (!move_uploaded_file($file['tmp_name'], "$dir/$filename")) { Response::error('Speichern fehlgeschlagen.', 500); return; }
        Response::success(['url' => "/uploads/chat/{$webapp->id}/$filename", 'filename' => $filename]);
    }

    public function history(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $agentKey = $_GET['agent'] ?? self::DEFAULT_AGENT;
        $limit = min((int) ($_GET['limit'] ?? self::HISTORY_LIMIT), 100);
        $rows = $this->db->query("SELECT id, agent_key, role, content, model, tokens_used, image_url, voice_url, created_at FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ? ORDER BY created_at ASC LIMIT ?", [$webapp->id, $user->sub, $agentKey, $limit]);
        Response::success(['agent' => $agentKey, 'messages' => array_map(fn($r) => ['id' => $r->id, 'role' => $r->role, 'content' => $r->content, 'model' => $r->model, 'tokens' => (int)$r->tokens_used, 'image_url' => $r->image_url, 'voice_url' => $r->voice_url, 'created_at' => $r->created_at], $rows)]);
    }

    public function agents(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $adminSettings = $this->ai->getWebappAiSettings($webapp->id);
        $rows = $this->db->query("SELECT agent_key, name, persona, model FROM ai_agents WHERE (webapp_id = ? OR webapp_id IS NULL) AND active = 1 ORDER BY id ASC", [$webapp->id]);
        $agents = [];
        foreach ($rows as $r) {
            if ($r->agent_key === 'onboarding') continue;
            $agentName = ($r->agent_key === 'coach' && $adminSettings && !empty($adminSettings->agent_name)) ? $adminSettings->agent_name : $r->name;
            $lastMsg = $this->db->queryOne("SELECT content, created_at FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ? AND role = 'assistant' ORDER BY created_at DESC LIMIT 1", [$webapp->id, $user->sub, $r->agent_key]);
            $agents[] = ['key' => $r->agent_key, 'name' => $agentName, 'persona' => ($r->agent_key === 'coach' && $adminSettings && !empty($adminSettings->agent_persona)) ? $adminSettings->agent_persona : $r->persona, 'model' => $this->ai->resolveModel($webapp->id, $r->agent_key === 'support' ? 'support' : 'coaching'), 'last_message' => $lastMsg ? mb_substr($lastMsg->content, 0, 100) . '...' : null, 'last_active' => $lastMsg->created_at ?? null];
        }
        Response::success(['agents' => $agents, 'default' => self::DEFAULT_AGENT, 'credits' => ['standard' => $this->credits->getCost('chat_message'), 'pro' => $this->credits->getCost('chat_message_pro')]]);
    }

    public function availableModels(array $params): void { $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); Response::success(['models' => $this->ai->getAvailableModels($webapp->id), 'current_model' => $this->ai->resolveModel($webapp->id, 'coaching')]); }
    public function clearHistory(array $params): void { $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $agentKey = $_GET['agent'] ?? self::DEFAULT_AGENT; $deleted = $this->db->execute("DELETE FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ?", [$webapp->id, $user->sub, $agentKey]); Response::success(['deleted' => $deleted]); }
    public function getMemory(array $params): void { $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $mems = $this->memory->getMemories($user->sub, $webapp->id); Response::success(['memories' => $mems, 'count' => count($mems)]); }
    public function clearMemory(array $params): void { $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); Response::success(['deleted' => $this->memory->clearAll($user->sub, $webapp->id)]); }
    public function deleteMemoryKey(string $key = ''): void { $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $key = urldecode($key); if (empty($key)) { Response::error('Key fehlt.', 422); } $this->memory->deleteMemory($user->sub, $webapp->id, $key); Response::success(null, 'Memory geloescht.'); }

    private function buildSystemPrompt(object $agent, object $user, object $webapp, ?object $adminSettings): string
    {
        $parts = [];
        $agentName = ($adminSettings && !empty($adminSettings->agent_name)) ? $adminSettings->agent_name : $agent->name;
        $persona = ($adminSettings && !empty($adminSettings->agent_persona)) ? $adminSettings->agent_persona : ($agent->persona ?? '');
        $parts[] = "Du bist $agentName. $persona";
        $parts[] = LangHelper::promptHint($webapp->id);
        if ($adminSettings && !empty($adminSettings->base_prompt)) { $parts[] = $adminSettings->base_prompt; }
        elseif (!empty($agent->system_prompt)) { $parts[] = $agent->system_prompt; }
        $skillsBlock = $this->getCustomSkillsBlock($webapp->id, $agent->agent_key);
        if ($skillsBlock) { $parts[] = $skillsBlock; }

        // v5.8: Caller-Agent mitgeben → bei aktivem Sales-Agent bekommt
        // Coach/Support Referral-Modus (kein Link/Preis), Sales-Agent selbst null.
        $salesBlock = ProductAgentController::getAgentContext($webapp->id, $user->sub, $agent->agent_key);
        if ($salesBlock) { $parts[] = $salesBlock; }

        $phoneBlock = $this->getTelephonyInstructions($webapp->id, $user->sub, $agent->agent_key);
        if ($phoneBlock) { $parts[] = $phoneBlock; }
        if ($agent->agent_key === 'coach') {
            try { $engagementBlock = MemberEngagementController::getAgentContext($user->sub, $webapp->id); if ($engagementBlock) { $parts[] = $engagementBlock; } } catch (\Throwable $e) {}
        }

        // v5.7: Sales-Agent bekommt Produktkatalog + Member-History + Tool-Protokoll
        if ($agent->agent_key === 'sales') {
            try {
                $salesCtx = SalesAgentContext::forAgent((int)$webapp->id, (int)$user->sub);
                if ($salesCtx) $parts[] = $salesCtx;
                $parts[] = SalesChatHook::getProtocolPromptBlock();
            } catch (\Throwable $e) {
                error_log("[ChatController] SalesContext error: " . $e->getMessage());
            }
        }

        $balance = $this->credits->getBalance($user->sub, $webapp->id);
        $chatCost = $this->credits->getCost('chat_message'); $proCost = $this->credits->getCost('chat_message_pro');
        $creditBlock = "CREDITS: {$balance} Credits.\nKosten: Chat={$chatCost}, Pro={$proCost}.\nNIE andere Credit-Kosten erfinden.";
        if ($balance <= 5 && $balance > 0) $creditBlock .= "\nFast leer — bitte nachladen.";
        elseif ($balance <= 0) $creditBlock .= "\nKeine Credits mehr!";
        $parts[] = $creditBlock;
        if ($agent->agent_key === 'coach') {
            $this->memory->importFromOnboarding($user->sub, $webapp->id);
            $memoryBlock = $this->memory->getMemoryPromptBlock($user->sub, $webapp->id);
            if ($memoryBlock) { $parts[] = $memoryBlock; }
        }
        $userName = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$user->sub]);
        $displayName = $userName->first_name ?: $userName->name ?: 'User';
        $parts[] = "USER-INFO: Name: $displayName. Sprich ihn immer mit Namen an.";
        $intent = $this->db->queryOne("SELECT intent, niche, experience_level, monthly_goal_eur FROM user_intent_profiles WHERE user_id = ?", [$user->sub]);
        if ($intent && $intent->niche) {
            $p = "USER-PROFIL: Nische={$intent->niche}, Level={$intent->experience_level}, Ziel={$intent->intent}";
            if ($intent->monthly_goal_eur) $p .= ", Monatsziel={$intent->monthly_goal_eur}€";
            $parts[] = $p;
        }
        if ($agent->agent_key === 'coach') {
            $parts[] = $this->getMemoryInstructions();
            $parts[] = MemberVslHandler::getInstructions($webapp->id);
            $parts[] = IntentService::getCapabilitiesPrompt();
        }
        $parts[] = $this->getBehaviorRules($agent->agent_key, $balance, $webapp->id);
        return implode("\n\n---\n\n", $parts);
    }

    private function getTelephonyInstructions(int $webappId, int $userId, string $agentKey): ?string
    {
        try { $config = $this->db->queryOne("SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'telephony_config'", [$webappId]); } catch (\Throwable $e) { return null; }
        if (!$config || empty($config->setting_value)) return null;
        $settings = json_decode($config->setting_value, true);
        if (empty($settings['provider'])) return null;
        $consents = $this->db->query("SELECT consent_type, granted FROM telephony_consents WHERE webapp_id = ? AND user_id = ?", [$webappId, $userId]);
        $consentMap = []; foreach ($consents ?: [] as $c) { $consentMap[$c->consent_type] = (bool)$c->granted; }
        $lines = ["KI-TELEFONIE:"]; $lines[] = ($consentMap['inbound_calls'] ?? false) ? "Aktiv. 4 Credits/Min." : "Noch nicht aktiviert.";
        if ($agentKey === 'coach') $lines[] = "Nur erwaehnen wenn passend.";
        return implode("\n", $lines);
    }

    private function buildPageContext(array $context, int $webappId): ?string
    {
        $content = mb_substr(strip_tags($context['page_content'] ?? ''), 0, self::MAX_PAGE_CONTENT);
        if (empty(trim($content))) return null;
        $typeLabels = ['landing_page'=>'Landing Page','webinar'=>'Webinar','vsl'=>'VSL','dashboard'=>'Dashboard','community'=>'Community','credits'=>'Credits','course'=>'Kurs','courses'=>'Kurs-Uebersicht'];
        $label = $typeLabels[$context['type'] ?? ''] ?? 'Seite';
        return "SEITEN-KONTEXT ({$label}):\nURL: " . ($context['page'] ?? '') . "\n{$content}\n\nBeziehe dich auf den Inhalt.";
    }

    /** v5.6: Relational course_videos + lesson_transcript_snippet Support */
    private function buildCourseContext(array $context, int $webappId): ?string
    {
        $courseId = (int) ($context['course_id'] ?? 0); if (!$courseId) return null;
        $course = $this->db->queryOne("SELECT title, description, video_ids FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webappId]);
        if (!$course) return null;

        $lines = ["KURS-KONTEXT: " . $course->title];
        if (!empty($course->description)) $lines[] = "Beschreibung: " . mb_substr($course->description, 0, 300);

        $currentLessonId    = $context['lesson_id'] ?? null;
        $currentLessonTitle = $context['lesson_title'] ?? null;
        $currentSecond      = (int) ($context['current_second'] ?? 0);
        $snippetFromFE      = $context['lesson_transcript_snippet'] ?? null;

        $numericId = 0;
        if ($currentLessonId && str_starts_with((string) $currentLessonId, 'cv')) {
            $numericId = (int) substr($currentLessonId, 2);
        }
        if ($numericId > 0) {
            $cv = $this->db->queryOne(
                "SELECT cv.title, cv.transcript, cm.title as module_title
                 FROM course_videos cv LEFT JOIN course_modules cm ON cm.id = cv.module_id WHERE cv.id = ?",
                [$numericId]
            );
            if ($cv) {
                $ts = $currentSecond > 0 ? " (Timestamp: " . gmdate('i:s', $currentSecond) . ")" : '';
                $modLabel = $cv->module_title ? "Modul: {$cv->module_title} | " : '';
                $lines[] = "AKTIVE LEKTION: {$modLabel}Lektion: {$cv->title}{$ts}";
                $transcript = $cv->transcript ?? $snippetFromFE ?? '';
                if (!empty($transcript)) { $lines[] = "TRANSKRIPT:\n" . mb_substr($transcript, 0, 6000); }
                else { $lines[] = "(Transkript noch nicht verfuegbar — Admin muss Transkription starten)"; }
            }
        } elseif ($snippetFromFE) {
            $ts = $currentSecond > 0 ? " (bei " . gmdate('i:s', $currentSecond) . ")" : '';
            $lines[] = "AKTIVE LEKTION: " . ($currentLessonTitle ?? '') . $ts;
            $lines[] = "TRANSKRIPT-AUSSCHNITT:\n" . mb_substr($snippetFromFE, 0, 4000);
        } else {
            $videos = json_decode($course->video_ids ?? '[]', true) ?: [];
            if (!empty($videos)) {
                $lines[] = "\nLektionen:";
                foreach ($videos as $i => $v) {
                    $vTitle = is_array($v) ? ($v['title'] ?? 'Lektion ' . ($i + 1)) : 'Lektion ' . ($i + 1);
                    $vId    = is_array($v) ? ($v['id'] ?? "v$i") : "v$i";
                    $isActive = ($vId === $currentLessonId) || ($vTitle === $currentLessonTitle);
                    $lines[] = ($i + 1) . ". " . $vTitle . ($isActive ? ' ← AKTIV' : '');
                    if ($isActive && is_array($v) && !empty($v['transcript'])) { $lines[] = "TRANSKRIPT:\n" . mb_substr($v['transcript'], 0, 6000); }
                }
            }
        }
        if ($currentSecond > 0) { $lines[] = "Der User ist bei " . gmdate('i:s', $currentSecond) . ". Timestamp bei Verweisen nennen."; }
        return implode("\n", $lines);
    }

    private function getCustomSkillsBlock(int $webappId, string $agentKey): ?string
    {
        $skills = $this->db->query("SELECT name, category, instruction, situation_hint, priority FROM custom_skills WHERE webapp_id = ? AND active = 1 AND JSON_CONTAINS(agent_types, ?) ORDER BY priority DESC, id ASC", [$webappId, json_encode($agentKey)]);
        if (empty($skills)) return null;
        $catLabels = ['boundaries'=>'Grenzen','orientation'=>'Orientierung','execution'=>'Umsetzung','motivation'=>'Motivation','recommendation'=>'Empfehlung','knowledge_rules'=>'Wissen'];
        $lines = ["COACHING-LEITPLANKEN:"]; $budget = self::SKILL_TOKEN_BUDGET;
        foreach ($skills as $s) { $entry = "\n[" . ($catLabels[$s->category] ?? $s->category) . "] " . $s->name; if (!empty($s->situation_hint)) $entry .= "\nSituation: " . $s->situation_hint; $entry .= "\nAnweisung: " . $s->instruction; if ($budget - mb_strlen($entry) < 0) break; $budget -= mb_strlen($entry); $lines[] = $entry; }
        return implode("\n", $lines);
    }

    private function getMemoryInstructions(): string { return "GEDAECHTNIS: Neue Fakten markieren: [MEMORY:Key:Value]. Max 1-2 pro Antwort."; }

    private function getBehaviorRules(string $agentKey = 'coach', int $balance = 99, int $webappId = 0): string
    {
        $isEn = LangHelper::get($webappId) === 'en';
        if ($isEn) {
            $r = "STYLE: English, warm, empathetic, casual. Use the member's name. 200-400 words. Markdown.\n";
            if ($agentKey === 'coach') $r .= "Ask questions, celebrate wins. First step when stuck.\n";
            elseif ($agentKey === 'support') $r .= "Friendly, step-by-step.\n";
            elseif ($agentKey === 'sales') $r .= "Need first, value before price. Use {TOOL:sales_xxx} tags for product pitches, checkouts, and funnel tracking.\n";
        } else {
            $r = "STIL: Deutsch, warm, empathisch, du/dein. Namen nutzen. 200-400 Woerter. Markdown.\n";
            if ($agentKey === 'coach') $r .= "Fragen statt Antworten. Kleine Siege feiern. Erster Schritt bei Blockaden.\n";
            elseif ($agentKey === 'support') $r .= "Freundlich, Schritt fuer Schritt.\n";
            elseif ($agentKey === 'sales') $r .= "Beduerfnis zuerst, Nutzen vor Preis. Nutze {TOOL:sales_xxx} Tags fuer Produkt-Pitches, Checkouts und Funnel-Tracking.\n";
        }
        $r .= "NIE Credit-Preise erfinden. IMMER konkretes Ergebnis liefern.";
        return $r;
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $user): object { $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine WebApp.', 404); exit; } return $w; }
    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
