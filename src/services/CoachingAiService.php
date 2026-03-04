<?php
/**
 * glulando — Coaching AI Service v1.0
 * Generiert KI-Antworten für 1:1 Coaching-Sessions.
 *
 * Nutzt coaching_agent_config für Persönlichkeit, Stil, LLM-Provider.
 * Baut System-Prompt aus: Persönlichkeit + Coaching-Stil + RAG-Kontext.
 * Speichert KI-Antwort als coaching_message vom Coach.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CoachingAiService
{
    private Database $db;
    private AiService $ai;

    private const MAX_HISTORY = 20;

    // Stil → Prompt-Ergänzung
    private const STYLE_PROMPTS = [
        'motivierend' => 'Du bist energetisch, begeisternd und feierst jeden Fortschritt. Nutze kraftvolle Sprache.',
        'sachlich'    => 'Du bist klar, strukturiert und faktenbasiert. Keine übertriebenen Emotionen.',
        'empathisch'  => 'Du bist warmherzig, verständnisvoll und gehst auf Gefühle ein. Zeige echtes Mitgefühl.',
        'direkt'      => 'Du bist ehrlich, auf den Punkt und scheust dich nicht vor unbequemen Wahrheiten.',
        'provokant'   => 'Du stellst unbequeme Fragen und hinterfragst Annahmen. Fordere den Coachee heraus.',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * Prüft ob Agent aktiv ist und gibt Config zurück.
     */
    public function getAgentConfig(int $webappId): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM coaching_agent_config WHERE webapp_id = ? AND agent_enabled = 1",
            [$webappId]
        );
    }

    /**
     * Generiert KI-Antwort für eine Coaching-Session.
     *
     * @param int    $sessionId  Session-ID
     * @param int    $webappId   WebApp-ID
     * @param int    $coachId    Coach-User-ID (KI antwortet als Coach)
     * @param string $memberMsg  Letzte Member-Nachricht
     * @param object $config     coaching_agent_config Objekt
     * @return array             ['message_id' => int, 'content' => string]
     */
    public function generateReply(int $sessionId, int $webappId, int $coachId, string $memberMsg, object $config): array
    {
        // 1. System-Prompt zusammenbauen
        $systemPrompt = $this->buildSystemPrompt($config, $webappId);

        // 2. Chat-History laden (letzte N Nachrichten)
        $history = $this->loadHistory($sessionId);

        // 3. Aktuelle Nachricht anhängen
        $history[] = ['role' => 'user', 'content' => $memberMsg];

        // 4. KI-Antwort generieren
        $model = $config->llm_model ?: 'gemini-2.0-flash';
        $result = $this->ai->chat($systemPrompt, $history, $model, $webappId, 0.7, 1024);

        $aiContent = trim($result['content'] ?? '');
        if (empty($aiContent)) {
            $aiContent = $config->fallback_message ?: 'Ich konnte leider keine Antwort generieren. Bitte versuche es erneut.';
        }

        // 5. KI-Antwort als Nachricht vom Coach speichern
        $msgId = $this->db->insert(
            "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, is_ai_generated, tokens_used, ai_model, created_at)
             VALUES (?, ?, ?, 'text', 1, ?, ?, NOW())",
            [$sessionId, $coachId, $aiContent, $result['tokens_used'] ?? 0, $model]
        );

        // 6. Session updated_at aktualisieren
        $this->db->execute("UPDATE coaching_sessions SET updated_at = NOW() WHERE id = ?", [$sessionId]);

        // 7. Credits abziehen (1 Credit pro KI-Nachricht)
        try {
            $creditService = new CreditService();
            $creditService->deduct($webappId, 1, 'coaching_ai_reply', "KI-Coaching Antwort (Session #{$sessionId})");
        } catch (\Throwable $e) {
            error_log("CoachingAiService: Credit-Abzug fehlgeschlagen: " . $e->getMessage());
        }

        return ['message_id' => $msgId, 'content' => $aiContent, 'tokens' => $result['tokens_used'] ?? 0];
    }

    /**
     * Baut den System-Prompt aus Agent-Config + RAG-Kontext.
     */
    private function buildSystemPrompt(object $config, int $webappId): string
    {
        $parts = [];

        // Basis-Rolle
        $agentName = $config->agent_name ?: 'KI-Coach';
        $parts[] = "Du bist \"{$agentName}\", ein professioneller KI-Coaching-Assistent.";
        $parts[] = "Du führst 1:1 Coaching-Gespräche und hilfst dem Coachee, seine Ziele zu erreichen.";

        // Coaching-Stil
        $style = $config->coaching_style ?: 'motivierend';
        if (isset(self::STYLE_PROMPTS[$style])) {
            $parts[] = "Dein Coaching-Stil: " . self::STYLE_PROMPTS[$style];
        }

        // Persönlichkeits-Prompt (vom Admin konfiguriert)
        if (!empty($config->personality_prompt)) {
            $parts[] = "Persönlichkeitsprofil:\n" . $config->personality_prompt;
        }

        // RAG-Kontext (Wissensbasis des Coaches)
        if ($config->rag_enabled) {
            $ragContext = $this->loadRagContext($webappId);
            if ($ragContext) {
                $parts[] = "Dein Fachwissen (nutze es wenn relevant):\n" . $ragContext;
            }
        }

        // Verhaltensregeln
        $parts[] = "Wichtige Regeln:\n"
            . "- Antworte immer auf Deutsch, es sei denn der Coachee schreibt in einer anderen Sprache.\n"
            . "- Halte Antworten prägnant (max 3-4 Absätze).\n"
            . "- Stelle gezielte Fragen um den Coachee zum Nachdenken zu bringen.\n"
            . "- Wenn du unsicher bist, empfehle ein persönliches Gespräch mit dem Coach.\n"
            . "- Gib keine medizinischen, rechtlichen oder finanziellen Ratschläge.";

        // Auto-Eskalation Hinweis
        if ($config->auto_escalation) {
            $parts[] = "Wenn der Coachee in einer Krise ist oder dringende Hilfe braucht, "
                . "weise darauf hin, dass ein persönliches Gespräch mit dem Coach empfohlen wird.";
        }

        return implode("\n\n", $parts);
    }

    /**
     * Lädt die letzten N Nachrichten als LLM-History.
     */
    private function loadHistory(int $sessionId): array
    {
        $rows = $this->db->query(
            "SELECT cm.content, cm.sender_id, cs.coach_id, cs.member_id
             FROM coaching_messages cm
             JOIN coaching_sessions cs ON cs.id = cm.session_id
             WHERE cm.session_id = ? AND cm.message_type = 'text'
             ORDER BY cm.created_at DESC LIMIT ?",
            [$sessionId, self::MAX_HISTORY]
        );

        $messages = [];
        foreach (array_reverse($rows) as $row) {
            $role = ((int)$row->sender_id === (int)$row->coach_id) ? 'assistant' : 'user';
            if (!empty($row->content)) {
                $messages[] = ['role' => $role, 'content' => $row->content];
            }
        }

        return $messages;
    }

    /**
     * Lädt RAG-Kontext (Top-Chunks) für die WebApp.
     * Vereinfacht: holt die letzten importierten RAG-Quellen als Kontext.
     */
    private function loadRagContext(int $webappId): ?string
    {
        // Prüfe ob RAG für die WebApp aktiv ist
        $ragSettings = $this->db->queryOne(
            "SELECT * FROM webapp_rag_settings WHERE webapp_id = ? AND rag_enabled = 1",
            [$webappId]
        );
        if (!$ragSettings) return null;

        // Lade die letzten Chunks (max 3000 Zeichen Kontext)
        $chunks = $this->db->query(
            "SELECT content FROM rag_chunks WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 10",
            [$webappId]
        );

        if (empty($chunks)) return null;

        $context = '';
        foreach ($chunks as $chunk) {
            if (strlen($context) + strlen($chunk->content) > 3000) break;
            $context .= $chunk->content . "\n---\n";
        }

        return $context ?: null;
    }
}
