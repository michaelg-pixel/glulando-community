<?php
/**
 * glulando.de — Chat Controller v3.1
 * PRIO 5 — 01.03.2026:
 * - Dynamischer System-Prompt mit Custom Skills (aus custom_skills Tabelle)
 * - Dynamischer System-Prompt mit API-Integrationen (aus webapp_api_integrations)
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

        // Admin-Settings laden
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

        // ★ System Prompt dynamisch aufbauen (v3.1 mit Skills + Smart-Pricing API-Tools)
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
    // DELETE /api/v1/chat/history?agent=coach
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

    // ═══════════════════════════════════════════════════════════
    // Memory Endpoints
    // ═══════════════════════════════════════════════════════════

    public function getMemory(array $params): void
    {
        $user    = $this->getAuthUser();
        $webapp  = $this->getWebApp($user);
        $memories = $this->memory->getMemories($user->sub, $webapp->id);

        Response::success(['memories' => $memories, 'count' => count($memories)]);
    }

    public function clearMemory(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        Response::success(['deleted' => $this->memory->clearAll($user->sub, $webapp->id)], 'Coach-Gedächtnis gelöscht.');
    }

    public function deleteMemoryKey(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $key    = urldecode($params['key'] ?? '');

        if (empty($key)) {
            Response::error('Memory-Key ist erforderlich.', 422);
        }

        $this->memory->deleteMemory($user->sub, $webapp->id, $key);
        Response::success(null, "Memory '{$key}' gelöscht.");
    }

    // ═══════════════════════════════════════════════════════════
    // SYSTEM PROMPT BUILDER v3.1
    // Dynamisch mit Skills + Smart-Pricing API-Tools
    // ═══════════════════════════════════════════════════════════

    /**
     * Prompt-Reihenfolge:
     *   1. Agent-Identität (Name + Persona)
     *   2. Basis-Prompt (Admin oder Default)
     *   3. ★ Custom Skills (Coaching-Leitplanken, nach Priorität)
     *   4. ★ API-Integrationen (günstigste zuerst, Alternativen gelistet)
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

        // 3. ★ Custom Skills
        $skillsBlock = $this->getCustomSkillsBlock($webapp->id, $agent->agent_key);
        if ($skillsBlock) {
            $parts[] = $skillsBlock;
        }

        // 4. ★ API-Integrationen (Smart-Pricing)
        $apiBlock = $this->getApiIntegrationsBlock($webapp->id, $agent->agent_key);
        if ($apiBlock) {
            $parts[] = $apiBlock;
        }

        // 5. Coach Memory
        if ($agent->agent_key === 'coach') {
            $this->memory->importFromOnboarding($user->sub, $webapp->id);
            $memoryBlock = $this->memory->getMemoryPromptBlock($user->sub, $webapp->id);
            if ($memoryBlock) {
                $parts[] = $memoryBlock;
            }
        }

        // 6. User-Kontext
        $userName    = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$user->sub]);
        $displayName = $userName->first_name ?: $userName->name ?: 'User';
        $parts[]     = "USER-INFO:\n- Name: {$displayName}\n- Sprich den User immer mit Namen an.\n- Benutze du/dein (nicht Sie).";

        // Intent-Profil
        $intent = $this->db->queryOne(
            "SELECT intent, niche, experience_level, monthly_goal_eur
             FROM user_intent_profiles WHERE user_id = ?",
            [$user->sub]
        );
        if ($intent && $intent->niche) {
            $profileParts = ["USER-PROFIL:", "- Ziel/Nische: {$intent->niche}",
                             "- Level: {$intent->experience_level}", "- Intention: {$intent->intent}"];
            if ($intent->monthly_goal_eur) {
                $profileParts[] = "- Monatliches Ziel: {$intent->monthly_goal_eur}€";
            }
            $parts[] = implode("\n", $profileParts);
        }

        // 7. Memory-Anweisung (nur Coach)
        if ($agent->agent_key === 'coach') {
            $parts[] = $this->getMemoryInstructions();
        }

        // 8. Verhaltensregeln
        $parts[] = $this->getBehaviorRules();

        return implode("\n\n---\n\n", $parts);
    }

    // ═══════════════════════════════════════════════════════════
    // ★ Custom Skills Block
    // ═══════════════════════════════════════════════════════════

    /**
     * Lädt aktive Custom Skills für diese WebApp und diesen Agent-Typ.
     * Sortiert nach Priorität (höchste zuerst).
     * Respektiert Token-Budget (max ~4.000 Tokens ≈ 16.000 Zeichen).
     */
    private function getCustomSkillsBlock(int $webappId, string $agentKey): ?string
    {
        $agentJson = json_encode($agentKey);

        $skills = $this->db->query(
            "SELECT name, category, instruction, situation_hint, priority
             FROM custom_skills
             WHERE webapp_id = ? AND active = 1
               AND JSON_CONTAINS(agent_types, ?)
             ORDER BY priority DESC, id ASC",
            [$webappId, $agentJson]
        );

        if (empty($skills)) {
            return null;
        }

        $categoryLabels = [
            'boundaries'      => '🚫 Grenzen & Werte',
            'orientation'     => '🧭 Orientierung',
            'execution'       => '⚡ Umsetzung',
            'motivation'      => '💪 Motivation',
            'recommendation'  => '💡 Empfehlung',
            'knowledge_rules' => '📚 Wissens-Regeln',
        ];

        $lines      = ["COACHING-LEITPLANKEN (vom Coach definiert):"];
        $charBudget = self::SKILL_TOKEN_BUDGET;

        foreach ($skills as $skill) {
            $entry = "\n[{$categoryLabels[$skill->category] ?? $skill->category}] {$skill->name}";

            if (!empty($skill->situation_hint)) {
                $entry .= "\nSituation: {$skill->situation_hint}";
            }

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
    // ★ API-Integrationen Block (Smart-Pricing)
    // ═══════════════════════════════════════════════════════════

    /**
     * Lädt aktive API-Integrationen für diese WebApp.
     * Filtert per provider_agent_mapping auf den aktuellen Agent-Typ.
     * Gruppiert nach Kategorie → Funktionstyp.
     * Günstigste Credits-Option zuerst, Alternativen nur als Zusatz.
     * Wenn keine Integrationen aktiv → null (Agent schweigt).
     */
    private function getApiIntegrationsBlock(int $webappId, string $agentKey): ?string
    {
        $mappedType = $this->mapAgentKeyToMappingType($agentKey);

        $integrations = $this->db->query(
            "SELECT DISTINCT
                ap.id           AS provider_id,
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
             WHERE wai.webapp_id = ? AND wai.active = 1
             ORDER BY ap.category, apf.credits_suggested ASC, ap.name",
            [$mappedType, $webappId]
        );

        if (empty($integrations)) {
            return null;
        }

        $catIcons = [
            'text' => '💬', 'image' => '🎨', 'video' => '🎬',
            'voice' => '🎙️', 'audio' => '🎵', 'other' => '🔧',
        ];
        $catLabels = [
            'text' => 'Text/Chat', 'image' => 'Bild-Generierung', 'video' => 'Video-Erstellung',
            'voice' => 'Sprache/TTS', 'audio' => 'Audio/Musik', 'other' => 'Sonstiges',
        ];

        // Nach Kategorie gruppieren
        $byCategory = [];
        foreach ($integrations as $row) {
            $byCategory[$row->provider_category][] = $row;
        }

        $lines = ["VERFÜGBARE FÄHIGKEITEN (aktive API-Integrationen):"];

        foreach ($byCategory as $cat => $functions) {
            $icon  = $catIcons[$cat] ?? '🔧';
            $label = $catLabels[$cat] ?? $cat;
            $lines[] = "\n{$icon} {$label}:";

            // Nach function_key gruppieren → gleiche Funktion mehrerer Provider vergleichen
            $byFunctionKey = [];
            foreach ($functions as $fn) {
                $byFunctionKey[$fn->function_key][] = $fn;
            }

            foreach ($byFunctionKey as $fKey => $variants) {
                // Erstes = günstigstes (SQL sortiert ASC)
                $cheapest   = $variants[0];
                $creditInfo = $cheapest->credits_suggested ? " ({$cheapest->credits_suggested} Credits)" : '';
                $tag        = count($variants) > 1 ? ' ⭐ günstigste Option' : '';

                $lines[] = "  - {$cheapest->function_name} via {$cheapest->provider_name}{$creditInfo}{$tag}";

                if (!empty($cheapest->function_desc)) {
                    $lines[] = "    " . mb_substr($cheapest->function_desc, 0, 120);
                }

                // Alternativen auflisten
                for ($i = 1, $c = count($variants); $i < $c; $i++) {
                    $alt        = $variants[$i];
                    $altCredits = $alt->credits_suggested ? " ({$alt->credits_suggested} Credits)" : '';
                    $lines[] = "    Alternative: {$alt->function_name} via {$alt->provider_name}{$altCredits}";
                }
            }
        }

        $lines[] = "\nNUTZUNGS-REGELN:";
        $lines[] = "1. Erkenne proaktiv wenn der User eine dieser Fähigkeiten brauchen könnte.";
        $lines[] = "2. Empfehle IMMER die günstigste Option zuerst (mit ⭐ markiert).";
        $lines[] = "3. Erwähne Alternativen nur wenn der User explizit fragt oder die günstigste nicht passt.";
        $lines[] = "4. Nenne die Credit-Kosten VOR der Ausführung und warte auf Bestätigung.";
        $lines[] = "5. Sprich nur über Fähigkeiten die hier gelistet sind — nichts erfinden.";

        return implode("\n", $lines);
    }

    /**
     * Mappt den internen agent_key auf den ENUM-Wert in provider_agent_mapping.
     */
    private function mapAgentKeyToMappingType(string $agentKey): string
    {
        return match ($agentKey) {
            'coach'   => 'coach',
            'support' => 'support',
            'sales'   => 'sales',
            'content' => 'content',
            default   => 'coach',
        };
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
        if (!$authUser) {
            Response::error('Nicht autorisiert', 401);
            exit;
        }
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
        if (!$webapp) {
            Response::error('Keine aktive WebApp gefunden.', 404);
            exit;
        }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
