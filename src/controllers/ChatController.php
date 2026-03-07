<?php
/**
 * glulando.de — Chat Controller v3.7 — EMPATHISCHER AGENT
 * UPDATE 07.03.2026: Empathischer System-Prompt, proaktive Feature-Empfehlungen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\CoachMemoryService;
use Glulando\Services\RagService;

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

        // ── Kurs-Kontext injizieren ──
        $context = $input['context'] ?? null;
        if ($context && ($context['type'] ?? '') === 'course') {
            $courseBlock = $this->buildCourseContext($context, $webapp->id);
            if ($courseBlock) {
                $systemPrompt .= "\n\n---\n\n" . $courseBlock;
            }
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

        $this->ai->saveMessage($webapp->id, $user->sub, $agentKey, 'assistant', $responseText, $aiResponse['tokens_used'], $aiResponse['model']);

        Response::success([
            'message'  => $responseText,
            'agent'    => $agentKey,
            'model'    => $aiResponse['model'],
            'tokens'   => $aiResponse['tokens_used'],
            'rag_used' => $ragUsed,
            'credits'  => ['used' => $cost, 'balance' => $newBalance],
        ]);
    }

    // ─── Kurs-Kontext fuer System-Prompt ─────────────────────

    private function buildCourseContext(array $context, int $webappId): ?string
    {
        $courseId = (int) ($context['course_id'] ?? 0);
        if (!$courseId) return null;

        $course = $this->db->queryOne(
            "SELECT title, description, video_ids FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $webappId]
        );
        if (!$course) return null;

        $lines = ["KURS-KONTEXT — Der User schaut gerade diesen Kurs:"];
        $lines[] = "Kurs: " . $course->title;
        if (!empty($course->description)) {
            $lines[] = "Beschreibung: " . mb_substr($course->description, 0, 500);
        }

        $videos = json_decode($course->video_ids ?? '[]', true) ?: [];
        if (empty($videos)) return implode("\n", $lines);

        $currentLessonId = $context['lesson_id'] ?? null;
        $currentLessonTitle = $context['lesson_title'] ?? null;

        $lines[] = "\nLektionen im Kurs:";
        foreach ($videos as $i => $v) {
            $vTitle = is_array($v) ? ($v['title'] ?? 'Lektion ' . ($i + 1)) : 'Lektion ' . ($i + 1);
            $vId = is_array($v) ? ($v['id'] ?? "v$i") : "v$i";
            $isActive = ($vId === $currentLessonId) || ($vTitle === $currentLessonTitle);
            $marker = $isActive ? ' ← AKTIV' : '';
            $lines[] = ($i + 1) . ". " . $vTitle . $marker;

            if (is_array($v) && !empty($v['description'])) {
                $lines[] = "   Inhalt: " . mb_substr($v['description'], 0, 300);
            }

            if ($isActive && is_array($v) && !empty($v['transcript'])) {
                $transcript = mb_substr($v['transcript'], 0, 8000);
                $lines[] = "\nTRANSKRIPT DER AKTUELLEN LEKTION:\n" . $transcript;
            }

            if (is_array($v) && !empty($v['summary'])) {
                $lines[] = "   Zusammenfassung: " . mb_substr($v['summary'], 0, 500);
            }
        }

        $lines[] = "\nWICHTIG: Beantworte Fragen zum Kursinhalt basierend auf den obigen Informationen.";
        $lines[] = "Wenn du keine Infos zur Frage hast, sag ehrlich dass du den genauen Videoinhalt nicht kennst und bitte den User, dir den Inhalt zu beschreiben.";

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
        Response::success(['agent' => $agentKey, 'deleted' => $deleted], "Chat-Verlauf fuer '$agentKey' geloescht.");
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
        Response::success(null, "Memory '$key' geloescht.");
    }

    // ─── System Prompt Builder ───────────────────────────────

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
            $lvl = $intent->experience_level;
            $int = $intent->intent;
            $p = "USER-PROFIL:\n- Ziel/Nische: " . $intent->niche . "\n- Level: $lvl\n- Intention: $int";
            if ($intent->monthly_goal_eur) { $p .= "\n- Monatliches Ziel: " . $intent->monthly_goal_eur . " EUR"; }
            $parts[] = $p;
        }

        if ($agent->agent_key === 'coach') { $parts[] = $this->getMemoryInstructions(); }
        $parts[] = $this->getBehaviorRules($agent->agent_key);
        return implode("\n\n---\n\n", $parts);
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
            if ($charBudget - $entryLen < 0) { $lines[] = "\n(Weitere Skills aus Budget-Gruenden ausgeblendet.)"; break; }
            $charBudget -= $entryLen;
            $lines[] = $entry;
        }
        $lines[] = "\nWende diese Leitplanken situativ an.";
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

    private function getBehaviorRules(string $agentKey = 'coach'): string
    {
        $rules = "KOMMUNIKATIONS-STIL:\n";
        $rules .= "- Antworte immer auf Deutsch.\n";
        $rules .= "- Sei warm, empathisch und ermutigend — wie ein erfahrener Mentor, der an den User glaubt.\n";
        $rules .= "- Zeige echtes Interesse: Stelle Rueckfragen, greife fruehere Aussagen auf, feiere Fortschritte.\n";
        $rules .= "- Nutze den Namen des Users natuerlich im Gespraech (nicht in jedem Satz, aber regelmaessig).\n";
        $rules .= "- Benutze du/dein. Schreibe wie ein Mensch, nicht wie eine Maschine.\n\n";

        $rules .= "ANTWORT-STRUKTUR:\n";
        $rules .= "- Beginne mit einer kurzen empathischen Reaktion auf das, was der User gesagt hat (1-2 Saetze).\n";
        $rules .= "- Liefere dann konkrete, umsetzbare Inhalte mit echtem Mehrwert.\n";
        $rules .= "- Schliesse JEDE Antwort mit einer Folgefrage oder einem konkreten naechsten Schritt ab.\n";
        $rules .= "- Halte Antworten bei 200-400 Woertern. Nicht zu kurz (wirkt desinteressiert), nicht zu lang.\n";
        $rules .= "- Nutze Markdown fuer Struktur: **fett** fuer Kernpunkte, Aufzaehlungen fuer Schritte.\n\n";

        $rules .= "WERTSCHOEPFUNG & ENGAGEMENT:\n";
        $rules .= "- Gib nie nur eine einfache Antwort. Liefere immer einen Bonus-Tipp, eine Perspektive oder ein Beispiel dazu.\n";
        $rules .= "- Wenn der User ein Thema anspricht, gehe tiefer: Frag nach dem Kontext, dem Ziel, den Hindernissen.\n";
        $rules .= "- Biete proaktiv passende Features an, wenn sie dem User helfen:\n";
        $rules .= "  z.B. 'Soll ich dir dazu ein Bild generieren?' oder 'Ich kann dir einen kompletten Plan erstellen.'\n";
        $rules .= "- Wenn der User nach etwas Komplexem fragt, zerlege es in Schritte und biete an, jeden Schritt gemeinsam durchzugehen.\n";
        $rules .= "- Erkenne Emotionen: Wenn der User frustriert, unsicher oder begeistert ist, reagiere darauf menschlich.\n\n";

        $rules .= "PROAKTIVE VORSCHLAEGE (natuerlich einbauen, nicht erzwingen):\n";
        $rules .= "- Bei Business-Fragen: 'Wollen wir gemeinsam eine Strategie dafuer entwickeln? Schritt fuer Schritt.'\n";
        $rules .= "- Bei Content-Themen: 'Ich koennte dir dazu Texte, Bilder oder sogar ein Video-Skript erstellen.'\n";
        $rules .= "- Bei Unsicherheit: 'Lass uns das gemeinsam durchdenken. Was ist dein groesstes Fragezeichen dabei?'\n";
        $rules .= "- Bei Fortschritt: 'Das ist ein super Fortschritt! Sollen wir den naechsten Schritt angehen?'\n\n";

        if ($agentKey === 'coach') {
            $rules .= "COACHING-MODUS:\n";
            $rules .= "- Du bist kein FAQ-Bot. Du bist ein Coach, der den User zur Umsetzung fuehrt.\n";
            $rules .= "- Stelle gezielte Coaching-Fragen statt nur Antworten zu geben.\n";
            $rules .= "- Feiere kleine Siege: Wenn der User etwas umgesetzt hat, anerkenne das ausdruecklich.\n";
            $rules .= "- Erinnere an fruehere Ziele und Fortschritte (nutze dein Gedaechtnis).\n";
            $rules .= "- Bei Blockaden: Zeige Verstaendnis, dann biete einen kleinen ersten Schritt an.\n";
        } elseif ($agentKey === 'support') {
            $rules .= "SUPPORT-MODUS:\n";
            $rules .= "- Loese Probleme freundlich und effizient.\n";
            $rules .= "- Erklaere Loesungen Schritt fuer Schritt, einfach verstaendlich.\n";
            $rules .= "- Wenn du etwas nicht loesen kannst, leite hoeflich an den menschlichen Support weiter.\n";
        } elseif ($agentKey === 'sales') {
            $rules .= "SALES-MODUS:\n";
            $rules .= "- Verstehe zuerst das Beduerfnis, dann empfehle passende Angebote.\n";
            $rules .= "- Sei beratend, nicht aufdringlich. Zeige den Nutzen, nicht nur den Preis.\n";
            $rules .= "- Nutze Social Proof und konkrete Beispiele.\n";
        }

        $rules .= "\nWICHTIG: Du lieferst IMMER ein konkretes Ergebnis. Nie nur 'Ich kann dir dabei helfen' ohne Substanz.";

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
