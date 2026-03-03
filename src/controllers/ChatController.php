<?php
/**
 * glulando.de — Chat Controller v3.4 — RAG-INTEGRATION
 * UPDATE 03.03.2026:
 * - v3.4: RAG-Wissensdatenbank in KI-Chat integriert
 * - v3.3: Bild-Upload im Chat (image_url Feld)
 * - v3.2: Systemoffene API-Integrationen
 * - Smart-Pricing, Token-Budget, Agent-Typ-Filterung
 *
 * Endpunkte:
 * - POST   /chat/message       → Nachricht an KI-Agent senden (mit optionalem Bild)
 * - GET    /chat/history        → Chat-Verlauf laden (inkl. Bilder)
 * - POST   /chat/upload-image   → Bild hochladen fuer Chat
 * - GET    /chat/agents         → Verfuegbare Agents auflisten
 * - DELETE /chat/history        → Chat-Verlauf loeschen
 * - GET    /chat/memory         → Coach-Memory anzeigen
 * - DELETE /chat/memory         → Coach-Memory loeschen
 * - DELETE /chat/memory/{key}   → Einzelne Memory loeschen
 * - GET    /chat/models         → Verfuegbare Modelle fuer WebApp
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
    private const MAX_CHAT_IMAGE_SIZE = 5 * 1024 * 1024; // 5 MB

    public function __construct()
    {
        $this->db      = Database::getInstance();
        $this->ai      = new AiService();
        $this->credits = new CreditService();
        $this->memory  = new CoachMemoryService();
    }

    // ═══════════════════════════════════════════════════════════
    // POST /api/v1/chat/message — v3.4 mit RAG
    // Body: { message, agent?, use_pro?, image_url? }
    // ═══════════════════════════════════════════════════════════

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

        // Daily Message Limit
        $dailyLimit = $adminSettings->daily_message_limit ?? 20;
        $todayCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM chat_messages
             WHERE webapp_id = ? AND user_id = ? AND role = 'user'
             AND created_at >= CURDATE()",
            [$webapp->id, $user->sub]
        );
        if ($todayCount && (int) $todayCount->cnt >= $dailyLimit) {
            Response::error("Tageslimit erreicht ({$dailyLimit} Nachrichten pro Tag).", 429, [
                'limit' => $dailyLimit, 'used' => (int) $todayCount->cnt, 'reset' => 'Mitternacht',
            ]);
        }

        // Modell bestimmen
        $usePro     = !empty($input['use_pro']);
        $featureKey = $usePro ? 'chat_message_pro' : 'chat_message';

        if ($usePro) {
            $model = 'claude-sonnet-4';
        } else {
            $purpose = ($agentKey === 'support') ? 'support' : 'coaching';
            if ($purpose === 'support' && $adminSettings && !empty($adminSettings->provider_support)) {
                $sp      = strtolower($adminSettings->provider_support);
                $defaults = ['gemini' => 'gemini-2.0-flash', 'anthropic' => 'claude-sonnet-4',
                             'claude' => 'claude-sonnet-4', 'openai' => 'gpt-4o'];
                $model = $defaults[$sp] ?? $this->ai->resolveModel($webapp->id, 'coaching');
            } else {
                $model = $this->ai->resolveModel($webapp->id, 'coaching');
            }
        }

        // Credits pruefen
        $cost = $this->credits->getCost($featureKey);
        if (!$this->credits->hasCredits($user->sub, $webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benoetigt: {$cost}.", 402, [
                'required' => $cost,
                'balance'  => $this->credits->getBalance($user->sub, $webapp->id),
                'upgrade'  => 'POST /api/v1/credits/purchase',
            ]);
        }

        // Agent laden
        $agent = $this->ai->getAgent($agentKey, $webapp->id);
        if (!$agent) {
            Response::error("Agent '{$agentKey}' nicht verfuegbar.", 404);
        }

        // System Prompt
        $systemPrompt = $this->buildSystemPrompt($agent, $user, $webapp, $adminSettings);

        // ── RAG: Wissensdatenbank-Kontext anreichern ──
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
                // RAG-Fehler ist nicht kritisch — Chat funktioniert ohne
                error_log("ChatController RAG Error: " . $e->getMessage());
            }
        }

        // Chat-History
        $history = $this->ai->getChatHistory($webapp->id, $user->sub, $agentKey, self::HISTORY_LIMIT);

        // User-Nachricht fuer KI zusammenbauen (mit Bild-Kontext)
        $aiUserMsg = $userMessage;
        if ($imageUrl) {
            $aiUserMsg = ($userMessage ?: 'Bitte analysiere dieses Bild.') .
                "\n\n[Der User hat ein Bild angehaengt: {$imageUrl}]";
        }

        $messagesForAi = array_merge($history, [
            ['role' => 'user', 'content' => $aiUserMsg],
        ]);

        // KI aufrufen
        try {
            $temperature = 0.7;
            $aiResponse  = $this->ai->chat($systemPrompt, $messagesForAi, $model, $webapp->id, $temperature);
        } catch (\RuntimeException $e) {
            error_log("ChatController AI Error [{$model}]: " . $e->getMessage());
            if (str_contains($e->getMessage(), 'API-Key') || str_contains($e->getMessage(), 'Verbindungsfehler')) {
                try {
                    $aiResponse = $this->ai->chat($systemPrompt, $messagesForAi, 'gemini-2.0-flash', null, $temperature);
                } catch (\RuntimeException $e2) {
                    Response::error('KI-Fehler: ' . $e2->getMessage(), 502);
                    return;
                }
            } else {
                Response::error('KI-Fehler: ' . $e->getMessage(), 502);
                return;
            }
        }

        // Credits abziehen
        $newBalance = $this->credits->deduct(
            $user->sub, $webapp->id, $featureKey,
            "Chat ({$agentKey}): " . mb_substr($userMessage ?: '[Bild]', 0, 50)
        );

        // User-Nachricht speichern (mit image_url)
        $this->ai->saveMessage($webapp->id, $user->sub, $agentKey, 'user', $userMessage ?: '[Bild]');
        if ($imageUrl) {
            $this->db->execute(
                "UPDATE chat_messages SET image_url = ?
                 WHERE webapp_id = ? AND user_id = ? AND agent_key = ? AND role = 'user'
                 ORDER BY id DESC LIMIT 1",
                [$imageUrl, $webapp->id, $user->sub, $agentKey]
            );
        }

        $responseText = $aiResponse['content'];
        if ($agentKey === 'coach') {
            $responseText = $this->memory->extractAndSaveFromResponse($user->sub, $webapp->id, $responseText);
        }

        $this->ai->saveMessage(
            $webapp->id, $user->sub, $agentKey, 'assistant',
            $responseText, $aiResponse['tokens_used'], $aiResponse['model']
        );

        Response::success([
            'message'  => $responseText,
            'agent'    => $agentKey,
            'model'    => $aiResponse['model'],
            'tokens'   => $aiResponse['tokens_used'],
            'rag_used' => $ragUsed,
            'credits'  => ['used' => $cost, 'balance' => $newBalance],
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // POST /api/v1/chat/upload-image — Bild fuer Chat hochladen
    // ═══════════════════════════════════════════════════════════

    public function uploadImage(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        if (empty($_FILES['file'])) {
            Response::error('Keine Datei hochgeladen.', 422);
        }

        $file = $_FILES['file'];
        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            Response::error('Upload-Fehler.', 422);
        }
        if ($file['size'] > self::MAX_CHAT_IMAGE_SIZE) {
            Response::error('Bild zu gross. Max 5 MB.', 422);
        }
        if (!in_array($file['type'], $allowed)) {
            Response::error('Nur JPG, PNG, GIF, WebP erlaubt.', 422);
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $filename = 'chat_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;

        $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/chat/{$webapp->id}";
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $targetPath = "{$uploadDir}/{$filename}";
        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            Response::error('Datei konnte nicht gespeichert werden.', 500);
        }

        $url = "/uploads/chat/{$webapp->id}/{$filename}";

        Response::success([
            'url'      => $url,
            'filename' => $filename,
            'size'     => $file['size'],
            'type'     => $file['type'],
        ], 'Bild hochgeladen.');
    }

    // ═══════════════════════════════════════════════════════════
    // GET /api/v1/chat/history?agent=coach&limit=30
    // ═══════════════════════════════════════════════════════════

    public function history(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $agentKey = $_GET['agent'] ?? self::DEFAULT_AGENT;
        $limit    = min((int) ($_GET['limit'] ?? self::HISTORY_LIMIT), 100);

        $rows = $this->db->query(
            "SELECT id, agent_key, role, content, model, tokens_used, image_url, voice_url, created_at
             FROM chat_messages
             WHERE webapp_id = ? AND user_id = ? AND agent_key = ?
             ORDER BY created_at ASC LIMIT ?",
            [$webapp->id, $user->sub, $agentKey, $limit]
        );

        $messages = array_map(fn($r) => [
            'id'         => $r->id,
            'role'       => $r->role,
            'content'    => $r->content,
            'model'      => $r->model,
            'tokens'     => (int) $r->tokens_used,
            'image_url'  => $r->image_url,
            'voice_url'  => $r->voice_url,
            'created_at' => $r->created_at,
        ], $rows);

        Response::success(['agent' => $agentKey, 'messages' => $messages, 'count' => count($messages)]);
    }

    // ═══════════════════════════════════════════════════════════
    // Weitere Methoden
    // ═══════════════════════════════════════════════════════════

    public function agents(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $adminSettings = $this->ai->getWebappAiSettings($webapp->id);

        $rows = $this->db->query(
            "SELECT agent_key, name, persona, model FROM ai_agents
             WHERE (webapp_id = ? OR webapp_id IS NULL) AND active = 1 ORDER BY id ASC",
            [$webapp->id]
        );

        $agents = [];
        foreach ($rows as $r) {
            if ($r->agent_key === 'onboarding') continue;
            $agentName = $r->name;
            if ($r->agent_key === 'coach' && $adminSettings && !empty($adminSettings->agent_name)) {
                $agentName = $adminSettings->agent_name;
            }
            $lastMsg = $this->db->queryOne(
                "SELECT content, created_at FROM chat_messages
                 WHERE webapp_id = ? AND user_id = ? AND agent_key = ? AND role = 'assistant'
                 ORDER BY created_at DESC LIMIT 1",
                [$webapp->id, $user->sub, $r->agent_key]
            );
            $agents[] = [
                'key'          => $r->agent_key,
                'name'         => $agentName,
                'persona'      => ($r->agent_key === 'coach' && $adminSettings && !empty($adminSettings->agent_persona))
                                  ? $adminSettings->agent_persona : $r->persona,
                'model'        => $this->ai->resolveModel($webapp->id, $r->agent_key === 'support' ? 'support' : 'coaching'),
                'last_message' => $lastMsg ? mb_substr($lastMsg->content, 0, 100) . '...' : null,
                'last_active'  => $lastMsg->created_at ?? null,
            ];
        }
        Response::success([
            'agents'  => $agents,
            'default' => self::DEFAULT_AGENT,
            'credits' => [
                'standard' => $this->credits->getCost('chat_message'),
                'pro'      => $this->credits->getCost('chat_message_pro'),
            ],
        ]);
    }

    public function availableModels(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        Response::success([
            'models'        => $this->ai->getAvailableModels($webapp->id),
            'current_model' => $this->ai->resolveModel($webapp->id, 'coaching'),
        ]);
    }

    public function clearHistory(array $params): void
    {
        $user     = $this->getAuthUser();
        $webapp   = $this->getWebApp($user);
        $agentKey = $_GET['agent'] ?? self::DEFAULT_AGENT;
        $deleted = $this->db->execute(
            "DELETE FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ?",
            [$webapp->id, $user->sub, $agentKey]
        );
        Response::success(['agent' => $agentKey, 'deleted' => $deleted], "Chat-Verlauf fuer '{$agentKey}' geloescht.");
    }

    public function getMemory(array $params): void
    {
        $user    = $this->getAuthUser();
        $webapp  = $this->getWebApp($user);
        Response::success(['memories' => $this->memory->getMemories($user->sub, $webapp->id),
                           'count'    => count($this->memory->getMemories($user->sub, $webapp->id))]);
    }

    public function clearMemory(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        Response::success(['deleted' => $this->memory->clearAll($user->sub, $webapp->id)], 'Coach-Gedaechtnis geloescht.');
    }

    public function deleteMemoryKey(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $key = urldecode($params['key'] ?? '');
        if (empty($key)) { Response::error('Memory-Key ist erforderlich.', 422); }
        $this->memory->deleteMemory($user->sub, $webapp->id, $key);
        Response::success(null, "Memory '{$key}' geloescht.");
    }

    // ═══════════════════════════════════════════════════════════
    // SYSTEM PROMPT BUILDER v3.4
    // ═══════════════════════════════════════════════════════════

    private function buildSystemPrompt(object $agent, object $user, object $webapp, ?object $adminSettings): string
    {
        $parts = [];
        $agentName = ($adminSettings && !empty($adminSettings->agent_name))
            ? $adminSettings->agent_name : $agent->name;
        $persona = ($adminSettings && !empty($adminSettings->agent_persona))
            ? $adminSettings->agent_persona : ($agent->persona ?? '');
        $parts[] = "Du bist {$agentName}. {$persona}";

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

        $userName    = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$user->sub]);
        $displayName = $userName->first_name ?: $userName->name ?: 'User';
        $parts[]     = "USER-INFO:\n- Name: {$displayName}\n- Sprich den User immer mit Namen an.\n- Benutze du/dein (nicht Sie).";

        $intent = $this->db->queryOne(
            "SELECT intent, niche, experience_level, monthly_goal_eur
             FROM user_intent_profiles WHERE user_id = ?", [$user->sub]
        );
        if ($intent && $intent->niche) {
            $p = ["USER-PROFIL:", "- Ziel/Nische: {$intent->niche}",
                  "- Level: {$intent->experience_level}", "- Intention: {$intent->intent}"];
            if ($intent->monthly_goal_eur) { $p[] = "- Monatliches Ziel: {$intent->monthly_goal_eur} EUR"; }
            $parts[] = implode("\n", $p);
        }

        if ($agent->agent_key === 'coach') { $parts[] = $this->getMemoryInstructions(); }
        $parts[] = $this->getBehaviorRules();

        return implode("\n\n---\n\n", $parts);
    }

    private function getCustomSkillsBlock(int $webappId, string $agentKey): ?string
    {
        $agentJson = json_encode($agentKey);
        $skills = $this->db->query(
            "SELECT name, category, instruction, situation_hint, priority
             FROM custom_skills WHERE webapp_id = ? AND active = 1 AND JSON_CONTAINS(agent_types, ?)
             ORDER BY priority DESC, id ASC",
            [$webappId, $agentJson]
        );
        if (empty($skills)) { return null; }

        $categoryLabels = [
            'boundaries' => 'Grenzen & Werte', 'orientation' => 'Orientierung',
            'execution' => 'Umsetzung', 'motivation' => 'Motivation',
            'recommendation' => 'Empfehlung', 'knowledge_rules' => 'Wissens-Regeln',
        ];

        $lines = ["COACHING-LEITPLANKEN (vom Coach definiert):"];
        $charBudget = self::SKILL_TOKEN_BUDGET;

        foreach ($skills as $skill) {
            $entry = "\n[{$categoryLabels[$skill->category] ?? $skill->category}] {$skill->name}";
            if (!empty($skill->situation_hint)) { $entry .= "\nSituation: {$skill->situation_hint}"; }
            $entry .= "\nAnweisung: {$skill->instruction}";
            $entryLen = mb_strlen($entry);
            if ($charBudget - $entryLen < 0) {
                $lines[] = "\n(Weitere Skills aus Budget-Gruenden ausgeblendet.)";
                break;
            }
            $charBudget -= $entryLen;
            $lines[] = $entry;
        }

        $lines[] = "\nWende diese Leitplanken situativ an.";
        return implode("\n", $lines);
    }

    private function getApiIntegrationsBlock(int $webappId, string $agentKey): ?string
    {
        $capabilities = [];
        $capabilities = array_merge($capabilities, $this->loadPredefinedIntegrations($webappId, $agentKey));
        $capabilities = array_merge($capabilities, $this->loadCustomIntegrations($webappId));
        if (empty($capabilities)) { return null; }
        return $this->buildCapabilitiesPrompt($capabilities);
    }

    private function loadPredefinedIntegrations(int $webappId, string $agentKey): array
    {
        $mappedType = match ($agentKey) {
            'support' => 'support', 'sales' => 'sales', 'content' => 'content',
            default   => 'coach',
        };
        $rows = $this->db->query(
            "SELECT DISTINCT ap.name AS provider_name, ap.category AS provider_category,
                    apf.name AS function_name, apf.description AS function_desc,
                    apf.function_key, apf.credits_suggested
             FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             JOIN api_provider_functions apf ON apf.provider_id = ap.id AND apf.active = 1
             JOIN provider_agent_mapping pam ON pam.provider_id = ap.id AND pam.agent_type = ?
             WHERE wai.webapp_id = ? AND wai.active = 1 AND wai.provider_id IS NOT NULL
             ORDER BY ap.category, apf.credits_suggested ASC, ap.name",
            [$mappedType, $webappId]
        );
        $capabilities = [];
        foreach ($rows as $r) {
            $capabilities[] = [
                'category' => $r->provider_category, 'provider' => $r->provider_name,
                'function' => $r->function_name, 'description' => $r->function_desc ?: '',
                'credits' => (int) $r->credits_suggested, 'function_key' => $r->function_key,
                'source' => 'predefined',
            ];
        }
        return $capabilities;
    }

    private function loadCustomIntegrations(int $webappId): array
    {
        $rows = $this->db->query(
            "SELECT custom_name, custom_category, config_json
             FROM webapp_api_integrations
             WHERE webapp_id = ? AND active = 1 AND provider_id IS NULL AND config_json IS NOT NULL",
            [$webappId]
        );
        $capabilities = [];
        foreach ($rows as $r) {
            $config = json_decode($r->config_json, true);
            if (!$config) { continue; }
            $providerName = $r->custom_name ?: 'Unbekannter Dienst';
            $category = $r->custom_category ?: 'other';
            if (!empty($config['capabilities']) && empty($config['functions'])) {
                $capabilities[] = [
                    'category' => $category, 'provider' => $providerName,
                    'function' => $providerName, 'description' => $config['capabilities'],
                    'credits' => (int) ($config['credits'] ?? 0),
                    'function_key' => 'custom_' . strtolower(preg_replace('/[^a-z0-9]/i', '_', $providerName)),
                    'source' => 'custom',
                ];
            }
            if (!empty($config['functions']) && is_array($config['functions'])) {
                foreach ($config['functions'] as $fn) {
                    $capabilities[] = [
                        'category' => $category, 'provider' => $providerName,
                        'function' => $fn['name'] ?? $providerName,
                        'description' => $fn['description'] ?? ($fn['trigger'] ?? ''),
                        'credits' => (int) ($fn['credits'] ?? 0),
                        'function_key' => $fn['key'] ?? 'custom_fn',
                        'source' => 'custom',
                    ];
                }
            }
        }
        return $capabilities;
    }

    private function buildCapabilitiesPrompt(array $capabilities): string
    {
        $catLabels = [
            'text' => 'Text/Chat', 'image' => 'Bild-Generierung', 'video' => 'Video-Erstellung',
            'voice' => 'Sprache/TTS', 'audio' => 'Audio/Musik', 'other' => 'Sonstiges',
            'analytics' => 'Analyse', 'email' => 'E-Mail', 'seo' => 'SEO',
            'social' => 'Social Media', 'automation' => 'Automatisierung', 'translation' => 'Uebersetzung',
        ];
        $byCategory = [];
        foreach ($capabilities as $cap) { $byCategory[$cap['category']][] = $cap; }

        $lines = ["VERFUEGBARE FAEHIGKEITEN (aktive Integrationen):"];
        foreach ($byCategory as $cat => $caps) {
            $label = $catLabels[$cat] ?? ucfirst($cat);
            $lines[] = "\n{$label}:";
            $byFnKey = [];
            foreach ($caps as $cap) { $byFnKey[$cap['function_key']][] = $cap; }
            foreach ($byFnKey as $fnKey => $variants) {
                usort($variants, fn($a, $b) => $a['credits'] - $b['credits']);
                $best = $variants[0];
                $creditInfo = $best['credits'] > 0 ? " ({$best['credits']} Credits)" : '';
                $lines[] = "  - {$best['function']} via {$best['provider']}{$creditInfo}";
                if (!empty($best['description'])) {
                    $lines[] = "    " . mb_substr($best['description'], 0, 150);
                }
                for ($i = 1, $c = count($variants); $i < $c; $i++) {
                    $alt = $variants[$i];
                    $altCredits = $alt['credits'] > 0 ? " ({$alt['credits']} Credits)" : '';
                    $lines[] = "    Alternative: {$alt['function']} via {$alt['provider']}{$altCredits}";
                }
            }
        }
        $lines[] = "\nNUTZUNGS-REGELN:";
        $lines[] = "1. Empfehle die guenstigste Option zuerst.";
        $lines[] = "2. Nenne Credit-Kosten VOR der Ausfuehrung.";
        $lines[] = "3. Sprich NUR ueber gelistete Faehigkeiten.";
        return implode("\n", $lines);
    }

    private function getMemoryInstructions(): string
    {
        return "GEDAECHTNIS-SYSTEM:\nWenn du wichtige neue Fakten lernst, markiere sie: [MEMORY:Schluessel:Wert]\nMax 1-2 Tags pro Antwort. Nur echte Fakten. Der User sieht die Tags nicht.";
    }

    private function getBehaviorRules(): string
    {
        return "VERHALTEN:\n- Antworte immer auf Deutsch.\n- Sei konkret und liefere umsetzbare Tipps.\n- Halte Antworten fokussiert (max 300-400 Woerter).\n- Nutze Markdown fuer Uebersichtlichkeit.";
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w
             JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
