<?php
/**
 * glulando — Coaching AI Service v1.1
 * v1.1: + Voice-Ausgabe nach KI-Antwort (CoachingVoiceService)
 * v1.0: KI-Antworten f\u00fcr 1:1 Coaching-Sessions
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CoachingAiService
{
    private Database $db;
    private AiService $ai;
    private const MAX_HISTORY = 20;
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

    public function getAgentConfig(int $webappId): ?object
    {
        return $this->db->queryOne("SELECT * FROM coaching_agent_config WHERE webapp_id = ? AND agent_enabled = 1", [$webappId]);
    }

    /**
     * Generiert KI-Antwort + optional Voice für eine Coaching-Session.
     */
    public function generateReply(int $sessionId, int $webappId, int $coachId, string $memberMsg, object $config): array
    {
        $systemPrompt = $this->buildSystemPrompt($config, $webappId);
        $history = $this->loadHistory($sessionId);
        $history[] = ['role' => 'user', 'content' => $memberMsg];

        $model = $config->llm_model ?: 'gemini-2.0-flash';
        $result = $this->ai->chat($systemPrompt, $history, $model, $webappId, 0.7, 1024);

        $aiContent = trim($result['content'] ?? '');
        if (empty($aiContent)) {
            $aiContent = $config->fallback_message ?: 'Ich konnte leider keine Antwort generieren. Bitte versuche es erneut.';
        }

        $msgId = $this->db->insert(
            "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, is_ai_generated, tokens_used, ai_model, created_at) VALUES (?, ?, ?, 'text', 1, ?, ?, NOW())",
            [$sessionId, $coachId, $aiContent, $result['tokens_used'] ?? 0, $model]
        );

        $this->db->execute("UPDATE coaching_sessions SET updated_at = NOW() WHERE id = ?", [$sessionId]);

        // Credits abziehen
        try { (new CreditService())->deduct($webappId, 1, 'coaching_ai_reply', "KI-Coaching Antwort (Session #{$sessionId})"); }
        catch (\Throwable $e) { error_log("CoachingAiService: Credit-Abzug: " . $e->getMessage()); }

        // Voice-Ausgabe generieren (wenn aktiviert)
        $voiceUrl = null;
        try {
            $voiceSvc = new CoachingVoiceService();
            $voiceUrl = $voiceSvc->generateForMessage($msgId, $aiContent, $webappId);
        } catch (\Throwable $e) {
            error_log("CoachingAiService: Voice-Fehler: " . $e->getMessage());
        }

        return [
            'message_id' => $msgId,
            'content' => $aiContent,
            'tokens' => $result['tokens_used'] ?? 0,
            'voice_url' => $voiceUrl,
        ];
    }

    private function buildSystemPrompt(object $config, int $webappId): string
    {
        $parts = [];
        $agentName = $config->agent_name ?: 'KI-Coach';
        $parts[] = "Du bist \"{$agentName}\", ein professioneller KI-Coaching-Assistent.";
        $parts[] = "Du führst 1:1 Coaching-Gespräche und hilfst dem Coachee, seine Ziele zu erreichen.";

        $style = $config->coaching_style ?: 'motivierend';
        if (isset(self::STYLE_PROMPTS[$style])) { $parts[] = "Dein Coaching-Stil: " . self::STYLE_PROMPTS[$style]; }
        if (!empty($config->personality_prompt)) { $parts[] = "Persönlichkeitsprofil:\n" . $config->personality_prompt; }

        // RAG-Kontext via RagService (query-basiert statt statisch)
        if ($config->rag_enabled) {
            try {
                $enhance = new GroupCoachingEnhanceService();
                $rag = $enhance->getRagContext($webappId, $agentName . ' Coaching');
                if (!empty($rag['context'])) $parts[] = $rag['context'];
            } catch (\Throwable $e) {
                // Fallback: statischer RAG
                $ragCtx = $this->loadRagContextStatic($webappId);
                if ($ragCtx) $parts[] = "Dein Fachwissen:\n" . $ragCtx;
            }
        }

        $parts[] = "Wichtige Regeln:\n- Antworte immer auf Deutsch.\n- Halte Antworten prägnant (max 3-4 Absätze).\n- Stelle gezielte Fragen.\n- Bei Unsicherheit: empfehle persönliches Gespräch mit dem Coach.\n- Keine medizinischen, rechtlichen oder finanziellen Ratschläge.";
        if ($config->auto_escalation) { $parts[] = "Bei Krisen: weise auf persönliches Gespräch mit dem Coach hin."; }

        return implode("\n\n", $parts);
    }

    private function loadHistory(int $sessionId): array
    {
        $rows = $this->db->query(
            "SELECT cm.content, cm.sender_id, cs.coach_id FROM coaching_messages cm JOIN coaching_sessions cs ON cs.id = cm.session_id WHERE cm.session_id = ? AND cm.message_type = 'text' ORDER BY cm.created_at DESC LIMIT ?",
            [$sessionId, self::MAX_HISTORY]
        );
        $messages = [];
        foreach (array_reverse($rows) as $row) {
            $role = ((int)$row->sender_id === (int)$row->coach_id) ? 'assistant' : 'user';
            if (!empty($row->content)) $messages[] = ['role' => $role, 'content' => $row->content];
        }
        return $messages;
    }

    private function loadRagContextStatic(int $webappId): ?string
    {
        $ragSettings = $this->db->queryOne("SELECT * FROM webapp_rag_settings WHERE webapp_id = ? AND rag_enabled = 1", [$webappId]);
        if (!$ragSettings) return null;
        $chunks = $this->db->query("SELECT chunk_text FROM knowledge_chunks WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 10", [$webappId]);
        if (empty($chunks)) return null;
        $context = '';
        foreach ($chunks as $chunk) { if (strlen($context) + strlen($chunk->chunk_text) > 3000) break; $context .= $chunk->chunk_text . "\n---\n"; }
        return $context ?: null;
    }
}
