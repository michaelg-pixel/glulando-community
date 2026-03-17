<?php
/**
 * glulando.de — Chat Controller v5.1
 * v5.1: no_save = no credit charge (fuer Nudges + interne Anfragen)
 * v5.0: uploadImage — robusteres Error-Handling (mkdir, writable, move_uploaded_file)
 * v4.9: no_save Flag verhindert Speichern in chat_messages (fuer interne Anfragen)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\CoachMemoryService;
use Glulando\Services\RagService;
use Glulando\Services\MemberVslHandler;
use Glulando\Services\ChatActionMiddleware;
use Glulando\Services\IntentService;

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

        if (empty($input['message']) && empty($imageUrl)) {
            Response::error('Nachricht oder Bild ist erforderlich.', 422);
        }

        $userMessage = trim($input['message'] ?? '');
        if (mb_strlen($userMessage) > 5000) {
            Response::error('Nachricht darf maximal 5.000 Zeichen lang sein.', 422);
        }

        $agentKey = $input['agent'] ?? self::DEFAULT_AGENT;
        if (!in_array($agentKey, self::ALLOWED_AGENTS)) {
            Response::error('Unbekannter Agent. Erlaubt: ' . implode(', ', self::ALLOWED_AGENTS), 422);
        }

        $adminSettings = $this->ai->getWebappAiSettings($webapp->id);
        if ($adminSettings && !(bool) $adminSettings->agent_enabled) {
            Response::error('Der KI-Agent ist aktuell deaktiviert.', 403);
        }

        if (!$noSave) {
            $dailyLimit = $adminSettings->daily_message_limit ?? 20;
            $todayCount = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND role = 'user' AND created_at >= CURDATE()",
                [$webapp->id, $user->sub]
            );
            if ($todayCount && (int) $todayCount->cnt >= $dailyLimit) {
                Response::error("Tageslimit erreicht ($dailyLimit Nachrichten pro Tag).", 429, [
                    'limit' => $dailyLimit, 'used' => (int) $todayCount->cnt, 'reset' => 'Mitternacht',
                ]);
            }
        }

        $usePro     = !empty($input['use_pro']);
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

        // v5.1: no_save = keine Credits (Nudges, interne Anfragen)
        $cost = $noSave ? 0 : $this->credits->getCost($featureKey);
        if ($cost > 0 && !$this->credits->hasCredits($user->sub, $webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benoetigt: $cost.", 402, [
                'required' => $cost,
                'balance'  => $this->credits->getBalance($user->sub, $webapp->id),
            ]);
        }

        $agent = $this->ai->getAgent($agentKey, $webapp->id);
        if (!$agent) {
            Response::error("Agent '$agentKey' nicht verfuegbar.", 404);
        }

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
                if (!empty($chunks)) {
                    $systemPrompt .= "\n\n---\n\n" . $rag->buildContextBlock($chunks);
                    $ragUsed = true;
                }
            } catch (\Exception $e) {
                error_log("ChatController RAG Error: " . $e->getMessage());
            }
        }

        $history = $this->ai->getChatHistory($webapp->id, $user->sub, $agentKey, self::HISTORY_LIMIT);

        $aiUserMsg = $userMessage;
        if ($imageUrl) {
            $base = $userMessage ?: 'Bitte analysiere dieses Bild.';
            $aiUserMsg = $base . "\n\n[Der User hat ein Bild angehaengt: $imageUrl]";
        }

        $messagesForAi = array_merge($history, [['role' => 'user', 'content' => $aiUserMsg]]);

        try {
            $aiResponse = $this->ai->chat($systemPrompt, $messagesForAi, $model, $webapp->id, 0.7);
        } catch (\RuntimeException $e) {
            error_log("ChatController AI Error [$model]: " . $e->getMessage());
            Response::error('KI-Fehler: ' . $e->getMessage(), 502);
            return;
        }

        // v5.1: Credits nur abziehen wenn cost > 0
        $newBalance = $cost > 0
            ? $this->credits->deduct($user->sub, $webapp->id, $featureKey, "Chat ($agentKey): " . mb_substr($userMessage ?: '[Bild]', 0, 50))
            : $this->credits->getBalance($user->sub, $webapp->id);

        $responseText = $aiResponse['content'];

        if (!$noSave) {
            $this->ai->saveMessage($webapp->id, $user->sub, $agentKey, 'user', $userMessage ?: '[Bild]');
            if ($imageUrl) {
                $this->db->execute(
                    "UPDATE chat_messages SET image_url = ? WHERE webapp_id = ? AND user_id = ? AND agent_key = ? AND role = 'user' ORDER BY id DESC LIMIT 1",
                    [$imageUrl, $webapp->id, $user->sub, $agentKey]
                );
            }
        }

        if ($agentKey === 'coach') {
            $responseText = $this->memory->extractAndSaveFromResponse($user->sub, $webapp->id, $responseText);
        }

        $vslResult = null;
        $vslData = MemberVslHandler::extractTag($responseText);
        if ($vslData) {
            $responseText = MemberVslHandler::stripTag($responseText);
            $vslResult = MemberVslHandler::createFromChat($user->sub, $webapp->id, $vslData);
        }

        $actionResult = null;
        try {
            $processed = ChatActionMiddleware::processResponse($responseText, $webapp->id, $user->sub);
            if ($processed['action_result']) {
                $responseText = $processed['text'];
                $actionResult = $processed['action_result'];
            }
        } catch (\Exception $e) {
            error_log("ChatController Action Layer Error: " . $e->getMessage());
        }

        if (!$noSave) {
            $this->ai->saveMessage($webapp->id, $user->sub, $agentKey, 'assistant', $responseText, $aiResponse['tokens_used'], $aiResponse['model']);
        }

        $result = [
            'message'  => $responseText,
            'agent'    => $agentKey,
            'model'    => $aiResponse['model'],
            'tokens'   => $aiResponse['tokens_used'],
            'rag_used' => $ragUsed,
            'credits'  => ['used' => $cost, 'balance' => $newBalance],
        ];

        if ($vslResult) { $result['vsl_created'] = $vslResult; }
        if ($actionResult) { $result['action_result'] = $actionResult; }

        Response::success($result);
    }

    public function uploadImage(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        if (empty($_FILES['file'])) { Response::error('Keine Datei.', 422); return; }
        $file = $_FILES['file'];
        if ($file['error'] !== UPLOAD_ERR_OK) { Response::error('Upload-Fehler Code: ' . $file['error'], 422); return; }
        if ($file['size'] > self::MAX_CHAT_IMAGE_SIZE) { Response::error('Max 5 MB.', 422); return; }
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file['type'], $allowed)) { Response::error('Nur JPG/PNG/GIF/WebP erlaubt.', 422); return; }
        $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        $ext = $extMap[$file['type']] ?? 'jpg';
        $filename = 'chat_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
        $uploadDir = $docRoot . "/uploads/chat/{$webapp->id}";
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                error_log("ChatController::uploadImage mkdir failed: $uploadDir");
                Response::error('Upload-Verzeichnis konnte nicht erstellt werden.', 500); return;
            }
        }
        if (!is_writable($uploadDir)) {
            error_log("ChatController::uploadImage dir not writable: $uploadDir");
            Response::error('Upload-Verzeichnis nicht beschreibbar (Berechtigungen).', 500); return;
        }
        if (!move_uploaded_file($file['tmp_name'], "$uploadDir/$filename")) {
            error_log("ChatController::uploadImage move_uploaded_file failed: $uploadDir/$filename");
            Response::error('Datei konnte nicht gespeichert werden.', 500); return;
        }
        Response::success(['url' => "/uploads/chat/{$webapp->id}/$filename", 'filename' => $filename, 'size' => $file['size'], 'type' => $file['type']]);
    }

    public function history(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $agentKey = $_GET['agent'] ?? self::DEFAULT_AGENT;
        $limit = min((int) ($_GET['limit'] ?? self::HISTORY_LIMIT), 100);
        $rows = $this->db->query("SELECT id, agent_key, role, content, model, tokens_used, image_url, voice_url, created_at FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ? ORDER BY created_at ASC LIMIT ?", [$webapp->id, $user->sub, $agentKey, $limit]);
        Response::success(['agent' => $agentKey, 'messages' => array_map(fn($r) => ['id' => $r->id, 'role' => $r->role, 'content' => $r->content, 'model' => $r->model, 'tokens' => (int)$r->tokens_used, 'image_url' => $r->image_url, 'voice_url' => $r->voice_url, 'created_at' => $r->created_at], $rows), 'count' => count($rows)]);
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

    public function availableModels(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        Response::success(['models' => $this->ai->getAvailableModels($webapp->id), 'current_model' => $this->ai->resolveModel($webapp->id, 'coaching')]);
    }

    public function clearHistory(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $agentKey = $_GET['agent'] ?? self::DEFAULT_AGENT;
        $deleted = $this->db->execute("DELETE FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ?", [$webapp->id, $user->sub, $agentKey]);
        Response::success(['agent' => $agentKey, 'deleted' => $deleted], "Chat-Verlauf geloescht.");
    }

    public function getMemory(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $mems = $this->memory->getMemories($user->sub, $webapp->id);
        Response::success(['memories' => $mems, 'count' => count($mems)]);
    }

    public function clearMemory(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        Response::success(['deleted' => $this->memory->clearAll($user->sub, $webapp->id)], 'Coach-Gedaechtnis geloescht.');
    }

    public function deleteMemoryKey(string $key = ''): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $key = urldecode($key);
        if (empty($key)) { Response::error('Memory-Key fehlt.', 422); }
        $this->memory->deleteMemory($user->sub, $webapp->id, $key);
        Response::success(null, "Memory geloescht.");
    }

    private function buildSystemPrompt(object $agent, object $user, object $webapp, ?object $adminSettings): string
    {
        $parts = [];
        $agentName = ($adminSettings && !empty($adminSettings->agent_name)) ? $adminSettings->agent_name : $agent->name;
        $persona = ($adminSettings && !empty($adminSettings->agent_persona)) ? $adminSettings->agent_persona : ($agent->persona ?? '');
        $parts[] = "Du bist $agentName. $persona";

        if ($adminSettings && !empty($adminSettings->base_prompt)) {
            $parts[] = $adminSettings->base_prompt;
        } elseif (!empty($agent->system_prompt)) {
            $parts[] = $agent->system_prompt;
        }

        $skillsBlock = $this->getCustomSkillsBlock($webapp->id, $agent->agent_key);
        if ($skillsBlock) { $parts[] = $skillsBlock; }

        $apiBlock = $this->getApiIntegrationsBlock($webapp->id, $agent->agent_key);
        if ($apiBlock) { $parts[] = $apiBlock; }

        $salesBlock = ProductAgentController::getAgentContext($webapp->id, $user->sub);
        if ($salesBlock) { $parts[] = $salesBlock; }

        $phoneBlock = $this->getTelephonyInstructions($webapp->id, $user->sub, $agent->agent_key);
        if ($phoneBlock) { $parts[] = $phoneBlock; }

        if ($agent->agent_key === 'coach') {
            try {
                $engagementBlock = MemberEngagementController::getAgentContext($user->sub, $webapp->id);
                if ($engagementBlock) { $parts[] = $engagementBlock; }
            } catch (\Throwable $e) {
                error_log("ChatController Engagement Context Error: " . $e->getMessage());
            }
        }

        $balance = $this->credits->getBalance($user->sub, $webapp->id);
        $parts[] = "USER-CREDITS: {$balance} Credits verfuegbar.";

        if ($agent->agent_key === 'coach') {
            $this->memory->importFromOnboarding($user->sub, $webapp->id);
            $memoryBlock = $this->memory->getMemoryPromptBlock($user->sub, $webapp->id);
            if ($memoryBlock) { $parts[] = $memoryBlock; }
        }

        $userName = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$user->sub]);
        $displayName = $userName->first_name ?: $userName->name ?: 'User';
        $parts[] = "USER-INFO:\n- Name: $displayName\n- Sprich den User immer mit Namen an.\n- Benutze du/dein (nicht Sie).";

        $intent = $this->db->queryOne("SELECT intent, niche, experience_level, monthly_goal_eur FROM user_intent_profiles WHERE user_id = ?", [$user->sub]);
        if ($intent && $intent->niche) {
            $p = "USER-PROFIL:\n- Ziel/Nische: " . $intent->niche;
            $p .= "\n- Level: " . $intent->experience_level;
            $p .= "\n- Intention: " . $intent->intent;
            if ($intent->monthly_goal_eur) { $p .= "\n- Monatliches Ziel: " . $intent->monthly_goal_eur . " EUR"; }
            $parts[] = $p;
        }

        if ($agent->agent_key === 'coach') {
            $parts[] = $this->getMemoryInstructions();
            $parts[] = $this->getToolGeneratorInstructions();
            $parts[] = MemberVslHandler::getInstructions($webapp->id);
            $parts[] = IntentService::getCapabilitiesPrompt();
        }

        $parts[] = $this->getBehaviorRules($agent->agent_key);
        return implode("\n\n---\n\n", $parts);
    }

    private function getTelephonyInstructions(int $webappId, int $userId, string $agentKey): ?string
    {
        try {
            $config = $this->db->queryOne("SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'telephony_config'", [$webappId]);
        } catch (\Throwable $e) { return null; }
        if (!$config || empty($config->setting_value)) { return null; }
        $settings = json_decode($config->setting_value, true);
        if (empty($settings['provider'])) { return null; }
        $consents = $this->db->query("SELECT consent_type, granted FROM telephony_consents WHERE webapp_id = ? AND user_id = ?", [$webappId, $userId]);
        $consentMap = [];
        foreach ($consents ?: [] as $c) { $consentMap[$c->consent_type] = (bool)$c->granted; }
        $hasInbound = $consentMap['inbound_calls'] ?? false;
        $lines = ["KI-TELEFONIE (verfuegbar):"];
        $lines[] = $hasInbound ? "STATUS: Telefonie aktiv. 4 Credits/Min." : "STATUS: Noch nicht aktiviert.";
        if ($agentKey === 'coach') { $lines[] = "Erwaehne Telefonie NUR wenn es zum Kontext passt."; }
        return implode("\n", $lines);
    }

    private function buildPageContext(array $context, int $webappId): ?string
    {
        $content = mb_substr(strip_tags($context['page_content'] ?? ''), 0, self::MAX_PAGE_CONTENT);
        if (empty(trim($content))) return null;
        $type = $context['type'] ?? 'page';
        $path = $context['page'] ?? '';
        $pageTitle = $context['page_title'] ?? '';
        $typeLabels = ['landing_page' => 'Landing Page', 'webinar' => 'Webinar-Seite', 'vsl' => 'VSL-Seite', 'dashboard' => 'Dashboard', 'community' => 'Community-Feed', 'credits' => 'Credits-Seite', 'content' => 'Content-Planer', 'crm' => 'CRM', 'course' => 'Kurs-Seite', 'courses' => 'Kurs-Uebersicht', 'webinars' => 'Webinar-Uebersicht', 'affiliate' => 'Affiliate-Bereich'];
        $label = $typeLabels[$type] ?? 'Seite';
        $lines = ["SEITEN-KONTEXT -- {$label}:"];
        if ($pageTitle) { $lines[] = "Titel: {$pageTitle}"; }
        $lines[] = "URL: {$path}\nInhalt:\n{$content}";
        if ($type === 'landing_page' && !empty($context['page_slug'])) {
            $lp = $this->db->queryOne("SELECT id, page_type, status FROM landing_pages WHERE slug = ? AND webapp_id = ? LIMIT 1", [$context['page_slug'], $webappId]);
            if ($lp) { $lines[] = "DB: Typ={$lp->page_type}, Status={$lp->status}"; }
        }
        $lines[] = "\nBeziehe dich aktiv auf den Seiteninhalt. Gib konkrete Tipps.";
        return implode("\n", $lines);
    }

    private function buildCourseContext(array $context, int $webappId): ?string
    {
        $courseId = (int) ($context['course_id'] ?? 0);
        if (!$courseId) return null;
        $course = $this->db->queryOne("SELECT title, description, video_ids FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webappId]);
        if (!$course) return null;
        $lines = ["KURS-KONTEXT: " . $course->title];
        if (!empty($course->description)) { $lines[] = "Beschreibung: " . mb_substr($course->description, 0, 500); }
        $videos = json_decode($course->video_ids ?? '[]', true) ?: [];
        if (empty($videos)) return implode("\n", $lines);
        $currentLessonId = $context['lesson_id'] ?? null;
        $currentLessonTitle = $context['lesson_title'] ?? null;
        $lines[] = "\nLektionen:";
        foreach ($videos as $i => $v) {
            $vTitle = is_array($v) ? ($v['title'] ?? 'Lektion ' . ($i + 1)) : 'Lektion ' . ($i + 1);
            $vId = is_array($v) ? ($v['id'] ?? "v$i") : "v$i";
            $isActive = ($vId === $currentLessonId) || ($vTitle === $currentLessonTitle);
            $lines[] = ($i + 1) . ". " . $vTitle . ($isActive ? ' <-- AKTIV' : '');
            if ($isActive && is_array($v) && !empty($v['transcript'])) { $lines[] = "\nTRANSKRIPT:\n" . mb_substr($v['transcript'], 0, 8000); }
        }
        return implode("\n", $lines);
    }

    private function getCustomSkillsBlock(int $webappId, string $agentKey): ?string
    {
        $skills = $this->db->query("SELECT name, category, instruction, situation_hint, priority FROM custom_skills WHERE webapp_id = ? AND active = 1 AND JSON_CONTAINS(agent_types, ?) ORDER BY priority DESC, id ASC", [$webappId, json_encode($agentKey)]);
        if (empty($skills)) return null;
        $catLabels = ['boundaries' => 'Grenzen & Werte', 'orientation' => 'Orientierung', 'execution' => 'Umsetzung', 'motivation' => 'Motivation', 'recommendation' => 'Empfehlung', 'knowledge_rules' => 'Wissens-Regeln'];
        $lines = ["COACHING-LEITPLANKEN:"];
        $budget = self::SKILL_TOKEN_BUDGET;
        foreach ($skills as $s) {
            $catLabel = $catLabels[$s->category] ?? $s->category;
            $entry = "\n[" . $catLabel . "] " . $s->name;
            if (!empty($s->situation_hint)) $entry .= "\nSituation: " . $s->situation_hint;
            $entry .= "\nAnweisung: " . $s->instruction;
            if ($budget - mb_strlen($entry) < 0) break;
            $budget -= mb_strlen($entry);
            $lines[] = $entry;
        }
        return implode("\n", $lines);
    }

    private function getApiIntegrationsBlock(int $webappId, string $agentKey): ?string
    {
        $caps = array_merge($this->loadPredefinedIntegrations($webappId, $agentKey), $this->loadCustomIntegrations($webappId));
        return empty($caps) ? null : $this->buildCapabilitiesPrompt($caps);
    }

    private function loadPredefinedIntegrations(int $wid, string $ak): array
    {
        $mt = match ($ak) { 'support' => 'support', 'sales' => 'sales', 'content' => 'content', default => 'coach' };
        $rows = $this->db->query("SELECT DISTINCT ap.name AS pname, ap.category AS pcat, apf.name AS fname, apf.description AS fdesc, apf.function_key, apf.credits_suggested FROM webapp_api_integrations wai JOIN api_providers ap ON ap.id = wai.provider_id JOIN api_provider_functions apf ON apf.provider_id = ap.id AND apf.active = 1 JOIN provider_agent_mapping pam ON pam.provider_id = ap.id AND pam.agent_type = ? WHERE wai.webapp_id = ? AND wai.active = 1 AND wai.provider_id IS NOT NULL ORDER BY ap.category, apf.credits_suggested ASC", [$mt, $wid]);
        return array_map(fn($r) => ['category' => $r->pcat, 'provider' => $r->pname, 'function' => $r->fname, 'description' => $r->fdesc ?: '', 'credits' => (int)$r->credits_suggested, 'function_key' => $r->function_key, 'source' => 'predefined'], $rows);
    }

    private function loadCustomIntegrations(int $wid): array
    {
        $rows = $this->db->query("SELECT custom_name, custom_category, config_json FROM webapp_api_integrations WHERE webapp_id = ? AND active = 1 AND provider_id IS NULL AND config_json IS NOT NULL", [$wid]);
        $out = [];
        foreach ($rows as $r) {
            $config = json_decode($r->config_json, true); if (!$config) continue;
            $pn = $r->custom_name ?: 'Unbekannt'; $cat = $r->custom_category ?: 'other';
            if (!empty($config['capabilities']) && empty($config['functions'])) {
                $out[] = ['category' => $cat, 'provider' => $pn, 'function' => $pn, 'description' => $config['capabilities'], 'credits' => (int)($config['credits'] ?? 0), 'function_key' => 'custom_' . strtolower(preg_replace('/[^a-z0-9]/i', '_', $pn)), 'source' => 'custom'];
            }
            foreach (($config['functions'] ?? []) as $fn) {
                $out[] = ['category' => $cat, 'provider' => $pn, 'function' => $fn['name'] ?? $pn, 'description' => $fn['description'] ?? '', 'credits' => (int)($fn['credits'] ?? 0), 'function_key' => $fn['key'] ?? 'custom_fn', 'source' => 'custom'];
            }
        }
        return $out;
    }

    private function buildCapabilitiesPrompt(array $caps): string
    {
        $catLabels = ['text' => 'Text/Chat', 'image' => 'Bild', 'video' => 'Video', 'voice' => 'Sprache', 'audio' => 'Audio', 'other' => 'Sonstiges'];
        $byCategory = [];
        foreach ($caps as $c) $byCategory[$c['category']][] = $c;
        $lines = ["VERFUEGBARE FAEHIGKEITEN:"];
        foreach ($byCategory as $cat => $items) {
            $catLabel = $catLabels[$cat] ?? ucfirst($cat);
            $lines[] = "\n" . $catLabel . ":";
            $byKey = [];
            foreach ($items as $c) $byKey[$c['function_key']][] = $c;
            foreach ($byKey as $variants) {
                usort($variants, fn($a, $b) => $a['credits'] - $b['credits']);
                $b = $variants[0];
                $cr = $b['credits'] > 0 ? " (" . $b['credits'] . " Cr)" : '';
                $lines[] = "  - " . $b['function'] . " via " . $b['provider'] . $cr;
            }
        }
        $lines[] = "\nEmpfehle guenstigste Option. Nenne Kosten VOR Ausfuehrung.";
        return implode("\n", $lines);
    }

    private function getMemoryInstructions(): string { return "GEDAECHTNIS: Markiere neue Fakten: [MEMORY:Key:Value]. Max 1-2 pro Antwort."; }
    private function getToolGeneratorInstructions(): string { return "TOOL-GENERATOR: Erstelle Web-Tools (Rechner, Quiz, Tracker) im Chat.\nVorschlagen wenn User Lead-Magneten/Widgets braucht. Kosten: 5 Credits.\nBei Zustimmung: [TOOL_GENERATE]{\"prompt\":\"...\",\"category\":\"...\"}[/TOOL_GENERATE]"; }

    private function getBehaviorRules(string $agentKey = 'coach'): string
    {
        $r = "STIL: Deutsch, warm, empathisch, du/dein. Namen nutzen. 200-400 Woerter. Markdown.\n";
        $r .= "Immer: empathische Reaktion, konkrete Inhalte, Folgefrage/naechster Schritt.\n";
        if ($agentKey === 'coach') $r .= "COACHING: Fragen statt nur Antworten. Kleine Siege feiern. Bei Blockaden: Verstaendnis + erster Schritt.\n";
        elseif ($agentKey === 'support') $r .= "SUPPORT: Freundlich, Schritt fuer Schritt loesen.\n";
        elseif ($agentKey === 'sales') $r .= "SALES: Beduerfnis zuerst, dann Empfehlung. Nutzen vor Preis.\n";
        $r .= "IMMER konkretes Ergebnis liefern.";
        return $r;
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $user): object { $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
