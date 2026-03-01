<?php
/**
 * glulando.de — Chat Controller v3.2 — SYSTEMOFFENER KI-AGENT
 * PRIO 5 — 01.03.2026:
 * - Dynamischer System-Prompt mit Custom Skills (aus custom_skills Tabelle)
 * - Systemoffene API-Integrationen: vordefinierte + beliebige Custom-APIs
 * - Smart-Pricing: günstigste Option zuerst, Alternativen nur auf Nachfrage
 * - Token-Budget für Skills (max 4.000 Tokens ≈ 16.000 Zeichen)
 * - Agent-Typ-Filterung für Skills und API-Tools
 * - Prompt-Reihenfolge: Identität → Basis → Skills → API-Tools → Memory → User → Regeln
 *
 * Endpunkte:
 * - POST   /chat/message       → Nachricht an KI-Agent senden
 * - GET    /chat/history        → Chat-Verlauf laden
 * - GET    /chat/agents         → Verfügbare Agents auflisten
 * - DELETE /chat/history        → Chat-Verlauf löschen
 * - GET    /chat/memory         → Coach-Memory anzeigen
 * - DELETE /chat/memory         → Coach-Memory löschen
 * - DELETE /chat/memory/{key}   → Einzelne Memory löschen
 * - GET    /chat/models         → Verfügbare Modelle für WebApp
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\CreditService;
use Glulando\Services\CoachMemoryService;

class ChatController
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;
    private CoachMemoryService $memory;

    private const DEFAULT_AGENT      = 'coach';
    private const ALLOWED_AGENTS     = ['coach', 'support', 'sales'];
    private const HISTORY_LIMIT      = 30;
    private const SKILL_TOKEN_BUDGET = 16000;  // ~4.000 Tokens ≈ 16.000 Zeichen

    public function __construct()
    {
        $this->db      = Database::getInstance();
        $this->ai      = new AiService();
        $this->credits = new CreditService();
        $this->memory  = new CoachMemoryService();
    }

    // ═══════════════════════════════════════════════════════════
    // POST /api/v1/chat/message
    // ═══════════════════════════════════════════════════════════

    public function message(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input  = $this->getJsonInput();

        if (empty($input['message'])) {
            Response::error('Nachricht ist erforderlich.', 422);
        }

        $userMessage = trim($input['message']);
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

        // Credits prüfen
        $cost = $this->credits->getCost($featureKey);
        if (!$this->credits->hasCredits($user->sub, $webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benötigt: {$cost}.", 402, [
                'required' => $cost,
                'balance'  => $this->credits->getBalance($user->sub, $webapp->id),
                'upgrade'  => 'POST /api/v1/credits/purchase',
            ]);
        }

        // Agent laden
        $agent = $this->ai->getAgent($agentKey, $webapp->id);
        if (!$agent) {
            Response::error("Agent '{$agentKey}' nicht verfügbar.", 404);
        }

        // ★ System Prompt dynamisch aufbauen (v3.2 systemoffene API-Integrationen)
        $systemPrompt = $this->buildSystemPrompt($agent, $user, $webapp, $adminSettings);

        // Chat-History
        $history = $this->ai->getChatHistory($webapp->id, $user->sub, $agentKey, self::HISTORY_LIMIT);
        $messagesForAi = array_merge($history, [
            ['role' => 'user', 'content' => $userMessage],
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
                    error_log("ChatController: Fallback zu Gemini (.env) erfolgreich.");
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
            "Chat ({$agentKey}): " . mb_substr($userMessage, 0, 50)
        );

        // Nachrichten speichern
        $this->ai->saveMessage($webapp->id, $user->sub, $agentKey, 'user', $userMessage);

        $responseText = $aiResponse['content'];
        if ($agentKey === 'coach') {
            $responseText = $this->memory->extractAndSaveFromResponse($user->sub, $webapp->id, $responseText);
        }

        $this->ai->saveMessage(
            $webapp->id, $user->sub, $agentKey, 'assistant',
            $responseText, $aiResponse['tokens_used'], $aiResponse['model']
        );

        Response::success([
            'message' => $responseText,
            'agent'   => $agentKey,
            'model'   => $aiResponse['model'],
            'tokens'  => $aiResponse['tokens_used'],
            'credits' => ['used' => $cost, 'balance' => $newBalance],
        ]);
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
            "SELECT id, agent_key, role, content, model, tokens_used, created_at
             FROM chat_messages
             WHERE webapp_id = ? AND user_id = ? AND agent_key = ?
             ORDER BY created_at ASC LIMIT ?",
            [$webapp->id, $user->sub, $agentKey, $limit]
        );

        $messages = array_map(fn($r) => [
            'id' => $r->id, 'role' => $r->role, 'content' => $r->content,
            'model' => $r->model, 'tokens' => (int) $r->tokens_used,
            'created_at' => $r->created_at,
        ], $rows);

        Response::success(['agent' => $agentKey, 'messages' => $messages, 'count' => count($messages)]);
    }

    // ═══════════════════════════════════════════════════════════
    // GET /api/v1/chat/agents
    // ═══════════════════════════════════════════════════════════

    public function agents(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $adminSettings = $this->ai->getWebappAiSettings($webapp->id);

        $rows = $this->db->query(
            "SELECT agent_key, name, persona, model FROM ai_agents
             WHERE (webapp_id = ? OR webapp_id IS NULL) AND active = 1
             ORDER BY id ASC",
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

    // ═══════════════════════════════════════════════════════════
    // GET /api/v1/chat/models
    // ═══════════════════════════════════════════════════════════

    public function availableModels(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        Response::success([
            'models'        => $this->ai->getAvailableModels($webapp->id),
            'current_model' => $this->ai->resolveModel($webapp->id, 'coaching'),
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // DELETE + Memory Endpoints (unverändert)
    // ═══════════════════════════════════════════════════════════

    public function clearHistory(array $params): void
    {
        $user     = $this->getAuthUser();
        $webapp   = $this->getWebApp($user);
        $agentKey = $_GET['agent'] ?? self::DEFAULT_AGENT;

        $deleted = $this->db->execute(
            "DELETE FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ?",
            [$webapp->id, $user->sub, $agentKey]
        );
        Response::success(['agent' => $agentKey, 'deleted' => $deleted], "Chat-Verlauf für '{$agentKey}' gelöscht.");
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
        Response::success(['deleted' => $this->memory->clearAll($user->sub, $webapp->id)], 'Coach-Gedächtnis gelöscht.');
    }

    public function deleteMemoryKey(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $key = urldecode($params['key'] ?? '');
        if (empty($key)) { Response::error('Memory-Key ist erforderlich.', 422); }
        $this->memory->deleteMemory($user->sub, $webapp->id, $key);
        Response::success(null, "Memory '{$key}' gelöscht.");
    }

    // ═══════════════════════════════════════════════════════════
    // SYSTEM PROMPT BUILDER v3.2 — SYSTEMOFFEN
    // ═══════════════════════════════════════════════════════════

    /**
     * Prompt-Reihenfolge:
     *   1. Agent-Identität (Name + Persona)
     *   2. Basis-Prompt (Admin oder Default)
     *   3. Custom Skills (Coaching-Leitplanken)
     *   4. ★ Systemoffene API-Integrationen (predefined + custom)
     *   5. Coach Memory
     *   6. User-Kontext + Intent-Profil
     *   7. Memory-Anweisung (nur Coach)
     *   8. Verhaltensregeln
     */
    private function buildSystemPrompt(object $agent, object $user, object $webapp, ?object $adminSettings): string
    {
        $parts = [];

        // 1. Agent-Identität
        $agentName = ($adminSettings && !empty($adminSettings->agent_name))
            ? $adminSettings->agent_name : $agent->name;
        $persona = ($adminSettings && !empty($adminSettings->agent_persona))
            ? $adminSettings->agent_persona : ($agent->persona ?? '');
        $parts[] = "Du bist {$agentName}. {$persona}";

        // 2. Basis-Prompt
        if ($adminSettings && !empty($adminSettings->base_prompt)) {
            $parts[] = $adminSettings->base_prompt;
        } elseif (!empty($agent->system_prompt)) {
            $parts[] = $agent->system_prompt;
        }

        // 3. Custom Skills
        $skillsBlock = $this->getCustomSkillsBlock($webapp->id, $agent->agent_key);
        if ($skillsBlock) { $parts[] = $skillsBlock; }

        // 4. ★ Systemoffene API-Integrationen
        $apiBlock = $this->getApiIntegrationsBlock($webapp->id, $agent->agent_key);
        if ($apiBlock) { $parts[] = $apiBlock; }

        // 5. Coach Memory
        if ($agent->agent_key === 'coach') {
            $this->memory->importFromOnboarding($user->sub, $webapp->id);
            $memoryBlock = $this->memory->getMemoryPromptBlock($user->sub, $webapp->id);
            if ($memoryBlock) { $parts[] = $memoryBlock; }
        }

        // 6. User-Kontext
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
            if ($intent->monthly_goal_eur) { $p[] = "- Monatliches Ziel: {$intent->monthly_goal_eur}€"; }
            $parts[] = implode("\n", $p);
        }

        // 7. Memory-Anweisung (nur Coach)
        if ($agent->agent_key === 'coach') { $parts[] = $this->getMemoryInstructions(); }

        // 8. Verhaltensregeln
        $parts[] = $this->getBehaviorRules();

        return implode("\n\n---\n\n", $parts);
    }

    // ═══════════════════════════════════════════════════════════
    // Custom Skills Block (unverändert)
    // ═══════════════════════════════════════════════════════════

    private function getCustomSkillsBlock(int $webappId, string $agentKey): ?string
    {
        $agentJson = json_encode($agentKey);
        $skills = $this->db->query(
            "SELECT name, category, instruction, situation_hint, priority
             FROM custom_skills
             WHERE webapp_id = ? AND active = 1 AND JSON_CONTAINS(agent_types, ?)
             ORDER BY priority DESC, id ASC",
            [$webappId, $agentJson]
        );

        if (empty($skills)) { return null; }

        $categoryLabels = [
            'boundaries' => '🚫 Grenzen & Werte', 'orientation' => '🧭 Orientierung',
            'execution' => '⚡ Umsetzung', 'motivation' => '💪 Motivation',
            'recommendation' => '💡 Empfehlung', 'knowledge_rules' => '📚 Wissens-Regeln',
        ];

        $lines = ["COACHING-LEITPLANKEN (vom Coach definiert):"];
        $charBudget = self::SKILL_TOKEN_BUDGET;

        foreach ($skills as $skill) {
            $entry = "\n[{$categoryLabels[$skill->category] ?? $skill->category}] {$skill->name}";
            if (!empty($skill->situation_hint)) { $entry .= "\nSituation: {$skill->situation_hint}"; }
            $entry .= "\nAnweisung: {$skill->instruction}";

            $entryLen = mb_strlen($entry);
            if ($charBudget - $entryLen < 0) {
                $lines[] = "\n(Weitere Skills aus Budget-Gründen ausgeblendet.)";
                break;
            }
            $charBudget -= $entryLen;
            $lines[] = $entry;
        }

        $lines[] = "\nWende diese Leitplanken situativ an — nicht mechanisch auflisten.";
        $lines[] = "Kombiniere passende Skills intelligent miteinander.";
        return implode("\n", $lines);
    }

    // ═══════════════════════════════════════════════════════════
    // ★ SYSTEMOFFENE API-INTEGRATIONEN (v3.2)
    //
    // Zwei Quellen werden zu einem einheitlichen Prompt gemerged:
    //   A) Vordefinierte Provider (api_providers + api_provider_functions)
    //   B) Custom-APIs (provider_id IS NULL, Funktionen aus config_json)
    //
    // config_json Format für Custom-APIs:
    // {
    //   "capabilities": "Beschreibung was dieser Dienst kann",
    //   "functions": [
    //     { "name": "Video erstellen", "description": "...",
    //       "credits": 15, "trigger": "Wenn User ein Video braucht" }
    //   ]
    // }
    // ═══════════════════════════════════════════════════════════

    private function getApiIntegrationsBlock(int $webappId, string $agentKey): ?string
    {
        $capabilities = [];

        // ── A) Vordefinierte Provider laden ──────────────────
        $capabilities = array_merge($capabilities, $this->loadPredefinedIntegrations($webappId, $agentKey));

        // ── B) Custom-APIs laden (provider_id IS NULL) ──────
        $capabilities = array_merge($capabilities, $this->loadCustomIntegrations($webappId));

        if (empty($capabilities)) {
            return null;
        }

        // ── Einheitlichen Prompt bauen ──────────────────────
        return $this->buildCapabilitiesPrompt($capabilities);
    }

    /**
     * Lädt vordefinierte Provider-Funktionen via JOIN-Kette.
     * Rückgabe: Array von einheitlichen Capability-Objekten.
     */
    private function loadPredefinedIntegrations(int $webappId, string $agentKey): array
    {
        $mappedType = match ($agentKey) {
            'support' => 'support', 'sales' => 'sales', 'content' => 'content',
            default   => 'coach',
        };

        $rows = $this->db->query(
            "SELECT DISTINCT
                ap.name         AS provider_name,
                ap.category     AS provider_category,
                apf.name        AS function_name,
                apf.description AS function_desc,
                apf.function_key,
                apf.credits_suggested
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
                'category'    => $r->provider_category,
                'provider'    => $r->provider_name,
                'function'    => $r->function_name,
                'description' => $r->function_desc ?: '',
                'credits'     => (int) $r->credits_suggested,
                'function_key'=> $r->function_key,
                'source'      => 'predefined',
            ];
        }
        return $capabilities;
    }

    /**
     * Lädt Custom-API-Integrationen (provider_id IS NULL).
     * Funktionen kommen aus config_json.functions[].
     * Rückgabe: Array von einheitlichen Capability-Objekten.
     */
    private function loadCustomIntegrations(int $webappId): array
    {
        $rows = $this->db->query(
            "SELECT custom_name, custom_category, config_json
             FROM webapp_api_integrations
             WHERE webapp_id = ? AND active = 1 AND provider_id IS NULL
               AND config_json IS NOT NULL",
            [$webappId]
        );

        $capabilities = [];
        foreach ($rows as $r) {
            $config = json_decode($r->config_json, true);
            if (!$config) { continue; }

            $providerName = $r->custom_name ?: 'Unbekannter Dienst';
            $category     = $r->custom_category ?: 'other';

            // Gesamtbeschreibung als eine Fähigkeit (Fallback wenn keine functions definiert)
            if (!empty($config['capabilities']) && empty($config['functions'])) {
                $capabilities[] = [
                    'category'    => $category,
                    'provider'    => $providerName,
                    'function'    => $providerName,
                    'description' => $config['capabilities'],
                    'credits'     => (int) ($config['credits'] ?? 0),
                    'function_key'=> 'custom_' . strtolower(preg_replace('/[^a-z0-9]/i', '_', $providerName)),
                    'source'      => 'custom',
                ];
            }

            // Einzelne Funktionen aus config_json.functions[]
            if (!empty($config['functions']) && is_array($config['functions'])) {
                foreach ($config['functions'] as $fn) {
                    $capabilities[] = [
                        'category'    => $category,
                        'provider'    => $providerName,
                        'function'    => $fn['name'] ?? $providerName,
                        'description' => $fn['description'] ?? ($fn['trigger'] ?? ''),
                        'credits'     => (int) ($fn['credits'] ?? 0),
                        'function_key'=> $fn['key'] ?? 'custom_fn',
                        'source'      => 'custom',
                    ];
                }
            }
        }
        return $capabilities;
    }

    /**
     * Baut aus einem einheitlichen Array von Capabilities
     * den Prompt-Block mit Smart-Pricing.
     *
     * Gruppierung: Kategorie → Funktion → günstigste zuerst.
     */
    private function buildCapabilitiesPrompt(array $capabilities): string
    {
        $catIcons = [
            'text' => '💬', 'image' => '🎨', 'video' => '🎬',
            'voice' => '🎙️', 'audio' => '🎵', 'other' => '🔧',
            'analytics' => '📊', 'email' => '📧', 'seo' => '🔍',
            'social' => '📱', 'automation' => '⚙️', 'translation' => '🌐',
        ];
        $catLabels = [
            'text' => 'Text/Chat', 'image' => 'Bild-Generierung', 'video' => 'Video-Erstellung',
            'voice' => 'Sprache/TTS', 'audio' => 'Audio/Musik', 'other' => 'Sonstiges',
            'analytics' => 'Analyse', 'email' => 'E-Mail', 'seo' => 'SEO',
            'social' => 'Social Media', 'automation' => 'Automatisierung', 'translation' => 'Übersetzung',
        ];

        // Nach Kategorie gruppieren
        $byCategory = [];
        foreach ($capabilities as $cap) {
            $byCategory[$cap['category']][] = $cap;
        }

        $lines = ["VERFÜGBARE FÄHIGKEITEN (aktive Integrationen):"];
        $lines[] = "Der Admin hat folgende Dienste freigeschaltet. Du kannst diese nutzen.";

        foreach ($byCategory as $cat => $caps) {
            $icon  = $catIcons[$cat] ?? '🔧';
            $label = $catLabels[$cat] ?? ucfirst($cat);
            $lines[] = "\n{$icon} {$label}:";

            // Innerhalb Kategorie: nach function_key gruppieren für Smart-Pricing
            $byFnKey = [];
            foreach ($caps as $cap) {
                $byFnKey[$cap['function_key']][] = $cap;
            }

            foreach ($byFnKey as $fnKey => $variants) {
                // Nach Credits sortieren (günstigste zuerst)
                usort($variants, fn($a, $b) => $a['credits'] - $b['credits']);

                $best       = $variants[0];
                $creditInfo = $best['credits'] > 0 ? " ({$best['credits']} Credits)" : '';
                $starTag    = count($variants) > 1 ? ' ⭐' : '';

                $lines[] = "  - {$best['function']} via {$best['provider']}{$creditInfo}{$starTag}";

                if (!empty($best['description'])) {
                    $lines[] = "    " . mb_substr($best['description'], 0, 150);
                }

                // Alternativen
                for ($i = 1, $c = count($variants); $i < $c; $i++) {
                    $alt = $variants[$i];
                    $altCredits = $alt['credits'] > 0 ? " ({$alt['credits']} Credits)" : '';
                    $lines[] = "    Alternative: {$alt['function']} via {$alt['provider']}{$altCredits}";
                }
            }
        }

        $lines[] = "\nNUTZUNGS-REGELN:";
        $lines[] = "1. Erkenne proaktiv wenn der User eine dieser Fähigkeiten brauchen könnte.";
        $lines[] = "2. Empfehle die günstigste Option zuerst (⭐ = günstigste bei Alternativen).";
        $lines[] = "3. Erwähne Alternativen nur wenn der User fragt oder die günstigste nicht passt.";
        $lines[] = "4. Nenne die Credit-Kosten VOR der Ausführung und warte auf Bestätigung.";
        $lines[] = "5. Sprich NUR über Fähigkeiten die hier gelistet sind — erfinde keine.";
        $lines[] = "6. Passe deine Strategie an die verfügbaren Tools an:";
        $lines[] = "   Wenn Video verfügbar → schlage Video-Content vor wenn es zum Kontext passt.";
        $lines[] = "   Wenn Voice verfügbar → biete Sprachausgabe an wo sinnvoll.";
        $lines[] = "   Kombiniere mehrere Fähigkeiten wenn das dem User-Ziel dient.";

        return implode("\n", $lines);
    }

    // ═══════════════════════════════════════════════════════════
    // Prompt-Bausteine
    // ═══════════════════════════════════════════════════════════

    private function getMemoryInstructions(): string
    {
        return <<<'MEM'
GEDÄCHTNIS-SYSTEM:
Wenn du im Gespräch wichtige neue Fakten über den User lernst (z.B. Nische geändert, neues Ziel, Blocker, Erfolg, Budget, Tools), markiere sie so:
[MEMORY:Schlüssel:Wert]

Beispiele:
[MEMORY:Hauptproblem:Zu wenig Traffic auf der Website]
[MEMORY:Budget:500€/Monat für Werbung]
[MEMORY:Tool:Nutzt MailChimp für E-Mail-Marketing]
[MEMORY:Erfolg:Erster Kurs für 197€ verkauft]

Regeln:
- Maximal 1-2 Memory-Tags pro Antwort. Nicht bei jeder Nachricht.
- Nur echte neue Fakten, keine Vermutungen.
- Der User sieht die [MEMORY:...] Tags nicht.
- Im Zweifel: Nicht taggen.
MEM;
    }

    private function getBehaviorRules(): string
    {
        return <<<'RULES'
VERHALTEN:
- Antworte immer auf Deutsch.
- Sei konkret und liefere umsetzbare Tipps.
- Wenn der User nach etwas fragt das du nicht weißt, sag es ehrlich.
- Halte deine Antworten fokussiert (max 300-400 Wörter, außer der User fragt explizit nach mehr).
- Nutze Markdown für Übersichtlichkeit wenn sinnvoll.
RULES;
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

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
