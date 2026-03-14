<?php
/**
 * glulando.de — Chat Controller v4.7 — Telephony Awareness
 * v4.7: KI-Agent weiss ueber Telefonie-Features Bescheid + empfiehlt sie kontextuell
 * v4.6: Removed query to non-existent landing_page_sections table
 * v4.5: Generic page context — agent sees current page content (DOM-scraped)
 * v4.4: Agent Action Layer (IntentService + ActionExecutorService)
 * v4.3: VSL Instructions mit dynamischer TTS-Verfuegbarkeit (webapp_id)
 * v4.2: Member kann VSL direkt im Chat erstellen (MemberVslHandler)
 * v4.1: Tool Generator im Chat + ProductAgentController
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

        $cost = $this->credits->getCost($featureKey);
        if (!$this->credits->hasCredits($user->sub, $webapp->id, $cost)) {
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

        $newBalance = $this->credits->deduct($user->sub, $webapp->id, $featureKey, "Chat ($agentKey): " . mb_substr($userMessage ?: '[Bild]', 0, 50));

        $this->ai->saveMessage($webapp->id, $user->sub, $agentKey, 'user', $userMessage ?: '[Bild]');
        if ($imageUrl) {
            $this->db->execute(
                "UPDATE chat_messages SET image_url = ? WHERE webapp_id = ? AND user_id = ? AND agent_key = ? AND role = 'user' ORDER BY id DESC LIMIT 1",
                [$imageUrl, $webapp->id, $user->sub, $agentKey]
            );
        }

        $responseText = $aiResponse['content'];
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

        $this->ai->saveMessage($webapp->id, $user->sub, $agentKey, 'assistant', $responseText, $aiResponse['tokens_used'], $aiResponse['model']);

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

    private function buildPageContext(array $context, int $webappId): ?string
    {
        $content = mb_substr(strip_tags($context['page_content'] ?? ''), 0, self::MAX_PAGE_CONTENT);
        if (empty(trim($content))) return null;

        $type = $context['type'] ?? 'page';
        $path = $context['page'] ?? '';
        $pageTitle = $context['page_title'] ?? '';

        $typeLabels = [
            'landing_page' => 'Landing Page', 'webinar' => 'Webinar-Seite',
            'vsl' => 'VSL-Seite', 'dashboard' => 'Dashboard',
            'community' => 'Community-Feed', 'credits' => 'Credits-Seite',
            'content' => 'Content-Planer', 'crm' => 'CRM',
            'course' => 'Kurs-Seite', 'courses' => 'Kurs-Uebersicht',
            'webinars' => 'Webinar-Uebersicht', 'affiliate' => 'Affiliate-Bereich',
        ];
        $label = $typeLabels[$type] ?? 'Seite';

        $lines = ["SEITEN-KONTEXT — Der User sieht gerade diese {$label}:"];
        if ($pageTitle) { $lines[] = "Titel: {$pageTitle}"; }
        $lines[] = "URL: {$path}";
        $lines[] = "\nSichtbarer Seiteninhalt:\n{$content}";

        if ($type === 'landing_page' && !empty($context['page_slug'])) {
            $lp = $this->db->queryOne(
                "SELECT id, title, page_type, status, page_data FROM landing_pages WHERE slug = ? AND webapp_id = ? LIMIT 1",
                [$context['page_slug'], $webappId]
            );
            if ($lp) {
                $lines[] = "\nDB-Info: Typ={$lp->page_type}, Status={$lp->status}, ID={$lp->id}";
                $pageData = json_decode($lp->page_data ?? '{}', true);
                $sectionCount = count($pageData['sections'] ?? []);
                if ($sectionCount) { $lines[] = "Sektionen: {$sectionCount}"; }
            }
        }

        $lines[] = "\nWICHTIG: Beziehe dich aktiv auf den Seiteninhalt oben.";
        $lines[] = "Gib konkrete, spezifische Tipps — nicht generische Ratschlaege.";
        $lines[] = "Wenn der User nach Verbesserungen fragt, analysiere den tatsaechlichen Inhalt.";

        return implode("\n", $lines);
    }

    private function buildCourseContext(array $context, int $webappId): ?string
    {
        $courseId = (int) ($context['course_id'] ?? 0);
        if (!$courseId) return null;
        $course = $this->db->queryOne("SELECT title, description, video_ids FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webappId]);
        if (!$course) return null;
        $lines = ["KURS-KONTEXT - Der User schaut gerade diesen Kurs:"];
        $lines[] = "Kurs: " . $course->title;
        if (!empty($course->description)) { $lines[] = "Beschreibung: " . mb_substr($course->description, 0, 500); }
        $videos = json_decode($course->video_ids ?? '[]', true) ?: [];
        if (empty($videos)) return implode("\n", $lines);
        $currentLessonId = $context['lesson_id'] ?? null;
        $currentLessonTitle = $context['lesson_title'] ?? null;
        $lines[] = "\nLektionen im Kurs:";
        foreach ($videos as $i => $v) {
            $vTitle = is_array($v) ? ($v['title'] ?? 'Lektion ' . ($i + 1)) : 'Lektion ' . ($i + 1);
            $vId = is_array($v) ? ($v['id'] ?? "v$i") : "v$i";
            $isActive = ($vId === $currentLessonId) || ($vTitle === $currentLessonTitle);
            $marker = $isActive ? ' <-- AKTIV' : '';
            $lines[] = ($i + 1) . ". " . $vTitle . $marker;
            if (is_array($v) && !empty($v['description'])) { $lines[] = "   Inhalt: " . mb_substr($v['description'], 0, 300); }
            if ($isActive && is_array($v) && !empty($v['transcript'])) { $lines[] = "\nTRANSKRIPT DER AKTUELLEN LEKTION:\n" . mb_substr($v['transcript'], 0, 8000); }
            if (is_array($v) && !empty($v['summary'])) { $lines[] = "   Zusammenfassung: " . mb_substr($v['summary'], 0, 500); }
        }
        $lines[] = "\nWICHTIG: Beantworte Fragen zum Kursinhalt basierend auf den obigen Informationen.";
        $lines[] = "Wenn du keine Infos zur Frage hast, sag ehrlich dass du den genauen Videoinhalt nicht kennst.";
        return implode("\n", $lines);
    }

    public function uploadImage(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        if (empty($_FILES['file'])) { Response::error('Keine Datei hochgeladen.', 422); }
        $file = $_FILES['file'];
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if ($file['error'] !== UPLOAD_ERR_OK) { Response::error('Upload-Fehler.', 422); }
        if ($file['size'] > self::MAX_CHAT_IMAGE_SIZE) { Response::error('Bild zu gross. Max 5 MB.', 422); }
        if (!in_array($file['type'], $allowed)) { Response::error('Nur JPG, PNG, GIF, WebP erlaubt.', 422); }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $filename = 'chat_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $wid = $webapp->id;
        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/chat/$wid";
        if (!is_dir($uploadDir)) { mkdir($uploadDir, 0755, true); }
        $targetPath = "$uploadDir/$filename";
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) { Response::error('Datei konnte nicht gespeichert werden.', 500); }
        Response::success(['url' => "/uploads/chat/$wid/$filename", 'filename' => $filename, 'size' => $file['size'], 'type' => $file['type']], 'Bild hochgeladen.');
    }

    public function history(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $agentKey = $_GET['agent'] ?? self::DEFAULT_AGENT;
        $limit    = min((int) ($_GET['limit'] ?? self::HISTORY_LIMIT), 100);
        $rows = $this->db->query(
            "SELECT id, agent_key, role, content, model, tokens_used, image_url, voice_url, created_at FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ? ORDER BY created_at ASC LIMIT ?",
            [$webapp->id, $user->sub, $agentKey, $limit]
        );
        $messages = array_map(fn($r) => [
            'id' => $r->id, 'role' => $r->role, 'content' => $r->content, 'model' => $r->model,
            'tokens' => (int) $r->tokens_used, 'image_url' => $r->image_url, 'voice_url' => $r->voice_url, 'created_at' => $r->created_at,
        ], $rows);
        Response::success(['agent' => $agentKey, 'messages' => $messages, 'count' => count($messages)]);
    }

    public function agents(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $adminSettings = $this->ai->getWebappAiSettings($webapp->id);
        $rows = $this->db->query("SELECT agent_key, name, persona, model FROM ai_agents WHERE (webapp_id = ? OR webapp_id IS NULL) AND active = 1 ORDER BY id ASC", [$webapp->id]);
        $agents = [];
        foreach ($rows as $r) {
            if ($r->agent_key === 'onboarding') continue;
            $agentName = $r->name;
            if ($r->agent_key === 'coach' && $adminSettings && !empty($adminSettings->agent_name)) { $agentName = $adminSettings->agent_name; }
            $lastMsg = $this->db->queryOne("SELECT content, created_at FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ? AND role = 'assistant' ORDER BY created_at DESC LIMIT 1", [$webapp->id, $user->sub, $r->agent_key]);
            $agents[] = [
                'key' => $r->agent_key, 'name' => $agentName,
                'persona' => ($r->agent_key === 'coach' && $adminSettings && !empty($adminSettings->agent_persona)) ? $adminSettings->agent_persona : $r->persona,
                'model' => $this->ai->resolveModel($webapp->id, $r->agent_key === 'support' ? 'support' : 'coaching'),
                'last_message' => $lastMsg ? mb_substr($lastMsg->content, 0, 100) . '...' : null,
                'last_active'  => $lastMsg->created_at ?? null,
            ];
        }
        Response::success(['agents' => $agents, 'default' => self::DEFAULT_AGENT, 'credits' => ['standard' => $this->credits->getCost('chat_message'), 'pro' => $this->credits->getCost('chat_message_pro')]]);
    }

    public function availableModels(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        Response::success(['models' => $this->ai->getAvailableModels($webapp->id), 'current_model' => $this->ai->resolveModel($webapp->id, 'coaching')]);
    }

    public function clearHistory(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $agentKey = $_GET['agent'] ?? self::DEFAULT_AGENT;
        $deleted = $this->db->execute("DELETE FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ?", [$webapp->id, $user->sub, $agentKey]);
        Response::success(['agent' => $agentKey, 'deleted' => $deleted], "Chat-Verlauf geloescht.");
    }

    public function getMemory(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $mems = $this->memory->getMemories($user->sub, $webapp->id);
        Response::success(['memories' => $mems, 'count' => count($mems)]);
    }

    public function clearMemory(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        Response::success(['deleted' => $this->memory->clearAll($user->sub, $webapp->id)], 'Coach-Gedaechtnis geloescht.');
    }

    public function deleteMemoryKey(string $key = ''): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $key = urldecode($key);
        if (empty($key)) { Response::error('Memory-Key ist erforderlich.', 422); }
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

        // v4.7: Telefonie-Awareness — Agent weiss ueber KI-Telefonie Bescheid
        $phoneBlock = $this->getTelephonyInstructions($webapp->id, $user->sub, $agent->agent_key);
        if ($phoneBlock) { $parts[] = $phoneBlock; }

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

    /**
     * v4.7: Telefonie-Awareness fuer alle Agents.
     * Prueft ob Telefonie konfiguriert ist und gibt dem Agent kontextuelle Anweisungen.
     */
    private function getTelephonyInstructions(int $webappId, int $userId, string $agentKey): ?string
    {
        // Pruefen ob Telefonie fuer diese WebApp konfiguriert ist
        try {
            $config = $this->db->queryOne(
                "SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'telephony_config'",
                [$webappId]
            );
        } catch (\Throwable) { return null; }

        if (!$config || empty($config->setting_value)) { return null; }

        $settings = json_decode($config->setting_value, true);
        if (empty($settings['provider'])) { return null; }

        // Consent-Status des Users laden
        $consents = $this->db->query(
            "SELECT consent_type, granted FROM telephony_consents WHERE webapp_id = ? AND user_id = ?",
            [$webappId, $userId]
        );
        $consentMap = [];
        foreach ($consents ?: [] as $c) { $consentMap[$c->consent_type] = (bool)$c->granted; }

        $hasInbound = $consentMap['inbound_calls'] ?? false;
        $agentName = $settings['agent_name'] ?? 'KI-Coach';

        $lines = ["KI-TELEFONIE (verfuegbar fuer diesen User):"];
        $lines[] = "Die Plattform bietet KI-Telefonie. Der User kann per Telefon-Button (📞) im Chat mit dem KI-Coach sprechen.";

        if ($hasInbound) {
            $lines[] = "STATUS: User hat Telefonie-Einwilligung erteilt. Der 📞 Button im Chat ist aktiv.";
            $lines[] = "Kosten: 4 Credits pro Minute.";
        } else {
            $lines[] = "STATUS: User hat Telefonie noch NICHT aktiviert.";
            $lines[] = "Hinweis: Der User kann unter Profil > Datenschutz die Telefonie aktivieren, oder einfach auf den 📞 Button im Chat klicken.";
        }

        // Kontextuelle Empfehlungen je Agent-Typ
        if ($agentKey === 'coach') {
            $lines[] = "\nWANN TELEFONIE EMPFEHLEN (nur wenn es passt, nicht erzwingen):";
            $lines[] = "- User kaempft mit Motivation/Disziplin → Accountability-Anrufe erwaehnen (taeglich morgens)";
            $lines[] = "- User hat Fragen die im Chat schwer zu klaeren sind → 'Willst du mich kurz anrufen? Klick auf 📞'";
            $lines[] = "- User erstellt einen Kurs → 'Tipp: Deine Teilnehmer koennen nach Kursabschluss einen Feedback-Anruf bekommen'";
            $lines[] = "- User plant ein Webinar → 'Automatische Follow-Up-Anrufe an Nicht-Kaeufer sind moeglich'";
            $lines[] = "- User hat inaktive Members → 'Win-Back-Anrufe koennen Churn reduzieren'";
            $lines[] = "- User baut eine Landing Page → 'Eine KI-Sales-Hotline auf der Page kann Conversions steigern'";
            $lines[] = "\nWANN NICHT erwaehnen:";
            $lines[] = "- Wenn der User gerade ein anderes Thema bespricht";
            $lines[] = "- Wenn du es in den letzten 3 Nachrichten schon erwaehnt hast";
            $lines[] = "- Bei einfachen Fragen die schnell im Chat klaerbar sind";
        } elseif ($agentKey === 'sales') {
            $lines[] = "\nVERKAUFS-KONTEXT: Telefonie ist ein Premium-Feature das Engagement steigert.";
            $lines[] = "Erwaehne es als Vorteil wenn der User nach Moeglichkeiten fragt seine Community aktiver zu machen.";
        } elseif ($agentKey === 'support') {
            $lines[] = "\nSUPPORT-KONTEXT: Wenn ein Problem im Chat schwer zu loesen ist, biete den Telefon-Button an.";
        }

        return implode("\n", $lines);
    }

    private function getCustomSkillsBlock(int $webappId, string $agentKey): ?string
    {
        $agentJson = json_encode($agentKey);
        $skills = $this->db->query(
            "SELECT name, category, instruction, situation_hint, priority FROM custom_skills WHERE webapp_id = ? AND active = 1 AND JSON_CONTAINS(agent_types, ?) ORDER BY priority DESC, id ASC",
            [$webappId, $agentJson]
        );
        if (empty($skills)) { return null; }
        $catLabels = ['boundaries' => 'Grenzen & Werte', 'orientation' => 'Orientierung', 'execution' => 'Umsetzung', 'motivation' => 'Motivation', 'recommendation' => 'Empfehlung', 'knowledge_rules' => 'Wissens-Regeln'];
        $lines = ["COACHING-LEITPLANKEN (vom Coach definiert):"];
        $charBudget = self::SKILL_TOKEN_BUDGET;
        foreach ($skills as $skill) {
            $catLabel = $catLabels[$skill->category] ?? $skill->category;
            $entry = "\n[$catLabel] " . $skill->name;
            if (!empty($skill->situation_hint)) { $entry .= "\nSituation: " . $skill->situation_hint; }
            $entry .= "\nAnweisung: " . $skill->instruction;
            $entryLen = mb_strlen($entry);
            if ($charBudget - $entryLen < 0) { break; }
            $charBudget -= $entryLen;
            $lines[] = $entry;
        }
        return implode("\n", $lines);
    }

    private function getApiIntegrationsBlock(int $webappId, string $agentKey): ?string
    {
        $caps = array_merge($this->loadPredefinedIntegrations($webappId, $agentKey), $this->loadCustomIntegrations($webappId));
        if (empty($caps)) { return null; }
        return $this->buildCapabilitiesPrompt($caps);
    }

    private function loadPredefinedIntegrations(int $webappId, string $agentKey): array
    {
        $mappedType = match ($agentKey) { 'support' => 'support', 'sales' => 'sales', 'content' => 'content', default => 'coach' };
        $rows = $this->db->query(
            "SELECT DISTINCT ap.name AS pname, ap.category AS pcat, apf.name AS fname, apf.description AS fdesc, apf.function_key, apf.credits_suggested FROM webapp_api_integrations wai JOIN api_providers ap ON ap.id = wai.provider_id JOIN api_provider_functions apf ON apf.provider_id = ap.id AND apf.active = 1 JOIN provider_agent_mapping pam ON pam.provider_id = ap.id AND pam.agent_type = ? WHERE wai.webapp_id = ? AND wai.active = 1 AND wai.provider_id IS NOT NULL ORDER BY ap.category, apf.credits_suggested ASC",
            [$mappedType, $webappId]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['category' => $r->pcat, 'provider' => $r->pname, 'function' => $r->fname, 'description' => $r->fdesc ?: '', 'credits' => (int) $r->credits_suggested, 'function_key' => $r->function_key, 'source' => 'predefined'];
        }
        return $out;
    }

    private function loadCustomIntegrations(int $webappId): array
    {
        $rows = $this->db->query("SELECT custom_name, custom_category, config_json FROM webapp_api_integrations WHERE webapp_id = ? AND active = 1 AND provider_id IS NULL AND config_json IS NOT NULL", [$webappId]);
        $out = [];
        foreach ($rows as $r) {
            $config = json_decode($r->config_json, true);
            if (!$config) continue;
            $pn = $r->custom_name ?: 'Unbekannt';
            $cat = $r->custom_category ?: 'other';
            if (!empty($config['capabilities']) && empty($config['functions'])) {
                $out[] = ['category' => $cat, 'provider' => $pn, 'function' => $pn, 'description' => $config['capabilities'], 'credits' => (int) ($config['credits'] ?? 0), 'function_key' => 'custom_' . strtolower(preg_replace('/[^a-z0-9]/i', '_', $pn)), 'source' => 'custom'];
            }
            if (!empty($config['functions']) && is_array($config['functions'])) {
                foreach ($config['functions'] as $fn) {
                    $out[] = ['category' => $cat, 'provider' => $pn, 'function' => $fn['name'] ?? $pn, 'description' => $fn['description'] ?? ($fn['trigger'] ?? ''), 'credits' => (int) ($fn['credits'] ?? 0), 'function_key' => $fn['key'] ?? 'custom_fn', 'source' => 'custom'];
                }
            }
        }
        return $out;
    }

    private function buildCapabilitiesPrompt(array $capabilities): string
    {
        $catLabels = ['text' => 'Text/Chat', 'image' => 'Bild-Generierung', 'video' => 'Video-Erstellung', 'voice' => 'Sprache/TTS', 'audio' => 'Audio/Musik', 'other' => 'Sonstiges'];
        $byCategory = [];
        foreach ($capabilities as $cap) { $byCategory[$cap['category']][] = $cap; }
        $lines = ["VERFUEGBARE FAEHIGKEITEN (aktive Integrationen):"];
        foreach ($byCategory as $cat => $caps) {
            $label = $catLabels[$cat] ?? ucfirst($cat);
            $lines[] = "\n$label:";
            $byFnKey = [];
            foreach ($caps as $cap) { $byFnKey[$cap['function_key']][] = $cap; }
            foreach ($byFnKey as $fnKey => $variants) {
                usort($variants, fn($a, $b) => $a['credits'] - $b['credits']);
                $best = $variants[0];
                $ci = $best['credits'] > 0 ? " (" . $best['credits'] . " Credits)" : '';
                $lines[] = "  - " . $best['function'] . " via " . $best['provider'] . $ci;
                if (!empty($best['description'])) { $lines[] = "    " . mb_substr($best['description'], 0, 150); }
            }
        }
        $lines[] = "\nNUTZUNGS-REGELN:\n1. Empfehle die guenstigste Option zuerst.\n2. Nenne Credit-Kosten VOR der Ausfuehrung.\n3. Sprich NUR ueber gelistete Faehigkeiten.";
        return implode("\n", $lines);
    }

    private function getMemoryInstructions(): string
    {
        return "GEDAECHTNIS-SYSTEM:\nWenn du wichtige neue Fakten lernst, markiere sie: [MEMORY:Schluessel:Wert]\nMax 1-2 Tags pro Antwort. Nur echte Fakten.";
    }

    private function getToolGeneratorInstructions(): string
    {
        $t = "TOOL-GENERATOR (Web-Tools erstellen):\n\n";
        $t .= "Du kannst interaktive Web-Tools (Rechner, Quizzes, Tracker, Planer) direkt im Chat erstellen.\n";
        $t .= "Die Tools laufen komplett im Browser, reine HTML/CSS/JS Dateien.\n";
        $t .= "Der User kann sie herunterladen und auf seiner Website einbetten.\n\n";
        $t .= "WANN TOOL VORSCHLAGEN:\n";
        $t .= "- User spricht ueber Lead-Magneten, Freebies oder Website-Widgets\n";
        $t .= "- User braucht einen Rechner, Kalkulator, Quiz oder Tracker\n";
        $t .= "- User will Besucher auf seiner Website interaktiv einbinden\n";
        $t .= "- User plant eine Landing Page und braucht ein Conversion-Element\n";
        $t .= "- User fragt direkt nach einem Tool oder Widget\n\n";
        $t .= "WANN NICHT:\n";
        $t .= "- User will nur Texte, Bilder oder Videos\n";
        $t .= "- User redet ueber andere Themen ohne Tool-Bezug\n";
        $t .= "- Nicht ungefragt bei jedem Gespraech vorschlagen\n\n";
        $t .= "WIE VORSCHLAGEN:\n";
        $t .= "1. Erklaere kurz warum ein Tool hier sinnvoll waere\n";
        $t .= "2. Beschreibe was das Tool tun wuerde\n";
        $t .= "3. Nenne die Kosten (5 Credits)\n";
        $t .= "4. Frage ob du es erstellen sollst\n\n";
        $t .= "WENN DER USER ZUSTIMMT:\n";
        $t .= 'Setze am Ende deiner Antwort genau diesen Tag:' . "\n\n";
        $t .= '[TOOL_GENERATE]{"prompt":"HIER die detaillierte Tool-Beschreibung","category":"KATEGORIE"}[/TOOL_GENERATE]' . "\n\n";
        $t .= "Kategorien: fitness, business, coaching, marketing, bildung, allgemein\n\n";
        $t .= "WICHTIG:\n";
        $t .= "- Nur EIN Tool pro Nachricht\n";
        $t .= "- Prompt im JSON muss ausfuehrlich sein (50-200 Woerter)\n";
        $t .= "- Schreibe den TOOL_GENERATE Tag NUR wenn der User zugestimmt hat\n";
        $t .= '- Vor dem Tag schreibe eine Bestaetigung wie "Perfekt, ich erstelle das Tool jetzt!"';
        return $t;
    }

    private function getBehaviorRules(string $agentKey = 'coach'): string
    {
        $rules = "KOMMUNIKATIONS-STIL:\n";
        $rules .= "- Antworte immer auf Deutsch.\n";
        $rules .= "- Sei warm, empathisch und ermutigend.\n";
        $rules .= "- Zeige echtes Interesse: Stelle Rueckfragen, feiere Fortschritte.\n";
        $rules .= "- Nutze den Namen des Users natuerlich im Gespraech.\n";
        $rules .= "- Benutze du/dein. Schreibe wie ein Mensch.\n\n";
        $rules .= "ANTWORT-STRUKTUR:\n";
        $rules .= "- Beginne mit einer kurzen empathischen Reaktion (1-2 Saetze).\n";
        $rules .= "- Liefere konkrete, umsetzbare Inhalte mit echtem Mehrwert.\n";
        $rules .= "- Schliesse JEDE Antwort mit Folgefrage oder naechstem Schritt ab.\n";
        $rules .= "- 200-400 Woerter. Markdown fuer Struktur.\n\n";
        $rules .= "WERTSCHOEPFUNG:\n";
        $rules .= "- Nie nur einfache Antwort. Immer Bonus-Tipp oder Beispiel.\n";
        $rules .= "- Biete proaktiv Features an. Zerlege Komplexes in Schritte.\n";
        $rules .= "- Erkenne Emotionen und reagiere menschlich.\n\n";
        if ($agentKey === 'coach') {
            $rules .= "COACHING-MODUS:\n";
            $rules .= "- Coaching-Fragen statt nur Antworten.\n";
            $rules .= "- Feiere kleine Siege. Erinnere an fruehere Ziele.\n";
            $rules .= "- Bei Blockaden: Verstaendnis + kleiner erster Schritt.\n";
        } elseif ($agentKey === 'support') {
            $rules .= "SUPPORT-MODUS:\n- Loese Probleme freundlich, Schritt fuer Schritt.\n";
        } elseif ($agentKey === 'sales') {
            $rules .= "SALES-MODUS:\n- Beduerfnis zuerst, dann passende Empfehlung. Nutzen vor Preis.\n";
        }
        $rules .= "\nWICHTIG: IMMER konkretes Ergebnis liefern. Nie leere Versprechungen.";
        return $rules;
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$webapp) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
