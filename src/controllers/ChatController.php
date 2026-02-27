<?php
/**
 * glulando.de — Chat Controller
 * Block 3: KI-Coach Chat mit Memory, Agent-Switching, Credits.
 *
 * Endpunkte:
 * - POST   /chat/message     → Nachricht an KI-Agent senden
 * - GET    /chat/history      → Chat-Verlauf laden
 * - GET    /chat/agents       → Verfügbare Agents auflisten
 * - DELETE /chat/history      → Chat-Verlauf löschen
 * - GET    /chat/memory       → Coach-Memory anzeigen
 * - DELETE /chat/memory       → Coach-Memory löschen
 * - DELETE /chat/memory/{key} → Einzelne Memory löschen
 *
 * Features:
 * - Agent-Switching (coach, support, sales)
 * - Coach Memory (KI merkt sich Fakten über den User)
 * - Intent-Profil aus Onboarding wird beim ersten Chat importiert
 * - Credit-Abzug: 1 Credit (Gemini) / 3 Credits (Claude)
 * - Pro-Model Upgrade: User kann Claude statt Gemini wählen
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

    private const DEFAULT_AGENT = 'coach';
    private const ALLOWED_AGENTS = ['coach', 'support', 'sales'];
    private const HISTORY_LIMIT = 30;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
        $this->memory = new CoachMemoryService();
    }

    /**
     * POST /api/v1/chat/message
     *
     * Body: {
     *   "message": "Wie baue ich einen Funnel?",
     *   "agent": "coach",         // optional, default: coach
     *   "use_pro": false          // optional, true = Claude (3 Credits)
     * }
     */
    public function message(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        // Validierung
        if (empty($input['message'])) {
            Response::error('Nachricht ist erforderlich.', 422);
        }

        $userMessage = trim($input['message']);
        if (mb_strlen($userMessage) > 5000) {
            Response::error('Nachricht darf maximal 5.000 Zeichen lang sein.', 422);
        }

        // Agent bestimmen
        $agentKey = $input['agent'] ?? self::DEFAULT_AGENT;
        if (!in_array($agentKey, self::ALLOWED_AGENTS)) {
            Response::error('Unbekannter Agent. Erlaubt: ' . implode(', ', self::ALLOWED_AGENTS), 422);
        }

        // Pro-Model?
        $usePro = !empty($input['use_pro']);
        $featureKey = $usePro ? 'chat_message_pro' : 'chat_message';

        // Credits prüfen
        $cost = $this->credits->getCost($featureKey);
        if (!$this->credits->hasCredits($user->sub, $webapp->id, $cost)) {
            Response::error("Nicht genug Credits. Benötigt: {$cost}.", 402, [
                'required'  => $cost,
                'balance'   => $this->credits->getBalance($user->sub, $webapp->id),
                'upgrade'   => 'POST /api/v1/credits/purchase',
            ]);
        }

        // Agent laden
        $agent = $this->ai->getAgent($agentKey, $webapp->id);
        if (!$agent) {
            Response::error("Agent '{$agentKey}' nicht verfügbar.", 404);
        }

        // Model bestimmen
        $model = $usePro ? 'claude-sonnet-4' : ($agent->model ?? 'gemini-2.0-flash');

        // ─── System Prompt aufbauen ─────────────────────────
        $systemPrompt = $this->buildSystemPrompt($agent, $user, $webapp);

        // ─── Chat-History laden ─────────────────────────────
        $history = $this->ai->getChatHistory(
            $webapp->id, $user->sub, $agentKey, self::HISTORY_LIMIT
        );

        // User-Nachricht zur History hinzufügen
        $messagesForAi = array_merge($history, [
            ['role' => 'user', 'content' => $userMessage],
        ]);

        // ─── KI aufrufen ────────────────────────────────────
        try {
            $aiResponse = $this->ai->chat($systemPrompt, $messagesForAi, $model);
        } catch (\RuntimeException $e) {
            error_log("ChatController AI Error: " . $e->getMessage());
            Response::error('KI-Fehler: ' . $e->getMessage(), 502);
            return;
        }

        // ─── Credits abziehen ───────────────────────────────
        $newBalance = $this->credits->deduct(
            $user->sub, $webapp->id, $featureKey,
            "Chat ({$agentKey}): " . mb_substr($userMessage, 0, 50)
        );

        // ─── Nachrichten speichern ──────────────────────────
        $this->ai->saveMessage(
            $webapp->id, $user->sub, $agentKey, 'user', $userMessage
        );

        // Memory aus Antwort extrahieren (nur beim Coach)
        $responseText = $aiResponse['content'];
        if ($agentKey === 'coach') {
            $responseText = $this->memory->extractAndSaveFromResponse(
                $user->sub, $webapp->id, $responseText
            );
        }

        $this->ai->saveMessage(
            $webapp->id, $user->sub, $agentKey, 'assistant',
            $responseText, $aiResponse['tokens_used'], $aiResponse['model']
        );

        // ─── Response ───────────────────────────────────────
        Response::success([
            'message' => $responseText,
            'agent'   => $agentKey,
            'model'   => $aiResponse['model'],
            'tokens'  => $aiResponse['tokens_used'],
            'credits' => [
                'used'    => $cost,
                'balance' => $newBalance,
            ],
        ]);
    }

    /**
     * GET /api/v1/chat/history?agent=coach&limit=30
     */
    public function history(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $agentKey = $_GET['agent'] ?? self::DEFAULT_AGENT;
        $limit = min((int) ($_GET['limit'] ?? self::HISTORY_LIMIT), 100);

        $rows = $this->db->query(
            "SELECT id, agent_key, role, content, model, tokens_used, created_at
             FROM chat_messages
             WHERE webapp_id = ? AND user_id = ? AND agent_key = ?
             ORDER BY created_at ASC
             LIMIT ?",
            [$webapp->id, $user->sub, $agentKey, $limit]
        );

        $messages = array_map(fn($r) => [
            'id'         => $r->id,
            'role'       => $r->role,
            'content'    => $r->content,
            'model'      => $r->model,
            'tokens'     => (int) $r->tokens_used,
            'created_at' => $r->created_at,
        ], $rows);

        Response::success([
            'agent'    => $agentKey,
            'messages' => $messages,
            'count'    => count($messages),
        ]);
    }

    /**
     * GET /api/v1/chat/agents
     */
    public function agents(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $rows = $this->db->query(
            "SELECT agent_key, name, persona, model FROM ai_agents
             WHERE (webapp_id = ? OR webapp_id IS NULL) AND active = 1
             ORDER BY id ASC",
            [$webapp->id]
        );

        $agents = [];
        foreach ($rows as $r) {
            // Onboarding-Agent nicht im Chat-Switcher anzeigen
            if ($r->agent_key === 'onboarding') continue;

            // Letzte Nachricht pro Agent laden
            $lastMsg = $this->db->queryOne(
                "SELECT content, created_at FROM chat_messages
                 WHERE webapp_id = ? AND user_id = ? AND agent_key = ? AND role = 'assistant'
                 ORDER BY created_at DESC LIMIT 1",
                [$webapp->id, $user->sub, $r->agent_key]
            );

            $agents[] = [
                'key'          => $r->agent_key,
                'name'         => $r->name,
                'persona'      => $r->persona,
                'model'        => $r->model,
                'last_message' => $lastMsg ? mb_substr($lastMsg->content, 0, 100) . '...' : null,
                'last_active'  => $lastMsg->created_at ?? null,
            ];
        }

        Response::success([
            'agents'   => $agents,
            'default'  => self::DEFAULT_AGENT,
            'credits'  => [
                'standard' => $this->credits->getCost('chat_message'),
                'pro'      => $this->credits->getCost('chat_message_pro'),
            ],
        ]);
    }

    /**
     * DELETE /api/v1/chat/history?agent=coach
     */
    public function clearHistory(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $agentKey = $_GET['agent'] ?? self::DEFAULT_AGENT;

        $deleted = $this->db->execute(
            "DELETE FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ?",
            [$webapp->id, $user->sub, $agentKey]
        );

        Response::success([
            'agent'   => $agentKey,
            'deleted' => $deleted,
        ], "Chat-Verlauf für '{$agentKey}' gelöscht.");
    }

    /**
     * GET /api/v1/chat/memory
     */
    public function getMemory(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $memories = $this->memory->getMemories($user->sub, $webapp->id);

        Response::success([
            'memories' => $memories,
            'count'    => count($memories),
        ]);
    }

    /**
     * DELETE /api/v1/chat/memory
     */
    public function clearMemory(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $deleted = $this->memory->clearAll($user->sub, $webapp->id);

        Response::success([
            'deleted' => $deleted,
        ], 'Coach-Gedächtnis gelöscht.');
    }

    /**
     * DELETE /api/v1/chat/memory/{key}
     */
    public function deleteMemoryKey(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $key = urldecode($params['key'] ?? '');
        if (empty($key)) {
            Response::error('Memory-Key ist erforderlich.', 422);
        }

        $this->memory->deleteMemory($user->sub, $webapp->id, $key);

        Response::success(null, "Memory '{$key}' gelöscht.");
    }

    // ─── System Prompt Builder ──────────────────────────────

    /**
     * Vollständigen System Prompt für den Agent aufbauen.
     * Inkl. Memory, Intent-Profil, Verhaltensregeln.
     */
    private function buildSystemPrompt(object $agent, object $user, object $webapp): string
    {
        $parts = [];

        // 1. Basis-Prompt des Agents
        $parts[] = $agent->system_prompt;

        // 2. Coach Memory (nur beim Coach-Agent)
        if ($agent->agent_key === 'coach') {
            // Beim ersten Chat: Onboarding-Daten importieren
            $this->memory->importFromOnboarding($user->sub, $webapp->id);

            $memoryBlock = $this->memory->getMemoryPromptBlock($user->sub, $webapp->id);
            if ($memoryBlock) {
                $parts[] = $memoryBlock;
            }
        }

        // 3. User-Kontext
        $userName = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$user->sub]);
        $parts[] = "USER-INFO:\n- Name: {$userName->name}\n- Sprich den User immer mit Namen an.\n- Benutze du/dein (nicht Sie).";

        // 4. Intent-Profil (für alle Agents)
        $intent = $this->db->queryOne(
            "SELECT intent, niche, experience_level, monthly_goal_eur
             FROM user_intent_profiles WHERE user_id = ?",
            [$user->sub]
        );

        if ($intent && $intent->niche) {
            $parts[] = "USER-PROFIL:\n- Ziel/Nische: {$intent->niche}\n- Level: {$intent->experience_level}\n- Intention: {$intent->intent}";
        }

        // 5. Memory-Anweisung (nur Coach)
        if ($agent->agent_key === 'coach') {
            $parts[] = <<<'MEMORY_INSTRUCTIONS'
GEDÄCHTNIS-SYSTEM:
Wenn du im Gespräch wichtige neue Fakten über den User lernst (z.B. Nische geändert, neues Ziel, Blocker, Erfolg, Budget, Tools die er nutzt), markiere sie so:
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
MEMORY_INSTRUCTIONS;
        }

        // 6. Allgemeine Verhaltensregeln
        $parts[] = <<<'RULES'
VERHALTEN:
- Antworte immer auf Deutsch.
- Sei konkret und liefere umsetzbare Tipps.
- Wenn der User nach etwas fragt das du nicht weißt, sag es ehrlich.
- Halte deine Antworten fokussiert (max 300-400 Wörter, außer der User fragt explizit nach mehr).
- Nutze Markdown für Übersichtlichkeit wenn sinnvoll.
RULES;

        return implode("\n\n---\n\n", $parts);
    }

    // ─── Helpers ────────────────────────────────────────────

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
