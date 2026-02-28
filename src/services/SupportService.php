<?php
/**
 * glulando.de — Support Service
 * Block 15 (Phase 7C): KI-gestütztes Support-System.
 *
 * Verantwortlich für:
 * - KI-Agent-Antworten auf Support-Tickets
 * - Automatische Eskalationserkennung (Keywords, Zufriedenheit, Premium)
 * - Voice-Upload-URL Generierung (Bunny.net)
 * - TTS-Fallback (OpenAI TTS / Gemini TTS)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SupportService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // KI-AGENT ANTWORT
    // ═══════════════════════════════════════════════════════════

    /**
     * Generiert eine KI-Antwort auf eine Support-Nachricht.
     * Nutzt den Support-Provider der WebApp (default: Gemini).
     *
     * @return array{response: string, confidence: float, should_escalate: bool}
     */
    public function generateAiResponse(int $webappId, int $ticketId, string $userMessage): array
    {
        // KI-Einstellungen laden
        $aiSettings = $this->db->query(
            "SELECT agent_name, agent_persona, base_prompt, provider_support, model_coaching
             FROM webapp_ai_settings WHERE webapp_id = ?",
            [$webappId]
        );

        $settings = $aiSettings[0] ?? null;
        $agentName = $settings->agent_name ?? 'Support-Agent';
        $persona   = $settings->agent_persona ?? 'Freundlich und lösungsorientiert';
        $provider  = $settings->provider_support ?? 'gemini';

        // Gesprächsverlauf laden (letzte 10 Nachrichten)
        $history = $this->db->query(
            "SELECT sender_type, message FROM support_messages
             WHERE ticket_id = ? ORDER BY created_at DESC LIMIT 10",
            [$ticketId]
        );
        $history = array_reverse($history);

        // Ticket-Kontext
        $ticket = $this->db->query(
            "SELECT subject, category FROM support_tickets WHERE id = ?",
            [$ticketId]
        );

        // System-Prompt bauen
        $systemPrompt = "Du bist '{$agentName}', der Support-Agent dieser Community-Plattform.\n";
        $systemPrompt .= "Persönlichkeit: {$persona}\n\n";
        $systemPrompt .= "REGELN:\n";
        $systemPrompt .= "- Antworte freundlich, konkret und lösungsorientiert.\n";
        $systemPrompt .= "- Halte Antworten kurz (max 3-4 Sätze) wenn möglich.\n";
        $systemPrompt .= "- Wenn du dir unsicher bist, sag ehrlich: 'Da bin ich nicht sicher — ich leite dich an einen Menschen weiter.'\n";
        $systemPrompt .= "- Bei Themen wie Kündigung, Refund oder technischen Bugs: Empfiehl den menschlichen Support.\n";
        $systemPrompt .= "- Sei empathisch bei frustrierten Usern.\n";

        if (!empty($settings->base_prompt)) {
            $systemPrompt .= "\nZusätzlicher Kontext:\n{$settings->base_prompt}\n";
        }

        // Chat-History formatieren
        $messages = [];
        foreach ($history as $msg) {
            $role = $msg->sender_type === 'user' ? 'user' : 'assistant';
            $messages[] = ['role' => $role, 'content' => $msg->message];
        }
        $messages[] = ['role' => 'user', 'content' => $userMessage];

        // KI-API aufrufen (Gemini als Default)
        $aiResponse = $this->callAiProvider($provider, $systemPrompt, $messages, $webappId);

        // Confidence schätzen
        $confidence = $this->estimateConfidence($aiResponse, $userMessage);

        // Eskalation prüfen
        $shouldEscalate = $this->checkEscalation($webappId, $ticketId, $userMessage, $confidence);

        return [
            'response'        => $aiResponse,
            'confidence'      => $confidence,
            'should_escalate' => $shouldEscalate,
        ];
    }

    // ═══════════════════════════════════════════════════════════
    // ESKALATIONS-LOGIK
    // ═══════════════════════════════════════════════════════════

    /**
     * Prüft ob ein Ticket eskaliert werden soll.
     */
    public function checkEscalation(int $webappId, int $ticketId, string $message, float $confidence): bool
    {
        // 1. Keyword-Eskalation
        $keywordRule = $this->db->query(
            "SELECT rule_value FROM support_escalation_rules
             WHERE webapp_id = ? AND rule_type = 'keyword' AND enabled = 1",
            [$webappId]
        );

        if (!empty($keywordRule)) {
            $keywords = json_decode($keywordRule[0]->rule_value, true) ?: [];
            $lowerMsg = mb_strtolower($message);
            foreach ($keywords as $kw) {
                if (str_contains($lowerMsg, mb_strtolower($kw))) {
                    return true;
                }
            }
        }

        // 2. Niedrige KI-Confidence
        if ($confidence < 0.4) {
            return true;
        }

        // 3. Max AI-Replies ohne Lösung
        $maxRule = $this->db->query(
            "SELECT rule_value FROM support_escalation_rules
             WHERE webapp_id = ? AND rule_type = 'max_ai_replies' AND enabled = 1",
            [$webappId]
        );

        if (!empty($maxRule)) {
            $maxReplies = (int) $maxRule[0]->rule_value;
            $aiCount = $this->db->query(
                "SELECT COUNT(*) as cnt FROM support_messages
                 WHERE ticket_id = ? AND sender_type = 'ai'",
                [$ticketId]
            );
            if (($aiCount[0]->cnt ?? 0) >= $maxReplies) {
                return true;
            }
        }

        // 4. Premium-User → schnellere Eskalation
        $premiumRule = $this->db->query(
            "SELECT rule_value FROM support_escalation_rules
             WHERE webapp_id = ? AND rule_type = 'premium_user' AND enabled = 1",
            [$webappId]
        );

        if (!empty($premiumRule)) {
            $ticket = $this->db->query(
                "SELECT u.access_level FROM support_tickets st
                 JOIN users u ON u.id = st.user_id
                 WHERE st.id = ?",
                [$ticketId]
            );
            if (($ticket[0]->access_level ?? '') === 'premium' && $confidence < 0.7) {
                return true;
            }
        }

        return false;
    }

    /**
     * Eskaliert ein Ticket: Status ändern, Admin benachrichtigen.
     */
    public function escalateTicket(int $ticketId, string $reason): void
    {
        $this->db->query(
            "UPDATE support_tickets SET
                assigned_to = 'human',
                priority = CASE WHEN priority = 'low' THEN 'normal' WHEN priority = 'normal' THEN 'high' ELSE priority END,
                escalation_reason = ?,
                escalated_at = NOW(),
                is_read_by_admin = FALSE
             WHERE id = ?",
            [$reason, $ticketId]
        );

        // Admin-Notification erstellen
        $ticket = $this->db->query(
            "SELECT webapp_id, subject FROM support_tickets WHERE id = ?",
            [$ticketId]
        );

        if (!empty($ticket)) {
            $webappId = $ticket[0]->webapp_id;
            // Admin-User(s) der WebApp finden
            $admins = $this->db->query(
                "SELECT u.id FROM users u
                 JOIN webapps w ON w.tenant_id = u.tenant_id
                 WHERE w.id = ? AND u.role IN ('admin', 'superadmin')",
                [$webappId]
            );

            foreach ($admins as $admin) {
                $this->db->query(
                    "INSERT INTO notifications (user_id, webapp_id, type, title, body, link)
                     VALUES (?, ?, 'support_escalation', ?, ?, ?)",
                    [
                        $admin->id,
                        $webappId,
                        'Support-Eskalation',
                        "Ticket \"{$ticket[0]->subject}\" wurde eskaliert: {$reason}",
                        "/admin/support/tickets/{$ticketId}",
                    ]
                );
            }
        }
    }

    // ═══════════════════════════════════════════════════════════
    // VOICE-SUPPORT
    // ═══════════════════════════════════════════════════════════

    /**
     * Generiert eine signierte Upload-URL für Bunny.net.
     */
    public function getVoiceUploadUrl(int $webappId, int $ticketId): ?array
    {
        $config = $this->db->query(
            "SELECT bunny_api_key, bunny_library_id, bunny_cdn_url
             FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );

        if (empty($config) || empty($config[0]->bunny_api_key)) {
            return null;
        }

        $c = $config[0];
        $filename = "support/ticket_{$ticketId}_" . time() . '.webm';

        return [
            'upload_url'  => "https://video.bunnycdn.com/library/{$c->bunny_library_id}/videos",
            'cdn_url'     => rtrim($c->bunny_cdn_url, '/') . '/' . $filename,
            'filename'    => $filename,
            'api_key'     => $c->bunny_api_key, // Server-side only — nie ans Frontend
            'expires'     => time() + 3600,
        ];
    }

    /**
     * Text-zu-Sprache Fallback (wenn Admin kein Mikrofon hat).
     * Nutzt OpenAI TTS oder Gemini TTS (günstiger als ElevenLabs).
     */
    public function textToSpeech(int $webappId, string $text): ?string
    {
        $config = $this->db->query(
            "SELECT openai_api_key, google_tts_key FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );

        $c = $config[0] ?? null;

        if (!empty($c->openai_api_key)) {
            return $this->openAiTts($c->openai_api_key, $text);
        }

        // Fallback: kein TTS verfügbar
        return null;
    }

    // ═══════════════════════════════════════════════════════════
    // PRIVATE HELPERS
    // ═══════════════════════════════════════════════════════════

    private function callAiProvider(string $provider, string $systemPrompt, array $messages, int $webappId): string
    {
        $config = $this->db->query(
            "SELECT gemini_api_key, openai_api_key, claude_api_key
             FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );

        $c = $config[0] ?? null;
        if (!$c) return 'Entschuldigung, der KI-Support ist momentan nicht verfügbar.';

        switch ($provider) {
            case 'gemini':
                return $this->callGemini($c->gemini_api_key, $systemPrompt, $messages);
            case 'openai':
                return $this->callOpenAi($c->openai_api_key, $systemPrompt, $messages);
            case 'claude':
                return $this->callClaude($c->claude_api_key, $systemPrompt, $messages);
            default:
                return $this->callGemini($c->gemini_api_key, $systemPrompt, $messages);
        }
    }

    private function callGemini(?string $apiKey, string $systemPrompt, array $messages): string
    {
        if (empty($apiKey)) return 'KI-Support nicht konfiguriert. Bitte wende dich an den Admin.';

        $contents = [];
        foreach ($messages as $msg) {
            $contents[] = [
                'role'  => $msg['role'] === 'user' ? 'user' : 'model',
                'parts' => [['text' => $msg['content']]],
            ];
        }

        $payload = json_encode([
            'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => $contents,
            'generationConfig' => ['maxOutputTokens' => 500, 'temperature' => 0.7],
        ]);

        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key={$apiKey}";
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 30,
        ]);

        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200) return 'Ich kann gerade nicht antworten. Ein Mensch wird sich um dein Anliegen kümmern.';

        $data = json_decode($body, true);
        return $data['candidates'][0]['content']['parts'][0]['text']
            ?? 'Entschuldigung, ich konnte keine Antwort generieren.';
    }

    private function callOpenAi(?string $apiKey, string $systemPrompt, array $messages): string
    {
        if (empty($apiKey)) return 'KI-Support nicht konfiguriert.';

        $apiMessages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach ($messages as $msg) {
            $apiMessages[] = ['role' => $msg['role'], 'content' => $msg['content']];
        }

        $payload = json_encode([
            'model'       => 'gpt-4o-mini',
            'messages'    => $apiMessages,
            'max_tokens'  => 500,
            'temperature' => 0.7,
        ]);

        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', "Authorization: Bearer {$apiKey}"],
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 30,
        ]);

        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200) return 'Ich kann gerade nicht antworten. Ein Mensch wird sich kümmern.';

        $data = json_decode($body, true);
        return $data['choices'][0]['message']['content'] ?? 'Keine Antwort generiert.';
    }

    private function callClaude(?string $apiKey, string $systemPrompt, array $messages): string
    {
        if (empty($apiKey)) return 'KI-Support nicht konfiguriert.';

        $apiMessages = [];
        foreach ($messages as $msg) {
            $apiMessages[] = ['role' => $msg['role'], 'content' => $msg['content']];
        }

        $payload = json_encode([
            'model'      => 'claude-haiku-4-5-20251001',
            'system'     => $systemPrompt,
            'messages'   => $apiMessages,
            'max_tokens' => 500,
        ]);

        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                "x-api-key: {$apiKey}",
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 30,
        ]);

        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200) return 'Ich kann gerade nicht antworten. Ein Mensch wird sich kümmern.';

        $data = json_decode($body, true);
        return $data['content'][0]['text'] ?? 'Keine Antwort generiert.';
    }

    private function estimateConfidence(string $response, string $question): float
    {
        // Heuristische Confidence-Schätzung
        $lowConfidenceIndicators = [
            'nicht sicher', 'weiß nicht', 'kann ich nicht', 'leite dich weiter',
            'mensch', 'admin', 'nicht verfügbar', 'nicht konfiguriert',
            'unsicher', 'keine antwort',
        ];

        $lowerResponse = mb_strtolower($response);
        foreach ($lowConfidenceIndicators as $indicator) {
            if (str_contains($lowerResponse, $indicator)) {
                return 0.3;
            }
        }

        // Längere, detaillierte Antworten → höhere Confidence
        $wordCount = str_word_count($response);
        if ($wordCount > 50) return 0.9;
        if ($wordCount > 25) return 0.8;
        if ($wordCount > 10) return 0.7;

        return 0.6;
    }

    private function openAiTts(string $apiKey, string $text): ?string
    {
        $payload = json_encode([
            'model' => 'tts-1',
            'input' => mb_substr($text, 0, 4096),
            'voice' => 'nova',
            'response_format' => 'mp3',
        ]);

        $ch = curl_init('https://api.openai.com/v1/audio/speech');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', "Authorization: Bearer {$apiKey}"],
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 30,
        ]);

        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200) return null;

        // Base64 zurückgeben (Frontend kann Audio-Player einbetten)
        return 'data:audio/mp3;base64,' . base64_encode($body);
    }
}
